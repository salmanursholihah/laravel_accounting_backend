@extends('layouts.app')
@section('title', 'Kode Pajak')
@section('content')
<div class="head">
    <h2>Daftar kode pajak</h2>
    @if ($can['create'])
        <a href="{{ route('web.tax.codes.create') }}" class="btn btn-brand">+ Tambah / versi baru</a>
    @endif
</div>
<p class="hint" style="margin:-.5rem 0 1rem">Tarif berversi menurut tanggal berlaku. Mengubah tarif berarti menambah versi baru dengan kode yang sama.</p>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>Jenis</th><th class="r">Tarif</th><th>DPP</th><th>Berlaku</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        <tr>
            <td><b>{{ $t->kode }}</b></td>
            <td>{{ $t->nama }}</td>
            <td>{{ strtoupper($t->jenis) }}</td>
            <td class="r">{{ rtrim(rtrim(number_format((float) $t->tarif * 100, 4, ',', '.'), '0'), ',') }}%</td>
            <td>{{ $t->dpp_pembilang }}/{{ $t->dpp_penyebut }}</td>
            <td>{{ $t->berlaku_dari->format('d/m/Y') }} &ndash; {{ $t->berlaku_sampai?->format('d/m/Y') ?? 'sekarang' }}</td>
            <td><x-ui.badge :tone="$t->is_aktif ? 'ok' : 'off'">{{ $t->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                @if ($used[$t->id] ?? false)<x-ui.badge>Dipakai</x-ui.badge>@endif</td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.tax.codes.edit', $t->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && ! ($used[$t->id] ?? false))
                    <form method="POST" action="{{ route('web.tax.codes.destroy', $t->id) }}" class="inline"
                          onsubmit="return confirm('Hapus versi pajak ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">Belum ada kode pajak.</td></tr>
    @endforelse
</x-table>
@endsection
