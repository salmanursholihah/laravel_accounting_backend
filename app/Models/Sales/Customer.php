<?php

namespace App\Models\Sales;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use BelongsToCompany;

    protected $table = 'customers';

    protected $guarded = [];
}
