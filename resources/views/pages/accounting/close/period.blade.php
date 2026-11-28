@extends('layouts.app')
@section('title', 'Proses Akhir Bulan')
@section('content')
@php
    $bulan = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
    $logLabel = ['closed' => 'Ditutup', 'warning' => 'Ditolak: butuh konfirmasi', 'failed' => 'Ditolak: ada yang gagal'];
    $open = $period->status === 'open';
@endphp
<div class="head">
    <h2>Periode {{ $bulan[(int) $period->bulan] ?? $period->bulan }} ({{ $period->tanggal_mulai->format('d/m/Y') }} - {{ $period->tanggal_selesai->format('d/m/Y') }})</h2>
    <div>
        <x-ui.badge :tone="$open ? 'off' : 'ok'">{{ $open ? 'Terbuka' : 'Dikunci' }}</x-ui.badge>
        <a href="{{ route('web.close.index') }}" class="btn btn-sm">Kembali ke daftar periode</a>
    </div>
</div>

@if ($open)
    @include('pages.accounting.close._items', ['items' => $check['items']])

    <div class="card" style="margin-top:1rem">
        @if ($isLast)
            <p>Periode terakhir tahun buku hanya ditutup lewat <b>Tutup Tahun Buku</b>, supaya jurnal penutup terbit selagi periode ini masih terbuka.</p>
        @elseif (! $check['bisa_ditutup'])
            <p>Ada pemeriksaan yang gagal. Perbaiki dulu, lalu muat ulang halaman ini.</p>
        @elseif ($canClose)
            <form method="POST" action="{{ route('web.close.close', $period->id) }}" onsubmit="return confirm('Tutup dan kunci periode ini? Posting baru di periode ini tidak akan diterima.')">
                @csrf
                @if ($check['butuh_konfirmasi'])
                    <x-form.checkbox name="konfirmasi" label="Saya mengerti ada peringatan di atas dan tetap ingin menutup periode ini" :checked="false" />
                @endif
                <div class="actions"><button type="submit" class="btn btn-brand">Tutup periode</button></div>
            </form>
        @else
            <p>Anda tidak punya hak menutup periode (hak khusus tutup_periode).</p>
        @endif
    </div>
@else
    <div class="alert alert-ok">Periode ini sudah dikunci. Membuka kembali dilakukan per tahun buku lewat Tutup Tahun Buku.</div>
@endif

<h3 style="margin:1rem 0 .5rem">Riwayat</h3>
<x-table>
    <x-slot:head>
        <tr><th>Waktu</th><th>Oleh</th><th>Hasil</th></tr>
    </x-slot:head>
    @forelse ($logs as $l)
        <tr><td>{{ $l['waktu'] }}</td><td>{{ $l['dijalankan_oleh'] ?: '—' }}</td><td>{{ $logLabel[$l['status']] ?? $l['status'] }}</td></tr>
    @empty
        <tr><td colspan="3" class="empty">Belum ada riwayat.</td></tr>
    @endforelse
</x-table>
@endsection
