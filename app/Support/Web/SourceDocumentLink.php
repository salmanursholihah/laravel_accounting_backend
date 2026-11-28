<?php

namespace App\Support\Web;

use App\Models\User;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Batch 4: dari sebuah jurnal otomatis ke dokumen sumbernya (Faktur, Penerimaan, Pembayaran, dst).
 * Kunci dokumen di *DocScreens sama dengan journals.source_type (JournalRuleEngine memakai $docType sebagai sourceType).
 * Tautan hanya diberikan bila pengguna punya hak lihat dokumen itu (termasuk "hanya miliknya"); jika tidak, hanya nama jenis dokumennya.
 */
final class SourceDocumentLink
{
    /** @var array<string, array{0: class-string, 1: string}> kelompok layar => [kelas Screens, awalan nama route] */
    private const GROUPS = [
        'trade' => [TradeDocScreens::class, 'web.trade.'],
        'cash' => [CashDocScreens::class, 'web.docs.'],
        'stock' => [StockDocScreens::class, 'web.stockdoc.'],
        'alloc' => [AllocDocScreens::class, 'web.alloc.'],
    ];

    /** Sumber jurnal yang bukan dokumen (tidak ada halaman tujuan), tetapi layak diberi nama. */
    private const NON_DOC = [
        'fiscal_year' => 'Penutupan tahun buku',
        'depreciation_run' => 'Proses penyusutan aset',
        'stock_recalc' => 'Hitung ulang persediaan',
        'opening_balance' => 'Saldo awal',
    ];

    /** @return array{label: string, url: ?string}|null null bila tidak ada yang perlu ditampilkan (jurnal manual, sumber tak dikenal). */
    public static function resolve(?string $type, ?int $id, ?User $user): ?array
    {
        if ($type === null || $type === '') {
            return null;
        }
        if (isset(self::NON_DOC[$type])) {
            return ['label' => self::NON_DOC[$type], 'url' => null];
        }

        try {
            foreach (self::GROUPS as [$screens, $prefix]) {
                $all = $screens::all();
                if (! isset($all[$type])) {
                    continue;
                }
                $s = $all[$type];
                $judul = (string) ($s['judul'] ?? $type);
                $route = $prefix . $type . '.show';
                if (! $id || ! $user || ! Route::has($route)) {
                    return ['label' => $judul, 'url' => null];
                }

                $doc = isset($s['model']) ? $s['model']::query()->find($id) : null;
                if ($doc === null || ! app(PermissionChecker::class)->can($user, (string) $s['fitur'], 'view', $doc)) {
                    return ['label' => $judul, 'url' => null];
                }
                $nomor = (string) ($doc->getAttribute('nomor') ?? '');

                return ['label' => trim($judul . ' ' . $nomor), 'url' => route($route, $id)];
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
