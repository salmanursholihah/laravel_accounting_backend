@extends('layouts.app')
@section('title', 'Transfer Anggaran')
@section('content')
<div class="head">
    <h2>Transfer Anggaran</h2>
    @if ($can['create'])
        <a href="{{ route('web.ledger.budget-transfers.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>
<x-table>
    <x-slot:head>
        <tr><th>Tanggal</th><th>Dari</th><th>Ke</th><th class="r">Nominal</th><th>Keterangan</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        <tr>
            <td>{{ $t->tanggal->format('d/m/Y') }}</td>
            <td>{{ $labels[$t->budget_asal_id] ?? '—' }}</td>
            <td>{{ $labels[$t->budget_tujuan_id] ?? '—' }}</td>
            <td class="r">{{ number_format((float) $t->nominal, 2, ',', '.') }}</td>
            <td>{{ $t->keterangan }}</td>
            <td><x-ui.badge :tone="$t->status === 'aktif' ? 'ok' : 'off'">{{ $t->status === 'aktif' ? 'Aktif' : 'Dibatalkan' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['delete'] && $t->status === 'aktif')
                    <form method="POST" action="{{ route('web.ledger.budget-transfers.cancel', $t->id) }}" class="inline" onsubmit="return confirm('Batalkan transfer ini? Nominal dikembalikan ke anggaran asal.')">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-danger">Batalkan</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada transfer anggaran.</td></tr>
    @endforelse
</x-table>
@endsection
