<?php

namespace App\Mail;

use App\Models\SalesInvoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email pemberitahuan faktur pajak penjualan (ringkasan faktur, tanpa lampiran). */
class TaxInvoiceMail extends Mailable
{
    public function __construct(public SalesInvoice $invoice, public string $namaPerusahaan, public ?string $namaPelanggan, public ?string $pesan = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Faktur Pajak {$this->invoice->nomor} - {$this->namaPerusahaan}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.tax-invoice');
    }
}
