@extends('superadmin.layout')
@section('title', 'Ekspor perusahaan')
@section('content')
<p><a href="{{ route('sa.data.index') }}">&larr; Backup &amp; data</a></p>
<p class="hint">Ekspor satu perusahaan menjadi berkas di <b>server</b> (tanpa tombol unduh). Isinya data keuangan tenant, jadi dihapus otomatis setelah {{ $keep }} hari dan setiap permintaan tercatat di audit dengan alasan. Pemulihan hanya lewat artisan oleh operator server: <code>php artisan platform:company-restore NAMA_BERKAS</code> (tanpa <code>--jalankan</code> hanya memeriksa). Pemulihan hanya berjalan bila perusahaan itu tidak ada sama sekali di database.</p>

<form method="POST" action="{{ route('sa.exports.store') }}" class="row">@csrf
    <div class="field"><label class="label">Perusahaan</label>
        <select name="company_id" class="input" required>@foreach ($companies as $c)<option value="{{ $c->id }}">{{ $c->nama }} ({{ $c->status }})</option>@endforeach</select></div>
    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
    <button class="btn btn-sm btn-brand" type="submit" onclick="return confirm('Buat berkas ekspor berisi seluruh data perusahaan ini di server?')">Buat ekspor</button>
</form>

<x-table>
    <x-slot:head><tr><th>Perusahaan</th><th>Status</th><th>Tabel</th><th>Baris</th><th>Ukuran</th><th>Berkas (di server)</th><th>Selesai</th></tr></x-slot:head>
    @forelse ($exports as $e)
        <tr><td>{{ $e->perusahaan ?? ('#' . $e->company_id) }}</td><td>{{ $e->status }}@if ($e->galat)<br><small>{{ $e->galat }}</small>@endif</td>
            <td>{{ $e->jumlah_tabel ?? '-' }}</td><td>{{ $e->jumlah_baris ?? '-' }}</td><td>{{ $e->ukuran_byte ? number_format($e->ukuran_byte / 1024, 0, ',', '.') . ' KB' : '-' }}</td>
            <td><code>{{ $e->nama_berkas ?? '-' }}</code></td><td>{{ $e->selesai ?? '-' }}</td></tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada ekspor.</td></tr>
    @endforelse
</x-table>
@endsection
