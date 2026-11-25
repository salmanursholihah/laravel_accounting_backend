<?php

namespace Tests\Unit\Resources;

use App\Http\Resources\AccountResource;
use App\Http\Resources\PaymentTermResource;
use App\Http\Resources\TaxCodeResource;
use App\Models\Account;
use App\Models\PaymentTerm;
use App\Models\TaxCode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Tests\TestCase;

/**
 * Fase 4: bukti bentuk JSON Resource identik dengan present() lama (tanpa database).
 * Fungsi legacy*() adalah SALINAN PERSIS present() dari controller sebelum Fase 4 dan jangan diubah.
 */
class ApiResourceParityTest extends TestCase
{
    private function legacyTerm(PaymentTerm $t): array
    {
        return [
            'id' => $t->id, 'nama' => $t->nama, 'jumlah_hari' => $t->jumlah_hari,
            'diskon_persen' => (string) $t->diskon_persen, 'diskon_hari' => $t->diskon_hari, 'is_aktif' => $t->is_aktif,
        ];
    }

    private function legacyTax(TaxCode $t): array
    {
        return [
            'id' => $t->id, 'kode' => $t->kode, 'nama' => $t->nama, 'jenis' => $t->jenis,
            'tarif' => (string) $t->tarif, 'dpp_pembilang' => $t->dpp_pembilang, 'dpp_penyebut' => $t->dpp_penyebut,
            'akun_penjualan_id' => $t->akun_penjualan_id, 'akun_pembelian_id' => $t->akun_pembelian_id,
            'berlaku_dari' => $t->berlaku_dari?->toDateString(), 'berlaku_sampai' => $t->berlaku_sampai?->toDateString(),
            'is_aktif' => $t->is_aktif,
        ];
    }

    private function legacyAccount(Account $a): array
    {
        return [
            'id' => $a->id, 'kode' => $a->kode, 'nama' => $a->nama, 'tipe' => $a->tipe, 'sub_tipe' => $a->sub_tipe,
            'parent_id' => $a->parent_id, 'saldo_normal' => $a->saldo_normal,
            'is_header' => $a->is_header, 'is_aktif' => $a->is_aktif,
        ];
    }

    private function assertIdentical(array $legacy, JsonResource $resource): void
    {
        $got = $resource->resolve(Request::create('/'));
        $this->assertSame($legacy, $got);
        $this->assertSame(json_encode($legacy), json_encode($got));
    }

    public function test_payment_term_resource_identik(): void
    {
        $sets = [
            ['id' => 1, 'nama' => 'Net 30', 'jumlah_hari' => 30, 'diskon_persen' => '0.0000', 'diskon_hari' => 0, 'is_aktif' => 1],
            ['id' => 7, 'nama' => '2/10 Net 30', 'jumlah_hari' => '30', 'diskon_persen' => 2, 'diskon_hari' => '10', 'is_aktif' => 0],
            ['id' => 9, 'nama' => 'Tunai', 'jumlah_hari' => 0, 'diskon_persen' => '12.3456', 'diskon_hari' => 0, 'is_aktif' => true],
        ];
        foreach ($sets as $attrs) {
            $m = (new PaymentTerm())->forceFill($attrs);
            $this->assertIdentical($this->legacyTerm($m), new PaymentTermResource($m));
        }
    }

    public function test_tax_code_resource_identik(): void
    {
        $sets = [
            ['id' => 1, 'kode' => 'PPN11', 'nama' => 'PPN 11%', 'jenis' => 'ppn', 'tarif' => '0.110000', 'dpp_pembilang' => 11, 'dpp_penyebut' => 12,
                'akun_penjualan_id' => 5, 'akun_pembelian_id' => 6, 'berlaku_dari' => Carbon::parse('2025-01-01'), 'berlaku_sampai' => null, 'is_aktif' => 1],
            ['id' => 2, 'kode' => 'PPH23', 'nama' => 'PPh 23', 'jenis' => 'pph', 'tarif' => 0.02, 'dpp_pembilang' => '1', 'dpp_penyebut' => '1',
                'akun_penjualan_id' => null, 'akun_pembelian_id' => null, 'berlaku_dari' => '2024-04-01', 'berlaku_sampai' => '2024-12-31', 'is_aktif' => 0],
        ];
        foreach ($sets as $attrs) {
            $m = (new TaxCode())->forceFill($attrs);
            $this->assertIdentical($this->legacyTax($m), new TaxCodeResource($m));
        }
    }

    public function test_account_resource_identik(): void
    {
        $sets = [
            ['id' => 1, 'kode' => '1-1000', 'nama' => 'Kas', 'tipe' => 'asset', 'sub_tipe' => null, 'parent_id' => null, 'saldo_normal' => 'debit', 'is_header' => 0, 'is_aktif' => 1],
            ['id' => 2, 'kode' => '1-0000', 'nama' => 'Aset', 'tipe' => 'asset', 'sub_tipe' => 'lancar', 'parent_id' => 1, 'saldo_normal' => 'debit', 'is_header' => 1, 'is_aktif' => 0],
        ];
        foreach ($sets as $attrs) {
            $m = (new Account())->forceFill($attrs);
            $this->assertIdentical($this->legacyAccount($m), new AccountResource($m));
        }
    }
}