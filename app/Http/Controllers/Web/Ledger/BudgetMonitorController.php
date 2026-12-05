<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Division;
use App\Services\Ledger\Budgets\BudgetRequestImpact;
use App\Services\Ledger\Budgets\BudgetRequestService;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Monitor Anggaran (hanya baca): anggaran aktif per akun dibandingkan dengan realisasi dari journal_lines.
 * Filter divisi memilih anggaran RAB Bulanan divisi itu (nama anggaran per divisi dan tahun). Kolom "Di luar RAB" = item RAB Bulanan disetujui yang tidak ada di RAB Tahunan.
 * Periode = bulan kalender pada tahun yang dipilih. Realisasi akun bersaldo normal debit = debit - kredit, selain itu kredit - debit.
 */
class BudgetMonitorController extends Controller
{
    public const NORMAL_DEBIT = ['asset', 'cogs', 'expense', 'other_expense'];

    public function index(Request $request, CurrentCompany $current, BudgetRequestImpact $impact): View
    {
        $f = $request->validate([
            'tahun' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
            'nama' => ['sometimes', 'nullable', 'string', 'max:150'],
            'divisi' => ['sometimes', 'nullable', 'integer', Rule::exists('divisions', 'id')->where('company_id', $current->id())],
            'dari' => ['sometimes', 'nullable', 'integer', 'between:1,12'],
            'sampai' => ['sometimes', 'nullable', 'integer', 'between:1,12', Rule::when($request->filled('dari'), ['gte:dari'])],
        ]);
        $tahun = (int) ($f['tahun'] ?? now()->year);
        $dari = (int) ($f['dari'] ?? 1);
        $sampai = (int) ($f['sampai'] ?? 12);
        $nama = $f['nama'] ?? null;

        // Filter divisi: Anggaran RAB Bulanan bernama "RAB {tahun} - {nama divisi}", jadi divisi menentukan nama anggaran (mengalahkan filter Anggaran).
        $divisions = Division::query()->orderBy('kode')->get()->keyBy('id');
        $divisi = ($f['divisi'] ?? null) ? (int) $f['divisi'] : null;
        $divId = $divisi;
        if ($divisi !== null && $divisions->has($divisi)) {
            $nama = BudgetRequestService::monthlyBudgetName((string) $divisions[$divisi]->nama, $tahun);
        } elseif ($nama) {
            $divId = $divisions->first(fn (Division $d) => BudgetRequestService::monthlyBudgetName((string) $d->nama, $tahun) === $nama)?->id;
        }

        $anggaran = Budget::query()->where('is_aktif', true)->where('tahun', $tahun)->whereBetween('periode', [$dari, $sampai])
            ->when($nama, fn ($q) => $q->where('nama', $nama))
            ->selectRaw('account_id, SUM(nominal) AS total')->groupBy('account_id')->pluck('total', 'account_id')->all();

        // RAB yang masih MENUNGGU persetujuan (hanya informasi; tidak mengubah angka anggaran/realisasi)
        $efek = $impact->pending($tahun, $dari, $sampai, $nama);
        // Item "Di luar RAB" (RAB Bulanan disetujui): hanya bermakna untuk anggaran hasil RAB Bulanan, yaitu semua anggaran (tanpa filter nama) atau satu divisi.
        $luar = ($divId || ! $nama) ? $impact->outsidePlan($tahun, $dari, $sampai, $divId ? (int) $divId : null) : [];
        $ids = array_values(array_unique(array_merge(array_keys($anggaran), array_keys($efek))));

        $akun = Account::query()->whereIn('id', $ids)->get()->keyBy('id');
        $realisasi = [];
        if ($ids !== []) {
            $mulai = Carbon::create($tahun, $dari, 1)->toDateString();
            $akhir = Carbon::create($tahun, $sampai, 1)->endOfMonth()->toDateString();
            $realisasi = DB::table('journal_lines')->where('company_id', $current->id())
                ->whereIn('account_id', $ids)->whereBetween('tanggal', [$mulai, $akhir])
                ->selectRaw('account_id, SUM(debit) AS d, SUM(kredit) AS k')->groupBy('account_id')->get()->keyBy('account_id');
        }

        $rows = [];
        foreach ($ids as $accountId) {
            $total = (string) ($anggaran[$accountId] ?? '0');
            $a = $akun->get($accountId);
            $line = $realisasi[$accountId] ?? null;
            $debit = $line ? (string) $line->d : '0';
            $kredit = $line ? (string) $line->k : '0';
            $biaya = in_array($a?->tipe, self::NORMAL_DEBIT, true);
            $real = $biaya ? $this->sub($debit, $kredit) : $this->sub($kredit, $debit);
            $persen = (float) $total > 0 ? round((float) $real / (float) $total * 100, 2) : null;
            $e = $efek[$accountId] ?? null;
            $rows[] = [
                'kode' => $a?->kode ?? '?', 'nama' => $a?->nama ?? 'Akun tidak ditemukan', 'tipe' => $a?->tipe,
                'anggaran' => $total, 'realisasi' => $real, 'selisih' => $this->sub($total, $real), 'persen' => $persen,
                'status' => $this->status($biaya, $persen, $real),
                'pengajuan' => $e ? $e['delta'] : null, 'pengajuan_rab' => $e ? $e['nomor'] : [],
                'proyeksi' => $e ? bcadd($total, $e['delta'], 4) : null,
                'luar' => $luar[$accountId] ?? null,
            ];
        }
        usort($rows, fn ($x, $y) => strcmp($x['kode'], $y['kode']));

        return view('pages.budget-monitor.index', [
            'rows' => $rows, 'adaPengajuan' => $efek !== [], 'adaLuar' => $luar !== [],
            'divisiOptions' => $divisions->mapWithKeys(fn (Division $d) => [$d->id => "{$d->kode} - {$d->nama}"])->all(),
            'divisiDipilih' => $divisi !== null ? ($divisions[$divisi] ?? null) : null,
            'namaOptions' => Budget::query()->distinct()->orderBy('nama')->pluck('nama', 'nama')->all(),
            'bulan' => BudgetController::BULAN,
            'f' => ['tahun' => $tahun, 'nama' => $nama, 'divisi' => $divisi, 'dari' => $dari, 'sampai' => $sampai],
        ]);
    }

    /**
     * Status peringatan. Akun biaya (HPP, beban): Aman < 90%, Hampir habis 90-100%, Melebihi > 100%. Akun pendapatan: Berjalan, Tercapai >= 100%.
     * Anggaran 0 tetapi ada realisasi = "Tanpa anggaran". @return array{0:string,1:string} [tone badge, teks]
     */
    private function status(bool $biaya, ?float $persen, string $real): array
    {
        if ($persen === null) {
            return (float) $real != 0.0 ? ['warn', 'Tanpa anggaran'] : ['off', '—'];
        }
        if (! $biaya) {
            return $persen >= 100 ? ['ok', 'Tercapai'] : ['info', 'Berjalan'];
        }

        return $persen > 100 ? ['bad', 'Melebihi'] : ($persen >= 90 ? ['warn', 'Hampir habis'] : ['ok', 'Aman']);
    }

    private function sub(string $a, string $b): string
    {
        return function_exists('bcsub') ? bcsub($a, $b, 4) : number_format((float) $a - (float) $b, 4, '.', '');
    }
}
