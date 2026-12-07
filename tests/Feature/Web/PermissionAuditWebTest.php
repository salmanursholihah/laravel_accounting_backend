<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Audit hak akses: setiap role membuka SEMUA halaman GET panel tanpa parameter.
 * - Bocor  : role TIDAK punya hak menurut matriks, tetapi halaman tidak membalas 403.
 * - Salah blokir: role punya hak, tetapi halaman membalas 403.
 * - Tanpa penjaga: halaman tanpa middleware feature.web (hanya dicatat; login dan pilih perusahaan wajar).
 * Hasil lengkap ditulis ke storage/app/audit-hak-akses.md. Jalankan: php artisan test --filter=PermissionAuditWebTest
 */
class PermissionAuditWebTest extends TestCase
{
    use PanelTestHelpers;
    use RefreshDatabase;

    private const ROLES = ['Owner', 'Admin', 'Akuntan', 'Kasir', 'Gudang', 'Purchasing'];

    /** Halaman yang sengaja dibatasi per role di controller (abort 403), bukan lewat matriks hak; tidak bisa dinilai audit ini. */
    private const DIJAGA_CONTROLLER = ['panel/buku-besar/penutupan-usulan-rab'];

    public function test_tidak_ada_halaman_panel_yang_bocor_ke_role_tanpa_hak(): void
    {
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $owner = User::factory()->create()->fresh();
        $co = $this->company($owner);

        $users = [];
        foreach (self::ROLES as $r) {
            $users[$r] = $r === 'Owner' ? $owner : $this->anggota($co, $r);
        }

        $halaman = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'panel') || str_contains($uri, '{')) {
                continue;
            }
            $pasangan = [];
            foreach ($route->gatherMiddleware() as $mw) {
                if (is_string($mw) && str_starts_with($mw, 'feature.web:')) {
                    [$f, $a] = array_pad(explode(',', substr($mw, strlen('feature.web:')), 2), 2, 'view');
                    $pasangan[] = [$f, $a];
                }
            }
            $halaman[$uri] = $pasangan;
        }
        ksort($halaman);

        $bocor = $salahBlokir = $tanpaPenjaga = [];
        $baris = [];
        foreach ($halaman as $uri => $pasangan) {
            if ($pasangan === []) {
                $tanpaPenjaga[] = $uri;
            }
            $sel = [];
            foreach (self::ROLES as $r) {
                $u = $users[$r];
                $m = CompanyUser::query()->where('company_id', $co->id)->where('user_id', $u->id)->firstOrFail();
                app(CurrentCompany::class)->set($co, $m->load('role'));
                app(PermissionChecker::class)->flush();
                $boleh = true;
                foreach ($pasangan as [$f, $a]) {
                    $boleh = $boleh && app(PermissionChecker::class)->can($u, $f, $a);
                }

                $status = $this->as($u, $co)->get('/' . $uri)->getStatusCode();
                $ditolak = $status === 403;

                if (! $boleh && ! $ditolak && $pasangan !== []) {
                    $bocor[] = "{$r} -> /{$uri} ({$status})";
                }
                if ($boleh && $ditolak && ! in_array($uri, self::DIJAGA_CONTROLLER, true)) {
                    $salahBlokir[] = "{$r} -> /{$uri}";
                }
                $sel[] = $ditolak ? '403' : (string) $status;
            }
            $baris[] = "| /{$uri} | " . implode(' | ', $sel) . ' |';
        }

        $md = "# Audit hak akses halaman panel\n\n| Halaman | " . implode(' | ', self::ROLES) . " |\n|---|" . str_repeat('---|', count(self::ROLES)) . "\n"
            . implode("\n", $baris) . "\n\n## Tanpa middleware feature.web\n" . ($tanpaPenjaga ? '- /' . implode("\n- /", $tanpaPenjaga) : '(tidak ada)') . "\n";
        file_put_contents(storage_path('app/audit-hak-akses.md'), $md);

        $this->assertSame([], $bocor, "Halaman bocor ke role tanpa hak:\n" . implode("\n", $bocor));
        $this->assertSame([], $salahBlokir, "Role berhak tetapi ditolak:\n" . implode("\n", $salahBlokir));
    }
}
