@extends('superadmin.layout')
@section('title', $u->name)
@section('content')
<div class="card" style="padding:1rem">
    <p><b>Email:</b> {{ $u->email }} · <b>Status:</b> {{ $u->status }} · <b>2FA:</b> {{ $u->hasTwoFactorEnabled() ? 'Aktif' : 'Tidak aktif' }} · <b>Login terakhir:</b> {{ $u->last_login?->format('d/m/Y H:i') ?? '-' }}</p>
</div>
<h3>Tindakan</h3>
@if ($u->status === 'active')
    @include('superadmin.partials.reason-form', ['action' => route('sa.users.suspend', $u->public_id), 'label' => 'Tangguhkan akun', 'danger' => true])
@else
    @include('superadmin.partials.reason-form', ['action' => route('sa.users.activate', $u->public_id), 'label' => 'Aktifkan akun'])
@endif
@include('superadmin.partials.reason-form', ['action' => route('sa.users.reset-password', $u->public_id), 'label' => 'Paksa reset kata sandi'])
@include('superadmin.partials.reason-form', ['action' => route('sa.users.revoke-sessions', $u->public_id), 'label' => 'Cabut sesi dan token'])
@if ($u->hasTwoFactorEnabled())
    @include('superadmin.partials.reason-form', ['action' => route('sa.users.reset-2fa', $u->public_id), 'label' => 'Reset 2FA', 'danger' => true])
@endif
<h3>Perusahaan yang diikuti</h3>
<x-table>
    <x-slot:head><tr><th>Perusahaan</th><th>Role</th><th>Status anggota</th><th>Status perusahaan</th></tr></x-slot:head>
    @forelse ($memberships as $m)
        <tr><td><a href="{{ route('sa.companies.show', $m->company?->public_id) }}">{{ $m->company?->nama }}</a></td><td>{{ $m->role?->nama }}</td><td>{{ $m->status }}</td><td>{{ $m->company?->status }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty">Belum tergabung di perusahaan mana pun.</td></tr>
    @endforelse
</x-table>
<h3>Riwayat login (20 terakhir)</h3>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>IP</th><th>Area</th><th>Hasil</th></tr></x-slot:head>
    @forelse ($logins as $l)
        <tr><td>{{ $l->created_at?->format('d/m/Y H:i:s') }}</td><td>{{ $l->ip }}</td><td>{{ $l->area }}</td><td>{{ $l->success ? 'Berhasil' : 'Gagal' }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty">Belum ada riwayat.</td></tr>
    @endforelse
</x-table>
@endsection
