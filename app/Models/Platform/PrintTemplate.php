<?php

namespace App\Models\Platform;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PrintTemplate extends Model
{
    use BelongsToCompany;

    protected $table = 'print_templates';

    protected $guarded = [];

    protected $casts = ['layout_json' => 'array', 'is_default' => 'boolean', 'is_aktif' => 'boolean'];
}
