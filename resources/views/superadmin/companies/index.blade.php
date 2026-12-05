@extends('superadmin.layout')
@section('title', 'Perusahaan')
@section('content')
<form method="GET" class="row">
    <div class="field"><label class="label">Cari nama / NPWP</label><input name="q" class="input" value="{{ request('q') }}"></div>
    <div class="field"><label class="label">Status</label>
        <select name="status" class="input"><option value="">Semua</option>@foreach (['active' => 'Aktif', 'suspended' => 'Ditangguhkan', 'closed' => 'Ditutup'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="field"><label class="label">PKP</label>
        <select name="pkp" class="input"><option value="">Semua</option><option value="1" @selected(request('pkp') === '1')>PKP</option><option value="0" @selected(request('pkp') === '0')>Non-PKP</option></select></div>
    <button class="btn btn-sm" type="submit">Terapkan</button>
</form>
<x-table>
    <x-slot:head><tr><th>Nama</th><th>NPWP</th><th>PKP</th><th>Status</th><th>Terdaftar</th><th></th></tr></x-slot:head>
    @forelse ($rows as $c)
        <tr><td>{{ $c->nama }}</td><td>{{ $c->npwp ?? '-' }}</td><td>{{ $c->is_pkp ? 'PKP' : 'Non-PKP' }}</td><td>{{ $c->status }}</td><td>{{ $c->created_at?->format('d/m/Y') }}</td>
            <td><a class="btn btn-sm" href="{{ route('sa.companies.show', $c->public_id) }}">Detail</a></td></tr>
    @empty
        <tr><td colspan="6" class="empty">Tidak ada perusahaan.</td></tr>
    @endforelse
</x-table>
{{ $rows->links() }}
@endsection
