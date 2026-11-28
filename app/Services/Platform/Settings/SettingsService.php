<?php

namespace App\Services\Platform\Settings;

use App\Exceptions\MasterException;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Events\TaxModeChanged;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preferensi perusahaan (UC-06) untuk panel Web. Aturan yang sama dengan Api\Platform\SettingsController::update:
 * metode persediaan terkunci setelah ada transaksi stok; ubah mode pajak ikut mengubah is_pkp dan memicu TaxModeChanged.
 * Catatan: API belum memakai service ini; bila aturan di salah satunya berubah, ubah keduanya.
 */
class SettingsService
{
    public const RULES = [
        'izinkan_stok_minus' => ['sometimes', 'boolean'],
        'metode_persediaan' => ['sometimes', 'in:average,fifo'],
        'toleransi_kirim_persen' => ['sometimes', 'numeric', 'between:0,100'],
        'aturan_awal_penyusutan' => ['sometimes', 'in:acquisition_month,next_month'],
        'tanggal_void_periode_terkunci' => ['sometimes', 'in:today,next_open_period'],
        'kebijakan_draft_akhir_bulan' => ['sometimes', 'in:warn,block'],
        'mode_pajak' => ['sometimes', 'in:pkp,non_pkp'],
    ];

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function get(): CompanySetting
    {
        return CompanySetting::current();
    }

    /** True bila sudah ada transaksi stok sehingga metode persediaan tidak boleh diganti. */
    public function inventoryMethodLocked(): bool
    {
        return Schema::hasTable('stock_ledger') && DB::table('stock_ledger')->where('company_id', $this->current->id())->exists();
    }

    public function update(array $data, User $user): CompanySetting
    {
        $setting = $this->get();
        $setting->fill(array_intersect_key($data, self::RULES));
        $dirty = $setting->getDirty();

        if (array_key_exists('metode_persediaan', $dirty) && $this->inventoryMethodLocked()) {
            throw new MasterException('Metode persediaan tidak bisa diganti setelah ada transaksi stok.');
        }

        if ($dirty) {
            DB::transaction(function () use ($setting, $dirty, $user) {
                $before = array_intersect_key($setting->getOriginal(), $dirty);
                $setting->updated_by = $user->getKey();
                $setting->save();

                if (array_key_exists('mode_pajak', $dirty)) {
                    $this->current->company()->update(['is_pkp' => $dirty['mode_pajak'] === 'pkp']);
                    event(new TaxModeChanged($this->current->company()->fresh(), $dirty['mode_pajak'] === 'pkp'));
                }

                $this->audit->log('company_settings', $this->current->id(), 'update', $before, $dirty);
            });
        }

        return $setting->fresh();
    }
}
