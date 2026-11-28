@extends('layouts.app')
@section('title', 'Gaji/Tunjangan')
@section('content')
<div class="head">
    <h2>Komponen gaji / tunjangan</h2>
    @if ($can['create'])
        <a href="{{ route('web.hr.salary-components.create') }}" class="btn btn-brand">+ Tambah</a>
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
        <tr><th>Kode</th><th>Nama</th><th>Tipe</th><th>Akun</th><th>Kena pajak</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $c)
        @php $akun = $c['akun_id'] ? ($accounts[$c['akun_id']] ?? null) : null; @endphp
        <tr>
            <td>{{ $c['kode'] }}</td>
            <td><b>{{ $c['nama'] }}</b></td>
            <td>{{ $tipeLabels[$c['tipe']] ?? $c['tipe'] }}</td>
            <td>{{ $akun ? $akun->kode . ' - ' . $akun->nama : '—' }}</td>
            <td>{{ $c['kena_pajak'] ? 'Ya' : 'Tidak' }}</td>
            <td><x-ui.badge :tone="$c['is_aktif'] ? 'ok' : 'off'">{{ $c['is_aktif'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.hr.salary-components.edit', $c['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.hr.salary-components.destroy', $c['id']) }}" class="inline"
                          onsubmit="return confirm('Hapus komponen ini? Komponen yang sudah dipakai tidak bisa dihapus, cukup dinonaktifkan.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada komponen gaji.</td></tr>
    @endforelse
</x-table>
@endsection
