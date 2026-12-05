<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email massal dari Super Admin ke Owner. Isi dirender sebagai teks yang di-escape (tanpa HTML dari pengguna).
 * SA-10: kepala email memakai nama, warna, dan logo dari Tampilan & logo. $brand dan $logo (['mime','bin']) boleh null; view membaca sendiri.
 * SA-13: $footer (opsional) mengganti kalimat kaki "kepada Owner perusahaan" untuk email sistem (undangan, reset sandi).
 */
class PlatformBulkMail extends Mailable
{
    public function __construct(public string $subjekEmail, public string $isiEmail, public ?array $brand = null, public ?array $logo = null, public ?string $footer = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjekEmail);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.platform-bulk');
    }
}
