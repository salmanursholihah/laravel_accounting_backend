<?php

namespace App\Http\Controllers\Web\Company;

use App\Http\Controllers\Controller;
use App\Models\PurchaseInvoice;
use App\Models\RecurringTemplate;
use App\Models\SalesInvoice;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Kalender (hanya baca). Tanpa tabel baru: pengingat diturunkan dari data yang sudah ada
 * (piutang dan utang jatuh tempo, transaksi berulang berikutnya). Tiap sumber hanya muncul bila pengguna berhak melihatnya.
 */
class CalendarController extends Controller
{
    public function index(Request $request, PermissionChecker $checker, CurrentCompany $company): View
    {
        $f = $request->validate(['bulan' => ['sometimes', 'nullable', 'date_format:Y-m']]);
        $bulan = $f['bulan'] ?? now()->format('Y-m');
        $awal = Carbon::createFromFormat('Y-m-d', $bulan . '-01')->startOfDay();
        $akhir = $awal->copy()->endOfMonth();
        $rentang = [$awal->toDateString(), $akhir->toDateString()];
        $u = $request->user();
        $events = [];

        $nama = fn (array $ids) => $ids === [] ? collect() : DB::table('contacts')
            ->where('company_id', $company->id())->whereIn('id', $ids)->pluck('nama', 'id');

        if ($checker->can($u, 'faktur_penjualan', 'view')) {
            $rows = SalesInvoice::query()->where('status', 'posted')->where('sisa_tagihan', '>', 0)
                ->whereBetween('jatuh_tempo', $rentang)->orderBy('jatuh_tempo')->limit(500)
                ->get(['id', 'nomor', 'contact_id', 'jatuh_tempo', 'sisa_tagihan']);
            $n = $nama($rows->pluck('contact_id')->filter()->unique()->values()->all());
            foreach ($rows as $r) {
                $events[] = ['tgl' => Carbon::parse($r->jatuh_tempo)->toDateString(), 'jenis' => 'piutang', 'judul' => 'Piutang jatuh tempo',
                    'ket' => trim(($r->nomor ?: 'Faktur') . ' · ' . ($n[$r->contact_id] ?? '—')), 'nominal' => (float) $r->sisa_tagihan];
            }
        }
        if ($checker->can($u, 'faktur_pembelian', 'view')) {
            $rows = PurchaseInvoice::query()->where('status', 'posted')->where('sisa_tagihan', '>', 0)
                ->whereBetween('jatuh_tempo', $rentang)->orderBy('jatuh_tempo')->limit(500)
                ->get(['id', 'nomor', 'contact_id', 'jatuh_tempo', 'sisa_tagihan']);
            $n = $nama($rows->pluck('contact_id')->filter()->unique()->values()->all());
            foreach ($rows as $r) {
                $events[] = ['tgl' => Carbon::parse($r->jatuh_tempo)->toDateString(), 'jenis' => 'utang', 'judul' => 'Utang jatuh tempo',
                    'ket' => trim(($r->nomor ?: 'Faktur') . ' · ' . ($n[$r->contact_id] ?? '—')), 'nominal' => (float) $r->sisa_tagihan];
            }
        }
        if ($checker->can($u, 'transaksi_berulang', 'view')) {
            $rows = RecurringTemplate::query()->where('status', 'aktif')->whereBetween('run_berikut', $rentang)
                ->orderBy('run_berikut')->limit(200)->get(['id', 'nama', 'doc_type', 'run_berikut']);
            foreach ($rows as $r) {
                $events[] = ['tgl' => Carbon::parse($r->run_berikut)->toDateString(), 'jenis' => 'berulang', 'judul' => 'Transaksi berulang terbit',
                    'ket' => $r->nama . ' (' . str_replace('_', ' ', (string) $r->doc_type) . ')', 'nominal' => null];
            }
        }

        usort($events, fn ($a, $b) => [$a['tgl'], $a['jenis']] <=> [$b['tgl'], $b['jenis']]);

        return view('pages.company.calendar', [
            'awal' => $awal, 'akhir' => $akhir, 'bulan' => $bulan,
            'prev' => $awal->copy()->subMonth()->format('Y-m'), 'next' => $awal->copy()->addMonth()->format('Y-m'),
            'perHari' => collect($events)->groupBy('tgl'), 'events' => $events,
        ]);
    }
}
