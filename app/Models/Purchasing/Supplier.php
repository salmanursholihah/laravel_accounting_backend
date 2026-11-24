<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use BelongsToCompany;

    protected $table = 'suppliers';

    protected $guarded = [];
}
