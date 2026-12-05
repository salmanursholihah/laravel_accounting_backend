@extends('superadmin.layout')
@section('title', 'Template bawaan')
@section('content')
<p class="hint">Template dipakai saat perusahaan BARU dibuat; perusahaan yang sudah ada tidak berubah. Tanpa perubahan di sini, sistem memakai berkas config bawaan. Hak akses (role bawaan) dan peta akun sistem tetap di config/rbac.php dan config/system_accounts.php.</p>
<x-table>
    <x-slot:head><tr><th>Template</th><th>Sumber</th><th>Versi</th><th>Diubah</th><th></th></tr></x-slot:head>
    @foreach ($keys as $k => $label)
        <tr><td>{{ $label }}</td><td>{{ isset($rows[$k]) ? 'Kustom' : 'Bawaan (config)' }}</td><td>{{ $rows[$k]->versi ?? '-' }}</td>
            <td>{{ isset($rows[$k]) ? \Illuminate\Support\Carbon::parse($rows[$k]->updated_at)->format('d/m/Y H:i') : '-' }}</td>
            <td><a class="btn btn-sm" href="{{ route('sa.templates.show', $k) }}">Buka</a></td></tr>
    @endforeach
</x-table>
<p><a class="btn btn-sm" href="{{ route('sa.rbac.index') }}">Hak akses role bawaan</a> <a class="btn btn-sm" href="{{ route('sa.sysaccounts.index') }}">Peta akun sistem (baca saja)</a></p>
@endsection
