<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Budget;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Monitor Anggaran (hanya baca): anggaran aktif per akun dibandingkan dengan realisasi dari journal_lines.
 * Periode = bulan kalender pada tahun yang dipilih. Realisasi akun bersaldo normal debit = debit - kredit, selain itu kredit - debit.
 */
class BudgetMonitorController extends Controller
{
    private const NORMAL_DEBIT = ['asset', 'cogs', 'expense', 'other_expense'];

    public function index(Request $request, CurrentCompany $current): View
    {
        $f = $request->validate([
            'tahun' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
            'nama' => ['sometimes', 'nullable', 'string', 'max:150'],
            'dari' => ['sometimes', 'nullable', 'integer', 'between:1,12'],
            'sampai' => ['sometimes', 'nullable', 'integer', 'between:1,12', Rule::when($request->filled('dari'), ['gte:dari'])],
        ]);
        $tahun = (int) ($f['tahun'] ?? now()->year);
        $dari = (int) ($f['dari'] ?? 1);
        $sampai = (int) ($f['sampai'] ?? 12);
        $nama = $f['nama'] ?? null;

        $anggaran = Budget::query()->where('is_aktif', true)->where('tahun', $tahun)->whereBetween('periode', [$dari, $sampai])
            ->when($nama, fn ($q) => $q->where('nama', $nama))
            ->selectRaw('account_id, SUM(nominal) AS total')->groupBy('account_id')->pluck('total', 'account_id')->all();

        $akun = Account::query()->whereIn('id', array_keys($anggaran))->get()->keyBy('id');
        $realisasi = [];
        if ($anggaran !== []) {
            $mulai = Carbon::create($tahun, $dari, 1)->toDateString();
            $akhir = Carbon::create($tahun, $sampai, 1)->endOfMonth()->toDateString();
            $realisasi = DB::table('journal_lines')->where('company_id', $current->id())
                ->whereIn('account_id', array_keys($anggaran))->whereBetween('tanggal', [$mulai, $akhir])
                ->selectRaw('account_id, SUM(debit) AS d, SUM(kredit) AS k')->groupBy('account_id')->get()->keyBy('account_id');
        }

        $rows = [];
        foreach ($anggaran as $accountId => $total) {
            $a = $akun->get($accountId);
            $line = $realisasi[$accountId] ?? null;
            $debit = $line ? (string) $line->d : '0';
            $kredit = $line ? (string) $line->k : '0';
            $real = in_array($a?->tipe, self::NORMAL_DEBIT, true) ? $this->sub($debit, $kredit) : $this->sub($kredit, $debit);
            $rows[] = [
                'kode' => $a?->kode ?? '?', 'nama' => $a?->nama ?? 'Akun tidak ditemukan', 'tipe' => $a?->tipe,
                'anggaran' => (string) $total, 'realisasi' => $real, 'selisih' => $this->sub((string) $total, $real),
                'persen' => (float) $total > 0 ? round((float) $real / (float) $total * 100, 2) : null,
            ];
        }
        usort($rows, fn ($x, $y) => strcmp($x['kode'], $y['kode']));

        return view('pages.budget-monitor.index', [
            'rows' => $rows,
            'namaOptions' => Budget::query()->distinct()->orderBy('nama')->pluck('nama', 'nama')->all(),
            'bulan' => BudgetController::BULAN,
            'f' => ['tahun' => $tahun, 'nama' => $nama, 'dari' => $dari, 'sampai' => $sampai],
        ]);
    }

    private function sub(string $a, string $b): string
    {
        return function_exists('bcsub') ? bcsub($a, $b, 4) : number_format((float) $a - (float) $b, 4, '.', '');
    }
}
