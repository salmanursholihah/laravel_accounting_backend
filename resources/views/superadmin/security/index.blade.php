@extends('superadmin.layout')
@section('title', 'Keamanan akses')
@section('content')
<p class="hint">Akun Super Admin sangat berhak. Di sini Anda membatasi dari IP mana /platform boleh dibuka dan berapa lama sesi boleh bertahan. Setiap perubahan wajib alasan dan tercatat di audit.</p>

<div class="card" style="margin-bottom:1rem">
    <h3>Daftar IP yang diizinkan <small>{{ $aktif ? 'AKTIF' : 'nonaktif' }}</small></h3>
    @if ($bypass)<div class="alert alert-err">PLATFORM_IP_ALLOWLIST_BYPASS aktif di server: daftar IP sedang diabaikan.</div>@endif
    <p>IP Anda saat ini: <b>{{ $ipSaya }}</b></p>
    <p class="hint">Bila aktif, IP di luar daftar mendapat 403 pada semua halaman /platform (termasuk login). Sistem menolak mengaktifkan atau menghapus entri bila itu mengunci IP Anda sendiri. Di belakang proxy atau CDN, atur TrustProxies agar IP asli terbaca. Darurat terkunci: jalankan <code>php artisan platform:ip-allowlist-off</code> di server.</p>
    <x-table>
        <x-slot:head><tr><th>Alamat / CIDR</th><th>Label</th><th>Ditambahkan</th><th>Aksi</th></tr></x-slot:head>
        @forelse ($entries as $e)
            <tr><td>{{ $e->cidr }}</td><td>{{ $e->label }}</td><td>{{ $e->created_at }}</td><td>
                <form method="POST" action="{{ route('sa.security.ip.remove', $e->id) }}" class="row" style="display:inline-flex">@csrf @method('DELETE')
                    <input name="alasan" class="input" required minlength="5" placeholder="Alasan" style="width:9rem"><button class="btn btn-sm" type="submit">Hapus</button>
                </form></td></tr>
        @empty
            <tr><td colspan="4" class="empty">Belum ada alamat.</td></tr>
        @endforelse
    </x-table>
    <form method="POST" action="{{ route('sa.security.ip.add') }}" class="row">@csrf
        <div class="field"><label class="label">IP atau CIDR</label><input name="cidr" class="input" required maxlength="64" placeholder="203.0.113.5 atau 203.0.113.0/24"></div>
        <div class="field"><label class="label">Label</label><input name="label" class="input" maxlength="120" placeholder="Kantor"></div>
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm" type="submit">Tambah</button>
    </form>
    @if ($aktif)
        <form method="POST" action="{{ route('sa.security.ip.disable') }}" class="row">@csrf
            <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
            <button class="btn btn-sm" type="submit">Nonaktifkan daftar IP</button>
        </form>
    @else
        <form method="POST" action="{{ route('sa.security.ip.enable') }}" class="row">@csrf
            <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
            <button class="btn btn-sm btn-brand" type="submit" onclick="return confirm('Aktifkan daftar IP? Pastikan IP Anda ({{ $ipSaya }}) ada di daftar.')">Aktifkan daftar IP</button>
        </form>
    @endif
</div>

<div class="card">
    <h3>Batas waktu sesi Super Admin</h3>
    <p class="hint">Sesi berakhir bila tidak ada aktivitas selama batas idle, atau setelah batas maksimum sejak masuk, mana yang lebih dulu. Pengguna diminta masuk dan verifikasi 2FA lagi.</p>
    <form method="POST" action="{{ route('sa.security.session') }}" class="row">@csrf @method('PUT')
        <div class="field"><label class="label">Idle (menit, 5-240)</label><input name="idle_menit" type="number" min="5" max="240" class="input" required value="{{ $sesi['idle_menit'] }}"></div>
        <div class="field"><label class="label">Maksimum (jam, 1-24)</label><input name="maks_jam" type="number" min="1" max="24" class="input" required value="{{ $sesi['maks_jam'] }}"></div>
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
    </form>
</div>
@endsection
