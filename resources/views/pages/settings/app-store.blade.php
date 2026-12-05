@extends('layouts.app')
@section('title', 'Toko Aplikasi')
@section('content')
<div class="head">
    <h2>Toko Aplikasi</h2>
</div>
<p class="hint" style="margin-bottom:1rem">Layanan tambahan yang tersedia untuk perusahaan ini. Pilih satu untuk membuka halaman pengaturannya.</p>

@forelse ($groups as $grup => $items)
    <h3 style="margin:1rem 0 .5rem">{{ $grup }}</h3>
    <div class="grid2">
        @foreach ($items as $i)
            <div class="card">
                <p><strong>{{ $i['nama'] }}</strong> <x-ui.badge :tone="$i['tone']">{{ $i['status'] }}</x-ui.badge></p>
                <p>{{ $i['deskripsi'] }}</p>
                @if (! empty($i['harga']))<p class="hint">{{ $i['harga'] }}</p>@endif
                <div class="actions"><a href="{{ route($i['route']) }}" class="btn">Buka</a></div>
            </div>
        @endforeach
    </div>
@empty
    <p class="empty">Tidak ada layanan yang tersedia untuk hak akses Anda.</p>
@endforelse
@endsection
