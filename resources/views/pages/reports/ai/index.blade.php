@extends('layouts.app')
@section('title', 'Analisa AI')
@section('content')
<div class="head">
    <h2>Analisa AI</h2>
</div>
@include('pages.partials._form_errors')

<div class="card" style="margin-bottom:1rem">
    <p>Tanyakan data usaha dengan bahasa biasa, misalnya <em>"Mengapa laba bulan ini turun dibanding bulan lalu?"</em> atau <em>"Piutang mana yang perlu ditagih?"</em></p>
    <p class="hint">Yang dikirim ke penyedia AI hanya ringkasan angka (penjualan per bulan, piutang, utang, laba rugi, saldo kas/bank). Tidak ada transaksi mentah, alamat, kontak, atau NPWP.
        @if ($config['kirim_nama']) Nama pelanggan teratas ikut dikirim. @else Nama pelanggan diganti "Pelanggan A, B, ...". @endif
        Jawaban AI bisa keliru, jadi periksa angkanya sebelum dipakai mengambil keputusan.</p>
</div>

@if ($canAsk && $aktif)
<form method="POST" action="{{ route('web.reports.ai.ask') }}" class="card" style="margin-bottom:1rem">
    @csrf
    <x-form.textarea name="pertanyaan" label="Pertanyaan" rows="3" maxlength="500" />
    <div class="actions"><button type="submit" class="btn btn-brand">Tanya</button></div>
</form>
@elseif (! $aktif)
<div class="card" style="margin-bottom:1rem"><p>Analisa AI belum aktif. @if ($canConfig) Isi kunci API di bawah, lalu aktifkan. @else Minta pemilik perusahaan mengaktifkannya. @endif</p></div>
@endif

@if ($canConfig)
<form method="POST" action="{{ route('web.reports.ai.config') }}" class="card" style="margin-bottom:1rem">
    @csrf
    @method('PUT')
    <div class="grid2">
        <x-form.input name="api_key" label="Kunci API Anthropic" type="password" autocomplete="new-password"
            hint="{{ $config['api_key'] ? 'Tersimpan: ' . $config['api_key'] . '. Kosongkan bila tidak diganti.' : 'Belum diisi.' }}" />
        <x-form.input name="model" label="Model" :value="$config['model']" maxlength="60" />
        <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" :value="$config['status']" />
        <x-form.checkbox name="kirim_nama" label="Kirim nama pelanggan teratas (bukan nama samaran)" :checked="$config['kirim_nama']" />
    </div>
    <div class="actions"><button type="submit" class="btn">Simpan pengaturan</button></div>
</form>
@endif

<h3 style="margin:1rem 0 .5rem">Riwayat</h3>
@forelse ($history as $h)
    <div class="card" style="margin-bottom:.75rem">
        <p><strong>{{ $h->pertanyaan }}</strong></p>
        <p class="hint">{{ $h->penanya ?: '—' }} · {{ \Carbon\Carbon::parse($h->created_at)->format('d/m/Y H:i') }}</p>
        @if ($h->status === 'berhasil')
            <p>{!! nl2br(e($h->jawaban)) !!}</p>
        @else
            <p><x-ui.badge tone="off">Gagal</x-ui.badge> {{ $h->galat }}</p>
        @endif
    </div>
@empty
    <p class="empty">Belum ada pertanyaan.</p>
@endforelse
@endsection
