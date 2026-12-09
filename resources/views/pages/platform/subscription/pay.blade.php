@extends('layouts.app')
@section('title', 'Pembayaran langganan')
@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp

<div class="head"><h2>Pembayaran langganan</h2></div>

@if ($errors->has('form'))
    <div class="alert alert-err" role="alert">{{ $errors->first('form') }}</div>
@endif

<div class="card" style="max-width:34rem">
    <h3>Ringkasan pesanan</h3>
    <p><span class="hint">Perusahaan</span><br><b>{{ $company->nama }}</b></p>
    <p><span class="hint">Paket</span><br><b>{{ $inv->plan_nama }}</b> · masa aktif {{ $inv->durasi_hari }} hari</p>
    <p><span class="hint">No. tagihan</span><br><code>{{ $inv->order_id }}</code></p>
    <p><span class="hint">Total bayar</span><br><b style="font-size:1.5rem">{{ $rp($inv->jumlah) }}</b></p>

    <p id="info-bayar" class="hint" hidden></p>

    <p style="margin-top:1rem">
        <button type="button" id="btn-bayar" class="btn btn-brand">Bayar sekarang</button>
        <a class="btn" href="{{ route('web.subscription.index') }}">Kembali</a>
    </p>
    <p class="hint">Pembayaran diproses aman oleh Midtrans. Paket aktif otomatis setelah pembayaran lunas.</p>
</div>

<form id="form-cek" method="POST" action="{{ route('web.subscription.sync', $inv->id) }}">@csrf</form>
@endsection

@push('scripts')
<script src="{{ $snap['snap_js'] }}" data-client-key="{{ $snap['client_key'] }}"></script>
<script>
(function () {
    var token = @json($inv->snap_token);
    var kembali = @json(route('web.subscription.index'));
    var btn = document.getElementById('btn-bayar');
    var info = document.getElementById('info-bayar');
    var form = document.getElementById('form-cek');

    function pesan(teks) { info.textContent = teks; info.hidden = false; }

    btn.addEventListener('click', function () {
        if (!window.snap) { pesan('Pembayaran belum siap. Muat ulang halaman ini.'); return; }
        btn.disabled = true;
        window.snap.pay(token, {
            onSuccess: function () { pesan('Pembayaran diterima. Mengaktifkan langganan…'); form.submit(); },
            onPending: function () {
                pesan('Menunggu pembayaran. Setelah membayar, klik “Cek status” di halaman langganan.');
                setTimeout(function () { window.location.href = kembali; }, 2500);
            },
            onError: function () { btn.disabled = false; pesan('Pembayaran gagal. Silakan coba lagi.'); },
            onClose: function () { btn.disabled = false; }
        });
    });
}());
</script>
@endpush
