@extends('layouts.app')
@section('title', 'Akun Perkiraan')
@section('content')
<div class="head">
    <h2>Akun perkiraan</h2>
    @if ($can['create'])
        <a href="{{ route('web.ledger.accounts.create') }}" class="btn btn-brand">+ Tambah akun</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari kode / nama" :value="$filters['q']" />
        <x-form.select name="tipe" label="Tipe" :options="$tipeLabels" :value="$filters['tipe']" placeholder="Semua tipe" />
    </div>
    <div class="actions">
        <button type="submit" class="btn">Terapkan</button>
        @if ($filtered)<a href="{{ route('web.ledger.accounts.index') }}" class="btn">Reset (tampil pohon)</a>@endif
    </div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>Tipe</th><th>Saldo normal</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        @php
            $a = $r['account'];
            $isUsed = $used->has($a->id);
            $isSystem = $system->has($a->id);
            $hasChild = $parents->has($a->id);
        @endphp
        <tr>
            <td style="padding-left:{{ 0.9 + $r['depth'] * 1.4 }}rem">@if ($a->is_header)<b>{{ $a->kode }}</b>@else{{ $a->kode }}@endif</td>
            <td>@if ($a->is_header)<b>{{ $a->nama }}</b>@else{{ $a->nama }}@endif</td>
            <td>{{ $tipeLabels[$a->tipe] ?? $a->tipe }}</td>
            <td>{{ $a->saldo_normal === 'debit' ? 'Debit' : 'Kredit' }}</td>
            <td>
                <x-ui.badge :tone="$a->is_aktif ? 'ok' : 'off'">{{ $a->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                @if ($a->is_header)<x-ui.badge>Induk</x-ui.badge>@endif
                @if ($isSystem)<x-ui.badge>Sistem</x-ui.badge>@endif
                @if ($isUsed)<x-ui.badge>Dipakai</x-ui.badge>@endif
            </td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.ledger.accounts.edit', $a->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && ! $isUsed && ! $isSystem && ! $hasChild)
                    <form method="POST" action="{{ route('web.ledger.accounts.destroy', $a->id) }}" class="inline"
                          onsubmit="return confirm('Hapus akun ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada akun.</td></tr>
    @endforelse
</x-table>
@endsection
