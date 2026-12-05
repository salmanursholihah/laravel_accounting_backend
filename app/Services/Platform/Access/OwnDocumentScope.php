<?php

namespace App\Services\Platform\Access;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope dokumen: pengguna yang hak "lihat"-nya bertanda hanya_miliknya hanya mendapat dokumen buatannya sendiri
 * (created_by). Berlaku untuk daftar, lihat, dan setiap pencarian dokumen berdasarkan id (ubah, hapus, posting, void),
 * yang kini menghasilkan "tidak ditemukan" untuk dokumen orang lain. Didaftarkan terpusat oleh PlatformServiceProvider
 * lewat OwnDocumentRegistry, bukan per model.
 */
final class OwnDocumentScope implements Scope
{
    public function __construct(private string $fitur)
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $userId = app(PermissionChecker::class)->ownerRestriction($this->fitur, 'view');

        if ($userId !== null) {
            $builder->where($model->qualifyColumn('created_by'), $userId);
        }
    }
}
