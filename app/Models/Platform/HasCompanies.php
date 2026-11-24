<?php

namespace App\Models\Platform;

use App\Models\Platform\Company;
use App\Models\Platform\CompanyUser;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tambahkan ke App\Models\User bersama HasPublicId. */
trait HasCompanies
{
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->withPivot(['role_id', 'branch_id', 'status'])
            ->withTimestamps();
    }
}
