@extends('layouts.app')
@section('title', 'Daftar Laporan')
@section('content')
<div class="head"><h2>Daftar Laporan</h2></div>
@forelse ($groups as $grup => $items)
    <h3 style="margin:1rem 0 .5rem">{{ $grup }}</h3>
    <div class="grid2">
        @foreach ($items as $i)
            <a href="{{ $i['url'] }}" class="card" style="display:block;text-decoration:none">
                <b>{{ $i['judul'] }}</b>
                <div class="hint">{{ $i['ket'] }}</div>
            </a>
        @endforeach
    </div>
@empty
    <div class="card"><p class="empty">Anda belum punya hak melihat laporan.</p></div>
@endforelse
@endsection
