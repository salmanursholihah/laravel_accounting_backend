@extends('superadmin.layout')
@section('title', 'Peran & hak akses')
@section('content')
@php $L = fn ($k) => \App\Services\SuperAdmin\RoleOverviewService::label($k); @endphp
<p class="hint">Hanya-baca. Menampilkan role bawaan dan izinnya; tanpa nama atau email pengguna dan tanpa data keuangan.</p>
<div class="grid4">
    @foreach ($roles as $r)
        <a class="card kpi" href="{{ route('sa.roles.show', $r['nama']) }}" style="text-decoration:none;color:inherit"><small>{{ $r['nama'] }}</small><b>{{ number_format($r['pengguna'], 0, ',', '.') }}</b><small>keanggotaan aktif · {{ $r['izin'] }} izin</small></a>
    @endforeach
    <div class="card kpi"><small>Role kustom</small><b>{{ $kustom }}</b><small>keanggotaan aktif di {{ $perusahaanKustom }} perusahaan</small></div>
</div>
<h3>Matriks izin per modul</h3>
<p class="hint">Angka = jumlah fitur modul yang dapat diakses role tersebut dari total fitur modul.</p>
<x-table>
    <x-slot:head><tr><th>Modul</th>@foreach ($roles as $r)<th>{{ $r['nama'] }}</th>@endforeach</tr></x-slot:head>
    @foreach ($matrix as $module => $perRole)
        <tr><td>{{ $L($module) }}</td>@foreach ($roles as $r)@php $c = $perRole[$r['nama']]; @endphp<td>{{ $c['n'] === 0 ? '-' : $c['n'] . '/' . $c['total'] }}</td>@endforeach</tr>
    @endforeach
</x-table>
@endsection
