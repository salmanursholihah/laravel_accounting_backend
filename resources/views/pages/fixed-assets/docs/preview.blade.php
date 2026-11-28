@extends('layouts.app')
@section('title', 'Pratinjau ' . $s['judul'])
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head">
    <h2>Pratinjau {{ $s['judul'] }}</h2>
    <a href="javascript:history.back()" class="btn">Kembali ke form</a>
</div>
@if ($error)
    <div class="alert alert-err">{{ $error }}</div>
@else
    <div class="card" style="margin-bottom:1rem">
        <div class="grid2">
            <div class="field"><span class="label">Aset</span><div>{{ $assetNames[$result['asset_id']] ?? ('#' . $result['asset_id']) }}</div></div>
            <div class="field"><span class="label">Tanggal</span><div>{{ \Carbon\Carbon::parse($result['tanggal'])->format('d/m/Y') }}</div></div>
            @foreach ($result as $k => $v)
                @continue(in_array($k, ['asset_id', 'tanggal', 'jurnal'], true) || ! is_scalar($v) && $v !== null)
                <div class="field">
                    <span class="label">{{ ucfirst(str_replace('_', ' ', $k)) }}</span>
                    <div>{{ $v === null ? '—' : (is_numeric($v) && str_contains((string) $v, '.') ? $rp($v) : $v) }}</div>
                </div>
            @endforeach
        </div>
    </div>
    <h3 style="margin:1rem 0 .5rem">Jurnal</h3>
    <x-table>
        <x-slot:head>
            <tr><th>Akun</th><th class="r">Debit</th><th class="r">Kredit</th></tr>
        </x-slot:head>
        @forelse ($result['jurnal'] as $b)
            <tr>
                <td>{{ $b['kode'] }} - {{ $b['nama'] }}</td>
                <td class="r">{{ $b['sisi'] === 'D' ? $rp($b['jumlah']) : '' }}</td>
                <td class="r">{{ $b['sisi'] === 'K' ? $rp($b['jumlah']) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="3" class="empty">Tidak ada jurnal (hanya koreksi data aset).</td></tr>
        @endforelse
    </x-table>
    <p class="hint">Pratinjau tidak menyimpan apa pun. Angka dihitung ulang saat Posting.</p>
@endif
@endsection
