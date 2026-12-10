@extends('layouts.app')
@section('title', 'Persetujuan pengguna')
@section('content')
<div class="head"><h2>Persetujuan pengguna</h2><a href="{{ route('web.settings.users.index') }}" class="btn btn-sm">Kembali ke Pengguna</a></div>
<p class="hint">Pendaftar yang bergabung dengan kode perusahaan dan sudah memverifikasi email. Mereka baru bisa masuk setelah disetujui.</p>

<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Email</th><th>Role diminta</th><th>Mendaftar</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($pending as $p)
        <tr>
            <td><b>{{ $p->name }}</b></td>
            <td>{{ $p->email }}</td>
            <td>{{ $p->role }}</td>
            <td>{{ \Illuminate\Support\Carbon::parse($p->created_at)->format('d/m/Y H:i') }}</td>
            <td class="r">
                <form method="POST" action="{{ route('web.settings.users.approvals.approve', $p->id) }}" class="inline"
                      onsubmit="return confirm('Setujui pendaftar ini? Ia akan bisa masuk ke perusahaan ini dengan role yang dipilih.')">
                    @csrf
                    <select name="role_id" class="input" style="width:auto;display:inline-block" aria-label="Role saat disetujui">
                        @foreach ($roleOptions as $rid => $rnama)
                            <option value="{{ $rid }}" @selected($rid == $p->role_id)>{{ $rnama }}</option>
                        @endforeach
                    </select>
                    @if ($divisiOptions !== [])
                        <select name="division_id" class="input" style="width:auto;display:inline-block" aria-label="Divisi">
                            <option value="">— Tanpa divisi —</option>
                            @foreach ($divisiOptions as $did => $dnama)
                                <option value="{{ $did }}">{{ $dnama }}</option>
                            @endforeach
                        </select>
                    @endif
                    <button type="submit" class="btn btn-sm btn-brand">Setujui</button>
                </form>
                <form method="POST" action="{{ route('web.settings.users.approvals.reject', $p->id) }}" class="inline"
                      onsubmit="var a=prompt('Tolak pendaftaran ini? Tulis alasan (opsional):', ''); if(a===null) return false; this.alasan.value=a; return true;">
                    @csrf
                    <input type="hidden" name="alasan" value="">
                    <button type="submit" class="btn btn-sm btn-danger">Tolak</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Tidak ada pendaftar yang menunggu persetujuan.</td></tr>
    @endforelse
</x-table>

<div class="head" style="margin-top:1.5rem"><h2>Kode perusahaan & daftar mandiri</h2></div>
<div class="card">
    @unless ($fiturAktif)
        <div class="alert alert-err">Fitur daftar mandiri sedang dimatikan oleh pengelola platform. Kode di bawah belum bisa dipakai untuk mendaftar.</div>
    @endunless
    <p>Daftar mandiri:
        <x-ui.badge :tone="$setelan->izinkan_daftar_mandiri ? 'ok' : 'off'">{{ $setelan->izinkan_daftar_mandiri ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
    </p>
    @if ($isOwner)
        <p>Kode perusahaan:
            @if ($setelan->kode_pendaftaran)
                <code style="user-select:all;font-size:1.1em;letter-spacing:.12em">{{ $setelan->kode_pendaftaran }}</code>
            @else
                <span class="hint">belum ada</span>
            @endif
        </p>
        <p class="hint">Bagikan kode ini hanya kepada karyawan Anda. Pendaftar tetap harus memverifikasi email dan disetujui sebelum bisa masuk.</p>
        <div class="actions">
            <form method="POST" action="{{ route('web.settings.users.approvals.toggle') }}" class="inline"
                  onsubmit="return confirm('{{ $setelan->izinkan_daftar_mandiri ? 'Matikan daftar mandiri? Kode tidak bisa dipakai mendaftar sampai diaktifkan lagi.' : 'Aktifkan daftar mandiri? Siapa pun yang tahu kode bisa mengajukan pendaftaran.' }}')">
                @csrf
                @method('PUT')
                <input type="hidden" name="aktif" value="{{ $setelan->izinkan_daftar_mandiri ? 0 : 1 }}">
                <button type="submit" class="btn {{ $setelan->izinkan_daftar_mandiri ? 'btn-danger' : 'btn-brand' }}">{{ $setelan->izinkan_daftar_mandiri ? 'Matikan daftar mandiri' : 'Aktifkan daftar mandiri' }}</button>
            </form>
            <form method="POST" action="{{ route('web.settings.users.approvals.regenerate') }}" class="inline"
                  onsubmit="return confirm('Buat kode baru? Kode lama langsung tidak berlaku.')">
                @csrf
                <button type="submit" class="btn">Buat kode baru</button>
            </form>
        </div>
    @else
        <p class="hint">Hanya Owner yang dapat melihat kode perusahaan dan mengubah pengaturan daftar mandiri.</p>
    @endif
</div>
@endsection
