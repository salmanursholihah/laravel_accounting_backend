@extends('superadmin.layout')
@section('title', 'Audit platform')
@section('content')
<form method="GET" class="row">
    <div class="field"><label class="label">Aksi (awalan)</label><input name="aksi" class="input" value="{{ request('aksi') }}" placeholder="company."></div>
    <div class="field"><label class="label">Cari pelaku/target/alasan</label><input name="q" class="input" value="{{ request('q') }}"></div>
    <div class="field"><label class="label">Dari</label><input name="dari" type="date" class="input" value="{{ request('dari') }}"></div>
    <div class="field"><label class="label">Sampai</label><input name="sampai" type="date" class="input" value="{{ request('sampai') }}"></div>
    <button class="btn btn-sm" type="submit">Terapkan</button>
    <a class="btn btn-sm" href="{{ route('sa.audit.export', request()->query()) }}">Ekspor CSV</a>
</form>
<p class="hint">Log ini append-only: tidak dapat diubah atau dihapus, termasuk lewat antarmuka dan model.</p>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Target</th><th>Alasan</th><th>IP</th></tr></x-slot:head>
    @forelse ($rows as $l)
        <tr><td>{{ $l->created_at?->format('d/m/Y H:i:s') }}</td><td>{{ $l->actor_label ?? 'sistem' }}</td><td>{{ $l->aksi }}</td><td>{{ $l->target_type }} {{ $l->target_label }}</td><td>{{ $l->alasan }}</td><td>{{ $l->ip }}</td></tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada catatan.</td></tr>
    @endforelse
</x-table>
{{ $rows->links() }}
@endsection
