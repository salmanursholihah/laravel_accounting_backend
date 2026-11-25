@extends('layouts.app')
@section('title', 'Syarat Pembayaran')
@section('content')
<div class="head">
    <h2>Daftar syarat pembayaran</h2>
    @if ($can['create'])
        <a href="{{ route('web.accounting.payment-terms.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Jatuh tempo</th><th>Diskon pelunasan</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($terms as $t)
        <tr>
            <td><b>{{ $t->nama }}</b></td>
            <td>{{ $t->jumlah_hari }} hari</td>
            <td>
                @if (bccomp((string) $t->diskon_persen, '0', 4) > 0)
                    {{ (float) $t->diskon_persen }}% bila lunas &le; {{ $t->diskon_hari }} hari
                @else
                    &mdash;
                @endif
            </td>
            <td><x-ui.badge :tone="$t->is_aktif ? 'ok' : 'off'">{{ $t->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.accounting.payment-terms.edit', $t->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.accounting.payment-terms.destroy', $t->id) }}" class="inline"
                          onsubmit="return confirm('Hapus syarat pembayaran ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada syarat pembayaran.</td></tr>
    @endforelse
</x-table>
@endsection
