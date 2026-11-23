<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\PrintTemplates\PrintTemplate;
use App\Modules\Sales\Models\CommissionRule;
use App\Modules\Sales\Models\SalesTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Master B9: aturan komisi, target penjualan, desain cetakan. Jenis dikirim lewat default rute 'res'.
 * Master tidak dihapus fisik: DELETE = nonaktifkan (Tahap 5, konvensi).
 */
class B9MasterController extends Controller
{
    public function __construct(private AuditLogger $audit)
    {
    }

    private function cfg(Request $r): array
    {
        $money = ['regex:/^\d{1,15}(\.\d{1,4})?$/'];
        $sp = ['nullable', 'integer'];

        return match ($r->route('res')) {
            'commission-rules' => ['model' => CommissionRule::class, 'doc' => 'commission_rule', 'rules' => [
                'nama' => ['required', 'string', 'max:150'], 'salesperson_id' => $sp, 'dasar' => ['required', 'in:dpp,subtotal,total'],
                'saat' => ['required', 'in:posted,lunas'], 'persen' => ['required', 'numeric', 'between:0,100'],
                'berlaku_dari' => ['nullable', 'date'], 'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'], 'is_aktif' => ['sometimes', 'boolean'],
            ]],
            'sales-targets' => ['model' => SalesTarget::class, 'doc' => 'sales_target', 'rules' => [
                'nama' => ['required', 'string', 'max:150'], 'periode_awal' => ['required', 'date'], 'periode_akhir' => ['required', 'date', 'after_or_equal:periode_awal'],
                'salesperson_id' => $sp, 'dasar' => ['required', 'in:dpp,subtotal,total'], 'nilai_target' => ['required'] + $money, 'is_aktif' => ['sometimes', 'boolean'],
            ]],
            'print-templates' => ['model' => PrintTemplate::class, 'doc' => 'print_template', 'rules' => [
                'doc_type' => ['required', 'regex:/^[a-z_]{3,40}$/'], 'nama' => ['required', 'string', 'max:150'],
                'ukuran_kertas' => ['required', 'in:A4,A5,Letter,Thermal80'], 'orientasi' => ['required', 'in:portrait,landscape'],
                'layout_json' => ['nullable', 'array'], 'layout_json.header' => ['sometimes', 'array'], 'layout_json.header.teks' => ['nullable', 'string', 'max:500'],
                'layout_json.header.tampil_logo' => ['sometimes', 'boolean'], 'layout_json.header.tampil_alamat' => ['sometimes', 'boolean'],
                'layout_json.kolom' => ['sometimes', 'array', 'max:20'], 'layout_json.kolom.*.key' => ['required', 'string', 'max:40'],
                'layout_json.kolom.*.label' => ['required', 'string', 'max:60'], 'layout_json.kolom.*.lebar' => ['nullable', 'integer', 'between:1,100'],
                'layout_json.footer' => ['sometimes', 'array'], 'layout_json.footer.teks' => ['nullable', 'string', 'max:500'],
                'layout_json.footer.tanda_tangan' => ['sometimes', 'array', 'max:6'], 'layout_json.footer.tanda_tangan.*' => ['string', 'max:60'],
                'is_default' => ['sometimes', 'boolean'], 'is_aktif' => ['sometimes', 'boolean'],
            ]],
        };
    }

    public function index(Request $r): JsonResponse
    {
        $c = $this->cfg($r);
        $q = ($c['model'])::query()->orderByDesc('id');
        if ($r->filled('doc_type') && $r->route('res') === 'print-templates') {
            $q->where('doc_type', $r->input('doc_type'));
        }

        return response()->json(['data' => $q->limit(200)->get()->map(fn ($m) => $m->toArray())->values()]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => ($this->cfg($r)['model'])::query()->findOrFail($id)->toArray()]);
    }

    public function store(Request $r): JsonResponse
    {
        $c = $this->cfg($r);
        $d = $this->clean($r, $c, null);

        $m = DB::transaction(function () use ($c, $d, $r) {
            $m = ($c['model'])::create($d + ['created_by' => $r->user()->getKey(), 'updated_by' => $r->user()->getKey()]);
            $this->afterSave($m);
            $this->audit->log($c['doc'], (int) $m->getKey(), 'create', null, $d, null, null, (int) $r->user()->getKey());

            return $m;
        });

        return response()->json(['data' => $m->toArray()], 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        $c = $this->cfg($r);
        $m = DB::transaction(function () use ($c, $id, $r) {
            $m = ($c['model'])::query()->lockForUpdate()->findOrFail($id);
            $d = $this->clean($r, $c, $m);
            $before = $m->only(array_keys($d));
            $m->forceFill($d + ['updated_by' => $r->user()->getKey()])->save();
            $this->afterSave($m);
            $this->audit->log($c['doc'], (int) $m->getKey(), 'update', $before, $d, null, null, (int) $r->user()->getKey());

            return $m;
        });

        return response()->json(['data' => $m->toArray()]);
    }

    public function destroy(Request $r, int $id): JsonResponse
    {
        $c = $this->cfg($r);
        $m = ($c['model'])::query()->findOrFail($id);
        $m->forceFill(['is_aktif' => false, 'updated_by' => $r->user()->getKey()] + ($m instanceof PrintTemplate ? ['is_default' => false] : []))->save();
        $this->audit->log($c['doc'], (int) $m->getKey(), 'deactivate', null, null, null, null, (int) $r->user()->getKey());

        return response()->json(null, 204);
    }

    /** Desain cetakan bawaan untuk satu jenis dokumen (null bila belum ada; klien memakai layout bawaan sistem). */
    public function defaultTemplate(string $docType): JsonResponse
    {
        $t = PrintTemplate::query()->where('doc_type', $docType)->where('is_default', true)->where('is_aktif', true)->first();

        return response()->json(['data' => $t?->toArray()]);
    }

    private function clean(Request $r, array $c, ?Model $existing): array
    {
        $d = $r->validate($c['rules']);
        if (! empty($d['salesperson_id']) && ! DB::table('contacts')->where('company_id', app(\App\Modules\Platform\Tenancy\CurrentCompany::class)->id())->where('id', (int) $d['salesperson_id'])->exists()) {
            abort(422, 'Kontak penjual tidak ditemukan.');
        }
        if ($r->route('res') === 'print-templates') {
            $dup = PrintTemplate::query()->where('doc_type', $d['doc_type'])->where('nama', $d['nama'])->when($existing, fn ($q) => $q->where('id', '!=', $existing->getKey()))->exists();
            if ($dup) {
                abort(422, 'Nama desain sudah dipakai untuk jenis dokumen ini.');
            }
            if (! empty($d['is_default']) && array_key_exists('is_aktif', $d) && ! $d['is_aktif']) {
                abort(422, 'Desain nonaktif tidak boleh dijadikan bawaan.');
            }
        }

        return $d;
    }

    /** Hanya satu desain bawaan per jenis dokumen. */
    private function afterSave(Model $m): void
    {
        if ($m instanceof PrintTemplate && $m->is_default) {
            PrintTemplate::query()->where('doc_type', $m->doc_type)->where('id', '!=', $m->getKey())->update(['is_default' => false]);
        }
    }
}
