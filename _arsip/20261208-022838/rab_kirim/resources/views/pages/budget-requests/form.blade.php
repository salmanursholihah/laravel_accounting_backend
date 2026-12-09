@extends('layouts.app')
@section('title', $req ? 'Ubah RAB ' . ($req->nomor ?? '(draft)') : 'Susun RAB')
@section('content')
@php
    $action = $req ? route('web.ledger.budget-requests.update', $req->id) : route('web.ledger.budget-requests.store');
@endphp
<form method="POST" class="card" action="{{ $action }}">
    @csrf
    @if ($req) @method('PUT') @endif
    @include('pages.partials._form_errors')
    @if ($req && $req->status === 'ditolak')
        <div class="alert alert-err" role="status">RAB ini ditolak: {{ $req->alasan_tolak }}. Perbaiki lalu ajukan ulang.</div>
    @endif
    <div class="grid2">
        <x-form.input name="judul" label="Nama anggaran" :value="$row['judul'] ?? null" maxlength="150" required
            hint="Dipakai sebagai nama di menu Anggaran. Bila nama, tahun, akun, dan bulan sudah ada, nominalnya diganti saat RAB disetujui final." />
        <x-form.input name="tahun" label="Tahun" type="number" min="2000" max="2100" step="1" :value="$row['tahun'] ?? null" required />
    </div>
    <x-form.input name="keterangan" label="Keterangan / dasar pengajuan" :value="$row['keterangan'] ?? null" maxlength="1000" />

    <h3 style="margin:1rem 0 .4rem">Rincian anggaran</h3>
    <x-form.lines name="lines" :min="1" :totals="['nominal']" add-label="+ Tambah baris" :rows="$row['lines'] ?? []" :columns="[
        ['key' => 'account_id', 'label' => 'Akun (laba rugi)', 'type' => 'select', 'options' => $akun, 'placeholder' => '— Pilih akun —', 'width' => '34%'],
        ['key' => 'periode', 'label' => 'Bulan', 'type' => 'select', 'options' => $bulan, 'placeholder' => '— Bulan —', 'width' => '14%'],
        ['key' => 'nominal', 'label' => 'Nominal', 'type' => 'number', 'width' => '18%'],
        ['key' => 'catatan', 'label' => 'Catatan', 'type' => 'text'],
    ]" />
    <p class="hint">Nominal ditulis angka biasa tanpa pemisah ribuan (contoh 1500000). Satu kombinasi akun dan bulan hanya boleh sekali.</p>

    <div class="actions">
        <button type="submit" name="aksi" value="simpan" class="btn">Simpan draft</button>
        <button type="submit" name="aksi" value="ajukan" class="btn btn-brand" onclick="return confirm('Ajukan RAB ini untuk persetujuan? Setelah diajukan, RAB tidak bisa diubah kecuali ditarik kembali.')">Simpan &amp; ajukan</button>
        <a href="{{ $req ? route('web.ledger.budget-requests.show', $req->id) : route('web.ledger.budget-requests.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
