@extends('layouts.app')
@section('title', 'Rekap RAB Tahunan')
@section('content')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $q = array_filter(['tahun' => $tahun, 'divisi' => $divisi]);
@endphp
<div class="head">
    <h2>Rekap RAB Tahunan {{ $tahun }}</h2>
    @if ($bisaCetak)
        <div>
            <a class="btn btn-sm" href="{{ route('web.ledger.budget-recap.excel', $q) }}">Unduh Excel</a>
            <a class="btn btn-sm" href="{{ route('web.ledger.budget-recap.pdf', $q) }}" target="_blank" rel="noopener">Cetak PDF</a>
        </div>
    @endif
</div>

<form method="get" action="{{ route('web.ledger.budget-recap.index') }}" class="card" style="margin-bottom:1rem">
    <label>Tahun anggaran
        <select name="tahun">
            @foreach ($tahunOpsi as $t)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endforeach
        </select>
    </label>
    @if ($divisiOpsi->count() > 1)
        <label>Divisi
            <select name="divisi">
                <option value="">Semua divisi</option>
                @foreach ($divisiOpsi as $d)<option value="{{ $d->id }}" @selected($d->id === $divisi)>{{ $d->kode }} - {{ $d->nama }}</option>@endforeach
            </select>
        </label>
    @endif
    <button class="btn btn-brand" type="submit">Tampilkan</button>
</form>

<p class="muted">Hanya RAB Tahunan yang sudah disetujui final dan belum digantikan revisi. {{ $r['n_final'] }} dari {{ $r['n_divisi'] }} divisi aktif sudah final.@unless ($lintas) Anda hanya melihat divisi Anda sendiri.@endunless</p>

@if ($r['deadline'])
    <p class="muted">Penutupan usulan {{ $tahun }}: @if ($r['deadline']['buka']) buka {{ $r['deadline']['buka'] }}, @endif tutup {{ $r['deadline']['tutup'] }} — {{ $r['deadline']['lewat'] ? 'sudah lewat' : 'masih berjalan' }}.</p>
@endif

@if ($r['n_divisi'] === 0 && $divisiOpsi->isEmpty())
    <div class="card"><p class="empty">Akun Anda belum tertaut ke divisi, jadi belum ada rekap yang bisa ditampilkan. Minta Admin menautkannya di Pengaturan &gt; Divisi.</p></div>
@else
    <h3>Per divisi</h3>
    @if (empty($r['divisi']))
        <div class="card"><p class="empty">Belum ada RAB Tahunan final untuk tahun {{ $tahun }}.</p></div>
    @else
        <x-table>
            <x-slot:head><tr><th>Divisi</th><th>Nomor RAB</th><th class="r">Item</th><th class="r">Subtotal</th><th class="r">Cadangan</th><th class="r">Total</th></tr></x-slot:head>
            @foreach ($r['divisi'] as $d)
                <tr>
                    <td><b>{{ $d['kode'] }}</b> - {{ $d['nama'] }}</td>
                    <td><a href="{{ route('web.ledger.budget-requests.show', $d['request_id']) }}">{{ $d['nomor'] ?? '—' }}</a>@if ($d['revisi_ke'] > 0) <span class="muted">(revisi {{ $d['revisi_ke'] }})</span>@endif</td>
                    <td class="r">{{ $d['item'] }}</td>
                    <td class="r">{{ $rp($d['subtotal']) }}</td>
                    <td class="r">{{ $rp($d['cadangan']) }} <span class="muted">({{ rtrim(rtrim($d['persen'], '0'), '.') ?: '0' }}%)</span></td>
                    <td class="r"><b>{{ $rp($d['grand']) }}</b></td>
                </tr>
            @endforeach
            <tr><td colspan="3"><b>TOTAL</b></td><td class="r"><b>{{ $rp($r['total']['subtotal']) }}</b></td><td class="r"><b>{{ $rp($r['total']['cadangan']) }}</b></td><td class="r"><b>{{ $rp($r['total']['grand']) }}</b></td></tr>
        </x-table>

        <h3 style="margin-top:1.4rem">Per kategori</h3>
        <x-table>
            <x-slot:head><tr><th>Kategori</th><th class="r">Item</th><th class="r">Subtotal (tanpa cadangan)</th></tr></x-slot:head>
            @foreach ($r['kategori'] as $k)
                <tr><td>{{ $k['kategori'] }}</td><td class="r">{{ $k['item'] }}</td><td class="r">{{ $rp($k['subtotal']) }}</td></tr>
            @endforeach
        </x-table>

        <h3 style="margin-top:1.4rem">Per bulan rencana</h3>
        <p class="muted">Nilai item menurut bulan rencana (tanpa cadangan). Item tanpa bulan masuk kolom "Tanpa bulan".</p>
        <div style="overflow-x:auto">
            <x-table>
                <x-slot:head><tr><th>Divisi</th>@foreach ($bulan as $nm)<th class="r">{{ $nm }}</th>@endforeach<th class="r">Tanpa bulan</th><th class="r">Total</th></tr></x-slot:head>
                @foreach ($r['bulan'] as $b)
                    <tr>
                        <td>{{ $b['kode'] }}</td>
                        @for ($m = 1; $m <= 12; $m++)<td class="r">{{ bccomp($b['nilai'][$m], '0', 4) === 0 ? '—' : $rp($b['nilai'][$m]) }}</td>@endfor
                        <td class="r">{{ bccomp($b['nilai'][0], '0', 4) === 0 ? '—' : $rp($b['nilai'][0]) }}</td>
                        <td class="r"><b>{{ $rp($b['total']) }}</b></td>
                    </tr>
                @endforeach
                <tr>
                    <td><b>TOTAL</b></td>
                    @for ($m = 1; $m <= 12; $m++)<td class="r"><b>{{ bccomp($r['total_bulan'][$m], '0', 4) === 0 ? '—' : $rp($r['total_bulan'][$m]) }}</b></td>@endfor
                    <td class="r"><b>{{ bccomp($r['total_bulan'][0], '0', 4) === 0 ? '—' : $rp($r['total_bulan'][0]) }}</b></td>
                    <td class="r"><b>{{ $rp($r['total']['subtotal']) }}</b></td>
                </tr>
            </x-table>
        </div>
    @endif

    <h3 style="margin-top:1.4rem">Divisi yang belum punya RAB Tahunan final</h3>
    @if (empty($r['belum']))
        <div class="card"><p class="empty">Semua divisi aktif dalam cakupan ini sudah punya RAB Tahunan final.</p></div>
    @else
        <x-table>
            <x-slot:head><tr><th>Divisi</th><th>Status</th><th>Nomor</th><th>Tenggat usulan</th></tr></x-slot:head>
            @foreach ($r['belum'] as $b)
                <tr><td><b>{{ $b['kode'] }}</b> - {{ $b['nama'] }}</td><td><x-ui.badge :tone="$b['status'] === 'kosong' ? 'off' : ($b['status'] === 'ditolak' ? 'bad' : 'warn')">{{ $b['label'] }}</x-ui.badge></td><td>{{ $b['nomor'] ?? '—' }}</td><td>{{ $b['tenggat'] }}@if ($b['terlambat']) <x-ui.badge tone="bad">Terlambat</x-ui.badge>@elseif ($b['dibuka_sampai']) <x-ui.badge tone="warn">Dibuka kembali</x-ui.badge>@endif</td></tr>
            @endforeach
        </x-table>
    @endif
@endif
@endsection
