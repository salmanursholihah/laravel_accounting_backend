@extends('layouts.app')
@section('title', 'Aset per Lokasi')
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head"><h2>Aset per Lokasi</h2></div>
<x-table>
    <x-slot:head>
        <tr><th>Lokasi</th><th>Kode</th><th class="r">Jumlah aset</th><th class="r">Harga perolehan</th><th class="r">Nilai buku</th></tr>
    </x-slot:head>
    @forelse ($data['data'] as $r)
        <tr>
            <td>{{ $r['lokasi'] }}</td>
            <td>{{ $r['kode'] ?? '—' }}</td>
            <td class="r">{{ $r['jumlah_aset'] }}</td>
            <td class="r">{{ $rp($r['harga_perolehan']) }}</td>
            <td class="r">{{ $rp($r['nilai_buku']) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada aset aktif.</td></tr>
    @endforelse
    @if (count($data['data']))
        <tr>
            <td colspan="2"><b>Total</b></td>
            <td class="r"><b>{{ $data['total']['jumlah_aset'] }}</b></td>
            <td class="r"><b>{{ $rp($data['total']['harga_perolehan']) }}</b></td>
            <td class="r"><b>{{ $rp($data['total']['nilai_buku']) }}</b></td>
        </tr>
    @endif
</x-table>
<p class="hint">Hanya aset berstatus aktif. Angka per lokasi langsung, tanpa dijumlahkan ke lokasi induk. Nilai buku = harga perolehan dikurangi akumulasi penyusutan komersial terakhir.</p>
@endsection
