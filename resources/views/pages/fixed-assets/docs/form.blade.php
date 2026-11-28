@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Buat ') . $s['judul'])
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route("web.fa-docs.{$doc}.update", $d['id']) : route("web.fa-docs.{$doc}.store") }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $d['version'] }}">
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.select name="asset_id" label="Aset (hanya yang aktif)" :options="$assets" :value="$d['asset_id'] ?? null" placeholder="— Pilih aset —" />
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$d['tanggal'] ?? null" />
        @foreach ($s['fields'] as $f)
            @if ($f['type'] === 'account')
                <x-form.select :name="$f['key']" :label="$f['label']" :options="$acc[$f['key']]" :value="$d[$f['key']] ?? null" placeholder="— Pilih akun —" :hint="$f['hint'] ?? null" />
            @else
                <x-form.input :name="$f['key']" :label="$f['label']" :value="$d[$f['key']] ?? null" :hint="$f['hint'] ?? null" inputmode="decimal" />
            @endif
        @endforeach
    </div>
    <x-form.input name="alasan" label="Alasan" :value="$d['alasan'] ?? null" maxlength="500" />
    <x-form.input name="memo" label="Memo" :value="$d['memo'] ?? null" maxlength="500" />
    <p class="hint">Pakai titik untuk desimal. Angka akhir, nomor, dan jurnal baru dibuat saat Posting; gunakan Pratinjau untuk melihat hasilnya lebih dulu.</p>

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan Draft</button>
        <button type="submit" class="btn" formmethod="get" formaction="{{ route("web.fa-docs.{$doc}.preview") }}">Pratinjau</button>
        <a href="{{ $isEdit ? route("web.fa-docs.{$doc}.show", $d['id']) : route("web.fa-docs.{$doc}.index") }}" class="btn">Batal</a>
    </div>
</form>
@endsection
