@extends('layouts.app')
@section('title', 'Rekening Koran')
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $status = ['belum' => 'Belum cocok', 'otomatis' => 'Cocok (otomatis)', 'manual' => 'Cocok (manual)'];
@endphp
<div class="head">
    <h2>Rekening Koran {{ $st['nama_bank'] }} {{ $st['no_rekening'] }}</h2>
    <div>
        @if ($st['rekonsiliasi_id'])
            <a href="{{ route('web.cashbank.recon.show', $st['rekonsiliasi_id']) }}" class="btn btn-sm">Buka rekonsiliasi</a>
        @endif
        <a href="{{ route('web.cashbank.statements.index') }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>
<div class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <div class="field"><span class="label">Periode</span><div>{{ \Carbon\Carbon::parse($st['periode_mulai'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($st['periode_selesai'])->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">Sumber</span><div>{{ $st['sumber'] === 'impor' ? 'Impor CSV' : 'Manual' }}</div></div>
        <div class="field"><span class="label">Saldo awal</span><div>{{ $rp($st['saldo_awal']) }}</div></div>
        <div class="field"><span class="label">Saldo akhir</span><div>{{ $rp($st['saldo_akhir']) }}</div></div>
    </div>
</div>
<x-table>
    <x-slot:head>
        <tr><th>#</th><th>Tanggal</th><th>Deskripsi</th><th class="r">Debit</th><th class="r">Kredit</th><th class="r">Saldo</th><th>Status</th></tr>
    </x-slot:head>
    @foreach ($st['baris'] as $l)
        <tr>
            <td>{{ $l['line_no'] }}</td>
            <td>{{ \Carbon\Carbon::parse($l['tanggal'])->format('d/m/Y') }}</td>
            <td>{{ $l['deskripsi'] ?: '—' }}</td>
            <td class="r">{{ (float) $l['debit'] > 0 ? $rp($l['debit']) : '' }}</td>
            <td class="r">{{ (float) $l['kredit'] > 0 ? $rp($l['kredit']) : '' }}</td>
            <td class="r">{{ $l['saldo'] !== null ? $rp($l['saldo']) : '' }}</td>
            <td>{{ $status[$l['status_cocok']] ?? $l['status_cocok'] }}</td>
        </tr>
    @endforeach
</x-table>
@if ($canDelete)
    <form method="POST" action="{{ route('web.cashbank.statements.destroy', $st['id']) }}" style="margin-top:1rem" onsubmit="return confirm('Hapus rekening koran ini beserta semua barisnya?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">Hapus rekening koran</button>
    </form>
@endif
@endsection
