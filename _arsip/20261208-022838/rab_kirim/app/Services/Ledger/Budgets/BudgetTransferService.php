<?php

namespace App\Services\Ledger\Budgets;

use App\Models\Budget;
use App\Models\BudgetTransfer;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Memindahkan nominal antar baris anggaran. Tanpa jurnal. Pembatalan mengembalikan nominal bila anggaran tujuan masih cukup. */
class BudgetTransferService
{
    public function __construct(private AuditLogger $audit)
    {
    }

    /** @throws \DomainException */
    public function create(array $d, User $user): BudgetTransfer
    {
        return DB::transaction(function () use ($d, $user) {
            $asalId = (int) $d['budget_asal_id'];
            $tujuanId = (int) $d['budget_tujuan_id'];
            if ($asalId === $tujuanId) {
                throw new \DomainException('Anggaran asal dan tujuan tidak boleh sama.');
            }
            [$asal, $tujuan] = $this->lock($asalId, $tujuanId);
            if (! $asal->is_aktif || ! $tujuan->is_aktif) {
                throw new \DomainException('Anggaran asal dan tujuan harus aktif.');
            }
            $nominal = $this->fmt((string) $d['nominal']);
            if (bccomp((string) $asal->nominal, $nominal, 4) < 0) {
                throw new \DomainException('Nominal melebihi anggaran asal.');
            }
            $asal->forceFill(['nominal' => bcsub((string) $asal->nominal, $nominal, 4), 'updated_by' => $user->getKey()])->save();
            $tujuan->forceFill(['nominal' => bcadd((string) $tujuan->nominal, $nominal, 4), 'updated_by' => $user->getKey()])->save();

            $t = BudgetTransfer::create([
                'tanggal' => $d['tanggal'], 'budget_asal_id' => $asalId, 'budget_tujuan_id' => $tujuanId, 'nominal' => $nominal,
                'keterangan' => $d['keterangan'] ?? null, 'status' => 'aktif', 'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            $this->audit->log('budget_transfer', (int) $t->id, 'create', null, ['asal' => $asalId, 'tujuan' => $tujuanId, 'nominal' => $nominal], null, null, (int) $user->getKey());

            return $t;
        });
    }

    /** @throws \DomainException */
    public function cancel(int $id, User $user): BudgetTransfer
    {
        return DB::transaction(function () use ($id, $user) {
            $t = BudgetTransfer::query()->lockForUpdate()->findOrFail($id);
            if ($t->status !== 'aktif') {
                throw new \DomainException('Transfer anggaran ini sudah dibatalkan.');
            }
            [$asal, $tujuan] = $this->lock((int) $t->budget_asal_id, (int) $t->budget_tujuan_id);
            if (bccomp((string) $tujuan->nominal, (string) $t->nominal, 4) < 0) {
                throw new \DomainException('Tidak bisa dibatalkan: anggaran tujuan sudah lebih kecil dari nominal transfer.');
            }
            $tujuan->forceFill(['nominal' => bcsub((string) $tujuan->nominal, (string) $t->nominal, 4), 'updated_by' => $user->getKey()])->save();
            $asal->forceFill(['nominal' => bcadd((string) $asal->nominal, (string) $t->nominal, 4), 'updated_by' => $user->getKey()])->save();
            $t->forceFill(['status' => 'batal', 'updated_by' => $user->getKey()])->save();
            $this->audit->log('budget_transfer', $id, 'cancel', null, null, null, null, (int) $user->getKey());

            return $t;
        });
    }

    /** @return array{0:Budget,1:Budget} */
    private function lock(int $asalId, int $tujuanId): array
    {
        $rows = Budget::query()->whereIn('id', [$asalId, $tujuanId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if (! $rows->has($asalId) || ! $rows->has($tujuanId)) {
            throw new \DomainException('Anggaran asal atau tujuan tidak ditemukan.');
        }

        return [$rows->get($asalId), $rows->get($tujuanId)];
    }

    private function fmt(string $v): string
    {
        return number_format((float) $v, 4, '.', '');
    }
}
