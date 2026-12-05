@extends('superadmin.layout')
@section('title', 'Pengguna global')
@section('content')
<form method="GET" class="row">
    <div class="field"><label class="label">Cari nama / email</label><input name="q" class="input" value="{{ request('q') }}"></div>
    <div class="field"><label class="label">Status</label><select name="status" class="input"><option value="">Semua</option><option value="active" @selected(request('status') === 'active')>Aktif</option><option value="suspended" @selected(request('status') === 'suspended')>Ditangguhkan</option></select></div>
    <button class="btn btn-sm" type="submit">Cari</button>
</form>
<x-table>
    <x-slot:head><tr><th>Nama</th><th>Email</th><th>Status</th><th>2FA</th><th>Login terakhir</th><th></th></tr></x-slot:head>
    @forelse ($rows as $u)
        <tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->status }}</td><td>{{ $u->hasTwoFactorEnabled() ? 'Aktif' : '-' }}</td><td>{{ $u->last_login?->format('d/m/Y H:i') ?? '-' }}</td>
            <td><a class="btn btn-sm" href="{{ route('sa.users.show', $u->public_id) }}">Detail</a></td></tr>
    @empty
        <tr><td colspan="6" class="empty">Tidak ada pengguna.</td></tr>
    @endforelse
</x-table>
{{ $rows->links() }}
@endsection
