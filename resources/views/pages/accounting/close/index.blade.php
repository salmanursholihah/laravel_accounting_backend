@extends('layouts.app')
@section('title', 'Proses Akhir Bulan')
@section('content')
@php $bulan = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember']; @endphp
<div class="head"><h2>Proses Akhir Bulan</h2></div>
<p class="hint" style="margin-bottom:1rem">Tutup periode berurutan dari yang paling lama. Setiap penutupan menjalankan checklist ulang; pemeriksaan gagal memblokir, peringatan butuh konfirmasi.</p>
@forelse ($years as $y)
    <div class="card" style="margin-bottom:1rem">
        <div class="head" style="margin-bottom:.5rem">
            <h3 style="margin:0">Tahun buku {{ $y->tahun }} <x-ui.badge :tone="$y->status === 'closed' ? 'ok' : 'off'">{{ $y->status === 'closed' ? 'Ditutup' : 'Terbuka' }}</x-ui.badge></h3>
            <a href="{{ route('web.close.year', $y->id) }}" class="btn btn-sm">Tutup Tahun Buku</a>
        </div>
        <div class="tbl-wrap">
            <table class="tbl">
                <thead><tr><th>Periode</th><th>Rentang</th><th>Status</th><th class="r">Aksi</th></tr></thead>
                <tbody>
                    @foreach ($y->periods->sortBy('bulan') as $p)
                        <tr>
                            <td>{{ $bulan[(int) $p->bulan] ?? $p->bulan }} {{ $y->tahun }}</td>
                            <td>{{ $p->tanggal_mulai->format('d/m/Y') }} - {{ $p->tanggal_selesai->format('d/m/Y') }}</td>
                            <td><x-ui.badge :tone="$p->status === 'closed' ? 'ok' : 'off'">{{ $p->status === 'closed' ? 'Dikunci' : 'Terbuka' }}</x-ui.badge></td>
                            <td class="r"><a href="{{ route('web.close.period', $p->id) }}" class="btn btn-sm">{{ $p->status === 'closed' ? 'Riwayat' : 'Periksa' }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@empty
    <div class="card"><div class="empty">Belum ada tahun buku.</div></div>
@endforelse
@endsection
