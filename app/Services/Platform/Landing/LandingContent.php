<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Konten landing page yang bisa diatur Super Admin. Pola sama dengan PlatformBranding: dibaca langsung dari DB,
 * bila tabel/baris belum ada memakai defaults(). Skema (schema()) dipakai sekaligus untuk formulir, validasi, dan normalisasi,
 * jadi menambah isian cukup di satu tempat.
 */
final class LandingContent
{
    /** Bagian tengah yang urutannya bisa diatur. hero selalu di atas, cta selalu di bawah. */
    public const ORDERABLE = ['stats', 'fitur', 'langkah', 'peran', 'keamanan', 'harga', 'testimoni', 'faq'];

    /** Hanya http(s), jalur internal, jangkar, mailto, tel. Menolak javascript:, data:, dan //host. */
    public const LINK_RE = '/^(https?:\/\/|\/(?!\/)|#|mailto:|tel:)[^\s<>"\']*$/i';

    public const REGISTER_PATH = '/panel/daftar';

    public static function schema(): array
    {
        $teks = fn ($k, $l, $max = 120, $t = 'text') => ['k' => $k, 'l' => $l, 't' => $t, 'max' => $max];

        return [
            'umum' => ['label' => 'Pengaturan umum', 'hint' => 'Judul tab/SEO, pendaftaran, kontak, dan footer.', 'toggle' => false, 'fields' => [
                $teks('judul_halaman', 'Judul halaman (tab browser & Google)', 80),
                $teks('deskripsi_meta', 'Deskripsi singkat untuk Google', 200, 'textarea'),
                ['k' => 'buka_pendaftaran', 'l' => 'Pendaftaran akun & perusahaan baru dibuka', 't' => 'bool'],
                $teks('email_kontak', 'Email kontak', 120),
                $teks('wa_kontak', 'Nomor WhatsApp (contoh 6281234567890)', 20),
                $teks('footer_teks', 'Teks footer', 160),
            ]],
            'hero' => ['label' => 'Hero (bagian paling atas)', 'hint' => 'Bungkus kata dengan *bintang* untuk disorot warna utama.', 'toggle' => false, 'fields' => [
                $teks('lencana', 'Lencana kecil di atas judul', 60),
                $teks('judul', 'Judul besar', 120),
                $teks('sub', 'Deskripsi', 400, 'textarea'),
                $teks('cta1_teks', 'Tombol utama: teks', 30),
                ['k' => 'cta1_link', 'l' => 'Tombol utama: tautan', 't' => 'link'],
                $teks('cta2_teks', 'Tombol kedua: teks', 30),
                ['k' => 'cta2_link', 'l' => 'Tombol kedua: tautan', 't' => 'link'],
                $teks('catatan', 'Catatan kecil di bawah tombol', 100),
                ['k' => 'mock_tampil', 'l' => 'Tampilkan gambar contoh dasbor', 't' => 'bool'],
            ]],
            'stats' => ['label' => 'Angka ringkas', 'hint' => 'Pakai angka yang benar-benar ada. Maksimal 6.', 'toggle' => true, 'fields' => [], 'items' => [
                'k' => 'daftar', 'l' => 'Angka', 'max' => 6, 'fields' => [
                    ['k' => 'angka', 'l' => 'Angka', 't' => 'num'], $teks('akhiran', 'Akhiran (+, %, FA)', 6), $teks('label', 'Keterangan', 40),
                ]],
            ],
            'fitur' => ['label' => 'Fitur / modul', 'hint' => 'Tiap modul tampil sebagai tab. Chip: satu per baris.', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100), $teks('sub', 'Sub judul', 200),
            ], 'items' => ['k' => 'modul', 'l' => 'Modul', 'max' => 10, 'fields' => [
                $teks('nama', 'Nama modul', 40), $teks('deskripsi', 'Deskripsi', 200, 'textarea'), $teks('chip', 'Chip fitur (satu per baris)', 40, 'lines'),
            ]]],
            'langkah' => ['label' => 'Cara mulai', 'hint' => 'Langkah singkat dari daftar sampai pakai.', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100), $teks('sub', 'Sub judul', 200),
            ], 'items' => ['k' => 'daftar', 'l' => 'Langkah', 'max' => 5, 'fields' => [
                $teks('judul', 'Judul langkah', 60), $teks('teks', 'Penjelasan', 200, 'textarea'),
            ]]],
            'peran' => ['label' => 'Peran & hak akses', 'hint' => 'Isi matriks peran diambil dari katalog hak akses; di sini hanya judulnya.', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100), $teks('sub', 'Sub judul', 200),
            ]],
            'keamanan' => ['label' => 'Keamanan', 'hint' => '', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100), $teks('sub', 'Sub judul', 200),
            ], 'items' => ['k' => 'kartu', 'l' => 'Kartu', 'max' => 6, 'fields' => [
                $teks('judul', 'Judul', 60), $teks('teks', 'Penjelasan', 200, 'textarea'),
            ]]],
            'harga' => ['label' => 'Harga & paket', 'hint' => 'Daftar paket otomatis diambil dari menu Paket & langganan (paket aktif). Ubah harga di sana.', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100), $teks('sub', 'Sub judul', 200), $teks('catatan', 'Catatan di bawah kartu paket', 200),
            ]],
            'testimoni' => ['label' => 'Testimoni', 'hint' => 'Isi hanya dengan testimoni asli dari pelanggan. Nonaktif sampai ada.', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100), $teks('sub', 'Sub judul', 200),
            ], 'items' => ['k' => 'daftar', 'l' => 'Testimoni', 'max' => 6, 'fields' => [
                $teks('nama', 'Nama', 60), $teks('jabatan', 'Jabatan / usaha', 80), $teks('teks', 'Isi testimoni', 300, 'textarea'),
            ]]],
            'faq' => ['label' => 'Pertanyaan umum (FAQ)', 'hint' => '', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul bagian', 100),
            ], 'items' => ['k' => 'daftar', 'l' => 'Pertanyaan', 'max' => 12, 'fields' => [
                $teks('tanya', 'Pertanyaan', 160), $teks('jawab', 'Jawaban', 600, 'textarea'),
            ]]],
            'cta' => ['label' => 'Ajakan di bagian bawah', 'hint' => 'Banner besar sebelum footer.', 'toggle' => true, 'fields' => [
                $teks('judul', 'Judul', 120), $teks('sub', 'Sub judul', 240),
                $teks('tombol_teks', 'Teks tombol', 30), ['k' => 'tombol_link', 'l' => 'Tautan tombol', 't' => 'link'],
            ]],
        ];
    }

    public static function defaults(): array
    {
        $urut = array_flip(self::ORDERABLE);
        $d = [
            'umum' => ['aktif' => true, 'isi' => [
                'judul_halaman' => 'Aplikasi akuntansi untuk seluruh tim',
                'deskripsi_meta' => 'Buku besar, kas & bank, penjualan, pembelian, persediaan, aset, dan pajak dalam satu aplikasi dengan hak akses per peran.',
                'buka_pendaftaran' => true, 'email_kontak' => '', 'wa_kontak' => '', 'footer_teks' => '',
            ]],
            'hero' => ['aktif' => true, 'isi' => [
                'lencana' => 'Multi-perusahaan · Hak akses per peran',
                'judul' => 'Pembukuan yang *rapi*, tim yang sejalan.',
                'sub' => 'Dari kasir sampai akuntan, setiap orang melihat menu yang memang tugasnya. Jurnal, kas & bank, stok, aset, hingga pajak dalam satu tempat.',
                'cta1_teks' => 'Daftar gratis', 'cta1_link' => self::REGISTER_PATH,
                'cta2_teks' => 'Masuk', 'cta2_link' => '/panel/masuk',
                'catatan' => 'Tanpa kartu kredit. Siap dipakai dalam beberapa menit.',
                'mock_tampil' => true,
            ]],
            'stats' => ['aktif' => true, 'isi' => ['daftar' => [
                ['angka' => 88, 'akhiran' => '+', 'label' => 'fitur terkelola'],
                ['angka' => 11, 'akhiran' => '', 'label' => 'modul'],
                ['angka' => 6, 'akhiran' => '', 'label' => 'peran bawaan'],
                ['angka' => 2, 'akhiran' => 'FA', 'label' => 'verifikasi 2 langkah'],
            ]]],
            'fitur' => ['aktif' => true, 'isi' => ['judul' => 'Semua alur keuangan, satu aplikasi', 'sub' => 'Pilih modul untuk melihat isinya.', 'modul' => [
                ['nama' => 'Buku Besar', 'deskripsi' => 'Jurnal, akun perkiraan, anggaran, dan pengajuan RAB.', 'chip' => ['Akun perkiraan', 'Jurnal umum', 'Histori akun', 'Monitor anggaran', 'Transfer anggaran']],
                ['nama' => 'Kas & Bank', 'deskripsi' => 'Penerimaan, pembayaran, transfer, dan rekonsiliasi bank.', 'chip' => ['Penerimaan', 'Pembayaran', 'Transfer bank', 'Rekening koran', 'Rekonsiliasi']],
                ['nama' => 'Penjualan', 'deskripsi' => 'Dari penawaran sampai penerimaan pembayaran.', 'chip' => ['Faktur penjualan', 'Pesanan', 'Pengiriman', 'Retur', 'Komisi & target']],
                ['nama' => 'Pembelian', 'deskripsi' => 'Pesanan, penerimaan barang, faktur, dan pembayaran pemasok.', 'chip' => ['Pesanan pembelian', 'Penerimaan barang', 'Faktur pembelian', 'Harga pemasok']],
                ['nama' => 'Persediaan', 'deskripsi' => 'Stok per gudang, pemindahan, dan stok opname.', 'chip' => ['Barang & jasa', 'Gudang', 'Penyesuaian', 'Stok opname', 'Stok minimum']],
                ['nama' => 'Aset & Pajak', 'deskripsi' => 'Penyusutan, disposisi aset, kode pajak, dan faktur pajak.', 'chip' => ['Aset tetap', 'Disposisi', 'Kode pajak', 'Email faktur pajak']],
                ['nama' => 'Laporan', 'deskripsi' => 'Laporan keuangan, umur piutang/utang, dan SPT PPN.', 'chip' => ['Laporan keuangan', 'Umur piutang', 'Umur utang', 'SPT PPN']],
            ]]],
            'langkah' => ['aktif' => true, 'isi' => ['judul' => 'Mulai dalam tiga langkah', 'sub' => 'Tanpa instalasi, langsung dari browser.', 'daftar' => [
                ['judul' => 'Daftar & buat perusahaan', 'teks' => 'Isi data akun dan perusahaan. Anda otomatis menjadi Owner.'],
                ['judul' => 'Pilih jenis usaha', 'teks' => 'Dagang, jasa, atau manufaktur: bagan akun, pajak, dan syarat pembayaran disiapkan otomatis.'],
                ['judul' => 'Undang tim & mulai mencatat', 'teks' => 'Beri tiap orang peran yang sesuai, lalu catat transaksi pertama.'],
            ]]],
            'peran' => ['aktif' => true, 'isi' => ['judul' => 'Masuk sebagai siapa pun, menu menyesuaikan', 'sub' => 'Klik sebuah peran untuk melihat modul yang bisa diakses.']],
            'keamanan' => ['aktif' => true, 'isi' => ['judul' => 'Aman sejak dari pintu masuk', 'sub' => 'Data tiap perusahaan terpisah, setiap aksi tercatat.', 'kartu' => [
                ['judul' => 'Verifikasi dua langkah', 'teks' => 'Kode TOTP dan kode pemulihan untuk akun Anda.'],
                ['judul' => 'Persetujuan & log aktivitas', 'teks' => 'Aturan persetujuan bertingkat dan jejak audit setiap perubahan.'],
                ['judul' => 'Periode terkunci', 'teks' => 'Tutup periode agar angka yang sudah final tidak berubah.'],
            ]]],
            'harga' => ['aktif' => true, 'isi' => ['judul' => 'Paket yang sesuai skala usaha', 'sub' => 'Mulai dari paket yang tersedia, naik kapan saja.', 'catatan' => '']],
            'testimoni' => ['aktif' => false, 'isi' => ['judul' => 'Kata pengguna', 'sub' => '', 'daftar' => []]],
            'faq' => ['aktif' => true, 'isi' => ['judul' => 'Pertanyaan umum', 'daftar' => [
                ['tanya' => 'Peran apa saja yang bisa masuk?', 'jawab' => 'Pengguna perusahaan (Owner, Admin, Akuntan, Kasir, Gudang, Purchasing) masuk lewat tombol Masuk di halaman ini.'],
                ['tanya' => 'Bisa satu orang di banyak perusahaan?', 'jawab' => 'Bisa. Setelah masuk, pilih perusahaan aktif, dan peran bisa berbeda di tiap perusahaan.'],
                ['tanya' => 'Saya lupa kata sandi.', 'jawab' => 'Gunakan tautan "Lupa kata sandi" di halaman masuk.'],
            ]]],
            'cta' => ['aktif' => true, 'isi' => [
                'judul' => 'Siap merapikan pembukuan?', 'sub' => 'Buat akun dan perusahaan pertama Anda sekarang.',
                'tombol_teks' => 'Daftar gratis', 'tombol_link' => self::REGISTER_PATH,
            ]],
        ];
        foreach ($d as $k => &$v) {
            $v['urutan'] = $urut[$k] ?? 0;
        }

        return $d;
    }

    /** @return array<string,array{aktif:bool,urutan:int,isi:array}> bawaan digabung dengan isi tersimpan. */
    public static function all(): array
    {
        try {
            $rows = DB::table('platform_landing')->get()->keyBy('kunci');
        } catch (Throwable) {
            $rows = collect(); // tabel belum dimigrasi
        }
        $out = [];
        foreach (self::defaults() as $k => $d) {
            $r = $rows->get($k);
            $isi = $r && $r->isi ? json_decode($r->isi, true) : [];
            $out[$k] = [
                'aktif' => $r ? (bool) $r->aktif : $d['aktif'],
                'urutan' => $r ? (int) $r->urutan : $d['urutan'],
                'isi' => array_replace($d['isi'], is_array($isi) ? $isi : []),
                'tersimpan' => (bool) $r,
                'diubah' => $r->updated_at ?? null,
            ];
        }

        return $out;
    }

    public static function registrationOpen(): bool
    {
        return (bool) (self::all()['umum']['isi']['buka_pendaftaran'] ?? true);
    }

    /** Paket aktif untuk kartu harga. */
    public static function plans(): array
    {
        try {
            return DB::table('platform_plans')->where('is_active', true)->orderBy('urutan')->get()->all();
        } catch (Throwable) {
            return [];
        }
    }

    // ---------- tampilan ----------

    /** Teks dengan *sorotan*: di-escape dulu, baru *x* diganti <em>x</em>, jadi aman dari HTML sisipan. */
    public static function em(?string $t): HtmlString
    {
        return new HtmlString(preg_replace('/\*(.+?)\*/u', '<em>$1</em>', e((string) $t)));
    }

    public static function link(?string $u): string
    {
        $u = trim((string) $u);

        return $u !== '' && preg_match(self::LINK_RE, $u) === 1 ? $u : '#';
    }

    // ---------- formulir, validasi, simpan ----------

    public static function rules(string $kunci): array
    {
        $s = self::schema()[$kunci] ?? throw new DomainException('Bagian tidak dikenal.');
        $r = ['aktif' => ['nullable', 'boolean'], 'catatan' => ['nullable', 'string', 'max:500']];
        foreach ($s['fields'] as $f) {
            $r['f.' . $f['k']] = self::rule($f);
        }
        if (! empty($s['items'])) {
            $it = $s['items'];
            $r['i.' . $it['k']] = ['nullable', 'array', 'max:' . $it['max']];
            foreach ($it['fields'] as $f) {
                $r['i.' . $it['k'] . '.*.' . $f['k']] = self::rule($f);
            }
        }

        return $r;
    }

    private static function rule(array $f): array
    {
        $max = $f['max'] ?? 200;

        return match ($f['t']) {
            'bool' => ['nullable', 'boolean'],
            'num' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'link' => ['nullable', 'string', 'max:300', 'regex:' . self::LINK_RE],
            'lines' => ['nullable', 'string', 'max:' . ($max * 12)],
            default => ['nullable', 'string', 'max:' . $max],
        };
    }

    public static function normalize(string $kunci, array $f, array $i): array
    {
        $s = self::schema()[$kunci];
        $isi = [];
        foreach ($s['fields'] as $fd) {
            $isi[$fd['k']] = self::cast($fd, $f[$fd['k']] ?? null);
        }
        if (! empty($s['items'])) {
            $it = $s['items'];
            $rows = [];
            foreach ((array) ($i[$it['k']] ?? []) as $row) {
                $r = [];
                $kosong = true;
                foreach ($it['fields'] as $fd) {
                    $v = self::cast($fd, $row[$fd['k']] ?? null);
                    $r[$fd['k']] = $v;
                    if ($v !== null && $v !== '' && $v !== []) {
                        $kosong = false;
                    }
                }
                if (! $kosong) {
                    $rows[] = $r;
                }
            }
            $isi[$it['k']] = array_slice($rows, 0, $it['max']);
        }

        return $isi;
    }

    private static function cast(array $f, mixed $v): mixed
    {
        return match ($f['t']) {
            'bool' => (bool) $v,
            'num' => ($v === null || $v === '') ? null : (int) $v,
            'lines' => array_slice(array_values(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, $f['max'] ?? 40), preg_split('/\R/u', (string) $v) ?: []), 'strlen')), 0, 12),
            default => trim((string) $v),
        };
    }

    public static function save(User $actor, string $kunci, array $isi, bool $aktif, ?string $catatan): void
    {
        if (! isset(self::schema()[$kunci])) {
            throw new DomainException('Bagian tidak dikenal.');
        }
        DB::transaction(function () use ($actor, $kunci, $isi, $aktif, $catatan) {
            $cur = DB::table('platform_landing')->where('kunci', $kunci)->lockForUpdate()->first();
            $row = ['aktif' => $aktif, 'isi' => json_encode($isi, JSON_UNESCAPED_UNICODE), 'updated_by' => $actor->getKey(), 'updated_at' => now()];
            if ($cur) {
                DB::table('platform_landing')->where('kunci', $kunci)->update($row);
            } else {
                DB::table('platform_landing')->insert($row + ['kunci' => $kunci, 'urutan' => self::defaults()[$kunci]['urutan']]);
            }
            PlatformAuditLog::record($actor, 'landing.update', 'platform', null, 'landing:' . $kunci, $catatan, ['aktif' => $aktif]);
        });
    }

    public static function setActive(User $actor, string $kunci, bool $aktif): void
    {
        $all = self::all();
        if (! isset($all[$kunci]) || ! (self::schema()[$kunci]['toggle'] ?? false)) {
            throw new DomainException('Bagian ini tidak bisa dinonaktifkan.');
        }
        self::save($actor, $kunci, $all[$kunci]['isi'], $aktif, $aktif ? 'Diaktifkan' : 'Dinonaktifkan');
    }

    /** @param array<string,int> $urutan kunci => nomor urut */
    public static function saveOrder(User $actor, array $urutan): void
    {
        DB::transaction(function () use ($actor, $urutan) {
            $def = self::defaults();
            foreach (self::ORDERABLE as $k) {
                $n = (int) ($urutan[$k] ?? $def[$k]['urutan']);
                if (DB::table('platform_landing')->where('kunci', $k)->exists()) {
                    DB::table('platform_landing')->where('kunci', $k)->update(['urutan' => $n]);
                } else {
                    DB::table('platform_landing')->insert(['kunci' => $k, 'aktif' => $def[$k]['aktif'], 'urutan' => $n, 'isi' => null, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
                }
            }
            PlatformAuditLog::record($actor, 'landing.order', 'platform', null, 'landing', null, ['urutan' => $urutan]);
        });
    }

    public static function reset(User $actor, string $kunci): void
    {
        if (! isset(self::schema()[$kunci])) {
            throw new DomainException('Bagian tidak dikenal.');
        }
        DB::transaction(function () use ($actor, $kunci) {
            $urutan = DB::table('platform_landing')->where('kunci', $kunci)->value('urutan');
            DB::table('platform_landing')->where('kunci', $kunci)->delete();
            if ($urutan !== null && in_array($kunci, self::ORDERABLE, true)) { // pertahankan urutan yang sudah diatur
                DB::table('platform_landing')->insert(['kunci' => $kunci, 'aktif' => self::defaults()[$kunci]['aktif'], 'urutan' => $urutan, 'isi' => null, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            }
            PlatformAuditLog::record($actor, 'landing.reset', 'platform', null, 'landing:' . $kunci, null, []);
        });
    }
}
