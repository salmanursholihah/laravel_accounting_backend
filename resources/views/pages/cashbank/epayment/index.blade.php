@extends('layouts.app')
@section('title', 'SmartLink e-Payment')
@section('content')
<div class="head"><h2>SmartLink e-Payment (Midtrans)</h2></div>

@if ($config !== null)
<form method="POST" class="card" action="{{ route('web.cashbank.epayment.config') }}" style="margin-bottom:1rem">
    @csrf
    @method('PUT')
    @include('pages.partials._form_errors')
    <h3 style="margin:0 0 .75rem;font-size:.95rem">Konfigurasi</h3>
    @unless ($canConfigure)
        <p class="hint">Anda hanya bisa melihat konfigurasi.</p>
    @endunless
    <div class="grid2">
        <x-form.select name="mode" label="Mode" :options="['sandbox' => 'Sandbox (uji coba)', 'live' => 'Live']" :value="$config['mode']" />
        <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" :value="$config['status']" />
        <x-form.select name="bank_account_id" label="Rekening penerima" :options="$banks" :value="$config['bank_account_id']" placeholder="— Pilih rekening —"
            hint="Penerimaan Penjualan otomatis dicatat ke rekening ini saat pembayaran lunas." />
    </div>
    <div class="grid2">
        <x-form.input name="server_key" label="Server key" type="password" autocomplete="off"
            :hint="$config['server_key'] ? 'Tersimpan: ' . $config['server_key'] . '. Kosongkan untuk tidak mengubah.' : 'Belum diisi. Wajib untuk mengaktifkan.'" />
        <x-form.input name="client_key" label="Client key" type="password" autocomplete="off"
            :hint="$config['client_key'] ? 'Tersimpan: ' . $config['client_key'] . '. Kosongkan untuk tidak mengubah.' : 'Belum diisi.'" />
    </div>
    <div class="field">
        <span class="label">URL notifikasi</span>
        <div><code>{{ $webhookUrl }}</code></div>
        <p class="hint">Daftarkan sebagai Payment Notification URL di dashboard Midtrans.</p>
    </div>
    @if ($canConfigure)
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan</button></div>
    @endif
</form>
@endif

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="status" label="Status transaksi" :options="$statusLabels" :value="$filterStatus" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Order</th><th>Faktur</th><th class="r">Nominal</th><th>Status</th><th>Metode</th><th>Keterangan</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        <tr>
            <td>{{ $t->order_id }}<span class="hint">{{ \Carbon\Carbon::parse($t->created_at)->format('d/m/Y H:i') }}</span></td>
            <td>{{ $t->faktur ?: '—' }}</td>
            <td class="r">{{ number_format((float) $t->nominal, 2, ',', '.') }}</td>
            <td><x-ui.badge :tone="$t->status === 'paid' ? 'ok' : 'off'">{{ $statusLabels[$t->status] ?? $t->status }}</x-ui.badge></td>
            <td>{{ $t->metode ?: '—' }}</td>
            <td>{{ $t->error ?: ($t->sales_receipt_id ? 'Penerimaan #' . $t->sales_receipt_id : '—') }}</td>
            <td class="r">
                @if ($canSync && in_array($t->status, ['pending', 'perlu_tinjauan'], true))
                    <form method="POST" action="{{ route('web.cashbank.epayment.sync', $t->id) }}" class="inline">
                        @csrf
                        <button type="submit" class="btn btn-sm">Sinkronkan</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada transaksi link pembayaran. Link dibuat dari Faktur Penjualan.</td></tr>
    @endforelse
</x-table>
@endsection
