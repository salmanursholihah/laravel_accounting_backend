<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Branding\PlatformBranding;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Menu 13: nama aplikasi, warna, dan logo platform. Bukan data tenant. Audit hanya mencatat kolom yang berubah (logo: diganti/dihapus + ukuran), tidak pernah isi berkas. */
class BrandingAdminService
{
    public function update(User $actor, array $d, ?UploadedFile $logo, bool $hapusLogo, string $reason): void
    {
        $new = [
            'app_nama' => trim($d['nama']),
            'warna_utama' => strtoupper($d['warna_utama']),
            'warna_aksen' => strtoupper($d['warna_aksen']),
            'warna_rail' => strtoupper($d['warna_rail']),
        ];
        $this->cek($new);
        $bacaan = $logo ? $this->bacaLogo($logo) : null;

        $this->simpan($actor, 'branding.update', $new, $bacaan, $hapusLogo, $reason);
    }

    public function reset(User $actor, string $reason): void
    {
        $d = PlatformBranding::DEFAULTS;
        $this->simpan($actor, 'branding.reset', ['app_nama' => $d['nama'], 'warna_utama' => $d['warna_utama'], 'warna_aksen' => $d['warna_aksen'], 'warna_rail' => $d['warna_rail']], null, true, $reason);
    }

    private function cek(array $n): void
    {
        if ($n['app_nama'] === '') {
            throw new DomainException('Nama aplikasi wajib diisi.');
        }
        foreach (['warna_utama' => 'Warna utama', 'warna_rail' => 'Warna menu samping'] as $k => $label) {
            if (PlatformBranding::contrast($n[$k], '#FFFFFF') < 4.5) {
                throw new DomainException($label . ' terlalu terang: teks putih di atasnya tidak terbaca (kontras minimal 4,5:1).');
            }
        }
    }

    /** @return array{0:string,1:string,2:int} mime, base64, ukuran */
    private function bacaLogo(UploadedFile $f): array
    {
        $bin = (string) file_get_contents($f->getRealPath());
        $info = @getimagesizefromstring($bin);
        if (! $info || ! in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new DomainException('Logo harus berupa gambar PNG, JPEG, atau WebP yang valid.');
        }
        if ($info[0] > 2000 || $info[1] > 2000) {
            throw new DomainException('Dimensi logo maksimal 2000 x 2000 piksel.');
        }
        if (strlen($bin) > 512 * 1024) {
            throw new DomainException('Ukuran logo maksimal 512 KB.');
        }

        return [$info['mime'], base64_encode($bin), strlen($bin)];
    }

    private function simpan(User $actor, string $aksi, array $new, ?array $logo, bool $hapusLogo, string $reason): void
    {
        DB::transaction(function () use ($actor, $aksi, $new, $logo, $hapusLogo, $reason) {
            $cur = DB::table('platform_branding')->where('id', 1)->lockForUpdate()->first();
            $diff = [];
            foreach ($new as $k => $v) {
                $lama = $cur->{$k} ?? ($k === 'app_nama' ? PlatformBranding::DEFAULTS['nama'] : PlatformBranding::DEFAULTS[$k]);
                if ((string) $lama !== (string) $v) {
                    $diff[$k] = ['dari' => $lama, 'ke' => $v];
                }
            }
            $ver = (int) ($cur->logo_versi ?? 0);
            if ($logo) {
                $new += ['logo_mime' => $logo[0], 'logo_data' => $logo[1], 'logo_versi' => $ver + 1];
                $diff['logo'] = 'diganti (' . $logo[2] . ' byte)';
            } elseif ($hapusLogo && $cur && $cur->logo_data) {
                $new += ['logo_mime' => null, 'logo_data' => null, 'logo_versi' => $ver + 1];
                $diff['logo'] = 'dihapus';
            }
            $new += ['updated_by' => $actor->getKey(), 'updated_at' => now()];
            if ($cur) {
                DB::table('platform_branding')->where('id', 1)->update($new);
            } else {
                DB::table('platform_branding')->insert(['id' => 1] + $new + ['logo_versi' => 0]);
            }
            PlatformAuditLog::record($actor, $aksi, 'platform', null, 'branding', $reason, ['perubahan' => $diff]);
        });
    }
}
