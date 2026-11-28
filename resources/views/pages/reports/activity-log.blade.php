@extends('layouts.app')
@section('title', $title)
@section('content')
<div class="head"><h2>{{ $title }}</h2></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        @unless ($journal)
            <x-form.input name="entity_type" label="Jenis data" :value="$f['entity_type'] ?? null" maxlength="60" hint="Mis. supplier_price, sales_receipt." />
        @endunless
        <x-form.input name="aksi" label="Aksi" :value="$f['aksi'] ?? null" maxlength="40" hint="Mis. create, update, post, void." />
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$f['dari'] ?? null" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$f['sampai'] ?? null" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Terapkan</button><a href="{{ route($route) }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Pengguna</th><th>Jenis</th><th>ID</th><th>Aksi</th><th>Alasan</th><th>Perubahan</th></tr></x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r['waktu'])->format('d/m/Y H:i') }}</td>
            <td>{{ $r['user'] ?: '—' }}</td>
            <td>{{ $r['entity_type'] }}</td>
            <td>{{ $r['entity_id'] ?? '—' }}</td>
            <td>{{ $r['aksi'] }}</td>
            <td>{{ $r['alasan'] ?: '—' }}</td>
            <td><small>{{ $r['after'] ? \Illuminate\Support\Str::limit(json_encode($r['after'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 120) : '—' }}</small></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Tidak ada aktivitas.</td></tr>
    @endforelse
</x-table>
@if ($next)
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['before_id' => $next]) }}">Lebih lama &raquo;</a></div>
@endif
@endsection
