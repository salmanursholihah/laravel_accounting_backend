{{-- Props: $action, $p (null = baru), $flags --}}
@php $ft = $p ? (array) json_decode($p->features_json ?? '[]', true) : []; $v = fn ($k) => old($k, $p->{$k} ?? ''); @endphp
<form method="POST" action="{{ $action }}" class="row" style="flex-direction:column;align-items:stretch">@csrf
    @if ($p) @method('PUT') @else <div class="field"><label class="label">Kode (huruf kecil)</label><input name="kode" class="input" required maxlength="30" value="{{ old('kode') }}"></div> @endif
    <div class="field"><label class="label">Nama</label><input name="nama" class="input" required maxlength="80" value="{{ $v('nama') }}"></div>
    <div class="field"><label class="label">Deskripsi</label><input name="deskripsi" class="input" maxlength="500" value="{{ $v('deskripsi') }}"></div>
    <div class="row">
        @foreach (['max_users' => 'Maks. pengguna', 'max_companies' => 'Perusahaan/akun', 'max_tx_month' => 'Transaksi/bulan', 'max_file_mb' => 'Berkas (MB)', 'masa_aktif_hari' => 'Masa aktif (hari)', 'trial_days' => 'Trial (hari)', 'urutan' => 'Urutan (naik/turun)', 'harga_bulanan' => 'Harga/bulan (info)'] as $k => $l)
            <div class="field"><label class="label">{{ $l }}</label><input name="{{ $k }}" type="number" min="0" class="input" value="{{ $v($k) }}" placeholder="{{ in_array($k, ['trial_days', 'urutan', 'harga_bulanan']) ? '' : 'kosong = tanpa batas' }}"></div>
        @endforeach
    </div>
    <div class="field"><label class="label">Fitur tambahan dalam paket</label>
        @foreach ($flags as $f)<label style="display:block"><input type="checkbox" name="features[]" value="{{ $f->kode }}" @checked(in_array($f->kode, old('features', $ft)))> {{ $f->nama }} <small>({{ $f->kode }})</small></label>@endforeach
    </div>
    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5" maxlength="500"></div>
    <div><button class="btn btn-sm btn-brand" type="submit">Simpan</button></div>
</form>
