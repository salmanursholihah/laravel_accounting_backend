@extends('layouts.app')
@section('title', 'Tutup Tahun Buku')
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $closed = $fy->status === 'closed';
    $laba = (string) data_get($preview, 'penutup.laba_bersih', '0');
@endphp
<div class="head">
    <h2>Tutup Tahun Buku {{ $fy->tahun }}</h2>
    <div>
        <x-ui.badge :tone="$closed ? 'ok' : 'off'">{{ $closed ? 'Ditutup' : 'Terbuka' }}</x-ui.badge>
        <a href="{{ route('web.close.index') }}" class="btn btn-sm">Kembali ke daftar periode</a>
    </div>
</div>

@if (! $closed)
    @include('pages.accounting.close._items', ['items' => $preview['items'] ?? []])
@endif

<div class="card" style="margin-top:1rem">
    <div class="grid2">
        <div class="field"><span class="label">{{ (float) $laba >= 0 ? 'Laba bersih tahun berjalan' : 'Rugi bersih tahun berjalan' }}</span><div><b>{{ $rp(abs((float) $laba)) }}</b></div></div>
        <div class="field"><span class="label">Akun laba rugi yang ditutup</span><div>{{ data_get($preview, 'penutup.jumlah_akun', 0) }}</div></div>
        <div class="field"><span class="label">Baris jurnal penutup</span><div>{{ data_get($preview, 'penutup.jumlah_baris_jurnal', 0) }}</div></div>
    </div>
    <p class="hint">Jurnal penutup memindahkan saldo akun laba rugi ke laba ditahan. Akun neraca tidak disentuh.</p>

    @if (! $closed)
        @if (! ($preview['bisa_ditutup'] ?? false))
            <p>Ada pemeriksaan yang gagal. Perbaiki dulu (mis. tutup semua periode sebelum periode terakhir), lalu muat ulang halaman ini.</p>
        @elseif ($canClose)
            <form method="POST" action="{{ route('web.close.year.close', $fy->id) }}" onsubmit="return confirm('Tutup tahun buku {{ $fy->tahun }}? Jurnal penutup akan diterbitkan dan semua periode dikunci.')">
                @csrf
                @if ($preview['butuh_konfirmasi'] ?? false)
                    <x-form.checkbox name="konfirmasi" label="Saya mengerti ada peringatan di atas dan tetap ingin menutup tahun buku" :checked="false" />
                @endif
                <div class="actions"><button type="submit" class="btn btn-brand">Tutup tahun buku</button></div>
            </form>
        @else
            <p>Anda tidak punya hak menutup periode (hak khusus tutup_periode).</p>
        @endif
    @elseif ($canReopen)
        <form method="POST" action="{{ route('web.close.year.reopen', $fy->id) }}" onsubmit="return confirm('Buka kembali tahun buku ini? Jurnal penutup akan dibalik.')">
            @csrf
            <x-form.input name="alasan" label="Alasan membuka kembali" maxlength="400" :value="null" />
            <div class="actions"><button type="submit" class="btn btn-danger">Buka kembali tahun buku</button></div>
        </form>
    @endif
</div>
@endsection
