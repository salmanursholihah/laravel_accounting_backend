@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Aset Tetap')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.fixed-assets.assets.update', $id) : route('web.fixed-assets.assets.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    @if ($disposed)
        <div class="alert alert-err">Aset ini sudah dilepas dan tidak bisa diubah. Void disposisinya bila salah.</div>
    @elseif ($locked)
        <div class="alert">Aset ini sudah punya jadwal penyusutan: kategori, tanggal, harga, residu, dan umur terkunci. Nama dan keterangan masih bisa diubah.</div>
    @endif

    <div class="grid2">
        @if ($isEdit)
            <div class="field"><label class="label">Kode</label><input class="input" value="{{ $row['kode'] }}" disabled></div>
        @else
            <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" required />
        @endif
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="150" required />
        @if ($locked)
            <div class="field"><label class="label">Kategori</label><input class="input" value="{{ $kategoriOptions[$row['category_id']] ?? '—' }}" disabled></div>
            <div class="field"><label class="label">Tanggal perolehan</label><input class="input" value="{{ substr((string) ($row['tanggal_perolehan'] ?? ''), 0, 10) }}" disabled></div>
            <div class="field"><label class="label">Harga perolehan</label><input class="input" value="{{ $row['harga_perolehan'] }}" disabled></div>
            <div class="field"><label class="label">Nilai residu</label><input class="input" value="{{ $row['nilai_residu'] }}" disabled></div>
            <div class="field"><label class="label">Umur manfaat (bulan)</label><input class="input" value="{{ $row['umur_bulan'] }}" disabled></div>
        @else
            <x-form.select name="category_id" label="Kategori" :options="$kategoriOptions" :value="$row['category_id'] ?? null" placeholder="— Pilih kategori —" />
            <x-form.input name="tanggal_perolehan" label="Tanggal perolehan" type="date" :value="isset($row['tanggal_perolehan']) ? substr((string) $row['tanggal_perolehan'], 0, 10) : null" required />
            <x-form.input name="harga_perolehan" label="Harga perolehan" type="number" step="0.01" min="0" :value="$row['harga_perolehan'] ?? null" required />
            <x-form.input name="nilai_residu" label="Nilai residu" type="number" step="0.01" min="0" :value="$row['nilai_residu'] ?? 0" />
            <x-form.input name="umur_bulan" label="Umur manfaat (bulan)" type="number" min="1" max="600" :value="$row['umur_bulan'] ?? null"
                hint="Kosongkan untuk memakai umur default kategori." />
        @endif
        <div style="grid-column:1/-1"><x-form.textarea name="keterangan" label="Keterangan" :value="$row['keterangan'] ?? null" /></div>
    </div>

    <div class="actions">
        @unless ($disposed)
            <button type="submit" class="btn btn-brand">Simpan</button>
        @endunless
        <a href="{{ route('web.fixed-assets.assets.index') }}" class="btn">Kembali</a>
    </div>
</form>

@if ($isEdit && count($schedule))
    <h3 style="margin:1.5rem 0 .5rem">Jadwal penyusutan</h3>
    <x-table>
        <x-slot:head>
            <tr><th>Bulan ke</th><th>Periode</th><th class="r">Penyusutan</th><th class="r">Akumulasi</th><th class="r">Nilai buku</th><th>Jurnal</th></tr>
        </x-slot:head>
        @foreach ($schedule as $s)
            <tr>
                <td>{{ $s['bulan_ke'] }}</td>
                <td>{{ substr((string) $s['periode'], 0, 7) }}</td>
                <td class="r">{{ number_format((float) $s['nilai_penyusutan'], 2, ',', '.') }}</td>
                <td class="r">{{ number_format((float) $s['akumulasi'], 2, ',', '.') }}</td>
                <td class="r">{{ number_format((float) $s['nilai_buku'], 2, ',', '.') }}</td>
                <td>{{ $s['journal_id'] ? 'Sudah dijurnal' : 'Belum' }}</td>
            </tr>
        @endforeach
    </x-table>
@endif
@endsection
