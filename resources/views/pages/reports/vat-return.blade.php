@extends('layouts.app')
@section('title', 'SPT PPN / PPnBM')
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head"><h2>SPT PPN / PPnBM</h2></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="masa" label="Masa pajak (YYYY-MM)" :value="$masa" maxlength="7" hint="Contoh: 2026-11" />
        <x-form.checkbox name="rinci" label="Tampilkan rincian per jurnal" :checked="$rinci" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
@foreach ($data['peringatan'] as $w)<div class="card"><p>⚠ {{ $w }}</p></div>@endforeach
<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">DPP penjualan</span><div>{{ $rp($data['penjualan']['dpp']) }}</div></div>
        <div class="field"><span class="label">PPN Keluaran</span><div>{{ $rp($data['penjualan']['ppn_keluaran']) }}</div></div>
        <div class="field"><span class="label">DPP pembelian</span><div>{{ $rp($data['pembelian']['dpp']) }}</div></div>
        <div class="field"><span class="label">PPN Masukan</span><div>{{ $rp($data['pembelian']['ppn_masukan']) }}</div></div>
        <div class="field"><span class="label">PPnBM penjualan</span><div>{{ $rp($data['ppnbm_penjualan']) }}</div></div>
        <div class="field"><span class="label">{{ $data['keterangan_hasil'] }}</span><div><b>{{ $rp(abs((float) $data['ppn_kurang_lebih_bayar'])) }}</b></div></div>
    </div>
    <p class="hint">{{ $data['catatan'] }} Ini rekap pendukung, bukan SPT final dan bukan e-Faktur.</p>
</div>
@if ($rinci && isset($data['rincian']))
    @foreach (['ppn_keluaran' => 'Rincian PPN Keluaran', 'ppn_masukan' => 'Rincian PPN Masukan'] as $k => $judul)
        <h3 style="margin:1rem 0 .5rem">{{ $judul }}</h3>
        <x-table>
            <x-slot:head><tr><th>Tanggal</th><th>Jurnal</th><th class="r">Jumlah</th></tr></x-slot:head>
            @forelse ($data['rincian'][$k] as $r)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($r['tanggal'])->format('d/m/Y') }}</td>
                    <td><a href="{{ route('web.ledger.journals.show', $r['journal_id']) }}">{{ $r['nomor'] }}</a></td>
                    <td class="r">{{ $rp($r['jumlah']) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty">Tidak ada jurnal.</td></tr>
            @endforelse
        </x-table>
    @endforeach
@endif
@endsection
