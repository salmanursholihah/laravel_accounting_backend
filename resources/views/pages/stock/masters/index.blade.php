@extends('layouts.app')
@section('title', $screen['title'])
@section('content')
<div class="head">
    <h2>Daftar {{ strtolower($screen['title']) }}</h2>
    @if ($can['create'])
        <a href="{{ route("web.stock.{$res}.create") }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari kode / nama" :value="$filters['q']" />
        <x-form.select name="is_aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['is_aktif']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr>
            @foreach ($screen['columns'] as [$key, $label])<th>{{ $label }}</th>@endforeach
            <th>Status</th><th class="r">Aksi</th>
        </tr>
    </x-slot:head>
    @forelse ($rows as $row)
        <tr>
            @foreach ($screen['columns'] as [$key, $label])
                <td>{{ $key === 'harga_jual' ? number_format((float) $row->{$key}, 2, ',', '.') : ($row->{$key} ?: '—') }}</td>
            @endforeach
            <td><x-ui.badge :tone="$row->is_aktif ? 'ok' : 'off'">{{ $row->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route("web.stock.{$res}.edit", $row->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route("web.stock.{$res}.destroy", $row->id) }}" class="inline"
                          onsubmit="return confirm('Hapus data ini? Data yang sudah dipakai tidak bisa dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="{{ count($screen['columns']) + 2 }}" class="empty">Belum ada data.</td></tr>
    @endforelse
</x-table>

@if ($next)
    <p style="margin-top:1rem"><a class="btn" href="{{ route("web.stock.{$res}.index", array_filter(['q' => $filters['q'], 'is_aktif' => $filters['is_aktif'], 'after_id' => $next], fn ($v) => $v !== null && $v !== '')) }}">Berikutnya &rarr;</a></p>
@endif
@endsection
