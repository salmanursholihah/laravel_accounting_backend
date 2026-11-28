@extends('layouts.app')
@section('title', 'Aset Tetap')
@section('content')
<div class="head">
    <h2>Daftar aset tetap</h2>
    @if ($can['create'])
        <a href="{{ route('web.fixed-assets.assets.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari kode / nama" :value="$filters['q'] ?? null" />
        <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'dilepas' => 'Dilepas']" :value="$filters['status'] ?? null" placeholder="Semua" />
        <x-form.select name="category_id" label="Kategori" :options="$kategori" :value="$filters['category_id'] ?? null" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Tgl perolehan</th><th class="r">Harga perolehan</th><th>Umur</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $a)
        <tr>
            <td>{{ $a->kode }}</td>
            <td><b>{{ $a->nama }}</b></td>
            <td>{{ $kategori[$a->category_id] ?? '—' }}</td>
            <td>{{ $a->tanggal_perolehan?->format('d/m/Y') }}</td>
            <td class="r">{{ number_format((float) $a->harga_perolehan, 2, ',', '.') }}</td>
            <td>{{ $a->umur_bulan }} bln</td>
            <td><x-ui.badge :tone="$a->status === 'aktif' ? 'ok' : 'off'">{{ $a->status === 'aktif' ? 'Aktif' : ucfirst($a->status) }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.fixed-assets.assets.edit', $a->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.fixed-assets.assets.destroy', $a->id) }}" class="inline"
                          onsubmit="return confirm('Hapus aset ini? Aset yang sudah punya jadwal penyusutan atau disposisi tidak bisa dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">Belum ada aset tetap.</td></tr>
    @endforelse
</x-table>

@if ($next)
    <p style="margin-top:1rem"><a class="btn" href="{{ route('web.fixed-assets.assets.index', array_filter($filters + ['before_id' => $next], fn ($v) => $v !== null && $v !== '')) }}">Berikutnya &rarr;</a></p>
@endif
@endsection
