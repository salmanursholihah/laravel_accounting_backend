@extends('superadmin.layout')
@section('title', 'Integrasi platform')
@section('content')
<p class="hint">Default global platform. Rahasia disimpan terenkripsi dan hanya tampil tersamar; kosongkan isian untuk mempertahankan nilai lama. Log audit mencatat kolom mana yang berubah, tidak pernah nilainya. Kunci Analisa AI bawaan hanya dipakai perusahaan yang mengaktifkan Analisa AI tetapi tidak mengisi kunci sendiri. SMTP pengirim aktif menggantikan pengaturan email server (berlaku setelah worker antrean dimulai ulang). Midtrans platform dipakai perusahaan untuk membayar langganan paket (halaman Langganan di panel). Daftarkan <code>{{ url('/api/v1/webhooks/midtrans-platform') }}</code> sebagai Payment Notification URL di dashboard Midtrans platform; tanpa itu, perusahaan tetap bisa memakai tombol Cek status.</p>

@php $opt = fn ($v, $cur) => $v === $cur ? 'selected' : ''; @endphp
@foreach ($cards as $kunci => $c)
    @php $m = $c['meta']; @endphp
    <div class="card" style="margin-bottom:1rem">
        <h3>{{ $c['def']['label'] }} <small>{{ ($m['status'] ?? 'nonaktif') === 'aktif' ? 'aktif' : 'nonaktif' }}</small></h3>
        <form method="POST" action="{{ route('sa.integrations.update', $kunci) }}" class="row">@csrf @method('PUT')
            @if ($kunci === 'ai')
                <div class="field"><label class="label">Model</label><input name="model" class="input" required value="{{ $m['model'] ?? 'claude-sonnet-5-5' }}"></div>
            @elseif ($kunci === 'smtp')
                <div class="field"><label class="label">Host</label><input name="host" class="input" value="{{ $m['host'] ?? '' }}"></div>
                <div class="field"><label class="label">Port</label><input name="port" type="number" class="input" value="{{ $m['port'] ?? 587 }}"></div>
                <div class="field"><label class="label">Pengguna</label><input name="username" class="input" autocomplete="off" value="{{ $m['username'] ?? '' }}"></div>
                <div class="field"><label class="label">Enkripsi</label><select name="encryption" class="input">@foreach (['tls', 'ssl', 'none'] as $e)<option value="{{ $e }}" {{ $opt($e, $m['encryption'] ?? 'tls') }}>{{ $e }}</option>@endforeach</select></div>
                <div class="field"><label class="label">Email pengirim</label><input name="from_address" type="email" class="input" value="{{ $m['from_address'] ?? '' }}"></div>
                <div class="field"><label class="label">Nama pengirim</label><input name="from_name" class="input" value="{{ $m['from_name'] ?? '' }}"></div>
            @else
                <div class="field"><label class="label">Mode</label><select name="mode" class="input">@foreach (['sandbox', 'live'] as $e)<option value="{{ $e }}" {{ $opt($e, $m['mode'] ?? 'sandbox') }}>{{ $e }}</option>@endforeach</select></div>
            @endif
            @foreach ($c['def']['rahasia'] as $f => $label)
                <div class="field"><label class="label">{{ $label }} <small>{{ $c['masked'][$f] ?? 'belum diisi' }}</small></label>
                    <input name="rahasia[{{ $f }}]" type="password" class="input" autocomplete="new-password" placeholder="kosong = tetap">
                    @if ($c['masked'][$f])<label><input type="checkbox" name="hapus[]" value="{{ $f }}"> hapus</label>@endif
                </div>
            @endforeach
            <div class="field"><label class="label">Status</label><select name="status" class="input">@foreach (['nonaktif', 'aktif'] as $e)<option value="{{ $e }}" {{ $opt($e, $m['status'] ?? 'nonaktif') }}>{{ $e }}</option>@endforeach</select></div>
            <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
            <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
        </form>
    </div>
@endforeach

<h3>Pantauan webhook</h3>
<p class="hint">Hanya jumlah dan waktu. Isi payload transaksi tidak pernah dibaca atau ditampilkan di platform. "Macet" = diterima tetapi belum diproses lebih dari 10 menit.</p>
<x-table>
    <x-slot:head><tr><th>Penyedia</th><th>Total</th><th>Gagal</th><th>Tertunda</th><th>Macet</th><th>Tanda tangan tidak valid</th><th>Terakhir diterima</th></tr></x-slot:head>
    @forelse ($webhook['providers'] as $p)
        <tr><td>{{ $p->provider }}</td><td>{{ (int) $p->total }}</td><td>{{ (int) $p->gagal }}</td><td>{{ (int) $p->tertunda }}</td><td>{{ (int) $p->macet }}</td><td>{{ (int) $p->tanda_tangan_tidak_valid }}</td><td>{{ $p->terakhir }}</td></tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada webhook.</td></tr>
    @endforelse
</x-table>
@if ($webhook['per_perusahaan']->isNotEmpty())
    <h4>Perusahaan dengan webhook gagal</h4>
    <x-table>
        <x-slot:head><tr><th>Perusahaan</th><th>Gagal</th></tr></x-slot:head>
        @foreach ($webhook['per_perusahaan'] as $p)<tr><td>{{ $p->nama ?? 'tanpa perusahaan' }}</td><td>{{ (int) $p->gagal }}</td></tr>@endforeach
    </x-table>
@endif
<div class="card" style="margin-top:1rem">
    <h3>Uji kirim SMTP</h3>
    <p class="hint">Mengirim satu email uji lewat pengaturan email yang berlaku sekarang (SMTP platform bila aktif, bila tidak .env). Alamat tujuan tidak disimpan.</p>
    <form method="POST" action="{{ route('sa.integrations.smtp-test') }}" class="row">@csrf
        <div class="field"><label class="label">Kirim ke</label><input name="tujuan" type="email" class="input" required maxlength="190"></div>
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm" type="submit">Kirim email uji</button>
    </form>
</div>
@endsection
