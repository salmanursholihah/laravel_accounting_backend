<?php

namespace App\Services\Integration\Ecommerce;

use App\Exceptions\SalesException;
use App\Models\Company;
use App\Models\Item;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Orders\SalesOrderService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * B18: e-Commerce toko online SENDIRI. Satu koneksi = satu toko dengan kunci API; toko mengirim pesanan ke
 * POST /api/v1/store/orders dan setiap pesanan menjadi Pesanan Penjualan (Open) atas pelanggan bawaan koneksi.
 * Kunci API berbentuk "{id}.{rahasia}"; hanya sha256 rahasia yang disimpan (kolom token_hash) dan kunci utuh tampil sekali.
 * Bukan koneksi marketplace (Tokopedia/Shopee): itu butuh akun penjual dan persetujuan API masing-masing.
 */
class EcommerceStoreService
{
    public const PLATFORM = 'toko_sendiri';

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    // ------------------------------------------------------------------ koneksi (panel)

    /** @return array{id:int, api_key:string} */
    public function createConnection(array $d, User $user): array
    {
        $cid = $this->current->id();
        $this->assertCustomer((int) $d['contact_id']);
        if (DB::table('ecommerce_connections')->where('company_id', $cid)->where('platform', self::PLATFORM)->where('toko_id', $d['toko_id'])->exists()) {
            throw new DomainException('Kode toko sudah dipakai.');
        }

        return DB::transaction(function () use ($cid, $d, $user) {
            $id = DB::table('ecommerce_connections')->insertGetId([
                'company_id' => $cid, 'platform' => self::PLATFORM, 'toko_id' => $d['toko_id'], 'nama' => $d['nama'], 'contact_id' => (int) $d['contact_id'],
                'status' => 'aktif', 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
            ]);
            $key = $this->issueKey($id);
            $this->audit->log('ecommerce_connection', $id, 'create', null, ['toko_id' => $d['toko_id']], null, null, (int) $user->getKey());

            return ['id' => $id, 'api_key' => $key];
        });
    }

    /** Terbitkan kunci baru (kunci lama langsung tidak berlaku). */
    public function rotateKey(int $id, User $user): string
    {
        $this->connection($id);
        $key = $this->issueKey($id);
        $this->audit->log('ecommerce_connection', $id, 'rotate_key', null, null, null, null, (int) $user->getKey());

        return $key;
    }

    public function setStatus(int $id, bool $aktif, User $user): void
    {
        $this->connection($id);
        DB::table('ecommerce_connections')->where('id', $id)->update(['status' => $aktif ? 'aktif' : 'nonaktif', 'updated_by' => $user->getKey(), 'updated_at' => now()]);
        $this->audit->log('ecommerce_connection', $id, $aktif ? 'activate' : 'deactivate', null, null, null, null, (int) $user->getKey());
    }

    public function connection(int $id): object
    {
        return DB::table('ecommerce_connections')->where('company_id', $this->current->id())->where('platform', self::PLATFORM)->where('id', $id)->first()
            ?? throw new DomainException('Koneksi toko tidak ditemukan.');
    }

    private function issueKey(int $id): string
    {
        $secret = Str::random(40);
        DB::table('ecommerce_connections')->where('id', $id)->update(['token_hash' => hash('sha256', $secret), 'token_hint' => substr($secret, -4), 'updated_at' => now()]);

        return $id . '.' . $secret;
    }

    private function assertCustomer(int $contactId): void
    {
        $ok = DB::table('customers as c')->join('contacts as k', 'k.id', '=', 'c.contact_id')
            ->where('k.company_id', $this->current->id())->where('k.id', $contactId)->where('k.is_aktif', true)->exists();
        if (! $ok) {
            throw new DomainException('Pelanggan bawaan tidak ditemukan atau nonaktif.');
        }
    }

    // ------------------------------------------------------------------ autentikasi API (tanpa konteks perusahaan)

    /** Cari koneksi aktif dari kunci API; null bila salah. Tidak butuh konteks perusahaan. */
    public static function authenticate(?string $key): ?object
    {
        if (! $key || ! preg_match('/^(\d+)\.([A-Za-z0-9]{20,})$/', trim($key), $m)) {
            return null;
        }
        $c = DB::table('ecommerce_connections')->where('id', (int) $m[1])->where('platform', self::PLATFORM)->where('status', 'aktif')->first();
        if (! $c || ! $c->token_hash || ! hash_equals($c->token_hash, hash('sha256', $m[2]))) {
            return null;
        }

        return $c;
    }

    /** Jalankan impor dalam konteks perusahaan koneksi, atas nama pembuat koneksi. */
    public function importAs(object $conn, array $payload): array
    {
        $company = Company::query()->findOrFail((int) $conn->company_id);
        $user = User::query()->find($conn->created_by) ?? throw new DomainException('Pembuat koneksi toko tidak ditemukan.');

        return $this->current->runAs($company, fn () => $this->importOrder($conn, $payload, $user));
    }

    // ------------------------------------------------------------------ pesanan

    public function payloadRules(): array
    {
        return [
            'order_id' => ['required', 'string', 'max:120'],
            'tanggal' => ['nullable', 'date'],
            'pembeli' => ['nullable', 'string', 'max:150'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'catatan' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.kode' => ['required', 'string', 'max:60'],
            'items.*.qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.harga' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }

    /**
     * @return array{created:bool, sales_order_id:int, nomor:?string, status:string}
     * @throws ValidationException|DomainException
     */
    public function importOrder(object $conn, array $payload, User $user): array
    {
        $p = Validator::make($payload, $this->payloadRules())->validate();
        $cid = (int) $conn->company_id;

        $ada = DB::table('ecommerce_orders')->where('company_id', $cid)->where('ecommerce_connection_id', $conn->id)->where('platform_order_id', $p['order_id'])->first();
        if ($ada) {
            return $this->present($ada, false);
        }

        $lines = [];
        $salah = [];
        foreach ($p['items'] as $i => $it) {
            $item = Item::query()->where('kode', $it['kode'])->first();
            if (! $item || ! $item->is_aktif) {
                $salah["items.{$i}.kode"] = "Barang dengan kode '{$it['kode']}' tidak ditemukan atau nonaktif.";
                continue;
            }
            $lines[] = ['item_id' => (int) $item->getKey(), 'qty' => $it['qty']] + (isset($it['harga']) && $it['harga'] !== '' ? ['harga' => $it['harga']] : []);
        }
        if ($salah) {
            throw ValidationException::withMessages($salah);
        }

        $memo = mb_substr('Toko online ' . ($conn->nama ?? $conn->toko_id) . ' #' . $p['order_id']
            . (! empty($p['pembeli']) ? ' | Pembeli: ' . $p['pembeli'] . (! empty($p['telepon']) ? ' (' . $p['telepon'] . ')' : '') : '')
            . (! empty($p['catatan']) ? ' | ' . $p['catatan'] : ''), 0, 500);

        try {
            return DB::transaction(function () use ($conn, $p, $lines, $memo, $user, $cid) {
                $so = app(SalesOrderService::class);
                $doc = $so->create([
                    'tanggal' => Carbon::parse($p['tanggal'] ?? now('Asia/Jakarta')->toDateString())->toDateString(),
                    'contact_id' => (int) $conn->contact_id, 'memo' => $memo, 'lines' => $lines,
                ], $user);
                $status = 'draft';
                try {
                    $doc = $so->open((int) $doc->getKey(), $user);
                    $status = 'open';
                } catch (SalesException) {
                    // periode terkunci dsb.: pesanan tetap tersimpan sebagai draft untuk ditinjau
                }
                $id = DB::table('ecommerce_orders')->insertGetId([
                    'company_id' => $cid, 'ecommerce_connection_id' => $conn->id, 'platform_order_id' => $p['order_id'],
                    'sales_order_id' => $doc->getKey(), 'status' => $status, 'total' => $doc->total, 'payload_json' => json_encode($p),
                    'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
                ]);

                return $this->present(DB::table('ecommerce_orders')->find($id), true);
            });
        } catch (QueryException $e) {
            // dua permintaan sama tiba bersamaan: yang kalah mengembalikan pesanan yang sudah ada
            $ada = DB::table('ecommerce_orders')->where('company_id', $cid)->where('ecommerce_connection_id', $conn->id)->where('platform_order_id', $p['order_id'])->first();
            if ($ada) {
                return $this->present($ada, false);
            }
            throw $e;
        }
    }

    /**
     * Impor CSV/titik-koma dengan kolom: order_id, tanggal, kode_barang, qty, harga, pembeli, telepon, catatan (huruf kecil, baris pertama judul).
     * Baris dengan order_id sama digabung menjadi satu pesanan.
     *
     * @return array{dibuat:int, sudah_ada:int, galat:array<string,string>}
     */
    public function importCsv(object $conn, string $path, User $user): array
    {
        $fh = fopen($path, 'r');
        if (! $fh) {
            throw new DomainException('Berkas tidak bisa dibaca.');
        }
        $first = (string) fgets($fh);
        rewind($fh);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $head = array_map(fn ($h) => Str::of((string) $h)->replace("\xEF\xBB\xBF", '')->trim()->lower()->toString(), (array) fgetcsv($fh, 0, $delim));
        foreach (['order_id', 'kode_barang', 'qty'] as $wajib) {
            if (! in_array($wajib, $head, true)) {
                fclose($fh);
                throw new DomainException("Kolom '{$wajib}' tidak ada di baris judul.");
            }
        }

        $orders = [];
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            if ($row === [null] || count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), ''));
            $oid = trim($r['order_id']);
            $orders[$oid] ??= ['order_id' => $oid, 'tanggal' => trim($r['tanggal'] ?? '') ?: null, 'pembeli' => trim($r['pembeli'] ?? '') ?: null,
                'telepon' => trim($r['telepon'] ?? '') ?: null, 'catatan' => trim($r['catatan'] ?? '') ?: null, 'items' => []];
            $orders[$oid]['items'][] = ['kode' => trim($r['kode_barang']), 'qty' => trim($r['qty']), 'harga' => trim($r['harga'] ?? '') ?: null];
        }
        fclose($fh);

        $out = ['dibuat' => 0, 'sudah_ada' => 0, 'galat' => []];
        foreach ($orders as $oid => $o) {
            try {
                $res = $this->importOrder($conn, $o, $user);
                $res['created'] ? $out['dibuat']++ : $out['sudah_ada']++;
            } catch (ValidationException $e) {
                $out['galat'][$oid] = collect($e->errors())->flatten()->first();
            } catch (DomainException $e) {
                $out['galat'][$oid] = $e->getMessage();
            }
        }

        return $out;
    }

    private function present(object $o, bool $created): array
    {
        $nomor = $o->sales_order_id ? DB::table('sales_orders')->where('id', $o->sales_order_id)->value('nomor') : null;

        return ['created' => $created, 'sales_order_id' => (int) $o->sales_order_id, 'nomor' => $nomor, 'status' => (string) $o->status];
    }
}
