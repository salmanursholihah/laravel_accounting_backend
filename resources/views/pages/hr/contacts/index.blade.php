@extends('layouts.app')
@section('title', 'Kontak')
@section('content')
<div class="head">
    <h2>Daftar kontak</h2>
    @if ($can['create'])
        <a href="{{ route('web.hr.contacts.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>
<p class="hint" style="margin:-.5rem 0 1rem">Kontak tidak dihapus, cukup dinonaktifkan. Peran (pelanggan, pemasok, karyawan) diatur dari menu masing-masing.</p>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari kode / nama" :value="$filters['q']" />
        <x-form.select name="peran" label="Peran" :options="['pelanggan' => 'Pelanggan', 'pemasok' => 'Pemasok', 'karyawan' => 'Karyawan']" :value="$filters['peran']" placeholder="Semua" />
        <x-form.select name="aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['aktif']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>Kontak</th><th>Peran</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $c)
        <tr>
            <td>{{ $c['kode'] }}</td>
            <td><b>{{ $c['nama'] }}</b></td>
            <td>{{ collect([$c['telepon'], $c['email']])->filter()->implode(' · ') ?: '—' }}</td>
            <td>
                @foreach ($c['peran'] as $nama => $ada)
                    @if ($ada)<x-ui.badge>{{ ucfirst($nama) }}</x-ui.badge>@endif
                @endforeach
            </td>
            <td><x-ui.badge :tone="$c['is_aktif'] ? 'ok' : 'off'">{{ $c['is_aktif'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.hr.contacts.edit', $c['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada kontak.</td></tr>
    @endforelse
</x-table>

@if ($next)
    <p style="margin-top:1rem"><a class="btn" href="{{ route('web.hr.contacts.index', array_filter(['q' => $filters['q'], 'peran' => $filters['peran'], 'aktif' => $filters['aktif'], 'after_id' => $next], fn ($v) => $v !== null && $v !== '')) }}">Berikutnya &rarr;</a></p>
@endif
@endsection
