@extends('superadmin.layout')
@section('title', 'Halaman depan')
@section('content')
@php $urut = collect(\App\Services\Platform\Landing\LandingContent::ORDERABLE)->sortBy(fn ($k) => $all[$k]['urutan'])->values(); @endphp
<p class="hint">Atur isi landing page tanpa deploy. Perubahan langsung tampil di halaman depan. Hero selalu di atas dan ajakan penutup selalu di bawah; bagian di antaranya bisa diurutkan dan dinonaktifkan. Setiap perubahan tercatat di log platform.</p>
<p><a class="btn btn-brand" href="{{ route('landing', ['pratinjau' => 1]) }}" target="_blank" rel="noopener">Lihat halaman depan &nearr;</a></p>

<h3>Pengaturan & bagian tetap</h3>
<x-table>
    <x-slot:head><tr><th>Bagian</th><th>Status</th><th>Terakhir diubah</th><th></th></tr></x-slot:head>
    @foreach (['umum', 'hero', 'cta'] as $k)
        <tr><td><b>{{ $schema[$k]['label'] }}</b><br><small>{{ $schema[$k]['hint'] }}</small></td>
            <td>{{ $schema[$k]['toggle'] ? ($all[$k]['aktif'] ? 'tampil' : 'tersembunyi') : 'selalu aktif' }}</td>
            <td>{{ $all[$k]['diubah'] ?? 'bawaan' }}</td>
            <td><a class="btn btn-sm" href="{{ route('sa.landing.edit', $k) }}">Ubah</a></td></tr>
    @endforeach
</x-table>

<h3>Bagian tengah (bisa diurutkan)</h3>
<form method="POST" action="{{ route('sa.landing.order') }}">@csrf
<x-table>
    <x-slot:head><tr><th style="width:90px">Urutan</th><th>Bagian</th><th>Status</th><th>Terakhir diubah</th><th></th></tr></x-slot:head>
    @foreach ($urut as $k)
        <tr>
            <td><input class="input" type="number" min="0" max="99" name="urutan[{{ $k }}]" value="{{ $all[$k]['urutan'] }}" style="width:70px"></td>
            <td><b>{{ $schema[$k]['label'] }}</b>@if ($schema[$k]['hint'])<br><small>{{ $schema[$k]['hint'] }}</small>@endif</td>
            <td>{{ $all[$k]['aktif'] ? 'tampil' : 'tersembunyi' }}</td>
            <td>{{ $all[$k]['diubah'] ?? 'bawaan' }}</td>
            <td><a class="btn btn-sm" href="{{ route('sa.landing.edit', $k) }}">Ubah</a></td>
        </tr>
    @endforeach
</x-table>
<button class="btn btn-brand" type="submit">Simpan urutan</button> <small>Angka lebih kecil tampil lebih atas.</small>
</form>
@error('form')<p class="err">{{ $message }}</p>@enderror
@endsection
