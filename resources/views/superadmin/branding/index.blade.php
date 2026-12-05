@extends('superadmin.layout')
@section('title', 'Tampilan & logo')
@section('content')
<p class="hint">Berlaku untuk seluruh aplikasi: halaman login, panel semua tenant, dan /platform. Mode gelap tetap memakai palet gelap bawaan. Warna utama dan menu samping harus cukup gelap agar teks putih terbaca. Logo PNG/JPEG/WebP maksimal 512 KB (SVG tidak diterima demi keamanan). Setiap perubahan dicatat di log platform.</p>

<div class="card">
    <form method="POST" action="{{ route('sa.branding.update') }}" enctype="multipart/form-data" class="row" id="bform">@csrf
        <div class="field"><label class="label">Nama aplikasi</label><input name="nama" class="input" required maxlength="40" value="{{ old('nama', $b['nama']) }}"></div>
        <div class="field"><label class="label">Warna utama (tombol, tautan)</label><input type="color" name="warna_utama" id="c1" value="{{ old('warna_utama', $b['warna_utama']) }}"></div>
        <div class="field"><label class="label">Warna aksen</label><input type="color" name="warna_aksen" id="c2" value="{{ old('warna_aksen', $b['warna_aksen']) }}"></div>
        <div class="field"><label class="label">Warna menu samping</label><input type="color" name="warna_rail" id="c3" value="{{ old('warna_rail', $b['warna_rail']) }}"></div>
        <div class="field"><label class="label">Logo @if ($b['ada_logo'])<small>(sudah ada)</small>@endif</label><input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
            @if ($b['ada_logo'])<label class="check"><input type="checkbox" name="hapus_logo" value="1"> hapus logo</label>@endif
        </div>
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5" maxlength="500"></div>
        <button class="btn btn-brand" type="submit">Simpan</button>
    </form>
    @foreach (['logo', 'nama', 'warna_utama', 'warna_aksen', 'warna_rail', 'form'] as $k)@error($k)<p class="err">{{ $message }}</p>@enderror @endforeach
</div>

<div class="card">
    <h3>Pratinjau</h3>
    <div id="pv" style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
        <div id="pv-rail" style="background:{{ $b['warna_rail'] }};padding:.8rem 1rem;border-radius:10px;display:flex;align-items:center;gap:.6rem;color:#fff">
            <span id="pv-logo" style="width:40px;height:40px;border-radius:12px;background:{{ $b['warna_aksen'] }};display:grid;place-items:center;overflow:hidden">
                @if ($b['ada_logo'])<img src="{{ $b['logo_url'] }}" alt="" style="width:100%;height:100%;object-fit:contain">@else<b>{{ mb_strtoupper(mb_substr($b['nama'], 0, 1)) }}</b>@endif
            </span><b>{{ $b['nama'] }}</b>
        </div>
        <button type="button" id="pv-btn" class="btn" style="background:{{ $b['warna_utama'] }};border-color:{{ $b['warna_utama'] }};color:#fff">Tombol utama</button>
    </div>
</div>

<div class="card">
    <h3>Kembalikan ke bawaan</h3>
    @include('superadmin.partials.reason-form', ['action' => route('sa.branding.reset'), 'label' => 'Kembalikan ke bawaan', 'danger' => true])
</div>
<script>
(function(){var $=function(i){return document.getElementById(i)};
$('c1').addEventListener('input',function(){$('pv-btn').style.background=$('pv-btn').style.borderColor=this.value});
$('c2').addEventListener('input',function(){$('pv-logo').style.background=this.value});
$('c3').addEventListener('input',function(){$('pv-rail').style.background=this.value});})();
</script>
@endsection
