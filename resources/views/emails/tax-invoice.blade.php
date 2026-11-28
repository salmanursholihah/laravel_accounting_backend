<div style="font-family:Arial,sans-serif;font-size:14px;color:#222">
    <p>Yth. {{ $namaPelanggan ?: 'Pelanggan' }},</p>
    <p>Berikut ringkasan faktur pajak dari {{ $namaPerusahaan }}.</p>
    <table cellpadding="4" style="border-collapse:collapse">
        <tr><td>Nomor faktur</td><td>: {{ $invoice->nomor }}</td></tr>
        <tr><td>Tanggal</td><td>: {{ $invoice->tanggal->format('d/m/Y') }}</td></tr>
        <tr><td>DPP</td><td>: Rp {{ number_format((float) $invoice->dpp, 2, ',', '.') }}</td></tr>
        <tr><td>PPN</td><td>: Rp {{ number_format((float) $invoice->total_pajak, 2, ',', '.') }}</td></tr>
        <tr><td>Total</td><td>: Rp {{ number_format((float) $invoice->total, 2, ',', '.') }}</td></tr>
    </table>
    @if ($pesan)
        <p>{{ $pesan }}</p>
    @endif
    <p>Terima kasih.</p>
</div>
