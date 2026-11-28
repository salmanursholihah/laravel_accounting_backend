@extends('layouts.app')
@section('title', 'Preferensi')
@section('content')
<div class="head"><h2>Preferensi perusahaan</h2></div>
<form method="POST" class="card" action="{{ route('web.settings.preferences.update') }}">
    @csrf
    @method('PUT')
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.select name="mode_pajak" label="Mode pajak" :options="['pkp' => 'PKP', 'non_pkp' => 'Non-PKP']" :value="$row['mode_pajak']" />
        <x-form.select name="metode_persediaan" label="Metode persediaan" :options="['average' => 'Rata-rata', 'fifo' => 'FIFO']" :value="$row['metode_persediaan']"
            :hint="$locked ? 'Terkunci: sudah ada transaksi stok.' : null" />
        <x-form.input name="toleransi_kirim_persen" label="Toleransi kirim (%)" type="number" step="0.01" min="0" max="100" :value="$row['toleransi_kirim_persen']" />
        <x-form.select name="aturan_awal_penyusutan" label="Awal penyusutan aset" :options="['acquisition_month' => 'Bulan perolehan', 'next_month' => 'Bulan berikutnya']" :value="$row['aturan_awal_penyusutan']" />
        <x-form.select name="tanggal_void_periode_terkunci" label="Tanggal void di periode terkunci" :options="['today' => 'Hari ini', 'next_open_period' => 'Periode terbuka berikutnya']" :value="$row['tanggal_void_periode_terkunci']" />
        <x-form.select name="kebijakan_draft_akhir_bulan" label="Draft saat akhir bulan" :options="['warn' => 'Peringatkan', 'block' => 'Blokir']" :value="$row['kebijakan_draft_akhir_bulan']" />
    </div>
    <x-form.checkbox name="izinkan_stok_minus" label="Izinkan stok minus" :checked="(bool) $row['izinkan_stok_minus']" />

    @if ($canSave)
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan</button></div>
    @else
        <p class="hint">Anda tidak punya hak mengubah preferensi.</p>
    @endif
</form>
@endsection
