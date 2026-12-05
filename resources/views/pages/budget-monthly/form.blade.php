@extends('layouts.app')
@section('title', $req ? 'Ubah RAB Bulanan ' . ($req->nomor ?? '(draft)') : 'Susun RAB Bulanan')
@section('content')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $action = $req ? route('web.ledger.budget-monthly.update', $req->id) : route('web.ledger.budget-monthly.store');
    $cur = old('plan', collect($row['chosen'])->map(fn ($c) => $c + ['pilih' => '1'])->all());
    $cur = is_array($cur) ? $cur : [];
    $extra = old('items', $row['extra']);
    $extra = is_array($extra) ? array_values($extra) : [];
    while (count($extra) < 2) { $extra[] = []; }
    $saran = array_values(array_unique(array_merge($kategori, ['Hardware', 'Peripheral', 'Maintenance', 'Kursus / Pelatihan'])));
@endphp
@include('pages.partials._form_errors')

@if (! $req)
<form method="GET" action="{{ route('web.ledger.budget-monthly.create') }}" class="card">
    <h3 style="margin:0 0 .5rem">1. Pilih divisi dan tahun RAB Tahunan</h3>
    <div class="grid2">
        <label class="fld"><span>Divisi</span>
            <select class="input" name="division_id" @if (count($divisi) === 1) disabled @endif>
                @if (count($divisi) !== 1)<option value="">— Pilih divisi —</option>@endif
                @foreach ($divisi as $id => $t)<option value="{{ $id }}" @selected((int) $row['division_id'] === (int) $id)>{{ $t }}</option>@endforeach
            </select>
        </label>
        <label class="fld"><span>Tahun anggaran</span>
            <select class="input" name="tahun">
                @forelse ($tahunList as $t)<option value="{{ $t }}" @selected((int) $row['tahun'] === (int) $t)>{{ $t }}</option>@empty<option value="">— belum ada RAB Tahunan final —</option>@endforelse
            </select>
        </label>
    </div>
    @if (count($divisi) === 1)<input type="hidden" name="division_id" value="{{ array_key_first($divisi) }}">@endif
    <div class="actions"><button type="submit" class="btn">Tampilkan item RAB Tahunan</button></div>
</form>
@endif

@if (! $plan)
    <div class="card"><p class="empty">@if ($req) RAB Tahunan acuan tidak ditemukan. @elseif ((int) $row['division_id'] === 0) Pilih divisi terlebih dulu. @else Divisi ini belum punya RAB Tahunan yang disetujui. RAB Bulanan mengacu ke RAB Tahunan, jadi RAB Tahunan harus final dulu. @endif</p></div>
@else
<form method="POST" class="card" action="{{ $action }}">
    @csrf
    @if ($req) @method('PUT') @endif
    @if ($req && $req->status === 'ditolak')
        <div class="alert alert-err" role="status">RAB Bulanan ini ditolak: {{ $req->alasan_tolak }}. Perbaiki lalu ajukan ulang.</div>
    @endif
    @if (! $req)
        <input type="hidden" name="division_id" value="{{ $row['division_id'] }}">
        <input type="hidden" name="tahun" value="{{ $row['tahun'] }}">
    @endif
    <h3 style="margin:0 0 .5rem">{{ $req ? '' : '2. ' }}RAB Bulanan, acuan {{ $plan->nomor }} (tahun {{ $plan->tahun }})</h3>
    <div class="grid2">
        <label class="fld"><span>Bulan pengeluaran</span>
            <select class="input" name="bulan" required>
                @foreach ($bulan as $n => $t)<option value="{{ $n }}" @selected((int) old('bulan', $row['bulan']) === (int) $n)>{{ $t }} {{ $plan->tahun }}</option>@endforeach
            </select>
        </label>
        <x-form.input name="keterangan" label="Keterangan / dasar pengajuan" :value="$row['keterangan'] ?? null" maxlength="1000" />
    </div>

    <h3 style="margin:1rem 0 .4rem">Item dari RAB Tahunan</h3>
    <p class="hint">Centang item yang dibutuhkan bulan ini. Setiap item hanya boleh diajukan sekali; item yang sudah diajukan (menunggu atau disetujui) tidak muncul lagi. Bulan ini boleh tanpa item RAB Tahunan. Volume dan harga boleh disesuaikan dengan kenyataan.</p>
    @if ($tersedia->isEmpty())
        <p class="empty">Tidak ada item RAB Tahunan yang masih bisa diajukan.</p>
    @else
        <x-table>
            <x-slot:head><tr><th>Pilih</th><th>Item</th><th class="r">Volume</th><th>Satuan</th><th class="r">Harga satuan</th><th class="r">Jumlah RAB Tahunan</th></tr></x-slot:head>
            @foreach ($tersedia as $it)
                @php $c = $cur[$it->id] ?? []; @endphp
                <tr>
                    <td><input type="checkbox" name="plan[{{ $it->id }}][pilih]" value="1" @checked(($c['pilih'] ?? '') === '1') aria-label="Pilih {{ $it->uraian }}"></td>
                    <td>{{ $it->uraian }}<span class="ap-sub">{{ $it->kategori }}@if ($it->is_online) *@endif</span></td>
                    <td class="r"><input class="input" style="width:6rem;text-align:right" name="plan[{{ $it->id }}][volume]" value="{{ $c['volume'] ?? rtrim(rtrim((string) $it->volume, '0'), '.') }}" inputmode="decimal" aria-label="Volume {{ $it->uraian }}"></td>
                    <td>{{ $it->satuan }}</td>
                    <td class="r"><input class="input" style="width:9rem;text-align:right" name="plan[{{ $it->id }}][harga_satuan]" value="{{ $c['harga_satuan'] ?? rtrim(rtrim((string) $it->harga_satuan, '0'), '.') }}" inputmode="decimal" aria-label="Harga {{ $it->uraian }}"></td>
                    <td class="r">{{ $rp($it->jumlah) }}</td>
                </tr>
            @endforeach
        </x-table>
    @endif

    <h3 style="margin:1rem 0 .4rem">Item di luar RAB</h3>
    <p class="hint">Barang yang tidak ada di RAB Tahunan. Item ini ditandai "DI LUAR RAB" di layar persetujuan. @if ($bisaIsiAkun)Kode akun wajib diisi sebelum disetujui.@else Kode akun dilengkapi Akuntan saat peninjauan.@endif</p>
    <datalist id="kat-list">@foreach ($saran as $k)<option value="{{ $k }}">@endforeach</datalist>
    <div id="extra-box">
        @foreach ($extra as $n => $v)
            @include('pages.budget-monthly._extra_row', ['i' => $n, 'v' => $v])
        @endforeach
    </div>
    <div class="actions"><button type="button" class="btn btn-sm" id="extra-add">+ Tambah item di luar RAB</button></div>
    <template id="extra-tpl">@include('pages.budget-monthly._extra_row', ['i' => '__i__', 'v' => []])</template>

    <div class="actions">
        <button type="submit" name="aksi" value="simpan" class="btn">Simpan draft</button>
        <button type="submit" name="aksi" value="ajukan" class="btn btn-brand" onclick="return confirm('Ajukan RAB Bulanan ini untuk persetujuan? Item RAB Tahunan yang dipilih akan terkunci sampai keputusan.')">Simpan &amp; ajukan</button>
        <a href="{{ $req ? route('web.ledger.budget-requests.show', $req->id) : route('web.ledger.budget-monthly.index') }}" class="btn">Batal</a>
    </div>
</form>
@endif
@endsection

@push('styles')
    <style>
        .it { border:1px solid #e2e8f0; border-radius:8px; padding:.7rem; margin-bottom:.7rem; background:#fff; }
        .it-h { display:flex; justify-content:space-between; align-items:center; margin-bottom:.4rem; }
        .it-g { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:.5rem; margin-bottom:.5rem; }
        .it-f { display:flex; flex-direction:column; gap:.15rem; font-size:.85rem; }
        .it-f .input { width:100%; }
        .it-f.wide { grid-column:1 / -1; }
    </style>
@endpush
@push('scripts')
    <script>
        (function () {
            var add = document.getElementById('extra-add');
            if (!add) { return; }
            var box = document.getElementById('extra-box');
            var tpl = document.getElementById('extra-tpl');
            var n = box.querySelectorAll('[data-extra]').length;
            add.addEventListener('click', function () {
                var html = tpl.innerHTML.split('__i__').join(String(n++));
                var d = document.createElement('div');
                d.innerHTML = html;
                box.appendChild(d.firstElementChild);
            });
        })();
    </script>
@endpush
