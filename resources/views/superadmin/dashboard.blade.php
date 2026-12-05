@extends('superadmin.layout')
@section('title', 'Dashboard')
@section('content')
@php $na = fn ($v, $note) => $v === null ? '<span class="na">'.e($note).'</span>' : e($v); @endphp
@if ($m['super_admin_aktif'] < 2)
    <div class="alert alert-err">Baru {{ $m['super_admin_aktif'] }} Super Admin aktif. Aturan platform: minimal dua. <a href="{{ route('sa.admins.index') }}">Tambah sekarang</a>.</div>
@endif
<div class="grid4">
    <div class="card kpi"><small>Perusahaan aktif</small><b>{{ $m['perusahaan']['active'] }}</b></div>
    <div class="card kpi"><small>Ditangguhkan</small><b>{{ $m['perusahaan']['suspended'] }}</b></div>
    <div class="card kpi"><small>Ditutup</small><b>{{ $m['perusahaan']['closed'] }}</b></div>
    <div class="card kpi"><small>Pengguna</small><b>{{ $m['pengguna'] }}</b></div>
    <div class="card kpi"><small>Pendaftar perusahaan 30 hari</small><b>{{ $m['pendaftar_30_hari'] }}</b></div>
    <div class="card kpi"><small>Job gagal</small><b>{!! $na($m['job_gagal'], 'tidak tersedia') !!}</b></div>
    <div class="card kpi"><small>Antrean macet (&gt; 30 menit)</small><b>{!! $na($m['antrean_macet'], 'antrean bukan database') !!}</b></div>
    <div class="card kpi"><small>Mendekati batas kuota (&ge; 80%)</small><b>{{ count($m['mendekati_kuota']) }}</b>@foreach (array_slice($m['mendekati_kuota'], 0, 5) as $k)<small style="display:block">{{ $k['nama'] }}: pengguna {{ $k['pengguna'] }}, transaksi {{ $k['transaksi'] }}</small>@endforeach</div>
    <div class="card kpi"><small>Backup terakhir</small><b>{!! $na($m['backup_terakhir'], 'belum ada') !!}</b></div>
    <div class="card kpi"><small>Pemeriksaan integritas malam</small><b>{!! $na($m['integritas_malam'], 'belum ada') !!}</b></div>
    <div class="card kpi"><small>Pengumuman aktif</small><b>{!! $na($m['pengumuman_aktif'], 'tidak tersedia') !!}</b></div>
</div>
<h3>Komposisi platform</h3>
<div class="grid4">
    <div class="card kpi"><small>Pengguna ber-2FA</small><b>{{ $kom['dua_fa']['persen'] === null ? '-' : $kom['dua_fa']['persen'] . '%' }}</b><small>{{ $kom['dua_fa']['aktif'] }} dari {{ $kom['dua_fa']['total'] }} pengguna tenant</small></div>
    <div class="card kpi"><small>Perusahaan aktif tanpa Owner aktif</small><b>{{ $kom['tanpa_owner'] }}</b>@foreach ($kom['tanpa_owner_contoh'] as $c)<small style="display:block"><a href="{{ route('sa.companies.show', $c->public_id) }}">{{ $c->nama }}</a></small>@endforeach</div>
</div>
<div class="grid4">
    <div class="card" style="padding:1rem"><b>Pengguna per role</b>
        @foreach ($kom['per_role'] as $nama => $jml)<p style="margin:.2rem 0">{{ $nama === 'kustom' ? 'Role kustom' : $nama }}: <b>{{ number_format($jml, 0, ',', '.') }}</b></p>@endforeach
        <small><a href="{{ route('sa.roles.index') }}">Lihat peran &amp; hak akses</a></small></div>
    <div class="card" style="padding:1rem"><b>Perusahaan aktif per paket</b>
        @foreach ($kom['per_paket'] as $p)<p style="margin:.2rem 0">{{ $p['nama'] }}: <b>{{ $p['jumlah'] }}</b></p>@endforeach
        @if ($kom['tanpa_paket'] > 0)<p style="margin:.2rem 0">Tanpa langganan (bawaan lama): <b>{{ $kom['tanpa_paket'] }}</b></p>@endif</div>
</div>
<p class="hint">Dashboard hanya menampilkan metadata dan angka agregat. Data keuangan tenant tidak dapat dibuka dari platform.</p>
@endsection
