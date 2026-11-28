<?php

namespace App\Support\Web;

use App\Models\User;
use App\Services\Accounting\Approval\ApprovalService;

/** Jumlah pengajuan "menunggu saya" untuk lonceng di top bar. Memakai ApprovalService::inbox, jadi aturannya sama dengan Kotak Persetujuan dan API. */
final class ApprovalBadge
{
    private const BATAS = 100;

    public function __construct(private ApprovalService $approvals)
    {
    }

    /** Maksimum 100 (tampilan "99+"): cukup untuk lencana dan murah di setiap halaman. */
    public function waiting(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        return $this->approvals->inbox($user, 'waiting', null, self::BATAS)->count();
    }
}
