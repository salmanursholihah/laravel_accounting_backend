@extends('layouts.app')
@section('title', 'Monitor Anggaran')
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head"><h2>Monitor Anggaran @if ($divisiDipilih)<x-ui.badge tone="info">Divisi {{ $divisiDipilih->kode }} - {{ $divisiDipilih->nama }}</x-ui.badge>@endif</h2></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="tahun" label="Tahun" type="number" min="2000" max="2100" step="1" :value="$f['tahun']" />
        <x-form.select name="divisi" label="Divisi" :options="$divisiOptions" :value="$f['divisi']" placeholder="Semua divisi" />
        <x-form.select name="nama" label="Anggaran" :options="$namaOptions" :value="$f['nama']" placeholder="Semua anggaran" />
        <x-form.select name="dari" label="Dari bulan" :options="$bulan" :value="$f['dari']" />
        <x-form.select name="sampai" label="Sampai bulan" :options="$bulan" :value="$f['sampai']" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button><a href="{{ route('web.ledger.budget-monitor') }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head>
        <tr><th>Akun</th><th class="r">Anggaran</th><th class="r">Realisasi</th><th class="r">Sisa (selisih)</th><th class="r">Terpakai</th>@if ($adaLuar)<th class="r">Di luar RAB</th>@endif<th>Status</th>@if ($adaPengajuan)<th class="r">RAB menunggu</th><th class="r">Jika disetujui</th>@endif</tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $r['kode'] }} - {{ $r['nama'] }}</td>
            <td class="r">{{ $rp($r['anggaran']) }}</td>
            <td class="r">{{ $rp($r['realisasi']) }}</td>
            <td class="r">{{ $rp($r['selisih']) }}</td>
            <td class="r">{{ $r['persen'] === null ? '—' : number_format($r['persen'], 2, ',', '.') . '%' }}</td>
            @if ($adaLuar)<td class="r">{{ $r['luar'] !== null ? $rp($r['luar']) : '—' }}</td>@endif
            <td><x-ui.badge :tone="$r['status'][0]">{{ $r['status'][1] }}</x-ui.badge></td>
            @if ($adaPengajuan)
                <td class="r">
                    @if ($r['pengajuan'] !== null)
                        {{ ((float) $r['pengajuan'] > 0 ? '+' : '') . $rp($r['pengajuan']) }}
                        <span class="hint" style="display:block;margin:0">{{ implode(', ', $r['pengajuan_rab']) }}</span>
                    @else — @endif
                </td>
                <td class="r">{{ $r['proyeksi'] !== null ? $rp($r['proyeksi']) : '—' }}</td>
            @endif
        </tr>
    @empty
        <tr><td colspan="{{ 6 + ($adaLuar ? 1 : 0) + ($adaPengajuan ? 2 : 0) }}" class="empty">Belum ada anggaran aktif untuk filter ini.</td></tr>
    @endforelse
</x-table>
<p class="hint">Realisasi dihitung dari semua jurnal pada bulan kalender yang dipilih. Sisa (selisih) = anggaran - realisasi.</p>
<p class="hint">Status akun biaya: Aman di bawah 90%, Hampir habis 90-100%, Melebihi di atas 100%. Akun pendapatan: Tercapai bila realisasi mencapai 100% anggaran.</p>
<p class="hint">Filter Divisi menampilkan anggaran hasil RAB Bulanan divisi itu dan mengalahkan filter Anggaran. Mengganti nama divisi memutus kaitan ke anggaran lama yang sudah terbentuk.</p>
@if ($adaLuar)
    <p class="hint">Di luar RAB = bagian anggaran dari item RAB Bulanan yang sudah disetujui tetapi tidak ada di RAB Tahunan. Angkanya sudah termasuk di kolom Anggaran; kolom ini hanya menandai porsinya.</p>
@endif
@if ($adaPengajuan)
    <p class="hint">Untuk RAB Bulanan yang menunggu, nominal itemnya ditambahkan ke anggaran bulan itu (bukan mengganti).</p>
    <p class="hint">Kolom RAB menunggu hanya informasi: selisih nominal RAB yang belum disetujui terhadap anggaran aktif saat ini (kunci sama = diganti, kunci baru = ditambah). Angka Anggaran, Realisasi, dan Sisa belum berubah sampai RAB disetujui final. Bila beberapa RAB menyentuh baris yang sama, RAB terbaru yang dihitung.</p>
@endif
@endsection
