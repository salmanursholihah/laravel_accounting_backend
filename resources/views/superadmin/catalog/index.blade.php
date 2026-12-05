@extends('superadmin.layout')
@section('title', 'Katalog aplikasi')
@section('content')
<p class="hint">Daftar layanan di menu Toko Aplikasi tiap perusahaan. Nama, deskripsi, harga (informasi; penagihan manual), status Tersedia/Segera, urutan, dan tampil/sembunyi diatur di sini. Akses per paket atau per perusahaan tetap diatur lewat Feature flag. Pemasang dihitung dari layanan yang sudah siap, hanya jumlah dan nama perusahaan.</p>
<x-table>
    <x-slot:head><tr><th>#</th><th>Aplikasi</th><th>Grup</th><th>Harga</th><th>Status</th><th>Tampil</th><th>Pemasang</th></tr></x-slot:head>
    @foreach ($apps as $a)
        @php $p = $pasang[$a->kode]; @endphp
        <tr>
            <td>{{ $a->urutan }}</td><td><b>{{ $a->nama }}</b><br><small>{{ $a->kode }}</small></td><td>{{ $a->grup }}</td>
            <td>{{ $a->harga !== null && (float) $a->harga > 0 ? 'Rp ' . number_format((float) $a->harga, 0, ',', '.') : 'Gratis' }}</td>
            <td>{{ $a->status === 'segera' ? 'Segera' : 'Tersedia' }}</td><td>{{ $a->is_active ? 'ya' : 'disembunyikan' }}</td>
            <td>@if ($p['jumlah'] === null)<span class="na">tidak dilacak</span>@else {{ $p['jumlah'] }} perusahaan @if ($p['contoh'])<br><small>{{ implode(', ', $p['contoh']) }}</small>@endif @endif</td>
        </tr>
        <tr><td colspan="7">
            <details><summary class="btn btn-sm">Ubah {{ $a->nama }}</summary>
                <form method="POST" action="{{ route('sa.catalog.update', $a->kode) }}" class="row">@csrf @method('PUT')
                    <div class="field"><label class="label">Nama</label><input name="nama" class="input" required maxlength="120" value="{{ $a->nama }}"></div>
                    <div class="field"><label class="label">Deskripsi</label><input name="deskripsi" class="input" maxlength="500" value="{{ $a->deskripsi }}"></div>
                    <div class="field"><label class="label">Harga / bulan (Rp)</label><input name="harga" type="number" min="0" step="1" class="input" value="{{ $a->harga !== null ? (int) $a->harga : '' }}"></div>
                    <div class="field"><label class="label">Status</label><select name="status" class="input"><option value="tersedia" @selected($a->status === 'tersedia')>Tersedia</option><option value="segera" @selected($a->status === 'segera')>Segera</option></select></div>
                    <div class="field"><label class="label">Urutan</label><input name="urutan" type="number" min="0" class="input" value="{{ $a->urutan }}"></div>
                    <div class="field"><label class="label"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)> Tampil di katalog</label></div>
                    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
                    <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
                </form>
            </details>
        </td></tr>
    @endforeach
</x-table>
@endsection
