@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Desain Cetakan')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.settings.print-templates.update', $id) : route('web.settings.print-templates.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')
    @foreach ($errors->get('layout_json.*') as $messages)
        @foreach ($messages as $m)<div class="alert alert-err">{{ $m }}</div>@endforeach
    @endforeach

    <div class="grid2">
        <x-form.select name="doc_type" label="Jenis dokumen" :options="$docOptions" :value="$row['doc_type']" placeholder="— Pilih —" />
        <x-form.input name="nama" label="Nama desain" :value="$row['nama'] ?? null" maxlength="150" required />
        <x-form.select name="ukuran_kertas" label="Ukuran kertas" :options="$ukuranOptions" :value="$row['ukuran_kertas']" />
        <x-form.select name="orientasi" label="Orientasi" :options="$orientasiOptions" :value="$row['orientasi']" />
    </div>

    <h3 style="margin:1rem 0 .75rem;font-size:.95rem">Kepala dokumen</h3>
    <x-form.textarea name="header_teks" label="Teks kepala" :value="$layout['header_teks']" />
    <x-form.checkbox name="tampil_logo" label="Tampilkan logo perusahaan" :checked="$layout['tampil_logo']" />
    <x-form.checkbox name="tampil_alamat" label="Tampilkan alamat perusahaan" :checked="$layout['tampil_alamat']" />

    <h3 style="margin:1rem 0 .25rem;font-size:.95rem">Kolom tabel</h3>
    <p class="hint" style="margin:0 0 .75rem">Maksimal 12 kolom di formulir ini. Baris yang kosong diabaikan. Kunci mengacu ke nama isian dokumen (mis. nama_barang); lebar dalam persen (1–100).</p>
    @foreach ($layout['kolom'] as $i => $k)
        <div class="grid2" style="grid-template-columns:1fr 1fr 6rem">
            <input class="input" name="kolom[{{ $i }}][key]" placeholder="Kunci" maxlength="40" value="{{ old("kolom.$i.key", $k['key'] ?? '') }}">
            <input class="input" name="kolom[{{ $i }}][label]" placeholder="Judul kolom" maxlength="60" value="{{ old("kolom.$i.label", $k['label'] ?? '') }}">
            <input class="input" name="kolom[{{ $i }}][lebar]" type="number" min="1" max="100" placeholder="Lebar %" value="{{ old("kolom.$i.lebar", $k['lebar'] ?? '') }}">
        </div>
    @endforeach

    <h3 style="margin:1rem 0 .75rem;font-size:.95rem">Kaki dokumen</h3>
    <x-form.textarea name="footer_teks" label="Teks kaki" :value="$layout['footer_teks']" />
    <p class="hint" style="margin:0 0 .5rem">Tanda tangan (maksimal 6, kosong diabaikan)</p>
    <div class="grid2">
        @foreach ($layout['tanda_tangan'] as $i => $t)
            <input class="input" name="tanda_tangan[{{ $i }}]" maxlength="60" placeholder="Tanda tangan {{ $i + 1 }}" value="{{ old("tanda_tangan.$i", $t) }}">
        @endforeach
    </div>

    <h3 style="margin:1rem 0 .75rem;font-size:.95rem">Status</h3>
    <x-form.checkbox name="is_default" label="Jadikan bawaan untuk jenis dokumen ini" :checked="$row['is_default']" />
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$row['is_aktif']" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.settings.print-templates.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
