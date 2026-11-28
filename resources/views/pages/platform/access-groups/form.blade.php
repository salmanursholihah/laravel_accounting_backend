@extends('layouts.app')
@section('title', $role ? 'Akses Grup: ' . $role['nama'] : 'Tambah role')
@section('content')
@php
    $label = fn ($s) => ucfirst(str_replace('_', ' ', $s));
    $aksiLabel = ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus', 'print' => 'Cetak', 'export' => 'Ekspor', 'post' => 'Posting', 'void' => 'Batalkan'];
    $sel = collect(old('hak', $granted));
@endphp
<div class="head">
    <h2>{{ $role ? 'Akses Grup: ' . $role['nama'] : 'Tambah role' }}</h2>
    <a href="{{ route('web.settings.access-groups.index') }}" class="btn">Kembali</a>
</div>
@if ($readonly)
    <div class="alert alert-ok">
        Hanya tampilan. Role bawaan tidak bisa diubah; salin dulu untuk membuat varian sendiri yang centang haknya bisa Anda atur.
        @if ($role && ($canManage ?? false))
            <a href="{{ route('web.settings.access-groups.create', ['salin' => $role['id']]) }}" class="btn btn-sm">Salin role ini</a>
        @endif
    </div>
@endif
<form method="POST" action="{{ $action }}">
    @csrf
    @if ($method !== 'POST')@method($method)@endif
    @if (! empty($salin))<input type="hidden" name="salin" value="{{ $salin }}">@endif
    @include('pages.partials._form_errors')
    <div class="card" style="margin-bottom:1rem">
        <div class="field">
            <label class="label" for="nama">Nama role</label>
            <input id="nama" name="nama" type="text" maxlength="100" value="{{ old('nama', $nama) }}" class="input @error('nama') is-invalid @enderror" @readonly($readonly)>
            @error('nama')<p class="err">{{ $message }}</p>@enderror
        </div>
    </div>

    @foreach ($catalog['modules'] as $m)
        <div class="card" style="margin-bottom:1rem">
            <h3 style="margin-bottom:.5rem">{{ $label($m['kode']) }}</h3>
            @foreach ($m['fitur'] as $f)
                <div style="display:flex;flex-wrap:wrap;gap:.25rem 1rem;align-items:center;padding:.25rem 0;border-top:1px solid var(--line, #eee)">
                    <div style="min-width:15rem"><b>{{ $label($f['fitur']) }}</b></div>
                    @foreach ($f['aksi'] as $a)
                        <label class="check">
                            <input type="checkbox" name="hak[]" value="{{ $f['fitur'] }}:{{ $a }}" @checked($sel->contains($f['fitur'] . ':' . $a)) @disabled($readonly)>
                            {{ $aksiLabel[$a] ?? $label($a) }}
                        </label>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endforeach

    @if (! empty($catalog['khusus']))
        <div class="card" style="margin-bottom:1rem">
            <h3 style="margin-bottom:.5rem">Hak khusus</h3>
            <div style="display:flex;flex-wrap:wrap;gap:.25rem 1rem">
                @foreach ($catalog['khusus'] as $a)
                    <label class="check">
                        <input type="checkbox" name="hak[]" value="khusus:{{ $a }}" @checked($sel->contains('khusus:' . $a)) @disabled($readonly)>
                        {{ $label($a) }}
                    </label>
                @endforeach
            </div>
            <p class="hint">Anda hanya bisa memberikan hak khusus yang Anda miliki sendiri.</p>
        </div>
    @endif

    @unless ($readonly)
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan</button><a href="{{ route('web.settings.access-groups.index') }}" class="btn">Batal</a></div>
    @endunless
</form>
@endsection
