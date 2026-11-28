@extends('layouts.app')
@section('title', 'Desain Cetakan')
@section('content')
<div class="head">
    <h2>Desain cetakan</h2>
    @if ($can['create'])
        <a href="{{ route('web.settings.print-templates.create', array_filter(['doc_type' => $filters['doc_type']])) }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>
<p class="hint" style="margin:-.5rem 0 1rem">Satu jenis dokumen hanya punya satu desain bawaan. Desain tidak dihapus, hanya dinonaktifkan.</p>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="doc_type" label="Jenis dokumen" :options="$docTypes" :value="$filters['doc_type']" placeholder="Semua" />
        <x-form.select name="aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['aktif']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Jenis dokumen</th><th>Kertas</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        <tr>
            <td><b>{{ $t->nama }}</b></td>
            <td>{{ $docTypes[$t->doc_type] ?? $t->doc_type }}</td>
            <td>{{ $t->ukuran_kertas }} · {{ $t->orientasi === 'landscape' ? 'Lanskap' : 'Potret' }}</td>
            <td>
                <x-ui.badge :tone="$t->is_aktif ? 'ok' : 'off'">{{ $t->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                @if ($t->is_default)<x-ui.badge>Bawaan</x-ui.badge>@endif
            </td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.settings.print-templates.edit', $t->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && $t->is_aktif)
                    <form method="POST" action="{{ route('web.settings.print-templates.destroy', $t->id) }}" class="inline"
                          onsubmit="return confirm('Nonaktifkan desain ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Nonaktifkan</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada desain cetakan.</td></tr>
    @endforelse
</x-table>
@endsection
