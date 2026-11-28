<?php

namespace App\Http\Controllers\Web\Reports;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Reports\Concerns\ResolvesPeriods;
use App\Services\Accounting\Ledger\AccountBalanceService;
use App\Services\Accounting\Reports\CashFlowService;
use App\Services\Accounting\Reports\FinancialStatementService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Laporan keuangan panel Web (hanya baca): Neraca, Laba Rugi, Neraca Saldo, Buku Besar, Arus Kas.
 * Hak: laporan_keuangan (sama dengan API). Semua angka dari service yang sama dengan API; controller hanya merangkai filter dan tampilan.
 */
class FinancialReportController extends Controller
{
    use ResolvesPeriods;

    public function balanceSheet(Request $request, FinancialStatementService $svc, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'period_id' => ['sometimes', 'nullable', 'integer'],
            'mode' => ['sometimes', 'nullable', 'in:ringkas,rinci'],
            'bandingkan' => ['sometimes', 'nullable', 'in:sebelumnya,tahun_lalu'],
        ]);
        $period = $this->resolvePeriod(isset($f['period_id']) ? (int) $f['period_id'] : null);
        $mode = $f['mode'] ?? 'rinci';
        $f['period_id'] = $period?->getKey();
        $f['mode'] = $mode;

        return view('pages.reports.balance-sheet', [
            'f' => $f,
            'periods' => $this->periodOptions(),
            'data' => $period ? $svc->balanceSheet($period, $mode, $f['bandingkan'] ?? null) : null,
            'canDrill' => $mode === 'rinci' && $checker->can($request->user(), 'histori_akun', 'view'),
            'range' => $period ? [$period->tanggal_mulai->toDateString(), $period->tanggal_selesai->toDateString()] : null,
        ]);
    }

    public function incomeStatement(Request $request, FinancialStatementService $svc, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'dari_period_id' => ['sometimes', 'nullable', 'integer'],
            'sampai_period_id' => ['sometimes', 'nullable', 'integer'],
            'mode' => ['sometimes', 'nullable', 'in:ringkas,rinci'],
            'bandingkan' => ['sometimes', 'nullable', 'in:sebelumnya,tahun_lalu'],
        ]);
        $dari = $this->resolvePeriod(isset($f['dari_period_id']) ? (int) $f['dari_period_id'] : null, 'dari_period_id');
        $sampai = isset($f['sampai_period_id']) ? $this->resolvePeriod((int) $f['sampai_period_id'], 'sampai_period_id') : $dari;
        if ($dari && $sampai && $sampai->tanggal_selesai->lt($dari->tanggal_mulai)) {
            throw ValidationException::withMessages(['sampai_period_id' => 'Periode akhir tidak boleh lebih awal dari periode awal.']);
        }
        $mode = $f['mode'] ?? 'rinci';
        $f['dari_period_id'] = $dari?->getKey();
        $f['sampai_period_id'] = $sampai?->getKey();
        $f['mode'] = $mode;

        return view('pages.reports.income-statement', [
            'f' => $f,
            'periods' => $this->periodOptions(),
            'data' => $dari ? $svc->incomeStatement($dari, $sampai, $mode, $f['bandingkan'] ?? null) : null,
            'canDrill' => $mode === 'rinci' && $checker->can($request->user(), 'histori_akun', 'view'),
        ]);
    }

    public function trialBalance(Request $request, AccountBalanceService $svc, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'period_id' => ['sometimes', 'nullable', 'integer'],
            'termasuk_penutup' => ['sometimes', 'boolean'],
        ]);
        $period = $this->resolvePeriod(isset($f['period_id']) ? (int) $f['period_id'] : null);
        $penutup = $request->boolean('termasuk_penutup');
        $f['period_id'] = $period?->getKey();

        return view('pages.reports.trial-balance', [
            'f' => $f,
            'penutup' => $penutup,
            'periods' => $this->periodOptions(),
            'data' => $period ? $svc->trialBalance($period, $penutup) : null,
            'canDrill' => $checker->can($request->user(), 'histori_akun', 'view'),
        ]);
    }

    public function generalLedger(Request $request, FinancialStatementService $svc, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:20'],
            'termasuk_penutup' => ['sometimes', 'boolean'],
        ]);
        $f['dari'] = $f['dari'] ?? now()->startOfMonth()->toDateString();
        $f['sampai'] = $f['sampai'] ?? now()->toDateString();
        $penutup = $request->boolean('termasuk_penutup');

        return view('pages.reports.general-ledger', [
            'f' => $f,
            'penutup' => $penutup,
            'data' => $svc->generalLedger($f['dari'], $f['sampai'], $f['cursor'] ?? null, 50, $penutup),
            'canDrill' => $checker->can($request->user(), 'histori_akun', 'view'),
        ]);
    }

    public function cashFlow(Request $request, CashFlowService $svc): View
    {
        $f = $request->validate([
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'mode' => ['sometimes', 'nullable', 'in:ringkas,rinci'],
        ]);
        $f['dari'] = $f['dari'] ?? now()->startOfMonth()->toDateString();
        $f['sampai'] = $f['sampai'] ?? now()->toDateString();
        $f['mode'] = $f['mode'] ?? 'ringkas';

        return view('pages.reports.cash-flow', ['f' => $f, 'data' => $svc->build($f['dari'], $f['sampai'], $f['mode'])]);
    }
}
