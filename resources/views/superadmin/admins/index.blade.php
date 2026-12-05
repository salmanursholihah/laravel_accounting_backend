@extends('superadmin.layout')
@section('title', 'Akun Super Admin')
@section('content')
<p>Super Admin aktif: <b>{{ $aktif }}</b> (minimal {{ $minimum }}).</p>
<x-table>
    <x-slot:head><tr><th>Nama</th><th>Email</th><th>Status</th><th>2FA</th><th>Hak diberikan</th><th></th></tr></x-slot:head>
    @foreach ($admins as $a)
        <tr><td>{{ $a->name }}</td><td>{{ $a->email }}</td><td>{{ $a->status }}</td><td>{{ $a->hasTwoFactorEnabled() ? 'Aktif' : 'Belum' }}</td><td>{{ $a->platform_granted_at ? \Illuminate\Support\Carbon::parse($a->platform_granted_at)->format('d/m/Y') : '-' }}</td>
            <td>@if (! $a->is(auth()->user()))
                @include('superadmin.partials.reason-form', ['action' => route('sa.admins.revoke', $a->public_id), 'label' => 'Cabut hak', 'danger' => true])
                @include('superadmin.partials.reason-form', ['action' => route('sa.users.suspend', $a->public_id), 'label' => 'Tangguhkan', 'danger' => true])
                @include('superadmin.partials.reason-form', ['action' => route('sa.users.reset-2fa', $a->public_id), 'label' => 'Reset 2FA', 'danger' => true])
            @endif</td></tr>
    @endforeach
</x-table>
<h3>Tambah akun Super Admin baru</h3>
<form method="POST" action="{{ route('sa.admins.store') }}" class="row">@csrf
    <x-form.input name="name" label="Nama" required /><x-form.input name="email" label="Email" type="email" required />
    <x-form.input name="password" label="Kata sandi awal (min. 12)" type="password" required />
    <x-form.input name="alasan" label="Alasan (wajib)" required />
    <button class="btn btn-brand btn-sm" type="submit">Buat</button></form>
<h3>Jadikan akun yang ada sebagai Super Admin</h3>
<p class="hint">Hanya untuk akun yang bukan anggota perusahaan mana pun.</p>
<form method="POST" action="{{ route('sa.admins.grant') }}" class="row">@csrf
    <x-form.input name="email" label="Email akun" type="email" required /><x-form.input name="alasan" label="Alasan (wajib)" required />
    <button class="btn btn-brand btn-sm" type="submit">Beri hak</button></form>
@endsection
