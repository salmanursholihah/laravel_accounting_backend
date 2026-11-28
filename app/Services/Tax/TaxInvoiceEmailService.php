<?php

namespace App\Services\Tax;

use App\Mail\TaxInvoiceMail;
use App\Models\Company;
use App\Models\SalesInvoice;
use App\Models\TaxInvoiceEmail;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Mengirim email faktur pajak penjualan dan mencatat hasilnya (terkirim/gagal). Tanpa jurnal. */
class TaxInvoiceEmailService
{
    public function __construct(private AuditLogger $audit, private CurrentCompany $current)
    {
    }

    /** @return SalesInvoice faktur yang dapat dikirim: sudah posted dan ada PPN. */
    public function invoice(int $id): SalesInvoice
    {
        $inv = SalesInvoice::query()->find($id);
        if (! $inv) {
            throw new \DomainException('Faktur penjualan tidak ditemukan.');
        }
        if ($inv->status !== 'posted' || (float) $inv->total_pajak <= 0) {
            throw new \DomainException('Hanya faktur penjualan berstatus posted yang memiliki PPN yang bisa dikirim sebagai faktur pajak.');
        }

        return $inv;
    }

    /** @throws \DomainException bila faktur tidak valid atau email tujuan tidak ada. Galat pengiriman dicatat sebagai status gagal. */
    public function send(int $invoiceId, ?string $email, ?string $pesan, string $tanggal, User $user): TaxInvoiceEmail
    {
        $inv = $this->invoice($invoiceId);
        $kontak = $inv->contact_id ? DB::table('contacts')->where('company_id', $this->current->id())->where('id', $inv->contact_id)->first() : null;
        $tujuan = trim((string) ($email ?: ($kontak->email ?? '')));
        if ($tujuan === '' || filter_var($tujuan, FILTER_VALIDATE_EMAIL) === false) {
            throw new \DomainException('Email tujuan kosong dan kontak pelanggan tidak punya email yang valid.');
        }
        $perusahaan = (string) (Company::query()->whereKey($this->current->id())->value('nama') ?? 'Perusahaan');

        $status = 'terkirim';
        $galat = null;
        try {
            Mail::to($tujuan)->send(new TaxInvoiceMail($inv, $perusahaan, $kontak->nama ?? null, $pesan));
        } catch (\Throwable $e) {
            $status = 'gagal';
            $galat = mb_substr($e->getMessage(), 0, 500);
        }

        $rec = TaxInvoiceEmail::create([
            'sales_invoice_id' => $inv->id, 'email_tujuan' => $tujuan, 'tanggal' => $tanggal, 'pesan' => $pesan,
            'status' => $status, 'galat' => $galat, 'created_by' => $user->getKey(),
        ]);
        $this->audit->log('tax_invoice_email', (int) $rec->id, 'send', null, ['faktur' => $inv->nomor, 'email' => $tujuan, 'status' => $status], null, null, (int) $user->getKey());

        return $rec;
    }
}
