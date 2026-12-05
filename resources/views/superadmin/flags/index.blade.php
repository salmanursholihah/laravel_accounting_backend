@extends('superadmin.layout')
@section('title', 'Feature flag')
@section('content')
<p class="hint">Fitur berlabel "Segera" dan fitur tambahan dikendalikan di sini. Aktif per paket (kolom paket, diatur di Paket & langganan) atau per perusahaan (override di halaman detail perusahaan). Kode flag sama dengan kode fitur di hak akses. Perusahaan tanpa langganan (lama) tetap memakai semua fitur.</p>
<x-table>
    <x-slot:head><tr><th>Flag</th><th>Rilis</th>@foreach ($plans as $p)<th>{{ $p->nama }}</th>@endforeach<th>Override perusahaan</th></tr></x-slot:head>
    @foreach ($flags as $f)
        <tr>
            <td><b>{{ $f->nama }}</b><br><small>{{ $f->kode }}</small></td><td>{{ $f->status_rilis === 'segera' ? 'Segera' : 'Tersedia' }}</td>
            @foreach ($plans as $p)<td>{{ in_array($f->kode, $planFeatures[$p->id] ?? []) ? 'ya' : '-' }}</td>@endforeach
            <td>{{ (int) ($overrides[$f->kode]->aktif ?? 0) }} aktif / {{ (int) ($overrides[$f->kode]->nonaktif ?? 0) }} nonaktif</td>
        </tr>
        <tr><td colspan="{{ 3 + $plans->count() }}">
            <details><summary class="btn btn-sm">Ubah {{ $f->nama }}</summary>
                <form method="POST" action="{{ route('sa.flags.update', $f->kode) }}" class="row">@csrf @method('PUT')
                    <div class="field"><label class="label">Nama</label><input name="nama" class="input" required value="{{ $f->nama }}"></div>
                    <div class="field"><label class="label">Deskripsi</label><input name="deskripsi" class="input" value="{{ $f->deskripsi }}"></div>
                    <div class="field"><label class="label">Rilis</label><select name="status_rilis" class="input"><option value="segera" @selected($f->status_rilis === 'segera')>Segera</option><option value="tersedia" @selected($f->status_rilis === 'tersedia')>Tersedia</option></select></div>
                    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
                    <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
                </form>
            </details>
        </td></tr>
    @endforeach
</x-table>
@endsection
