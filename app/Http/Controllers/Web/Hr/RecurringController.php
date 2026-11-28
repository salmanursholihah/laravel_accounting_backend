<?php

namespace App\Http\Controllers\Web\Hr;

use App\Exceptions\HrException;
use App\Http\Requests\Web\Hr\RecurringRequest;
use App\Services\Hr\Recurring\RecurringService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Transaksi Berulang (UC-12), halaman Web: kelola template dan jadwal. Pembuatan draf otomatis (runDue) tetap dijalankan
 * oleh job terjadwal/API, bukan dari halaman ini. Isi template diketik sebagai JSON sampai komponen baris dinamis tersedia.
 */
class RecurringController extends HrWebController
{
    use ResolvesAbilities;

    private const FITUR = 'transaksi_berulang';

    public const JENIS = ['expense' => 'Pencatatan Beban', 'sales_invoice' => 'Faktur Penjualan', 'purchase_invoice' => 'Faktur Pembelian', 'payroll_run' => 'Pencatatan Gaji'];

    public const FREKUENSI = ['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan', 'tahunan' => 'Tahunan'];

    public function index(Request $request, RecurringService $svc): View
    {
        $request->validate(['status' => ['sometimes', 'nullable', 'in:aktif,jeda,selesai']]);

        return view('pages.hr.recurring.index', [
            'rows' => $svc->list(['status' => $request->input('status')])['data'],
            'jenis' => self::JENIS,
            'frekuensi' => self::FREKUENSI,
            'filters' => ['status' => $request->input('status')],
            'can' => $this->abilities($request, self::FITUR),
        ]);
    }

    public function create(): View
    {
        return view('pages.hr.recurring.form', [
            'row' => ['doc_type' => 'expense', 'frekuensi' => 'bulanan', 'interval' => 1, 'mulai' => now()->toDateString(), 'status' => 'aktif', 'template' => []],
            'isEdit' => false, 'riwayat' => [],
        ] + $this->options());
    }

    public function store(RecurringRequest $request, RecurringService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except(['status']) + ['status' => $request->input('status', 'aktif')], $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.recurring.index')->with('success', 'Transaksi berulang disimpan.');
    }

    public function edit(int $id, RecurringService $svc): View
    {
        try {
            $row = $svc->find($id);
        } catch (HrException $e) {
            $this->notFound($e);
        }

        return view('pages.hr.recurring.form', ['row' => $row, 'id' => $id, 'isEdit' => true, 'riwayat' => $row['riwayat'] ?? []] + $this->options());
    }

    public function update(RecurringRequest $request, int $id, RecurringService $svc): RedirectResponse
    {
        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.recurring.index')->with('success', 'Transaksi berulang diperbarui.');
    }

    public function destroy(Request $request, int $id, RecurringService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (HrException $e) {
            return $this->failToList($e, 'web.hr.recurring.index');
        }

        return redirect()->route('web.hr.recurring.index')->with('success', 'Transaksi berulang dihapus.');
    }

    /** @return array{jenisOptions:array, frekuensiOptions:array} */
    private function options(): array
    {
        return ['jenisOptions' => self::JENIS, 'frekuensiOptions' => self::FREKUENSI];
    }
}
