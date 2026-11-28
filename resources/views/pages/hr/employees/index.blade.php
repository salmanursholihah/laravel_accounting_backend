@extends('layouts.app')
@section('title', 'Karyawan')
@section('content')
<div class="head">
    <h2>Daftar karyawan</h2>
    @if ($can['create'])
        <a href="{{ route('web.hr.employees.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari kode / nama / NIK" :value="$filters['q']" />
        <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" :value="$filters['status']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>NIK</th><th>Jabatan / Departemen</th><th class="r">Gaji pokok</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $e)
        <tr>
            <td>{{ $e['kode'] }}</td>
            <td><b>{{ $e['nama'] }}</b></td>
            <td>{{ $e['nik'] ?: '—' }}</td>
            <td>{{ collect([$e['jabatan'], $e['departemen']])->filter()->implode(' / ') ?: '—' }}</td>
            <td class="r">{{ number_format((float) $e['gaji_pokok'], 2, ',', '.') }}</td>
            <td><x-ui.badge :tone="$e['status'] === 'aktif' ? 'ok' : 'off'">{{ $e['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.hr.employees.edit', $e['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.hr.employees.destroy', $e['id']) }}" class="inline"
                          onsubmit="return confirm('Hapus karyawan ini? Yang sudah punya riwayat gaji tidak bisa dihapus, cukup dinonaktifkan.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada karyawan.</td></tr>
    @endforelse
</x-table>

@if ($next)
    <p style="margin-top:1rem"><a class="btn" href="{{ route('web.hr.employees.index', array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'after_id' => $next], fn ($v) => $v !== null && $v !== '')) }}">Berikutnya &rarr;</a></p>
@endif
@endsection
