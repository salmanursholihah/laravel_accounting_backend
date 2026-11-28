@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Transaksi Berulang')
@section('content')
@php
    $tplText = old('template_text', ! empty($row['template']) ? json_encode($row['template'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '');
    $selesai = ($row['status'] ?? null) === 'selesai';
@endphp
<form method="POST" class="card" action="{{ $isEdit ? route('web.hr.recurring.update', $id) : route('web.hr.recurring.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="nama" label="Nama template" :value="$row['nama'] ?? null" maxlength="120" required />
        <x-form.select name="doc_type" label="Jenis dokumen" :options="$jenisOptions" :value="$row['doc_type'] ?? 'expense'" />
        <x-form.select name="frekuensi" label="Frekuensi" :options="$frekuensiOptions" :value="$row['frekuensi'] ?? 'bulanan'" />
        <x-form.input name="interval" label="Setiap (interval)" type="number" min="1" max="365" :value="$row['interval'] ?? 1" />
        <x-form.input name="mulai" label="Tanggal mulai" type="date" :value="$row['mulai'] ?? null" required
            :hint="$isEdit ? 'Jadwal awal hanya bisa digeser sebelum template pernah berjalan.' : null" />
        <x-form.input name="selesai" label="Tanggal selesai (opsional)" type="date" :value="$row['selesai'] ?? null" />
        @if ($selesai)
            <div class="field"><label class="label">Status</label><input class="input" value="Selesai (perpanjang tanggal selesai untuk mengaktifkan lagi)" disabled></div>
        @else
            <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'jeda' => 'Dijeda']" :value="$row['status'] ?? 'aktif'" />
        @endif
    </div>

    <div class="field">
        <label class="label" for="template_text">Isi dokumen (JSON)</label>
        <textarea id="template_text" name="template_text" rows="14" class="input @error('template') is-invalid @enderror" style="font-family:monospace">{{ $tplText }}</textarea>
        <p class="hint">Sama dengan isi permintaan API untuk jenis dokumen ini, tanpa tanggal, nomor, dan status (diisi sistem tiap jatuh tempo). Dokumen dibuat sebagai draf.</p>
        @error('template')
            <p class="err">{{ $message }}</p>
        @enderror
    </div>

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.hr.recurring.index') }}" class="btn">Batal</a>
    </div>
</form>

@if ($isEdit && count($riwayat))
    <h3 style="margin:1.5rem 0 .5rem">Riwayat jalan terakhir</h3>
    <x-table>
        <x-slot:head><tr><th>Tanggal</th><th>Status</th><th>Dokumen</th><th>Galat</th></tr></x-slot:head>
        @foreach ($riwayat as $h)
            <tr>
                <td>{{ $h->tanggal_run }}</td>
                <td><x-ui.badge :tone="$h->status === 'ok' ? 'ok' : 'off'">{{ $h->status === 'ok' ? 'Berhasil' : 'Gagal' }}</x-ui.badge></td>
                <td>{{ $h->dokumen_hasil_id ? '#' . $h->dokumen_hasil_id : '—' }}</td>
                <td>{{ $h->error ?: '—' }}</td>
            </tr>
        @endforeach
    </x-table>
@endif
@endsection
