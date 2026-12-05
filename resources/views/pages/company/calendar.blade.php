@extends('layouts.app')
@section('title', 'Kalender')
@push('styles')
<style>
    .cal{width:100%;border-collapse:collapse;table-layout:fixed}
    .cal th{font-size:12px;color:var(--mut);padding:6px;text-align:left}
    .cal td{vertical-align:top;height:92px;border:1px solid var(--ln);padding:4px 6px;background:var(--sf);overflow:hidden}
    .cal td.x{background:var(--bg)}.cal td.now{outline:2px solid var(--pri);outline-offset:-2px}
    .cal .d{font-size:12px;font-weight:700;color:var(--mut)}
    .cal .ev{display:block;font-size:11.5px;font-weight:600;border-radius:6px;padding:1px 6px;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ev.piutang{background:var(--bl);color:var(--blt)}.ev.utang{background:var(--wb);color:var(--wt)}.ev.berulang{background:var(--gb);color:var(--ink)}
    .legend{display:flex;gap:10px;flex-wrap:wrap;margin:.6rem 0}
    @media (max-width:700px){.cal td{height:64px}.cal .ev{display:none}.cal td.has{background:var(--bl)}}
</style>
@endpush
@section('content')
@php
    $nm = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
    $lead = $awal->dayOfWeekIso - 1; // Senin = 0
    $hari = $awal->daysInMonth;
    $sel = (int) ceil(($lead + $hari) / 7) * 7;
    $badge = ['piutang' => 'info', 'utang' => 'warn', 'berulang' => 'draft'];
@endphp
<div class="head">
    <h2>Kalender &middot; {{ $nm[$awal->month] }} {{ $awal->year }}</h2>
    <div class="actions">
        <a class="btn btn-sm" href="{{ route('web.company.calendar.index', ['bulan' => $prev]) }}">&laquo; Sebelumnya</a>
        <a class="btn btn-sm" href="{{ route('web.company.calendar.index') }}">Bulan ini</a>
        <a class="btn btn-sm" href="{{ route('web.company.calendar.index', ['bulan' => $next]) }}">Berikutnya &raquo;</a>
    </div>
</div>
<div class="legend">
    <x-ui.badge tone="info">Piutang jatuh tempo</x-ui.badge>
    <x-ui.badge tone="warn">Utang jatuh tempo</x-ui.badge>
    <x-ui.badge tone="draft">Transaksi berulang</x-ui.badge>
</div>
<div class="card" style="overflow-x:auto">
    <table class="cal" aria-label="Kalender {{ $nm[$awal->month] }} {{ $awal->year }}">
        <thead><tr>@foreach (['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
        @for ($i = 0; $i < $sel; $i++)
            @if ($i % 7 === 0)<tr>@endif
            @php($tgl = $i - $lead + 1)
            @if ($tgl < 1 || $tgl > $hari)
                <td class="x"></td>
            @else
                @php($key = $awal->copy()->day($tgl)->toDateString())
                @php($list = $perHari[$key] ?? collect())
                <td class="{{ $key === now()->toDateString() ? 'now' : '' }} {{ $list->isNotEmpty() ? 'has' : '' }}">
                    <span class="d">{{ $tgl }}</span>
                    @foreach ($list->take(2) as $e)<span class="ev {{ $e['jenis'] }}" title="{{ $e['judul'] }}: {{ $e['ket'] }}">{{ $e['judul'] }}</span>@endforeach
                    @if ($list->count() > 2)<span class="ev berulang">+{{ $list->count() - 2 }} lagi</span>@endif
                </td>
            @endif
            @if ($i % 7 === 6)</tr>@endif
        @endfor
        </tbody>
    </table>
</div>
<h3 style="margin:1.2rem 0 .5rem">Agenda bulan ini</h3>
<x-table>
    <x-slot:head><tr><th>Tanggal</th><th>Jenis</th><th>Keterangan</th><th class="r">Nominal</th></tr></x-slot:head>
    @forelse ($events as $e)
        <tr>
            <td>{{ \Carbon\Carbon::parse($e['tgl'])->format('d/m/Y') }}</td>
            <td><x-ui.badge :tone="$badge[$e['jenis']]">{{ $e['judul'] }}</x-ui.badge></td>
            <td>{{ $e['ket'] }}</td>
            <td class="r">{{ $e['nominal'] !== null ? 'Rp ' . number_format($e['nominal'], 0, ',', '.') : '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="4" class="empty">Tidak ada pengingat di bulan ini.</td></tr>
    @endforelse
</x-table>
@endsection
