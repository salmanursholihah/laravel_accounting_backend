<?php

namespace App\Services\Accounting\Support;

use App\Models\User;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Numbering\NumberingService;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Exceptions\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pola siklus Draft yang dipakai ulang (B8): create/update/delete Draft dengan kunci versi, audit, dan transisi status
 * dokumen non-akuntansi (Draft -> Open -> Closed/Canceled). Dokumen akuntansi memakai orkestrator posting untuk Posting/Void.
 */
abstract class DraftService
{
    public function __construct(protected CurrentCompany $current, protected AuditLogger $audit)
    {
    }

    abstract public function rules(): array;

    abstract public function docType(): string;

    abstract protected function model(): string;

    /** @return array{0: array, 1: list<array>} [header, baris] */
    abstract protected function prepare(array $data, User $user, ?Model $existing): array;

    protected function lineModel(): ?string
    {
        return null;
    }

    protected function lineFk(): ?string
    {
        return null;
    }

    protected function relation(): ?string
    {
        return null;
    }

    protected function usesApproval(): bool
    {
        return false;
    }

    protected function dateColumn(): string
    {
        return 'tanggal';
    }

    public function find(int $id): Model
    {
        $doc = ($this->model())::query()->findOrFail($id);

        return $this->relation() ? $doc->load($this->relation()) : $doc;
    }

    public function create(array $data, User $user): Model
    {
        [$header, $lines] = $this->prepare($data, $user, null);

        return DB::transaction(function () use ($header, $lines, $user) {
            $doc = ($this->model())::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'create', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $this->relation() ? $doc->load($this->relation()) : $doc;
        });
    }

    public function update(int $id, array $data, User $user): Model
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = ($this->model())::query()->lockForUpdate()->findOrFail($id);
            if ($this->usesApproval()) {
                $doc = app(ApprovalService::class)->releaseIfPending($doc, $this->docType());
            }
            $this->assertDraft($doc);
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw StockException::conflict();
            }

            [$header, $lines] = $this->prepare($data, $user, $doc);
            $before = $doc->only(array_keys($header));
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            if ($this->lineModel()) {
                ($this->lineModel())::query()->where($this->lineFk(), $doc->getKey())->delete();
            }
            $this->writeLines($doc, $lines);
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'update', $before, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $this->relation() ? $doc->load($this->relation()) : $doc;
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = ($this->model())::query()->lockForUpdate()->findOrFail($id);
            $this->assertDraft($doc);
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            if ($this->lineModel()) {
                ($this->lineModel())::query()->where($this->lineFk(), $doc->getKey())->delete();
            }
            $doc->delete();
        });
    }

    /** Transisi status dokumen non-akuntansi. $number = beri nomor saat keluar dari Draft. */
    protected function move(int $id, array $from, string $to, User $user, string $action, array $extra = [], bool $number = false): Model
    {
        return DB::transaction(function () use ($id, $from, $to, $user, $action, $extra, $number) {
            $doc = ($this->model())::query()->lockForUpdate()->findOrFail($id);
            if (! in_array($doc->status, $from, true)) {
                throw StockException::invalid("Dokumen berstatus '{$doc->status}' tidak bisa diproses dengan aksi '{$action}'.", 'bad_status');
            }
            $before = ['status' => $doc->status];
            $attrs = ['status' => $to, 'version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()] + $extra;
            if ($number && ! $doc->nomor) {
                $attrs['nomor'] = app(NumberingService::class)->next($this->docType(), $doc->{$this->dateColumn()});
            }
            $doc->forceFill($attrs)->save();
            $this->audit->log($this->docType(), (int) $doc->getKey(), $action, $before, ['status' => $to] + $extra, null, null, (int) $user->getKey());

            return $this->relation() ? $doc->load($this->relation()) : $doc;
        });
    }

    protected function assertDraft(Model $doc): void
    {
        if ($doc->status !== 'draft') {
            throw StockException::invalid('Hanya Draft yang bisa diubah atau dihapus. Dokumen yang sudah diproses tidak boleh diedit.', 'not_draft');
        }
    }

    protected function writeLines(Model $doc, array $lines): void
    {
        if (! $this->lineModel()) {
            return;
        }
        foreach ($lines as $i => $l) {
            ($this->lineModel())::create([$this->lineFk() => $doc->getKey(), 'line_no' => $i + 1] + $l);
        }
    }
}
