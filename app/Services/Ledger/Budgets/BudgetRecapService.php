<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetDeadline;
use App\Models\BudgetRequest;
use App\Models\Division;
use App\Models\User;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * B31 tahap 3: Rekap gabungan RAB Tahunan (HANYA BACA, tidak ada tabel baru, tidak mengubah data).
 * Sumber = RAB Tahunan berstatus disetujui (final) yang belum digantikan revisi, pada satu tahun anggaran.
 * Cakupan divisi: role lintas divisi (config rab.tahunan.lintas_divisi) melihat semua / satu divisi pilihan;
 * role lain hanya divisi yang tertaut pada akunnya (tanpa tautan = tidak melihat apa pun).
 * Matriks bulan memuat nilai item (tanpa cadangan) berdasarkan bulan_rencana; item tanpa bulan masuk kolom "Tanpa bulan".
 */
class BudgetRecapService
{
    public const BULAN = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];

    public const STATUS_BELUM = [
        'kosong' => 'Belum ada RAB Tahunan',
        BudgetRequest::DRAFT => 'Draft (belum diajukan)',
        BudgetRequest::MENUNGGU => 'Menunggu persetujuan',
        BudgetRequest::DITOLAK => 'Ditolak, perlu diperbaiki',
        BudgetRequest::DISETUJUI => 'Disetujui',
    ];

    public function __construct(private CurrentCompany $current, private BudgetPlanService $plans, private BudgetDeadlineService $deadlines)
    {
    }

    /** null = semua divisi; array = hanya id-id ini (bisa kosong). */
    public function scopeFor(User $user): ?array
    {
        if ($this->plans->mayChooseDivision($user)) {
            return null;
        }
        $own = $this->plans->divisionOf($user);

        return $own ? [(int) $own] : [];
    }

    /** Divisi yang boleh dipilih di filter. @return \Illuminate\Support\Collection<int,Division> */
    public function divisionOptions(User $user)
    {
        $scope = $this->scopeFor($user);
        $q = Division::query()->orderBy('kode');

        return $scope === null ? $q->get() : ($scope === [] ? collect() : $q->whereIn('id', $scope)->get());
    }

    /** @return list<int> tahun yang punya RAB Tahunan, ditambah tahun ini dan depan. */
    public function years(): array
    {
        $ada = DB::table('budget_requests')->where('company_id', $this->current->id())->where('jenis', BudgetRequest::TAHUNAN)->distinct()->pluck('tahun')->map(fn ($v) => (int) $v)->all();
        $y = array_unique(array_merge($ada, [(int) now()->year, (int) now()->year + 1]));
        rsort($y);

        return array_values($y);
    }

    /**
     * @return array<string,mixed>
     */
    public function build(int $tahun, ?int $divisionId, User $user): array
    {
        $cid = $this->current->id();
        $scope = $this->scopeFor($user);

        // Daftar divisi yang masuk rekap.
        $ids = $scope;
        if ($divisionId !== null && ($scope === null || in_array($divisionId, $scope, true))) {
            $ids = [$divisionId];
        }
        $divisions = Division::query()->orderBy('kode')->get()->keyBy('id');
        $visible = $ids === null ? $divisions : $divisions->only($ids);

        $out = [
            'tahun' => $tahun, 'divisi' => [], 'kategori' => [], 'bulan' => [], 'belum' => [], 'deadline' => null,
            'total' => ['subtotal' => '0.0000', 'cadangan' => '0.0000', 'grand' => '0.0000'],
            'total_bulan' => array_fill(0, 13, '0.0000'), 'n_final' => 0, 'n_divisi' => $visible->where('is_aktif', true)->count(),
        ];
        if ($ids === []) {
            return $out;
        }

        $plans = DB::table('budget_requests')->where('company_id', $cid)->where('jenis', BudgetRequest::TAHUNAN)
            ->where('status', BudgetRequest::DISETUJUI)->where('tahun', $tahun)->whereNull('digantikan_oleh_id')
            ->whereNotNull('division_id')->when($ids !== null, fn ($q) => $q->whereIn('division_id', $ids))
            ->orderBy('id')->get(['id', 'nomor', 'division_id', 'cadangan_persen', 'revisi_ke']);

        $agg = $plans->isEmpty() ? collect() : DB::table('budget_request_items')->where('company_id', $cid)->whereIn('budget_request_id', $plans->pluck('id')->all())
            ->groupBy('budget_request_id', 'kategori', 'bulan_rencana')
            ->selectRaw('budget_request_id, kategori, bulan_rencana, SUM(jumlah) AS total, COUNT(*) AS n')->get();

        $byPlan = $agg->groupBy('budget_request_id');
        $kategori = [];
        $matrix = [];
        foreach ($plans as $p) {
            $div = $divisions->get($p->division_id);
            $sub = '0.0000';
            $n = 0;
            foreach ($byPlan->get($p->id, collect()) as $a) {
                $sub = bcadd($sub, (string) $a->total, 4);
                $n += (int) $a->n;
                $k = (string) $a->kategori;
                $kategori[$k] ??= ['kategori' => $k, 'subtotal' => '0.0000', 'item' => 0];
                $kategori[$k]['subtotal'] = bcadd($kategori[$k]['subtotal'], (string) $a->total, 4);
                $kategori[$k]['item'] += (int) $a->n;

                $b = (int) ($a->bulan_rencana ?? 0);
                $b = ($b >= 1 && $b <= 12) ? $b : 0;
                $matrix[$p->division_id] ??= array_fill(0, 13, '0.0000');
                $matrix[$p->division_id][$b] = bcadd($matrix[$p->division_id][$b], (string) $a->total, 4);
                $out['total_bulan'][$b] = bcadd($out['total_bulan'][$b], (string) $a->total, 4);
            }
            $persen = bcadd((string) $p->cadangan_persen, '0', 4);
            $cad = bcdiv(bcmul($sub, $persen, 4), '100', 4);
            $grand = bcadd($sub, $cad, 4);
            $out['divisi'][] = [
                'division_id' => (int) $p->division_id, 'kode' => $div?->kode ?? '—', 'nama' => $div?->nama ?? '—', 'request_id' => (int) $p->id,
                'nomor' => $p->nomor, 'revisi_ke' => (int) $p->revisi_ke, 'item' => $n, 'subtotal' => $sub, 'persen' => $persen, 'cadangan' => $cad, 'grand' => $grand,
            ];
            $out['total'] = [
                'subtotal' => bcadd($out['total']['subtotal'], $sub, 4), 'cadangan' => bcadd($out['total']['cadangan'], $cad, 4), 'grand' => bcadd($out['total']['grand'], $grand, 4),
            ];
        }
        usort($out['divisi'], fn ($a, $b) => strcmp((string) $a['kode'], (string) $b['kode']));
        $out['n_final'] = count($out['divisi']);

        $kategori = array_values($kategori);
        usort($kategori, fn ($a, $b) => bccomp($b['subtotal'], $a['subtotal'], 4) ?: strcasecmp($a['kategori'], $b['kategori']));
        $out['kategori'] = $kategori;

        foreach ($out['divisi'] as $d) {
            $row = $matrix[$d['division_id']] ?? array_fill(0, 13, '0.0000');
            $out['bulan'][] = ['kode' => $d['kode'], 'nama' => $d['nama'], 'nilai' => $row, 'total' => array_reduce($row, fn (string $c, string $v) => bcadd($c, $v, 4), '0.0000')];
        }

        // Divisi aktif yang belum punya RAB Tahunan final pada tahun ini.
        $sudah = array_column($out['divisi'], 'division_id');
        $belum = $visible->filter(fn (Division $d) => $d->is_aktif && ! in_array((int) $d->id, $sudah, true));
        $terakhir = $belum->isEmpty() ? collect() : DB::table('budget_requests')->where('company_id', $cid)->where('jenis', BudgetRequest::TAHUNAN)
            ->where('tahun', $tahun)->whereNull('digantikan_oleh_id')->whereIn('division_id', $belum->pluck('id')->all())
            ->orderBy('id')->get(['division_id', 'status', 'nomor'])->keyBy('division_id');
        $hariIni = now()->startOfDay();
        $dl = BudgetDeadline::query()->where('tahun', $tahun)->first();
        $out['deadline'] = $dl ? [
            'buka' => $dl->buka_pada?->format('d/m/Y'), 'tutup' => $dl->tutup_pada->format('d/m/Y'), 'lewat' => $hariIni->gt($dl->tutup_pada->copy()->startOfDay()),
        ] : null;

        foreach ($belum as $d) {
            $t = $terakhir->get($d->id);
            $status = $t->status ?? 'kosong';
            // B31 batch A: tenggat usulan dari penutupan usulan (Tahap 1). Terlambat = tenggat lewat, belum dibuka kembali, dan RAB belum diajukan (kosong/draft/ditolak).
            $s = $this->deadlines->statusFor((int) $d->id, $tahun);
            $lewat = $s['ada'] && $s['tutup'] !== null && $hariIni->gt($s['tutup']);
            $dibuka = ($lewat && $s['dibuka_kembali']) ? $s['dibuka_kembali']->sampai->format('d/m/Y') : null;
            $terlambat = $lewat && $dibuka === null && in_array($status, ['kosong', BudgetRequest::DRAFT, BudgetRequest::DITOLAK], true);
            $tenggat = $s['tutup'] ? $s['tutup']->format('d/m/Y') . ($dibuka ? " (dibuka kembali s.d. {$dibuka})" : ($terlambat ? ' (terlambat)' : '')) : '—';
            $out['belum'][] = [
                'kode' => $d->kode, 'nama' => $d->nama, 'status' => $status, 'label' => self::STATUS_BELUM[$status] ?? (string) $status, 'nomor' => $t?->nomor,
                'tenggat' => $tenggat, 'terlambat' => $terlambat, 'dibuka_sampai' => $dibuka,
            ];
        }

        return $out;
    }
}
