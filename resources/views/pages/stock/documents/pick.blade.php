@extends('layouts.app')
@section('title', 'Buat ' . $s['judul'])
@section('content')
<form method="GET" action="{{ route("web.stockdoc.{$doc}.create") }}" class="card">
    <h3 style="margin-bottom:.5rem">Langkah 1: pilih {{ $s['source']['label'] }}</h3>
    <p class="hint" style="margin-bottom:1rem">
        {{ $s['judul'] }} dibuat dari {{ $s['source']['label'] }} yang masih berjalan. Setelah dipilih, semua barang yang dicatat saat perintah dibuat
        ditampilkan beserta qty sistemnya, dan Anda mengisi qty fisik hasil hitungan.
    </p>
    @if ($options === [])
        <p class="empty">Belum ada {{ $s['source']['label'] }} yang berjalan. Buat perintahnya dulu.</p>
    @else
        <x-form.select name="perintah" :label="$s['source']['label']" :options="$options" placeholder="— Pilih perintah —" />
        <div class="actions">
            <button type="submit" class="btn btn-brand">Lanjut</button>
            <a href="{{ route("web.stockdoc.{$doc}.index") }}" class="btn">Batal</a>
        </div>
    @endif
</form>
@endsection
