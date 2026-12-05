@extends('superadmin.layout')
@section('title', 'Kesehatan sistem')
@section('content')
<p class="hint">Hanya metadata dan jumlah. Isi job, pesan galat, dan data tenant tidak pernah ditampilkan di platform. Setiap aksi wajib alasan dan tercatat di audit platform.</p>

<div class="grid4">
    <div class="card kpi"><small>Antrean</small><b>{{ $queue['driver'] }}</b></div>
    <div class="card kpi"><small>Job menunggu</small><b>{{ $queue['menunggu'] ?? 'n/a' }}</b></div>
    <div class="card kpi"><small>Antrean macet (&gt; 30 menit)</small><b>{{ $queue['macet'] ?? 'n/a' }}</b></div>
    <div class="card kpi"><small>Job gagal</small><b>{{ $queue['gagal'] ?? 'n/a' }}</b></div>
</div>

<div class="card" style="margin-bottom:1rem">
    <h3>Versi &amp; lingkungan</h3>
    <p>@foreach ($runtime as $k => $v)<span style="margin-right:1.2rem"><small>{{ $k }}</small> <b>{{ $v }}</b></span>@endforeach</p>
</div>

<div class="card" style="margin-bottom:1rem">
    <h3>Mode pemeliharaan <small>{{ $maint['aktif'] ? 'AKTIF' : 'nonaktif' }}</small></h3>
    @if ($maint['aktif'])
        <p>Sejak {{ $maint['sejak'] }}. Pesan: {{ $maint['pesan'] }}@if ($maint['otomatis'] && $maint['perkiraan_selesai']) <small>(berakhir otomatis pada {{ $maint['perkiraan_selesai'] }})</small>@endif</p>
        <form method="POST" action="{{ route('sa.health.maintenance.disable') }}" class="row">@csrf
            <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
            <button class="btn btn-sm btn-brand" type="submit">Nonaktifkan</button>
        </form>
    @else
        <p class="hint">Saat aktif, semua pengguna perusahaan melihat halaman pemeliharaan (503). Halaman /platform dan webhook penyedia tetap berjalan. Jadwalkan pemberitahuan lebih dulu di Komunikasi.</p>
        <form method="POST" action="{{ route('sa.health.maintenance.enable') }}" class="row">@csrf
            <div class="field"><label class="label">Pesan untuk pengguna</label><input name="pesan" class="input" required maxlength="300"></div>
            <div class="field"><label class="label">Perkiraan selesai</label><input name="perkiraan_selesai" type="datetime-local" class="input"></div>
            <div class="field"><label class="label"><input type="checkbox" name="berakhir_otomatis" value="1"> Berakhir otomatis pada perkiraan selesai</label></div>
            <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
            <button class="btn btn-sm" type="submit" onclick="return confirm('Aktifkan mode pemeliharaan? Semua pengguna tenant akan ditolak sementara.')">Aktifkan</button>
        </form>
    @endif
</div>

<h3>Job gagal</h3>
<x-table>
    <x-slot:head><tr><th>Gagal pada</th><th>Job</th><th>Antrean</th><th>Galat</th><th>Aksi</th></tr></x-slot:head>
    @forelse ($failed as $j)
        <tr><td>{{ $j->failed_at }}</td><td>{{ $j->job }}</td><td>{{ $j->queue }}</td><td>{{ $j->galat }}</td><td>
            @foreach (['retry' => 'Coba ulang', 'forget' => 'Hapus'] as $k => $lbl)
                <form method="POST" action="{{ route('sa.health.jobs.' . $k, $j->uuid) }}" class="row" style="display:inline-flex">@csrf
                    <input name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:9rem"><button class="btn btn-sm" type="submit">{{ $lbl }}</button>
                </form>
            @endforeach
        </td></tr>
    @empty
        <tr><td colspan="5" class="empty">Tidak ada job gagal.</td></tr>
    @endforelse
</x-table>

<h3>Hitung ulang HPP tertunda</h3>
<p class="hint">Penanda lebih lama dari {{ config('platform_ops.recalc_stuck_minutes') }} menit dihitung macet (penjadwal berjalan tiap 5 menit). Tanpa nama barang atau gudang.</p>
<x-table>
    <x-slot:head><tr><th>Perusahaan</th><th>Menunggu</th><th>Macet</th><th>Tertua dari tanggal</th><th>Gagal 24 jam</th><th>Aksi</th></tr></x-slot:head>
    @forelse ($recalc as $r)
        <tr><td>{{ $r->nama }}</td><td>{{ $r->jumlah }}</td><td>{{ $r->macet }}</td><td>{{ $r->tertua }}</td><td>{{ $r->gagal_24j }}</td><td>
            <form method="POST" action="{{ route('sa.health.recalc.run', $r->company_id) }}" class="row" style="display:inline-flex">@csrf
                <input name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:9rem"><button class="btn btn-sm" type="submit">Jalankan sekarang</button>
            </form></td></tr>
    @empty
        <tr><td colspan="6" class="empty">Tidak ada hitung ulang tertunda.</td></tr>
    @endforelse
</x-table>

<h3>Pemeriksaan integritas</h3>
@if ($run)
    <p>Terakhir {{ $run->mulai }} ({{ $run->pemicu }}): <b>{{ $run->status }}</b>, {{ $run->perusahaan_diperiksa }} perusahaan, {{ $run->total_temuan }} temuan.</p>
@else
    <p class="na">Belum pernah dijalankan (terjadwal 02:30 tiap malam).</p>
@endif
@if ($findings->isNotEmpty())
    <x-table>
        <x-slot:head><tr><th>Perusahaan</th><th>Pemeriksaan</th><th>Jumlah baris bermasalah</th></tr></x-slot:head>
        @foreach ($findings as $f)<tr><td>{{ $f->nama }}</td><td>{{ $checks[$f->cek] ?? $f->cek }}</td><td>{{ $f->jumlah ?? 'pemeriksaan galat' }}</td></tr>@endforeach
    </x-table>
@endif
<form method="POST" action="{{ route('sa.health.integrity.run') }}" class="row">@csrf
    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
    <button class="btn btn-sm" type="submit">Jalankan sekarang</button>
</form>

<h3>Webhook</h3>
<x-table>
    <x-slot:head><tr><th>Penyedia</th><th>Total</th><th>Gagal</th><th>Tertunda</th><th>Macet</th><th>Terakhir diterima</th></tr></x-slot:head>
    @forelse ($webhook['providers'] as $p)
        <tr><td>{{ $p->provider }}</td><td>{{ (int) $p->total }}</td><td>{{ (int) $p->gagal }}</td><td>{{ (int) $p->tertunda }}</td><td>{{ (int) $p->macet }}</td><td>{{ $p->terakhir }}</td></tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada webhook.</td></tr>
    @endforelse
</x-table>
@endsection
