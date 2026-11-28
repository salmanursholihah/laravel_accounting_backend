<?php

namespace App\Http\Controllers\Web\FixedAssets;

use App\Exceptions\FixedAssetException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ApprovalRule;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\FixedAssets\Changes\AssetChangeService;
use App\Services\FixedAssets\Disposal\AssetDisposalService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\AssetDocScreens;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dokumen Aset Tetap di panel Web: Perubahan Aset Tetap (UC-56) dan Disposisi Aset Tetap (UC-57).
 * Jenis dokumen datang dari default route ('doc'). Aturan bisnis ada di service dan posting handler; controller ini merangkai
 * formulir, pratinjau (service yang sama dengan API), hak akses, dan pesan galat. Angka final dan jurnal baru terjadi saat Posting.
 */
class AssetDocumentController extends Controller
{
    private const ATTR = [
        'asset_id' => 'aset', 'tanggal' => 'tanggal', 'tambah_harga' => 'tambahan harga', 'umur_baru' => 'umur baru', 'residu_baru' => 'residu baru',
        'akun_sumber_id' => 'akun sumber dana', 'nilai_pelepasan' => 'nilai pelepasan', 'akun_penerimaan_id' => 'akun penerimaan', 'alasan' => 'alasan', 'memo' => 'memo',
    ];

    public function index(Request $request, PermissionChecker $checker): View
    {
        [$doc, $s, $svc] = $this->ctx($request);
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:draft,pending_approval,posted,void'],
            'asset_id' => ['sometimes', 'nullable', 'integer'], 'before_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $res = $svc->list(array_filter($f, fn ($v) => $v !== null && $v !== '') + ['limit' => 25]);

        return view('pages.fixed-assets.docs.index', [
            'doc' => $doc, 's' => $s, 'f' => $f, 'rows' => $res['data']->map(fn ($m) => $svc->present($m))->all(), 'next' => $res['next_before_id'],
            'assets' => $this->assets(false), 'canCreate' => $checker->can($request->user(), $s['fitur'], 'create'),
        ]);
    }

    public function create(Request $request): View
    {
        [$doc, $s] = $this->ctx($request);

        return $this->form($doc, $s, ['tanggal' => now()->toDateString()], false);
    }

    public function store(Request $request): RedirectResponse
    {
        [$doc, $s, $svc] = $this->ctx($request);
        $data = $this->input($request, $s, $svc);

        try {
            $d = $svc->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.fa-docs.{$doc}.show", $d->getKey())->with('success', "{$s['judul']} disimpan sebagai Draft.");
    }

    public function show(Request $request, int $id, PermissionChecker $checker, PostingHandlerRegistry $handlers): View
    {
        [$doc, $s, $svc] = $this->ctx($request);
        $model = $svc->find($id);
        $d = $svc->present($model);
        $u = $request->user();
        $draft = $d['status'] === 'draft';

        return view('pages.fixed-assets.docs.show', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'accounts' => $this->accounts(['asset', 'liability', 'expense', 'revenue', 'equity']),
            'can' => [
                'update' => $draft && $checker->can($u, $s['fitur'], 'update', $model),
                'delete' => $draft && $checker->can($u, $s['fitur'], 'delete', $model),
                'post' => $draft && $checker->can($u, $s['fitur'], 'post', $model),
                'void' => $d['status'] === 'posted' && $checker->can($u, $s['fitur'], 'void', $model),
            ],
        ]);
    }

    public function edit(Request $request, int $id): View|RedirectResponse
    {
        [$doc, $s, $svc] = $this->ctx($request);
        $d = $svc->present($svc->find($id));
        if ($d['status'] !== 'draft') {
            return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('error', 'Hanya dokumen Draft yang bisa diubah.');
        }

        return $this->form($doc, $s, $d, true);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        [$doc, $s, $svc] = $this->ctx($request);
        $data = $this->input($request, $s, $svc);

        try {
            $svc->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('success', "{$s['judul']} diperbarui.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        [$doc, , $svc] = $this->ctx($request);

        try {
            $svc->delete($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.fa-docs.{$doc}.index")->with('success', 'Draft dihapus.');
    }

    /** Pratinjau angka dan jurnal tanpa menyimpan apa pun (service yang sama dengan endpoint preview API). */
    public function preview(Request $request): View
    {
        [$doc, $s, $svc] = $this->ctx($request);
        $data = $this->input($request, $s, $svc, true);
        $result = null;
        $error = null;

        try {
            $result = $svc instanceof AssetChangeService
                ? $svc->preview((int) $data['asset_id'], $data['tanggal'], $data['tambah_harga'] ?? '0', isset($data['umur_baru']) ? (int) $data['umur_baru'] : null, $data['residu_baru'] ?? null, isset($data['akun_sumber_id']) ? (int) $data['akun_sumber_id'] : null)
                : $svc->preview((int) $data['asset_id'], $data['tanggal'], $data['nilai_pelepasan'] ?? '0', isset($data['akun_penerimaan_id']) ? (int) $data['akun_penerimaan_id'] : null);
        } catch (FixedAssetException $e) {
            $error = $e->getMessage();
        }

        return view('pages.fixed-assets.docs.preview', ['doc' => $doc, 's' => $s, 'result' => $result, 'error' => $error, 'assetNames' => $this->assets(false)]);
    }

    /** Posting memakai jalur yang sama dengan API: bila aturan approval berlaku, dokumen diajukan, bukan diposting. */
    public function post(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        [$doc] = $this->ctx($request);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'draft' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_POST)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_POST);

                return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('success', 'Diajukan, menunggu persetujuan.');
            }
            $r = $orchestrator->post($doc, $id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('success', "Diposting dengan nomor {$r->nomor}.");
    }

    public function void(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        [$doc] = $this->ctx($request);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'posted' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_VOID)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_VOID, $data['alasan']);

                return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('success', 'Pembatalan diajukan, menunggu persetujuan.');
            }
            $orchestrator->void($doc, $id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.fa-docs.{$doc}.show", $id)->with('success', 'Dokumen dibatalkan (Void).');
    }

    /** Jenis dokumen dari default route. @return array{0:string,1:array,2:object} */
    private function ctx(Request $request): array
    {
        $doc = (string) $request->route('doc');
        $s = AssetDocScreens::get($doc);

        return [$doc, $s, app($s['service'])];
    }

    /** Isian kosong disesuaikan dengan aturan service: nominal wajib kosong = 0, isian opsional kosong = null (artinya tidak berubah/dikosongkan). */
    private function input(Request $request, array $s, object $svc, bool $preview = false): array
    {
        $merge = [];
        foreach ($s['fields'] as $f) {
            if ($f['type'] === 'money0' && ! filled($request->input($f['key']))) {
                $merge[$f['key']] = '0';
            }
        }
        $request->merge($merge);
        $rules = $svc->rules();
        if ($preview) {
            unset($rules['alasan'], $rules['memo'], $rules['version']);
        }

        return $request->validate($rules, [], self::ATTR);
    }

    private function form(string $doc, array $s, array $d, bool $isEdit): View
    {
        $values = $d;
        $values['asset_id'] = $d['asset']['id'] ?? ($d['asset_id'] ?? null);
        foreach ($s['fields'] as $f) {
            if (in_array($f['type'], ['money0', 'money'], true) && isset($values[$f['key']])) {
                $values[$f['key']] = rtrim(rtrim((string) $values[$f['key']], '0'), '.') ?: '0';
            }
        }

        return view('pages.fixed-assets.docs.form', [
            'doc' => $doc, 's' => $s, 'd' => $values, 'isEdit' => $isEdit, 'assets' => $this->assets(true),
            'acc' => collect($s['fields'])->where('type', 'account')->mapWithKeys(fn ($f) => [$f['key'] => $this->accounts($f['tipe'], true)])->all(),
        ]);
    }

    /** Aset: id => "kode - nama". @return array<int,string> */
    private function assets(bool $activeOnly): array
    {
        return DB::table('fixed_assets')->where('company_id', app(CurrentCompany::class)->id())->when($activeOnly, fn ($q) => $q->where('status', 'aktif'))
            ->orderBy('kode')->get(['id', 'kode', 'nama'])->mapWithKeys(fn ($a) => [(int) $a->id => "{$a->kode} - {$a->nama}"])->all();
    }

    /** Akun menurut tipe, label "kode - nama". @return array<int,string> */
    private function accounts(array $tipe, bool $postableOnly = false): array
    {
        return Account::query()->whereIn('tipe', $tipe)->when($postableOnly, fn ($q) => $q->where('is_header', false)->where('is_aktif', true))
            ->orderBy('kode')->get(['id', 'kode', 'nama'])->mapWithKeys(fn ($a) => [(int) $a->id => "{$a->kode} - {$a->nama}"])->all();
    }
}
