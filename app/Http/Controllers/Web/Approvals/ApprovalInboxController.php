<?php

namespace App\Http\Controllers\Web\Approvals;

use App\Exceptions\PostingException;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\ApprovalBadge;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Kotak Persetujuan (panel web). Semua keputusan lewat ApprovalService (sama dengan API); setelah disetujui, dokumen
 * diposting/di-void oleh PostingOrchestrator di dalam service itu. Tanpa middleware fitur, sama seperti API: siapa pun
 * yang menjadi anggota perusahaan aktif boleh membuka kotaknya, isinya dibatasi per role oleh service, dan hak memutuskan
 * dicek service (bukan pengaju, role approver atau Owner). Tambahan khusus web: pembuat dokumen tidak boleh menyetujui.
 */
class ApprovalInboxController extends Controller
{
    public const TAB = ['waiting' => 'Menunggu saya', 'mine' => 'Diajukan saya', 'history' => 'Riwayat'];

    private const PER_HALAMAN = 25;

    private const JENIS = [
        'sales_invoice' => 'Faktur Penjualan', 'purchase_invoice' => 'Faktur Pembelian', 'sales_return' => 'Retur Penjualan',
        'purchase_return' => 'Retur Pembelian', 'sales_receipt' => 'Penerimaan Penjualan', 'purchase_payment' => 'Pembayaran Pembelian',
        'sales_delivery' => 'Pengiriman Pesanan', 'goods_receipt' => 'Penerimaan Barang', 'sales_down_payment' => 'Uang Muka Penjualan',
        'purchase_down_payment' => 'Uang Muka Pembelian', 'cash_payment' => 'Pembayaran', 'cash_receipt' => 'Penerimaan',
        'bank_transfer' => 'Transfer Bank', 'supplier_transfer' => 'Transfer Pemasok', 'expense' => 'Pencatatan Beban',
        'payroll_run' => 'Pencatatan Gaji', 'stock_adjustment' => 'Penyesuaian Persediaan', 'stock_transfer' => 'Pemindahan Barang',
        'asset_disposal' => 'Disposisi Aset Tetap', 'asset_change' => 'Perubahan Aset Tetap', 'work_order' => 'Pekerjaan Pesanan',
        'work_order_completion' => 'Penyelesaian Pekerjaan', 'payment_order' => 'Perintah Pembayaran', 'item_request' => 'Permintaan Barang',
    ];

    public function index(Request $request, ApprovalService $svc, PostingHandlerRegistry $handlers, ApprovalBadge $badge): View
    {
        $v = Validator::make($request->query(), [
            'tab' => ['nullable', 'in:waiting,mine,history'],
            'sebelum' => ['nullable', 'integer', 'min:1'],
        ], [], ['tab' => 'tab', 'sebelum' => 'halaman']);

        $galat = null;
        if ($v->fails()) {
            $galat = 'Pilihan tab atau halaman tidak valid, menampilkan "Menunggu saya".';
            $tab = 'waiting';
            $sebelum = null;
        } else {
            $tab = $v->validated()['tab'] ?? 'waiting';
            $sebelum = isset($v->validated()['sebelum']) ? (int) $v->validated()['sebelum'] : null;
        }

        $user = $request->user();
        $rows = $svc->inbox($user, $tab, $sebelum, self::PER_HALAMAN);
        $names = $this->names($rows);
        $membership = app(CurrentCompany::class)->membership()?->loadMissing('role');

        return view('pages.approvals.index', [
            'tab' => $tab,
            'tabs' => self::TAB,
            'galat' => $galat,
            'menunggu' => $badge->waiting($user),
            'rows' => $rows->map(fn (ApprovalRequest $r) => $this->present($r, $svc, $handlers, $names, (int) $user->getKey(), $membership))->all(),
            'berikutnya' => $rows->count() === self::PER_HALAMAN ? $rows->last()->id : null,
        ]);
    }

    public function approve(Request $request, int $id, ApprovalService $svc, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $req = ApprovalRequest::query()->findOrFail($id); // terbatas perusahaan aktif: pengajuan perusahaan lain = 404
        $user = $request->user();

        if ($this->docCreator($req, $handlers) === (int) $user->getKey()) {
            return $this->back()->with('error', 'Anda pembuat dokumen ini, jadi tidak boleh menyetujuinya. Minta approver lain.');
        }

        try {
            $svc->approve($id, $user);
        } catch (DomainException $e) {
            return $this->back()->with('error', $e->getMessage());
        } catch (ModelNotFoundException) {
            return $this->back()->with('error', 'Dokumen pengajuan ini sudah tidak ditemukan.');
        }

        return $this->back()->with('success', $req->aksi === 'void' ? 'Disetujui. Dokumen dibatalkan (Void).' : 'Disetujui. Dokumen sudah diposting.');
    }

    public function reject(Request $request, int $id, ApprovalService $svc, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $req = ApprovalRequest::query()->findOrFail($id);
        $data = $request->validateWithBag('tolak' . $id, [
            'alasan' => ['required', 'string', 'max:400'],
        ], [], ['alasan' => 'alasan penolakan']);

        if ($this->docCreator($req, $handlers) === (int) $request->user()->getKey()) {
            return $this->back()->with('error', 'Anda pembuat dokumen ini, jadi tidak boleh memutuskannya. Minta approver lain.');
        }

        try {
            $svc->reject($id, $request->user(), $data['alasan']);
        } catch (DomainException $e) {
            return $this->back()->with('error', $e->getMessage());
        } catch (ModelNotFoundException) {
            return $this->back()->with('error', 'Dokumen pengajuan ini sudah tidak ditemukan.');
        }

        return $this->back()->with('success', 'Pengajuan ditolak. Dokumen kembali seperti semula.');
    }

    public function cancel(Request $request, int $id, ApprovalService $svc): RedirectResponse
    {
        ApprovalRequest::query()->findOrFail($id);

        try {
            $svc->cancel($id, $request->user());
        } catch (DomainException $e) {
            return $this->back()->with('error', $e->getMessage());
        } catch (ModelNotFoundException) {
            return $this->back()->with('error', 'Dokumen pengajuan ini sudah tidak ditemukan.');
        }

        return $this->back()->with('success', 'Pengajuan ditarik kembali.');
    }

    private function back(): RedirectResponse
    {
        $tab = request()->input('tab');

        return redirect()->route('web.approvals.index', in_array($tab, array_keys(self::TAB), true) ? ['tab' => $tab] : []);
    }

    /** created_by dokumen, atau null bila dokumen tidak terbaca. */
    private function docCreator(ApprovalRequest $r, PostingHandlerRegistry $handlers): ?int
    {
        try {
            $by = $handlers->get($r->doc_type)->find((int) $r->doc_id)->getAttribute('created_by');

            return $by === null ? null : (int) $by;
        } catch (PostingException|ModelNotFoundException) {
            return null;
        }
    }

    /** @return array{users: array<int,string>, roles: array<int,string>} dua query untuk satu halaman */
    private function names(Collection $rows): array
    {
        $userIds = $rows->pluck('pengaju')->merge($rows->pluck('approver_id'))->filter()->unique()->values();
        $roleIds = $rows->pluck('approver_role_id')->filter()->unique()->values();

        return [
            'users' => $userIds->isEmpty() ? [] : DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id')->all(),
            'roles' => $roleIds->isEmpty() ? [] : DB::table('roles')->whereIn('id', $roleIds)->pluck('nama', 'id')->all(),
        ];
    }

    private function present(ApprovalRequest $r, ApprovalService $svc, PostingHandlerRegistry $handlers, array $names, int $uid, $membership): array
    {
        $doc = ['nomor' => null, 'tanggal' => null, 'nominal' => null, 'pembuat' => null, 'ada' => false];
        try {
            $h = $handlers->get($r->doc_type);
            $m = $h->find((int) $r->doc_id);
            $doc = [
                'nomor' => $m->getAttribute('nomor'), 'tanggal' => $h->tanggal($m), 'nominal' => $svc->amountOf($m),
                'pembuat' => $m->getAttribute('created_by') === null ? null : (int) $m->getAttribute('created_by'), 'ada' => true,
            ];
        } catch (PostingException|ModelNotFoundException) {
            // dokumen sudah tidak terbaca: tampilkan pengajuan apa adanya
        }

        $pending = $r->isPending();
        $owner = $membership?->role?->nama === 'Owner';
        $pengajuSaya = (int) $r->pengaju === $uid;
        $penyetuju = $owner || ($membership && (int) $membership->role_id === (int) $r->approver_role_id);

        return [
            'id' => $r->id, 'aksi' => $r->aksi, 'status' => $r->status,
            'jenis' => self::JENIS[$r->doc_type] ?? ucfirst(str_replace('_', ' ', (string) $r->doc_type)),
            'nomor' => $doc['nomor'], 'tanggal' => $doc['tanggal'], 'nominal' => $doc['nominal'], 'dokumen_ada' => $doc['ada'],
            'tautan' => $doc['ada'] ? $this->tautan($r->doc_type, (int) $r->doc_id) : null,
            'pengaju' => $names['users'][$r->pengaju] ?? '-', 'pengaju_saya' => $pengajuSaya,
            'penyetuju' => $r->approver_id ? ($names['users'][$r->approver_id] ?? null) : null,
            'role_penyetuju' => $names['roles'][$r->approver_role_id] ?? null,
            'alasan' => $r->aksi === 'void' ? $r->alasan_void : null, 'alasan_tolak' => $r->alasan_tolak,
            'diajukan' => $r->diajukan_pada?->format('Y-m-d'), 'diputuskan' => $r->diputuskan_pada?->format('Y-m-d'),
            'pembuat_saya' => $doc['pembuat'] === $uid,
            'boleh_putuskan' => $pending && ! $pengajuSaya && $penyetuju && $doc['pembuat'] !== $uid,
            'boleh_tarik' => $pending && ($pengajuSaya || $owner),
        ];
    }

    /** Tautan ke halaman dokumen bila panel punya halaman untuk jenis itu; selain itu null (teks biasa). */
    private function tautan(string $docType, int $id): ?string
    {
        foreach (["web.trade.{$docType}.show", "web.cashbank.{$docType}.show", "web.stock.{$docType}.show"] as $name) {
            if (Route::has($name)) {
                return route($name, $id);
            }
        }

        return $docType === 'payroll_run' && Route::has('web.hr.payroll.show') ? route('web.hr.payroll.show', $id) : null;
    }
}
