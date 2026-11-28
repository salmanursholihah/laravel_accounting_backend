@extends('layouts.app')
@section('title', 'Kotak Persetujuan')
@section('content')
@include('pages.approvals._style')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $tgl = fn ($v) => \App\Support\Web\Fmt::tgl($v);
    $stLabel = ['pending' => ['&#9719;', 'Menunggu'], 'approved' => ['&#10003;', 'Disetujui'], 'rejected' => ['&#10007;', 'Ditolak'], 'cancelled' => ['&#8856;', 'Dibatalkan']];
    $kosong = [
        'waiting' => ['Tidak ada pengajuan yang menunggu persetujuan Anda.', 'Buka Faktur Penjualan', route('web.trade.sales_invoice.index')],
        'mine' => ['Anda belum mengajukan dokumen untuk disetujui.', 'Ke Beranda', route('web.dashboard')],
        'history' => ['Belum ada pengajuan yang diputuskan.', 'Ke Beranda', route('web.dashboard')],
    ];
@endphp
<div class="head"><h2>Kotak Persetujuan</h2></div>
@if ($galat)<div class="alert alert-err" role="alert">{{ $galat }}</div>@endif
<nav class="ap-tabs" aria-label="Pilih kotak">
    @foreach ($tabs as $k => $l)
        <a href="{{ route('web.approvals.index', ['tab' => $k]) }}" @if ($k === $tab) aria-current="page" @endif>{{ $l }}@if ($k === 'waiting' && $menunggu > 0)<span class="ap-n" aria-label="{{ $menunggu }} menunggu">{{ $menunggu > 99 ? '99+' : $menunggu }}</span>@endif</a>
    @endforeach
</nav>

@if (count($rows) === 0)
    <div class="card">
        <p class="empty">{{ $kosong[$tab][0] }}</p>
        <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ $kosong[$tab][2] }}">{{ $kosong[$tab][1] }}</a></div>
    </div>
@else
    <x-table>
        <x-slot:head><tr><th>Dokumen</th><th>Aksi</th><th class="r">Nominal</th><th>Pengaju</th><th>Diajukan</th><th>Status</th><th>Tindakan</th></tr></x-slot:head>
        @foreach ($rows as $r)
            @php
                $bag = 'tolak' . $r['id'];
                $adaGalat = $errors->getBag($bag)->has('alasan');
            @endphp
            <tr>
                <td>
                    <b>{{ $r['jenis'] }}</b>
                    @if ($r['dokumen_ada'])
                        <span class="ap-sub">@if ($r['tautan'])<a href="{{ $r['tautan'] }}">{{ $r['nomor'] ?? 'Draft' }}</a>@else{{ $r['nomor'] ?? 'Draft' }}@endif @if ($r['tanggal'])&middot; {{ $tgl($r['tanggal']) }}@endif</span>
                    @else
                        <span class="ap-sub">Dokumen tidak ditemukan</span>
                    @endif
                </td>
                <td>
                    <span class="ap-aksi">{{ $r['aksi'] === 'void' ? 'Void' : 'Posting' }}</span>
                    @if ($r['alasan'])<span class="ap-sub">Alasan: {{ $r['alasan'] }}</span>@endif
                </td>
                <td class="r">{{ $r['nominal'] === null ? '-' : $rp($r['nominal']) }}</td>
                <td>{{ $r['pengaju'] }}@if ($r['role_penyetuju'])<span class="ap-sub">Penyetuju: {{ $r['role_penyetuju'] }}</span>@endif</td>
                <td>{{ $tgl($r['diajukan']) }}</td>
                <td>
                    <span class="ap-st {{ $r['status'] }}"><span aria-hidden="true">{!! $stLabel[$r['status']][0] !!}</span>{{ $stLabel[$r['status']][1] }}</span>
                    @if ($r['diputuskan'])<span class="ap-sub">{{ $tgl($r['diputuskan']) }}@if ($r['penyetuju']) oleh {{ $r['penyetuju'] }}@endif</span>@endif
                    @if ($r['alasan_tolak'])<span class="ap-sub">{{ $r['alasan_tolak'] }}</span>@endif
                </td>
                <td>
                    <div class="ap-act">
                        @if ($r['boleh_putuskan'])
                            <form method="POST" action="{{ route('web.approvals.approve', $r['id']) }}" onsubmit="return confirm('{{ $r['aksi'] === 'void' ? 'Setujui dan Void dokumen ini?' : 'Setujui dan posting dokumen ini?' }}')">
                                @csrf<input type="hidden" name="tab" value="{{ $tab }}">
                                <button type="submit" class="btn btn-brand btn-sm">{{ $r['aksi'] === 'void' ? 'Setujui Void' : 'Setujui' }}</button>
                            </form>
                            <details @if ($adaGalat) open @endif>
                                <summary class="btn btn-danger btn-sm">Tolak</summary>
                                <form method="POST" action="{{ route('web.approvals.reject', $r['id']) }}">
                                    @csrf<input type="hidden" name="tab" value="{{ $tab }}">
                                    <label class="label" for="alasan-{{ $r['id'] }}">Alasan penolakan (wajib)</label>
                                    <textarea id="alasan-{{ $r['id'] }}" name="alasan" rows="2" maxlength="400" required class="input @if ($adaGalat) is-invalid @endif">{{ $adaGalat ? old('alasan') : '' }}</textarea>
                                    @if ($adaGalat)<p class="err">{{ $errors->getBag($bag)->first('alasan') }}</p>@endif
                                    <button type="submit" class="btn btn-danger btn-sm">Kirim penolakan</button>
                                </form>
                            </details>
                        @elseif ($r['status'] === 'pending' && $r['pembuat_saya'] && ! $r['pengaju_saya'])
                            <span class="ap-note">Anda pembuat dokumen ini, jadi tidak bisa menyetujuinya.</span>
                        @endif
                        @if ($r['boleh_tarik'])
                            <form method="POST" action="{{ route('web.approvals.cancel', $r['id']) }}">
                                @csrf<input type="hidden" name="tab" value="{{ $tab }}">
                                <button type="submit" class="btn btn-sm">Tarik kembali</button>
                            </form>
                        @endif
                        @if ($r['status'] === 'pending' && ! $r['boleh_putuskan'] && ! $r['boleh_tarik'] && ! $r['pembuat_saya'])
                            <span class="ap-note">Menunggu {{ $r['role_penyetuju'] ?? 'penyetuju' }}.</span>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>
    @if ($berikutnya)
        <p style="margin-top:.8rem"><a class="btn btn-sm" href="{{ route('web.approvals.index', ['tab' => $tab, 'sebelum' => $berikutnya]) }}">Muat yang lebih lama</a></p>
    @endif
@endif
@endsection
