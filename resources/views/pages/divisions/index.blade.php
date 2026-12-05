@extends('layouts.app')
@section('title', 'Divisi')
@section('content')
<div class="head"><h2>Divisi</h2></div>
@include('pages.partials._form_errors')
<p class="hint">Divisi dipakai untuk RAB Tahunan dan RAB Bulanan. Tautkan tiap anggota ke satu divisi. Anggota tanpa divisi (mis. Owner dan Akuntan) bisa memilih divisi mana pun saat menyusun RAB.</p>

@if ($can['create'])
<form method="POST" action="{{ route('web.settings.divisions.store') }}" class="card">
    @csrf
    <h3 style="margin:0 0 .5rem">Tambah divisi</h3>
    <div class="grid2">
        <x-form.input name="kode" label="Kode" maxlength="20" required hint="Huruf besar/angka, mis. WEB atau FIN." />
        <x-form.input name="nama" label="Nama divisi" maxlength="100" required />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tambah</button></div>
</form>
@endif

<h3 style="margin:1.2rem 0 .5rem">Daftar divisi</h3>
@if ($divisi->isEmpty())
    <div class="card"><p class="empty">Belum ada divisi.</p></div>
@else
    @if ($can['update'])
        @foreach ($divisi as $d)<form method="POST" action="{{ route('web.settings.divisions.update', $d->id) }}" id="div-{{ $d->id }}">@csrf @method('PUT')</form>@endforeach
    @endif
    <x-table>
        <x-slot:head><tr><th>Kode</th><th>Nama</th><th class="r">Anggota</th><th>Aktif</th><th class="r">Aksi</th></tr></x-slot:head>
        @foreach ($divisi as $d)
            <tr>
                @if ($can['update'])
                <td><input class="input" form="div-{{ $d->id }}" name="kode" value="{{ $d->kode }}" maxlength="20" style="width:7rem" aria-label="Kode"></td>
                <td><input class="input" form="div-{{ $d->id }}" name="nama" value="{{ $d->nama }}" maxlength="100" aria-label="Nama"></td>
                <td class="r">{{ $jumlah[$d->id] ?? 0 }}</td>
                <td><input type="checkbox" form="div-{{ $d->id }}" name="is_aktif" value="1" @checked($d->is_aktif) aria-label="Aktif"></td>
                <td class="r"><button type="submit" form="div-{{ $d->id }}" class="btn btn-sm">Simpan</button></td>
                @else
                <td>{{ $d->kode }}</td><td>{{ $d->nama }}</td><td class="r">{{ $jumlah[$d->id] ?? 0 }}</td><td>{{ $d->is_aktif ? 'Ya' : 'Tidak' }}</td><td></td>
                @endif
            </tr>
        @endforeach
    </x-table>
    @if ($can['delete'])
        <p class="hint">Menghapus divisi hanya bisa bila tidak punya anggota dan tidak pernah dipakai RAB; selain itu nonaktifkan saja.</p>
        @foreach ($divisi as $d)
            @if (($jumlah[$d->id] ?? 0) === 0)
                <form method="POST" action="{{ route('web.settings.divisions.destroy', $d->id) }}" style="display:inline" onsubmit="return confirm('Hapus divisi {{ $d->kode }}?')">@csrf @method('DELETE')<button class="btn btn-sm" type="submit">Hapus {{ $d->kode }}</button></form>
            @endif
        @endforeach
    @endif
@endif

<h3 style="margin:1.2rem 0 .5rem">Divisi anggota</h3>
<form method="POST" action="{{ route('web.settings.divisions.assign') }}">
    @csrf @method('PUT')
    <x-table>
        <x-slot:head><tr><th>Nama</th><th>Peran</th><th>Divisi</th></tr></x-slot:head>
        @foreach ($anggota as $a)
            <tr>
                <td>{{ $a->name }}</td><td>{{ $a->role }}</td>
                <td>
                    @if ($can['update'])
                        <select class="input" name="anggota[{{ $a->user_id }}]" aria-label="Divisi {{ $a->name }}">
                            <option value="">— Lintas divisi / belum ditautkan —</option>
                            @foreach ($opsi as $id => $t)<option value="{{ $id }}" @selected((int) $a->division_id === (int) $id)>{{ $t }}</option>@endforeach
                        </select>
                    @else
                        {{ $opsi[$a->division_id] ?? '—' }}
                    @endif
                </td>
            </tr>
        @endforeach
    </x-table>
    @if ($can['update'])<div class="actions"><button type="submit" class="btn btn-brand">Simpan divisi anggota</button></div>@endif
</form>
@endsection
