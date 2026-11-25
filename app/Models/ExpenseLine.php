<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ExpenseLine extends Model
{
    use BelongsToCompany;

    protected $table = 'expenses_lines';

    public $timestamps = false;

    protected $guarded = [];
}
