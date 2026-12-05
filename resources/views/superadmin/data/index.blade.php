@extends('superadmin.layout')
@section('title', 'Backup & data')
@section('content')
@if ($fake)<div class="card" style="border-color:#c60;margin-bottom:1rem"><b>Driver backup = fake.</b> Tombol di bawah hanya MENCATAT, tidak menyalin data. Backup sungguhan (XtraBackup + binlog) dijalankan di luar aplikasi; catat hasilnya lewat "Catat backup eksternal".</div>@elseif ($driver === 'mysqldump')<div class="card" style="margin-bottom:1rem"><b>Driver backup = mysqldump (sungguhan).</b> Dump penuh dikompres ke <code>storage/app/backups/platform</code> di server. Berkas tidak bisa diunduh dari halaman ini karena berisi seluruh data tenant; salin dari server oleh operator, lalu simpan juga di luar server. Uji restore memeriksa checksum dan keutuhan dump.</div>@endif
@if ($stale)<div class="card" style="border-color:#c33;margin-bottom:1rem"><b>Peringatan:</b> {{ $last ? 'backup sukses terakhir lebih tua dari ' . config('platform_ops.backup_stale_hours') . ' jam' : 'belum ada backup sukses tercatat' }}.</div>@endif
@foreach ($warnings as $w)<div class="card" style="border-color:#c33;margin-bottom:1rem"><b>Peringatan:</b> {{ $w['teks'] }}</div>@endforeach
@if (! $fake)<div class="card" style="margin-bottom:1rem">
    <b>Salinan luar server:</b> {{ $offsiteOn ? 'aktif ke disk "' . $offsiteDisk . '"' : 'MATI (isi PLATFORM_OFFSITE_DISK di .env)' }}.
    <b>Uji restore sungguhan:</b> {{ $realTestOn ? 'aktif' : 'mati (isi PLATFORM_RESTORE_REAL=true di .env)' }}{{ $lastRealTest ? '; terakhir ' . $lastRealTest->selesai . ' (' . $lastRealTest->status . ')' : '' }}.
    @if ($offsiteOn)<br><span class="hint">Dump berisi seluruh data tenant. Pakai bucket privat dengan enkripsi di sisi penyimpanan dan akses terbatas; berkas dikirim apa adanya (gzip), bukan terenkripsi oleh aplikasi.</span>@endif
</div>@endif

<h3>Backup</h3>
<p>Terakhir sukses: {{ $last ? $last->selesai . ' (' . $last->jenis . ', ' . $last->driver . ')' : 'belum ada' }}. Uji restore terakhir: {{ $lastTest ? $lastTest->selesai . ' (' . $lastTest->status . ')' : 'belum pernah' }}. Target: uji restore minimal sekali per kuartal. Pemulihan ke produksi dilakukan manual oleh operator server, bukan dari halaman ini.</p>
<form method="POST" action="{{ route('sa.data.backup.run') }}" class="row">@csrf
    <div class="field"><label class="label">Jenis</label><select name="jenis" class="input"><option value="full">full</option>@if ($driver !== 'mysqldump')<option value="binlog">binlog</option>@endif</select></div>
    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
    <button class="btn btn-sm btn-brand" type="submit">Jalankan backup ({{ $driver }})</button>
</form>
<details><summary>Catat backup eksternal</summary>
<form method="POST" action="{{ route('sa.data.backup.external') }}" class="row">@csrf
    <div class="field"><label class="label">Jenis</label><select name="jenis" class="input"><option>full</option><option>binlog</option><option>manual</option></select></div>
    <div class="field"><label class="label">Ukuran (MB)</label><input name="ukuran_mb" type="number" min="0" class="input" required></div>
    <div class="field"><label class="label">Label lokasi (bukan kredensial)</label><input name="lokasi_label" class="input" required maxlength="190"></div>
    <div class="field"><label class="label">Checksum</label><input name="checksum" class="input" maxlength="80"></div>
    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
    <button class="btn btn-sm" type="submit">Catat</button>
</form></details>
<x-table>
    <x-slot:head><tr><th>#</th><th>Mulai</th><th>Jenis</th><th>Driver</th><th>Status</th><th>Ukuran</th><th>Lokasi</th><th>Salinan luar</th><th>Pesan</th><th>Aksi</th></tr></x-slot:head>
    @forelse ($runs as $r)
        <tr><td>{{ $r->id }}</td><td>{{ $r->mulai }}</td><td>{{ $r->jenis }}{{ $r->uji_tipe === 'sungguhan' ? ' (sungguhan)' : '' }}{{ $r->sumber_id ? ' dari #' . $r->sumber_id : '' }}</td><td>{{ $r->driver }}</td><td>{{ $r->status }}</td>
            <td>{{ $r->ukuran_bytes !== null ? number_format($r->ukuran_bytes / 1048576, 1, ',', '.') . ' MB' : '-' }}</td><td>{{ $r->lokasi_label }}</td><td>@if ($r->salinan_status){{ $r->salinan_status }}@if ($r->salinan_label)<br><small>{{ $r->salinan_label }}</small>@endif @if ($r->salinan_status === 'gagal')<br><small>{{ $r->salinan_pesan }}</small>@endif @else - @endif</td><td>{{ $r->pesan }}</td>
            <td>@if ($r->status === 'sukses' && $r->jenis !== 'uji_restore' && $r->driver !== 'manual')
                <form method="POST" action="{{ route('sa.data.backup.test', $r->id) }}" class="row" style="display:inline-flex">@csrf<input name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:8rem"><button class="btn btn-sm" type="submit" name="mode" value="berkas">Uji restore</button>@if ($realTestOn && $r->driver === 'mysqldump')<button class="btn btn-sm" type="submit" name="mode" value="sungguhan">Uji restore sungguhan</button>@endif</form>
                @if ($offsiteOn && $r->jenis === 'full' && $r->driver === 'mysqldump' && $r->salinan_status !== 'sukses')
                <form method="POST" action="{{ route('sa.data.backup.offsite', $r->id) }}" class="row" style="display:inline-flex">@csrf<input name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:8rem"><button class="btn btn-sm" type="submit">Salin ke luar server</button></form>
                @endif
            @endif</td></tr>
    @empty
        <tr><td colspan="10" class="empty">Belum ada riwayat backup.</td></tr>
    @endforelse
</x-table>

<h3>Permintaan data pribadi (UU PDP)</h3>
<p class="hint">Penghapusan = anonimisasi akun (nama, email, sandi, 2FA, riwayat login). Jurnal, faktur, dan log audit tenant dipertahankan sesuai kewajiban retensi dokumen keuangan. Data pelanggan/karyawan milik perusahaan: ditangani Owner perusahaan. Batas tanggapan {{ config('platform_ops.data_request_days') }} hari. Email tidak masuk log audit.</p>
<form method="POST" action="{{ route('sa.data.requests.store') }}" class="row">@csrf
    <div class="field"><label class="label">Email pengguna</label><input name="email" type="email" class="input" required></div>
    <div class="field"><label class="label">Jenis</label><select name="jenis" class="input"><option value="hapus">Hapus (anonimkan)</option><option value="ekspor">Ekspor data akun</option></select></div>
    <button class="btn btn-sm" type="submit">Catat permintaan</button>
</form>
<x-table>
    <x-slot:head><tr><th>Diterima</th><th>Pengguna</th><th>Jenis</th><th>Batas</th><th>Status</th><th>Aksi</th></tr></x-slot:head>
    @forelse ($requests as $q)
        <tr><td>{{ $q->diterima_pada }}</td><td>{{ $q->label }}</td><td>{{ $q->jenis }}</td><td>{{ $q->batas_waktu }}</td><td>{{ $q->status }}{{ $q->catatan ? ': ' . $q->catatan : '' }}</td>
            <td>@if ($q->status === 'diterima')
                @php $acts = $q->jenis === 'hapus' ? ['anonymize' => 'Anonimkan', 'reject' => 'Tolak'] : ['export' => 'Ekspor', 'reject' => 'Tolak']; @endphp
                @foreach ($acts as $k => $lbl)
                    <form method="POST" action="{{ route('sa.data.requests.' . $k, $q->id) }}" class="row" style="display:inline-flex">@csrf<input name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:8rem"><button class="btn btn-sm" type="submit">{{ $lbl }}</button></form>
                @endforeach
            @endif</td></tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada permintaan.</td></tr>
    @endforelse
</x-table>

<h3>Retensi</h3>
<p class="hint">Dijalankan tiap Minggu 03:30. Log audit platform, jurnal, dan dokumen tenant tidak pernah dihapus oleh retensi.</p>
<x-table>
    <x-slot:head><tr><th>Data</th><th>Simpan (hari)</th><th>Aktif</th><th>Terakhir</th><th></th></tr></x-slot:head>
    @foreach ($policies as $p)
        @php $f = 'pol-' . $p->kunci; @endphp
        <tr><td>{{ $p->label }}<form id="{{ $f }}" method="POST" action="{{ route('sa.data.retention.update', $p->kunci) }}">@csrf @method('PUT')</form></td>
            <td><input form="{{ $f }}" name="hari" type="number" min="7" class="input" value="{{ $p->hari }}" style="width:6rem"></td>
            <td><input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($p->is_active)></td>
            <td>{{ $p->terakhir_jalan ? $p->terakhir_jalan . ' (' . (int) $p->terakhir_dihapus . ' baris)' : '-' }}</td>
            <td><input form="{{ $f }}" name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:8rem"> <button form="{{ $f }}" class="btn btn-sm" type="submit">Simpan</button></td></tr>
    @endforeach
</x-table>
<form method="POST" action="{{ route('sa.data.retention.run') }}" class="row">@csrf
    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
    <button class="btn btn-sm" type="submit" onclick="return confirm('Hapus data yang melewati batas retensi sekarang?')">Jalankan retensi sekarang</button>
</form>
<h3>Ekspor per perusahaan</h3>
<p class="hint">Ekspor satu perusahaan ke berkas di server; pemulihan lewat artisan. <a href="{{ route('sa.exports.index') }}">Buka menu ekspor</a>.</p>
@endsection
