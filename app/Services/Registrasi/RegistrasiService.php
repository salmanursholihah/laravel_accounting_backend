<?php

namespace App\Services\Registrasi;

use App\Console\Commands\RegistrasiIsiKode;
use App\Exceptions\AccessException;
use App\Exceptions\RegistrasiException;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Models\User;
use App\Services\Platform\Access\AccessGroupService;
use App\Services\Platform\Access\CompanyUserService;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Plans\QuotaService;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * Registrasi ke perusahaan yang sudah ada.
 *  - Jalur B (daftar mandiri karyawan): kode perusahaan + role dari whitelist -> keanggotaan 'inactive' + persetujuan 'menunggu'
 *    -> verifikasi email -> disetujui Owner/Admin.
 *  - Jalur C (undangan): akun baru dibuat lewat tautan undangan; company & role diambil dari undangan, bukan dari input.
 * Semua query persetujuan dibatasi company aktif (CurrentCompany) milik aktor.
 */
class RegistrasiService
{
    public const PESAN_KODE_GENERIK = 'Kode perusahaan tidak valid atau pendaftaran mandiri tidak tersedia.';

    public function __construct(
        private CurrentCompany $current,
        private AuditLogger $audit,
        private RegistrasiMailer $mailer,
        private CompanyUserService $users,
        private AccessGroupService $groups,
    ) {
    }

    public static function normalisasiKode(?string $kode): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $kode));
    }

    /**
     * Role yang boleh dipilih pendaftar Jalur B: hanya role SISTEM yang namanya ada di config registrasi.role_mandiri,
     * dikurangi role terlarang dan role khusus Owner (pertahanan berlapis bila config salah isi).
     *
     * @return array<int,string> [role_id => nama]
     */
    public function roleMandiriOptions(): array
    {
        $larang = array_merge((array) config('registrasi.role_terlarang', ['Owner']), (array) config('registrasi.role_khusus_owner', ['Admin']), ['Owner']);
        $boleh = array_values(array_diff((array) config('registrasi.role_mandiri', []), $larang));
        if ($boleh === []) {
            return [];
        }

        return Role::query()->whereNull('company_id')->where('is_sistem', true)->whereIn('nama', $boleh)
            ->orderBy('nama')->pluck('nama', 'id')->map(fn ($n) => (string) $n)->all();
    }

    // ---------------------------------------------------------------- Jalur B

    /**
     * @param  array{name:string,email:string,password:string,kode_perusahaan:string,role_id:int}  $d  sudah tervalidasi
     * @return bool true bila akun baru dibuat (false = email sudah terdaftar; respons ke pengguna tetap sama)
     */
    public function daftarMandiri(array $d): bool
    {
        $company = $this->companyDariKode($d['kode_perusahaan']);
        if (! $company) {
            throw new RegistrasiException(self::PESAN_KODE_GENERIK);
        }

        $roleId = (int) $d['role_id'];
        if (! array_key_exists($roleId, $this->roleMandiriOptions())) { // pertahanan kedua setelah Rule::in
            throw new RegistrasiException('Role tidak tersedia untuk pendaftaran mandiri.');
        }

        $email = mb_strtolower(trim($d['email']));
        if (User::query()->where('email', $email)->exists()) {
            // Tidak membocorkan keberadaan akun: respons sama dengan pendaftaran berhasil, tidak ada yang dibuat.
            return false;
        }

        $user = DB::transaction(function () use ($d, $email, $company, $roleId) {
            $user = User::create(['name' => trim($d['name']), 'email' => $email, 'password' => $d['password'], 'status' => 'active']);

            $m = new CompanyUser();
            $m->forceFill([
                'company_id' => $company->id, 'user_id' => $user->getKey(), 'role_id' => $roleId, 'branch_id' => null,
                'status' => 'inactive', 'persetujuan' => 'menunggu',
            ])->save();

            $this->audit->log('company_user', (int) $m->getKey(), 'register_join', null,
                ['role_id' => $roleId, 'persetujuan' => 'menunggu'], null, (int) $company->id, (int) $user->getKey());

            return $user;
        });

        $this->kirimVerifikasi($user->fresh(), $company->nama);

        return true;
    }

    public function companyDariKode(?string $kode): ?object
    {
        $kode = self::normalisasiKode($kode);
        if ($kode === '' || strlen($kode) > 12 || ! config('registrasi.mandiri_aktif')) {
            return null;
        }

        return DB::table('companies')->where('kode_pendaftaran', $kode)
            ->where('izinkan_daftar_mandiri', true)->where('status', 'active')
            ->first(['id', 'nama', 'public_id']);
    }

    public function urlVerifikasi(User $user): array
    {
        $sampai = now()->addMinutes((int) config('registrasi.verifikasi_menit', 4320));
        $url = URL::temporarySignedRoute('web.registrasi.verify', $sampai, [
            'id' => $user->getKey(), 'hash' => sha1(mb_strtolower($user->email)),
        ]);

        return [$url, $sampai];
    }

    public function kirimVerifikasi(User $user, ?string $namaPerusahaan = null): void
    {
        $namaPerusahaan ??= (string) DB::table('company_users as cu')->join('companies as c', 'c.id', '=', 'cu.company_id')
            ->where('cu.user_id', $user->getKey())->where('cu.persetujuan', 'menunggu')->value('c.nama');

        [$url, $sampai] = $this->urlVerifikasi($user);
        $user->forceFill(['email_verifikasi_dikirim_pada' => now()])->save();

        $this->mailer->kirim('verifikasi_email', $user->email, [
            'nama_pengguna' => $user->name, 'nama_perusahaan' => $namaPerusahaan,
            'tautan_verifikasi' => $url, 'berlaku_sampai' => $sampai->format('d/m/Y H:i'),
        ], 'Jika Anda tidak merasa mendaftar, abaikan email ini.');
    }

    /**
     * Kirim ulang verifikasi. Selalu diam (tanpa galat) agar tidak membocorkan keberadaan akun.
     * Hanya untuk akun Jalur B yang belum terverifikasi dan masih menunggu; jeda minimal 60 detik.
     */
    public function kirimUlangVerifikasi(string $email): void
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();
        if (! $user || $user->email_verified_at !== null || $user->is_admin_platform) {
            return;
        }
        $menunggu = CompanyUser::query()->where('user_id', $user->getKey())->where('persetujuan', 'menunggu')->exists();
        if (! $menunggu) {
            return;
        }
        $terakhir = $user->email_verifikasi_dikirim_pada ? Carbon::parse($user->email_verifikasi_dikirim_pada) : null;
        if ($terakhir && $terakhir->gt(now()->subSeconds(60))) {
            return;
        }
        $this->kirimVerifikasi($user);
    }

    /** Dipanggil dari tautan bertanda tangan. Idempotent. */
    public function verifikasi(int $userId, string $hash): bool
    {
        $user = User::query()->find($userId);
        if (! $user || ! hash_equals(sha1(mb_strtolower($user->email)), $hash)) {
            return false;
        }
        if ($user->email_verified_at !== null) {
            return true;
        }

        $user->forceFill(['email_verified_at' => now()])->save();
        $this->audit->log('user', (int) $user->getKey(), 'verify_email', null, null, null, null, (int) $user->getKey());

        // Beri tahu Owner tiap perusahaan yang sedang menunggu pendaftar ini.
        $menunggu = DB::table('company_users as cu')
            ->join('companies as c', 'c.id', '=', 'cu.company_id')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.user_id', $user->getKey())->where('cu.persetujuan', 'menunggu')
            ->get(['cu.company_id', 'c.nama as perusahaan', 'r.nama as role']);

        foreach ($menunggu as $row) {
            foreach ($this->penerimaNotifikasi((int) $row->company_id) as $p) {
                $this->mailer->kirim('pendaftar_baru', $p->email, [
                    'nama_penerima' => $p->name, 'nama_pendaftar' => $user->name, 'email_pendaftar' => $user->email,
                    'nama_perusahaan' => $row->perusahaan, 'nama_role' => $row->role,
                    'tautan_persetujuan' => route('web.settings.users.approvals.index'),
                ], 'Anda menerima email ini sebagai Owner perusahaan.');
            }
        }

        return true;
    }

    /** Owner aktif perusahaan (penerima notifikasi pendaftar baru). */
    private function penerimaNotifikasi(int $companyId): array
    {
        return DB::table('company_users as cu')
            ->join('users as u', 'u.id', '=', 'cu.user_id')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.company_id', $companyId)->where('cu.status', 'active')
            ->whereNull('r.company_id')->where('r.is_sistem', true)->where('r.nama', 'Owner')
            ->where('u.status', 'active')
            ->get(['u.email', 'u.name'])->all();
    }

    // ---------------------------------------------------------------- Jalur C

    /** Data undangan untuk halaman daftar-lewat-undangan, atau pesan masalah. */
    public function cekUndangan(string $token): array
    {
        $inv = DB::table('user_invitations as i')
            ->join('companies as c', 'c.id', '=', 'i.company_id')
            ->join('roles as r', 'r.id', '=', 'i.role_id')
            ->where('i.token_hash', hash('sha256', $token))
            ->first(['i.email', 'i.status', 'i.kedaluwarsa_pada', 'c.nama as perusahaan', 'c.status as status_perusahaan',
                'r.nama as role', 'r.is_sistem', 'r.company_id as role_company']);

        if (! $inv || $inv->status !== 'pending') {
            return [null, 'Undangan tidak valid atau sudah dipakai.'];
        }
        if (now()->gt($inv->kedaluwarsa_pada)) {
            return [null, 'Undangan sudah kedaluwarsa. Minta undangan baru kepada pengundang.'];
        }
        if ($inv->status_perusahaan !== 'active') {
            return [null, 'Perusahaan ini sedang tidak aktif.'];
        }
        if ($inv->role_company === null && (bool) $inv->is_sistem && $inv->role === 'Owner') {
            return [null, 'Undangan ini tidak berlaku lagi. Minta undangan baru kepada pengelola perusahaan.'];
        }

        return [$inv, null];
    }

    /**
     * Buat akun baru lewat undangan. Email HARUS sama dengan email undangan; company & role dari undangan
     * (diproses CompanyUserService::accept: sekali pakai, lockForUpdate, kuota, audit). Email dianggap terverifikasi
     * karena tautan dikirim ke email tersebut.
     *
     * @param  array{name:string,email:string,password:string}  $d
     */
    public function daftarLewatUndangan(string $token, array $d): array
    {
        [$inv, $masalah] = $this->cekUndangan($token);
        if ($masalah) {
            throw new RegistrasiException($masalah);
        }
        $email = mb_strtolower(trim($d['email']));
        if ($email !== mb_strtolower($inv->email)) {
            throw new RegistrasiException('Email harus sama dengan email yang diundang.');
        }
        if (User::query()->where('email', $email)->exists()) {
            throw new RegistrasiException('Email ini sudah punya akun. Silakan masuk, lalu buka kembali tautan undangan.');
        }

        return DB::transaction(function () use ($token, $d, $email) {
            $user = User::create(['name' => trim($d['name']), 'email' => $email, 'password' => $d['password'], 'status' => 'active']);
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->audit->log('user', (int) $user->getKey(), 'register_invitation', null, null, null, null, (int) $user->getKey());

            $hasil = $this->users->accept($token, $user); // melempar AccessException -> transaksi dibatalkan, akun tidak tersisa

            return ['user' => $user, 'company' => $hasil];
        });
    }

    // ---------------------------------------------------------------- Persetujuan (Owner/Admin, company aktif)

    /** Pendaftar menunggu yang emailnya SUDAH terverifikasi, hanya di company aktif. */
    public function daftarMenunggu(): array
    {
        return DB::table('company_users as cu')
            ->join('users as u', 'u.id', '=', 'cu.user_id')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.company_id', $this->current->id())
            ->where('cu.persetujuan', 'menunggu')->whereNotNull('u.email_verified_at')
            ->orderBy('cu.created_at')
            ->get(['cu.id', 'u.name', 'u.email', 'cu.role_id', 'r.nama as role', 'cu.created_at', 'u.email_verified_at'])
            ->all();
    }

    public function jumlahMenunggu(): int
    {
        if (! RegistrasiSchema::siap() || ! $this->current->has()) {
            return 0;
        }

        return DB::table('company_users as cu')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.company_id', $this->current->id())->where('cu.persetujuan', 'menunggu')
            ->whereNotNull('u.email_verified_at')->count();
    }

    /** Divisi aktif company (untuk dipilih saat menyetujui). */
    public function divisiOptions(): array
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasColumn('company_users', 'division_id')) {
            return [];
        }

        return DB::table('divisions')->where('company_id', $this->current->id())->where('is_aktif', true)
            ->orderBy('nama')->pluck('nama', 'id')->all();
    }

    public function setujui(int $membershipId, ?int $roleId, ?int $divisionId, User $actor): void
    {
        $cid = $this->current->id();

        DB::transaction(function () use ($membershipId, $roleId, $divisionId, $actor, $cid) {
            $m = $this->pendaftarMenunggu($membershipId, $cid);

            $roleBaru = $roleId ? $this->groups->find($roleId) : Role::query()->findOrFail($m->role_id);
            $this->users->assertAssignable($roleBaru); // Owner dilarang; Admin hanya oleh Owner

            $div = null;
            if ($divisionId) {
                $div = DB::table('divisions')->where('company_id', $cid)->where('id', $divisionId)->where('is_aktif', true)->value('id');
                if (! $div) {
                    throw new AccessException('Divisi tidak ditemukan.', 404);
                }
            }

            app(QuotaService::class)->assertCanAddUser($cid); // SA-2

            $before = ['role_id' => (int) $m->role_id, 'status' => $m->status, 'persetujuan' => $m->persetujuan];
            $isi = [
                'role_id' => $roleBaru->getKey(), 'status' => 'active', 'persetujuan' => 'disetujui',
                'disetujui_oleh' => $actor->getKey(), 'disetujui_pada' => now(),
            ];
            if ($div) {
                $isi['division_id'] = $div;
            }
            $m->forceFill($isi)->save();

            $after = ['role_id' => (int) $roleBaru->getKey(), 'status' => 'active', 'persetujuan' => 'disetujui'] + ($div ? ['division_id' => (int) $div] : []);
            if ((int) $before['role_id'] !== (int) $roleBaru->getKey()) {
                $this->audit->log('company_user', (int) $m->getKey(), 'update', ['role_id' => $before['role_id']], ['role_id' => (int) $roleBaru->getKey()], 'Ubah role saat persetujuan pendaftaran');
            }
            $this->audit->log('company_user', (int) $m->getKey(), 'approve_registration', $before, $after);

            $u = User::query()->find($m->user_id);
            $this->mailer->kirim('pendaftaran_disetujui', $u->email, [
                'nama_pengguna' => $u->name, 'nama_perusahaan' => $this->current->company()->nama,
                'nama_role' => $roleBaru->nama, 'tautan_masuk' => route('web.login'),
            ]);
        });
    }

    public function tolak(int $membershipId, ?string $alasan, User $actor): void
    {
        $cid = $this->current->id();
        $alasan = $alasan !== null ? trim($alasan) : null;

        DB::transaction(function () use ($membershipId, $alasan, $actor, $cid) {
            $m = $this->pendaftarMenunggu($membershipId, $cid);
            // Admin tidak boleh memutuskan pendaftar yang meminta role khusus Owner (pertahanan; Jalur B tidak menawarkannya).
            $this->users->assertAssignable(Role::query()->findOrFail($m->role_id));

            $before = ['status' => $m->status, 'persetujuan' => $m->persetujuan];
            $m->forceFill([
                'status' => 'inactive', 'persetujuan' => 'ditolak',
                'disetujui_oleh' => $actor->getKey(), 'disetujui_pada' => now(),
            ])->save();
            $this->audit->log('company_user', (int) $m->getKey(), 'reject_registration', $before,
                ['status' => 'inactive', 'persetujuan' => 'ditolak'], $alasan ?: null);

            $u = User::query()->find($m->user_id);
            $this->mailer->kirim('pendaftaran_ditolak', $u->email, [
                'nama_pengguna' => $u->name, 'nama_perusahaan' => $this->current->company()->nama,
                'alasan' => $alasan ? 'Alasan: ' . $alasan : '',
            ]);
        });
    }

    /** Keanggotaan menunggu + terverifikasi di company aktif; selain itu 404 (cegah IDOR lintas company). */
    private function pendaftarMenunggu(int $membershipId, int $cid): CompanyUser
    {
        $m = CompanyUser::query()
            ->where('company_users.id', $membershipId)->where('company_users.company_id', $cid)
            ->where('company_users.persetujuan', 'menunggu')
            ->whereExists(fn ($q) => $q->from('users')->whereColumn('users.id', 'company_users.user_id')->whereNotNull('users.email_verified_at'))
            ->lockForUpdate()->first(['company_users.*']);

        if (! $m) {
            throw new AccessException('Pendaftar tidak ditemukan.', 404);
        }

        return $m;
    }

    // ---------------------------------------------------------------- Pengaturan kode (Owner saja)

    public function pengaturan(): object
    {
        return DB::table('companies')->where('id', $this->current->id())->first(['kode_pendaftaran', 'izinkan_daftar_mandiri']);
    }

    public function regenerateKode(User $actor): string
    {
        $this->assertOwner();
        $cid = $this->current->id();

        return DB::transaction(function () use ($cid) {
            $lama = DB::table('companies')->where('id', $cid)->lockForUpdate()->value('kode_pendaftaran');
            do {
                $kode = RegistrasiIsiKode::buatKode();
            } while (DB::table('companies')->where('kode_pendaftaran', $kode)->exists());

            DB::table('companies')->where('id', $cid)->update(['kode_pendaftaran' => $kode]);
            // Kode tidak ditulis ke audit (rahasia); cukup penanda ada/tidaknya kode lama.
            $this->audit->log('company', $cid, 'regenerate_registration_code', ['ada_kode' => $lama !== null], ['ada_kode' => true]);

            return $kode;
        });
    }

    public function setDaftarMandiri(bool $aktif, User $actor): void
    {
        $this->assertOwner();
        $cid = $this->current->id();

        DB::transaction(function () use ($cid, $aktif, $actor) {
            $lama = (bool) DB::table('companies')->where('id', $cid)->lockForUpdate()->value('izinkan_daftar_mandiri');
            if ($lama === $aktif) {
                return;
            }
            $update = ['izinkan_daftar_mandiri' => $aktif];
            if ($aktif && ! DB::table('companies')->where('id', $cid)->value('kode_pendaftaran')) {
                do {
                    $kode = RegistrasiIsiKode::buatKode();
                } while (DB::table('companies')->where('kode_pendaftaran', $kode)->exists());
                $update['kode_pendaftaran'] = $kode;
            }
            DB::table('companies')->where('id', $cid)->update($update);
            $this->audit->log('company', $cid, 'update', ['izinkan_daftar_mandiri' => $lama], ['izinkan_daftar_mandiri' => $aktif]);
        });
    }

    public function aktorOwner(): bool
    {
        $r = $this->current->membership()?->role;

        return $r !== null && $r->is_sistem && $r->nama === 'Owner';
    }

    private function assertOwner(): void
    {
        if (! $this->aktorOwner()) {
            throw new AccessException('Hanya Owner yang dapat mengubah pengaturan pendaftaran.', 403);
        }
    }
}
