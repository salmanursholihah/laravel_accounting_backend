@extends('layouts.app')
@section('title', 'Buat ' . $s['judul'])
@section('content')
<form method="GET" action="{{ route("web.trade.{$doc}.create") }}" class="card">
    <h3 style="margin-bottom:.5rem">Langkah 1: pilih {{ $s['source']['label'] }}</h3>
    <p class="hint" style="margin-bottom:1rem">
        {{ $s['judul'] }} dibuat dari {{ $s['source']['label'] }}. Setelah dipilih, baris yang masih bisa diproses ditampilkan dan Anda mengisi qty-nya.
    </p>
    @if ($options === [])
        <p class="empty">Belum ada {{ $s['source']['label'] }} yang bisa dipakai
            ({{ $s['source']['statuses'] === ['posted'] ? 'harus berstatus Diposting' : 'harus berstatus Open atau Sebagian' }}).</p>
    @else
        <x-form.select name="sumber" :label="$s['source']['label']" :options="$options" placeholder="— Pilih dokumen —" />
        <div class="actions">
            <button type="submit" class="btn btn-brand">Lanjut</button>
            <a href="{{ route("web.trade.{$doc}.index") }}" class="btn">Batal</a>
        </div>
    @endif
</form>
@endsection
