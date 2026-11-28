<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Web\Crud\CrudWebController;
use App\Models\FavoriteTransaction;
use Illuminate\Validation\Rule;

/** Transaksi Favorit: daftar nama pintasan beserta jenis dokumennya. */
class FavoriteTransactionController extends CrudWebController
{
    public const JENIS = [
        'sales_quotation' => 'Penawaran Penjualan', 'sales_order' => 'Pesanan Penjualan', 'sales_invoice' => 'Faktur Penjualan',
        'sales_receipt' => 'Penerimaan Penjualan', 'purchase_order' => 'Pesanan Pembelian', 'purchase_invoice' => 'Faktur Pembelian',
        'purchase_payment' => 'Pembayaran Pembelian', 'cash_receipt' => 'Penerimaan Kas/Bank', 'cash_payment' => 'Pembayaran Kas/Bank',
        'bank_transfer' => 'Transfer Bank', 'expense' => 'Pencatatan Beban', 'general_journal' => 'Jurnal Umum',
    ];

    protected function model(): string { return FavoriteTransaction::class; }

    protected function fitur(): string { return 'transaksi_favorit'; }

    protected function doc(): string { return 'favorite_transaction'; }

    protected function routeBase(): string { return 'web.company.favorites'; }

    protected function judul(): string { return 'Transaksi favorit'; }

    protected function defaults(): array { return ['is_aktif' => true]; }

    protected function options(): array { return ['jenis' => self::JENIS]; }

    protected function fields(): array
    {
        return [
            ['name' => 'nama', 'label' => 'Nama', 'type' => 'text', 'required' => true, 'maxlength' => 150],
            ['name' => 'jenis_dokumen', 'label' => 'Jenis dokumen', 'type' => 'select', 'options' => 'jenis', 'required' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'nama', 'label' => 'Nama'],
            ['key' => 'jenis_dokumen', 'label' => 'Jenis dokumen', 'type' => 'opt', 'options' => 'jenis'],
        ];
    }

    protected function rules(?int $id): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'jenis_dokumen' => ['required', Rule::in(array_keys(self::JENIS))],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    protected function check(array $d, ?int $id): ?array
    {
        $ada = FavoriteTransaction::query()->where('nama', $d['nama'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();

        return $ada ? ['nama' => 'Nama transaksi favorit sudah dipakai.'] : null;
    }
}
