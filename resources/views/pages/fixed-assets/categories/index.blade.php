@extends('layouts.app')
@section('title', 'Kategori Aset')
@section('content')
<div class="head">
    <h2>Kategori aset tetap</h2>
    @if ($can['create'])
        <a href="{{ route('web.fixed-assets.categories.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['aktif']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>Akun aset</th><th>Akun akumulasi</th><th>Akun beban</th><th>Umur default</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $c)
        <tr>
            <td>{{ $c->kode }}</td>
            <td><b>{{ $c->nama }}</b></td>
            @foreach (['akun_aset_id', 'akun_akumulasi_id', 'akun_beban_id'] as $k)
                @php $a = $akun[$c->{$k}] ?? null; @endphp
                <td>{{ $a ? $a->kode . ' - ' . $a->nama : '—' }}</td>
            @endforeach
            <td>{{ $c->umur_default_bulan ? $c->umur_default_bulan . ' bln' : '—' }}</td>
            <td><x-ui.badge :tone="$c->is_aktif ? 'ok' : 'off'">{{ $c->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                @if ($dipakai->has($c->id)) <x-ui.badge>Dipakai</x-ui.badge> @endif</td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.fixed-assets.categories.edit', $c->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && ! $dipakai->has($c->id))
                    <form method="POST" action="{{ route('web.fixed-assets.categories.destroy', $c->id) }}" class="inline"
                          onsubmit="return confirm('Hapus kategori ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">Belum ada kategori aset.</td></tr>
    @endforelse
</x-table>
@endsection
