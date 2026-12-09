@extends('superadmin.layout')
@section('title', 'Hak akses role bawaan')
@section('content')
<div class="alert alert-err"><b>Berlaku langsung untuk SEMUA perusahaan.</b> Role bawaan adalah satu set data bersama. Berbeda dengan template bagan akun, perubahan di sini tidak menunggu perusahaan baru. Role kustom buatan Owner tidak ikut berubah.</div>
<p class="hint">Tanpa perubahan, sistem memakai <code>config/rbac.php</code>. Menjalankan ulang RbacSeeder tidak membatalkan perubahan di sini. Owner selalu penuh dan tidak bisa diubah. Daftar modul dan fitur adalah bagian kode; fitur baru tetap butuh rilis. @if ($versi)Versi kustom saat ini: <b>{{ $versi }}</b>.@endif</p>
<x-table>
    <x-slot:head><tr><th>Role</th><th>Sumber</th><th>Fitur berizin</th><th>Hak khusus</th><th>Anggota aktif</th><th></th></tr></x-slot:head>
    @foreach ($rows as $r)
        <tr><td>{{ $r['nama'] }}</td><td>{{ $r['edit'] ? ($r['kustom'] ? 'Kustom' : 'Bawaan (config)') : 'Tetap' }}</td><td>{{ $r['nama'] === 'Owner' ? 'Semua' : $r['fitur'] }}</td><td>{{ $r['khusus'] }}</td>
            <td>{{ $r['impact']['anggota'] }} di {{ $r['impact']['perusahaan'] }} perusahaan</td>
            <td>@if ($r['edit'])<a class="btn btn-sm" href="{{ route('sa.rbac.edit', $r['nama']) }}">Ubah</a>@endif</td></tr>
    @endforeach
</x-table>
<p><a href="{{ route('sa.sysaccounts.index') }}">Peta akun sistem (baca saja)</a> &middot; <a href="{{ route('sa.roles.index') }}">Peran &amp; hak akses (ringkasan)</a></p>
@endsection
