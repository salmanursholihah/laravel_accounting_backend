@extends('layouts.app')
@section('title', 'Email Faktur Pajak')
@section('content')
<div class="head">
    <h2>Email Faktur Pajak</h2>
    @if ($can['create'])
        <a href="{{ route('web.tax.invoice-emails.create') }}" class="btn btn-brand">+ Kirim email</a>
    @endif
</div>
<x-table>
    <x-slot:head>
        <tr><th>Tanggal</th><th>Faktur</th><th>Email tujuan</th><th>Status</th><th>Catatan</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $r->tanggal->format('d/m/Y') }}</td>
            <td>{{ $nomor[$r->sales_invoice_id] ?? '—' }}</td>
            <td>{{ $r->email_tujuan }}</td>
            <td><x-ui.badge :tone="$r->status === 'terkirim' ? 'ok' : 'off'">{{ $r->status === 'terkirim' ? 'Terkirim' : 'Gagal' }}</x-ui.badge></td>
            <td>{{ $r->galat ?: $r->pesan }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada email faktur pajak.</td></tr>
    @endforelse
</x-table>
@endsection
