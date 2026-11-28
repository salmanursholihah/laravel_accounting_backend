@extends('layouts.app')
@section('title', $judul)
@section('content')
<div class="head">
    <h2>{{ $judul }}</h2>
    @if ($can['create'])
        <a href="{{ route($routeBase . '.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        @foreach ($filterFields as $f)
            @if (($f['type'] ?? 'text') === 'select')
                <x-form.select :name="$f['name']" :label="$f['label']" :options="$options[$f['options']] ?? []" :value="$filters[$f['name']] ?? null" placeholder="Semua" />
            @else
                <x-form.input :name="$f['name']" :label="$f['label']" :type="$f['type'] ?? 'text'" :value="$filters[$f['name']] ?? null" />
            @endif
        @endforeach
        <x-form.select name="aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['aktif'] ?? null" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr>
            @foreach ($columns as $c)
                <th class="{{ ($c['type'] ?? 'text') === 'text' || ($c['type'] ?? 'text') === 'opt' ? '' : 'r' }}">{{ $c['label'] }}</th>
            @endforeach
            <th>Status</th><th class="r">Aksi</th>
        </tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            @foreach ($columns as $c)
                @php
                    $v = $r->{$c['key']};
                    $type = $c['type'] ?? 'text';
                @endphp
                @if ($type === 'money')
                    <td class="r">{{ number_format((float) $v, 2, ',', '.') }}</td>
                @elseif ($type === 'rate')
                    <td class="r">{{ $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',') . '%' }}</td>
                @elseif ($type === 'opt')
                    <td>{{ ($options[$c['options']] ?? [])[$v] ?? '—' }}</td>
                @else
                    <td>{{ $v }}</td>
                @endif
            @endforeach
            <td><x-ui.badge :tone="$r->is_aktif ? 'ok' : 'off'">{{ $r->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route($routeBase . '.edit', $r->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && $r->is_aktif)
                    <form method="POST" action="{{ route($routeBase . '.destroy', $r->id) }}" class="inline" onsubmit="return confirm('Nonaktifkan data ini? Data tidak dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Nonaktifkan</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="{{ count($columns) + 2 }}" class="empty">Belum ada data.</td></tr>
    @endforelse
</x-table>
@endsection
