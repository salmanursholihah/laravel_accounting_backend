<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetDeadline;
use App\Models\BudgetDeadlineOpening;
use App\Models\Division;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penutupan usulan RAB per tahun anggaran (B31 tahap 1).
 *
 * Aturan:
 *  - Yang dikunci HANYA staf divisi, yaitu role di luar `rab.tahunan.lintas_divisi` (Owner, Akuntan, Admin tidak pernah terkunci).
 *  - Tahun tanpa deadline = tidak ada pembatasan (perilaku sebelum fitur ini).
 *  - Di luar rentang buka..tutup staf tidak bisa menyusun, mengubah, atau mengajukan RAB Tahunan tahun itu.
 *  - Owner/Admin dapat membuka kembali satu divisi sampai tanggal tertentu dengan alasan wajib; tercatat di Log Aktivitas.
 */
class BudgetDeadlineService
{
    public const DOC = 'budget_deadline';

    public function __construct(private AuditLogger $audit, private BudgetRequestService $workflow)
    {
    }

    /** Staf divisi = role yang tidak boleh memilih divisi mana pun. */
    public function isStaff(User $user): bool
    {
        return ! in_array($this->workflow->roleNameOf($user), (array) config('rab.tahunan.lintas_divisi', []), true);
    }

    /** Pengelola (Owner/Admin) yang boleh mengatur deadline dan membuka kembali divisi. */
    public function mayManage(User $user): bool
    {
        return in_array($this->workflow->roleNameOf($user), (array) config('rab.penutupan.pengelola', ['Owner', 'Admin']), true);
    }

    /**
     * Status usulan satu divisi pada satu tahun.
     *
     * @return array{ada:bool,buka:?Carbon,tutup:?Carbon,terbuka:bool,alasan:string,dibuka_kembali:?BudgetDeadlineOpening}
     */
    public function statusFor(int $divisionId, int $tahun, ?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $d = BudgetDeadline::query()->where('tahun', $tahun)->first();
        if (! $d) {
            return ['ada' => false, 'buka' => null, 'tutup' => null, 'terbuka' => true, 'alasan' => '', 'dibuka_kembali' => null];
        }

        $buka = $d->buka_pada?->copy()->startOfDay();
        $tutup = $d->tutup_pada->copy()->startOfDay();
        if ($buka !== null && $today->lt($buka)) {
            $alasan = 'Usulan RAB ' . $tahun . ' baru dibuka pada ' . $buka->format('d/m/Y') . '.';
            $terbuka = false;
        } elseif ($today->gt($tutup)) {
            $alasan = 'Usulan RAB ' . $tahun . ' sudah ditutup sejak ' . $tutup->format('d/m/Y') . '. Hubungi Admin bila perlu dibuka kembali.';
            $terbuka = false;
        } else {
            return ['ada' => true, 'buka' => $buka, 'tutup' => $tutup, 'terbuka' => true, 'alasan' => '', 'dibuka_kembali' => null];
        }

        $o = BudgetDeadlineOpening::query()->where('division_id', $divisionId)->where('tahun', $tahun)->whereDate('sampai', '>=', $today->toDateString())->first();

        return ['ada' => true, 'buka' => $buka, 'tutup' => $tutup, 'terbuka' => $o !== null, 'alasan' => $o !== null ? '' : $alasan, 'dibuka_kembali' => $o];
    }

    /** Lempar DomainException bila staf ini terkunci untuk divisi dan tahun itu. Selain staf: selalu lolos. @throws DomainException */
    public function assertOpen(User $user, int $divisionId, int $tahun): void
    {
        if (! $this->isStaff($user)) {
            return;
        }
        $s = $this->statusFor($divisionId, $tahun);
        if (! $s['terbuka']) {
            throw new DomainException($s['alasan']);
        }
    }

    /** Simpan (buat atau ubah) deadline satu tahun. @throws DomainException */
    public function save(int $tahun, ?string $buka, string $tutup, ?string $catatan, User $user): BudgetDeadline
    {
        if ($tahun < 2000 || $tahun > 2100) {
            throw new DomainException('Tahun anggaran tidak valid.');
        }
        $bukaD = $this->date($buka, 'Tanggal buka');
        $tutupD = $this->date($tutup, 'Tanggal tutup');
        if ($tutupD === null) {
            throw new DomainException('Tanggal tutup wajib diisi.');
        }
        if ($bukaD !== null && $bukaD->gt($tutupD)) {
            throw new DomainException('Tanggal buka tidak boleh setelah tanggal tutup.');
        }
        $catatan = trim((string) $catatan);

        return DB::transaction(function () use ($tahun, $bukaD, $tutupD, $catatan, $user) {
            $d = BudgetDeadline::query()->where('tahun', $tahun)->lockForUpdate()->first();
            $before = $d ? ['buka' => $d->buka_pada?->toDateString(), 'tutup' => $d->tutup_pada->toDateString()] : null;
            $vals = ['buka_pada' => $bukaD?->toDateString(), 'tutup_pada' => $tutupD->toDateString(), 'catatan' => $catatan === '' ? null : mb_substr($catatan, 0, 255), 'updated_by' => $user->getKey()];
            if ($d) {
                $d->forceFill($vals)->save();
            } else {
                $d = BudgetDeadline::create($vals + ['tahun' => $tahun, 'created_by' => $user->getKey()]);
            }
            $this->audit->log(self::DOC, (int) $d->id, $before === null ? 'create' : 'update', $before, ['tahun' => $tahun, 'buka' => $vals['buka_pada'], 'tutup' => $vals['tutup_pada']], null, null, (int) $user->getKey());

            return $d;
        });
    }

    /** Buka kembali satu divisi sampai tanggal tertentu (alasan wajib). @throws DomainException */
    public function reopen(int $divisionId, int $tahun, string $sampai, string $alasan, User $user): BudgetDeadlineOpening
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new DomainException('Alasan membuka kembali wajib diisi.');
        }
        $s = $this->date($sampai, 'Tanggal batas');
        if ($s === null || $s->lt(now()->startOfDay())) {
            throw new DomainException('Tanggal batas harus hari ini atau sesudahnya.');
        }
        $div = Division::query()->where('id', $divisionId)->first();
        if (! $div) {
            throw new DomainException('Divisi tidak ditemukan.');
        }
        if (! BudgetDeadline::query()->where('tahun', $tahun)->exists()) {
            throw new DomainException("Tahun {$tahun} belum punya deadline, jadi tidak ada yang perlu dibuka kembali.");
        }

        return DB::transaction(function () use ($divisionId, $tahun, $s, $alasan, $user, $div) {
            $o = BudgetDeadlineOpening::query()->where('division_id', $divisionId)->where('tahun', $tahun)->lockForUpdate()->first();
            $vals = ['sampai' => $s->toDateString(), 'alasan' => mb_substr($alasan, 0, 255), 'dibuka_oleh' => $user->getKey()];
            if ($o) {
                $o->forceFill($vals)->save();
            } else {
                $o = BudgetDeadlineOpening::create($vals + ['division_id' => $divisionId, 'tahun' => $tahun]);
            }
            $this->audit->log(self::DOC, (int) $o->id, 'reopen', null, ['divisi' => $div->kode, 'tahun' => $tahun, 'sampai' => $vals['sampai']], $alasan, null, (int) $user->getKey());

            return $o;
        });
    }

    /** Cabut pembukaan kembali. @throws DomainException */
    public function revokeOpening(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $o = BudgetDeadlineOpening::query()->lockForUpdate()->find($id);
            if (! $o) {
                throw new DomainException('Pembukaan kembali tidak ditemukan.');
            }
            $this->audit->log(self::DOC, $id, 'revoke_reopen', ['division_id' => $o->division_id, 'tahun' => $o->tahun], null, null, null, (int) $user->getKey());
            $o->delete();
        });
    }

    /** @throws DomainException */
    private function date(?string $v, string $label): ?Carbon
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            throw new DomainException("{$label} harus berformat tanggal yang valid.");
        }
        try {
            $c = Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
        } catch (\Throwable) {
            throw new DomainException("{$label} harus berformat tanggal yang valid.");
        }
        if ($c->format('Y-m-d') !== $v) {
            throw new DomainException("{$label} harus berformat tanggal yang valid.");
        }

        return $c;
    }
}
