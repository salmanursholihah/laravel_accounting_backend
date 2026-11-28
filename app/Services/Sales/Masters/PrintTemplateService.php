<?php

namespace App\Services\Sales\Masters;

use App\Models\PrintTemplate;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Desain Cetakan. Aturan sama dengan B9MasterController (API): nama unik per jenis dokumen, desain nonaktif tidak boleh
 * jadi bawaan, hanya satu bawaan per jenis dokumen, dan "hapus" = nonaktifkan. Dipakai halaman Web; API belum dialihkan ke sini.
 */
class PrintTemplateService
{
    public const UKURAN = ['A4' => 'A4', 'A5' => 'A5', 'Letter' => 'Letter', 'Thermal80' => 'Thermal 80 mm'];
    public const ORIENTASI = ['portrait' => 'Potret', 'landscape' => 'Lanskap'];

    public function __construct(private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'doc_type' => ['required', 'regex:/^[a-z_]{3,40}$/'], 'nama' => ['required', 'string', 'max:150'],
            'ukuran_kertas' => ['required', 'in:A4,A5,Letter,Thermal80'], 'orientasi' => ['required', 'in:portrait,landscape'],
            'layout_json' => ['nullable', 'array'], 'layout_json.header' => ['sometimes', 'array'], 'layout_json.header.teks' => ['nullable', 'string', 'max:500'],
            'layout_json.header.tampil_logo' => ['sometimes', 'boolean'], 'layout_json.header.tampil_alamat' => ['sometimes', 'boolean'],
            'layout_json.kolom' => ['sometimes', 'array', 'max:20'], 'layout_json.kolom.*.key' => ['required', 'string', 'max:40'],
            'layout_json.kolom.*.label' => ['required', 'string', 'max:60'], 'layout_json.kolom.*.lebar' => ['nullable', 'integer', 'between:1,100'],
            'layout_json.footer' => ['sometimes', 'array'], 'layout_json.footer.teks' => ['nullable', 'string', 'max:500'],
            'layout_json.footer.tanda_tangan' => ['sometimes', 'array', 'max:6'], 'layout_json.footer.tanda_tangan.*' => ['string', 'max:60'],
            'is_default' => ['sometimes', 'boolean'], 'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    /** @return Collection<int, PrintTemplate> */
    public function list(?string $docType = null, ?bool $aktif = null): Collection
    {
        return PrintTemplate::query()
            ->when($docType, fn ($q) => $q->where('doc_type', $docType))
            ->when($aktif !== null, fn ($q) => $q->where('is_aktif', $aktif))
            ->orderBy('doc_type')->orderBy('nama')->limit(200)->get();
    }

    public function find(int $id): PrintTemplate
    {
        return PrintTemplate::query()->findOrFail($id);
    }

    public function create(array $d, User $user): PrintTemplate
    {
        return DB::transaction(function () use ($d, $user) {
            $this->assertValid($d, null);
            $m = PrintTemplate::create($d + ['is_default' => false, 'is_aktif' => true, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->singleDefault($m);
            $this->audit->log('print_template', (int) $m->getKey(), 'create', null, $d, null, null, (int) $user->getKey());

            return $m;
        });
    }

    public function update(int $id, array $d, User $user): PrintTemplate
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $m = PrintTemplate::query()->lockForUpdate()->findOrFail($id);
            $this->assertValid($d, $m);
            $before = $m->only(array_keys($d));
            $m->forceFill($d + ['updated_by' => $user->getKey()])->save();
            $this->singleDefault($m);
            $this->audit->log('print_template', $id, 'update', $before, $d, null, null, (int) $user->getKey());

            return $m;
        });
    }

    /** DELETE di API = nonaktifkan; desain yang dinonaktifkan juga berhenti jadi bawaan. */
    public function deactivate(int $id, User $user): PrintTemplate
    {
        $m = PrintTemplate::query()->findOrFail($id);
        $m->forceFill(['is_aktif' => false, 'is_default' => false, 'updated_by' => $user->getKey()])->save();
        $this->audit->log('print_template', $id, 'deactivate', null, null, null, null, (int) $user->getKey());

        return $m;
    }

    private function assertValid(array $d, ?PrintTemplate $existing): void
    {
        $dup = PrintTemplate::query()->where('doc_type', $d['doc_type'])->where('nama', $d['nama'])
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->getKey()))->exists();
        if ($dup) {
            throw new DomainException('Nama desain sudah dipakai untuk jenis dokumen ini.');
        }
        if (! empty($d['is_default']) && array_key_exists('is_aktif', $d) && ! $d['is_aktif']) {
            throw new DomainException('Desain nonaktif tidak boleh dijadikan bawaan.');
        }
    }

    /** Hanya satu desain bawaan per jenis dokumen. */
    private function singleDefault(PrintTemplate $m): void
    {
        if ($m->is_default) {
            PrintTemplate::query()->where('doc_type', $m->doc_type)->where('id', '!=', $m->getKey())->update(['is_default' => false]);
        }
    }
}
