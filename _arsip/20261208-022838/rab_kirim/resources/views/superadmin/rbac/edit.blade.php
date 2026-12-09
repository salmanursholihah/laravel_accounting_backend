@extends('superadmin.layout')
@section('title', 'Ubah hak role ' . $role)
@section('content')
@php $L = fn ($k) => \App\Services\SuperAdmin\RoleOverviewService::label($k); @endphp
<p><a href="{{ route('sa.rbac.index') }}">&larr; Semua role</a></p>
<div class="alert alert-err"><b>Berlaku langsung</b> untuk {{ $impact['anggota'] }} anggota aktif di {{ $impact['perusahaan'] }} perusahaan begitu disimpan. Penuh = semua aksi; Kelola = lihat, tambah, ubah, hapus draf, cetak, posting; Lihat = lihat, cetak, ekspor.</div>
<form method="POST" action="{{ route('sa.rbac.update', $role) }}">@csrf @method('PUT')
    @foreach ($modules as $module => $fiturs)
        <div class="card" style="padding:1rem;margin-bottom:.8rem"><b>{{ $L($module) }}</b>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:.4rem .8rem;margin-top:.5rem">
                @foreach ($fiturs as $f)
                    <label style="display:flex;justify-content:space-between;gap:.5rem">{{ $L($f) }}
                        <select name="levels[{{ $f }}]" class="input" style="width:7rem"><option value="">-</option>@foreach (\App\Services\Platform\Templates\RbacTemplate::LEVEL as $k => $lbl)<option value="{{ $k }}" @selected(($levels[$f] ?? null) === $k)>{{ $lbl }}</option>@endforeach</select></label>
                @endforeach
            </div></div>
    @endforeach
    <div class="card" style="padding:1rem;margin-bottom:.8rem"><b>Hak khusus</b>
        @foreach ($katalogKhusus as $a)
            @if ($a !== 'hapus_perusahaan')
                <p style="margin:.3rem 0"><label><input type="checkbox" name="khusus[{{ $a }}]" value="1" @checked(array_key_exists($a, $khusus))> {{ $L($a) }}</label>
                @if ($a === 'ubah_harga_diskon') <input name="batas[{{ $a }}]" type="number" min="0" max="100" step="0.01" class="input" style="width:6rem" placeholder="batas %" value="{{ $khusus[$a] ?? '' }}"> <small>(kosong = tanpa batas)</small>@endif</p>
            @endif
        @endforeach
        <p class="hint">"Hapus perusahaan" hanya untuk Owner.</p>
        <p><label><input type="checkbox" name="own" value="1" @checked($own)> Posting hanya untuk dokumen miliknya sendiri</label></p>
    </div>
    <div class="row">
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm btn-brand" type="submit" onclick="return confirm('Simpan? Berlaku langsung untuk semua perusahaan.')">Simpan hak {{ $role }}</button>
    </div>
</form>
@if ($kustom)
    <form method="POST" action="{{ route('sa.rbac.reset', $role) }}" class="row">@csrf
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm" type="submit" onclick="return confirm('Kembalikan {{ $role }} ke bawaan config? Berlaku langsung untuk semua perusahaan.')">Kembalikan ke bawaan</button>
    </form>
@endif
<h3>Riwayat revisi (semua role)</h3>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Versi</th><th>Alasan</th></tr></x-slot:head>
    @forelse ($revisi as $v)<tr><td>{{ \Illuminate\Support\Carbon::parse($v->created_at)->format('d/m/Y H:i') }}</td><td>{{ $v->versi === 0 ? 'bawaan' : $v->versi }}</td><td>{{ $v->alasan }}</td></tr>@empty<tr><td colspan="3" class="empty">Belum ada perubahan.</td></tr>@endforelse
</x-table>
@endsection
