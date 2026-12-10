@extends('layouts.app')
@section('title', 'Pengguna')
@section('content')
@if ($invite)
    <div class="alert alert-ok">
        Undangan untuk <b>{{ $invite['email'] }}</b> (role {{ $invite['role'] }}) berlaku sampai {{ $invite['kedaluwarsa_pada'] }}.
        @if (! empty($invite['email_terkirim']))Email undangan sudah dikirim ke alamat tersebut.@else Email undangan <b>tidak terkirim</b> (periksa pengaturan SMTP). Berikan tautan di bawah secara manual.@endif
        Tautan dan token berikut hanya tampil sekali:
        <br><code style="user-select:all;word-break:break-all">{{ route('web.invitation.show', ['token' => $invite['token']]) }}</code>
        <br><code style="user-select:all;word-break:break-all">{{ $invite['token'] }}</code>
    </div>
@endif

<div class="head"><h2>Anggota perusahaan</h2>
    @if ($canManage)
        <a href="{{ route('web.settings.users.approvals.index') }}" class="btn btn-sm">Persetujuan pengguna @if (($jumlahMenunggu ?? 0) > 0)<x-ui.badge tone="warn">{{ $jumlahMenunggu }}</x-ui.badge>@endif</a>
    @endif
</div>
<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Email</th><th>Role</th><th>Status</th><th>Login terakhir</th>@if ($canManage)<th class="r">Aksi</th>@endif</tr>
    </x-slot:head>
    @forelse ($members as $m)
        <tr>
            <td><b>{{ $m['name'] }}</b>@if ($m['is_me']) <x-ui.badge>Anda</x-ui.badge>@endif</td>
            <td>{{ $m['email'] }}</td>
            <td>{{ $m['role'] }}</td>
            <td><x-ui.badge :tone="$m['status'] === 'active' ? 'ok' : 'off'">{{ $m['status'] === 'active' ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td>{{ $m['last_login'] ?? '—' }}</td>
            @if ($canManage)
                <td class="r">
                    @unless ($m['is_me'])
                        <form method="POST" action="{{ route('web.settings.users.role', $m['id']) }}" class="inline">
                            @csrf
                            @method('PUT')
                            <select name="role_id" class="input" style="width:auto;display:inline-block" aria-label="Role">
                                @foreach ($roleOptions as $rid => $rnama)
                                    <option value="{{ $rid }}" @selected($rid == $m['role_id'])>{{ $rnama }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Ubah role</button>
                        </form>
                        <form method="POST" action="{{ route('web.settings.users.status', $m['id']) }}" class="inline">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="status" value="{{ $m['status'] === 'active' ? 'inactive' : 'active' }}">
                            <button type="submit" class="btn btn-sm {{ $m['status'] === 'active' ? 'btn-danger' : '' }}">{{ $m['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </form>
                    @endunless
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada anggota.</td></tr>
    @endforelse
</x-table>

@if ($canManage)
    <div class="head" style="margin-top:1.5rem"><h2>Undang pengguna</h2></div>
    <form method="POST" action="{{ route('web.settings.users.invite') }}" class="card">
        @csrf
        @include('pages.partials._form_errors')
        <div class="grid2">
            <x-form.input name="email" label="Email" type="email" :value="null" maxlength="190" required />
            <x-form.select name="role_id" label="Role" :options="$roleOptions" :value="null" placeholder="— Pilih role —" />
        </div>
        <div class="actions"><button type="submit" class="btn btn-brand">Buat undangan</button></div>
    </form>
@endif

<div class="head" style="margin-top:1.5rem"><h2>Undangan tertunda</h2></div>
<x-table>
    <x-slot:head>
        <tr><th>Email</th><th>Role</th><th>Berlaku sampai</th>@if ($canManage)<th class="r">Aksi</th>@endif</tr>
    </x-slot:head>
    @forelse ($invitations as $i)
        <tr>
            <td>{{ $i->email }}</td>
            <td>{{ $i->role }}</td>
            <td>{{ $i->kedaluwarsa_pada }}</td>
            @if ($canManage)
                <td class="r">
                    <form method="POST" action="{{ route('web.settings.users.invitations.destroy', $i->id) }}" class="inline" onsubmit="return confirm('Batalkan undangan ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Batalkan</button>
                    </form>
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="4" class="empty">Tidak ada undangan tertunda.</td></tr>
    @endforelse
</x-table>
@endsection
