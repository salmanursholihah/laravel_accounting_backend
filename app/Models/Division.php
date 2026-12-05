<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Divisi/unit kerja per perusahaan. Dasar RAB Tahunan dan RAB Bulanan. */
class Division extends Model
{
    use BelongsToCompany;

    protected $table = 'divisions';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
