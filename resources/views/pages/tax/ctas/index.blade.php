@extends('layouts.app')
@section('title', 'e-Faktur Coretax')
@section('content')
<div class="head">
    <h2>e-Faktur Coretax</h2>
</div>

<div class="card" style="margin-bottom:1rem">
    <p>Halaman ini menyiapkan berkas XML faktur pajak keluaran untuk <strong>diunggah sendiri</strong> ke Coretax. Tidak ada koneksi otomatis ke DJP, jadi tidak perlu kredensial.</p>
    <p class="hint">Uji dulu dengan satu faktur di Coretax dan cocokkan dengan templat impor DJP terbaru sebelum mengunggah semuanya.</p>
    <dl style="margin-top:.75rem">
        <dt>Penjual</dt><dd>{{ $seller['nama'] ?: '—' }}</dd>
        <dt>NPWP (TIN)</dt><dd>{{ $seller['tin'] ?: 'Belum diisi/tidak valid. Isi NPWP di data perusahaan.' }}</dd>
        <dt>NITKU yang dipakai</dt><dd>{{ $seller['nitku'] ?: '—' }}</dd>
    </dl>
</div>

@if ($canConfig)
<form method="POST" action="{{ route('web.tax.ctas.settings') }}" class="card" style="margin-bottom:1rem">
    @csrf
    @method('PUT')
    @include('pages.partials._form_errors')
    <x-form.input name="nitku" label="NITKU penjual (22 digit)" :value="$settings['nitku']" maxlength="40"
        hint="NPWP 16 digit + 6 digit kode cabang. Kosongkan untuk memakai NPWP + 000000 (kantor pusat)." />
    <div class="actions"><button type="submit" class="btn">Simpan NITKU</button></div>
</form>
@endif

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$filters['dari'] ?? null" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$filters['sampai'] ?? null" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<form method="POST" action="{{ route('web.tax.ctas.export') }}">
    @csrf
    <x-table>
        <x-slot:head>
            <tr><th></th><th>Tanggal</th><th>Faktur</th><th>Pelanggan</th><th>NPWP pelanggan</th><th class="r">DPP</th><th class="r">PPN</th><th>Status</th></tr>
        </x-slot:head>
        @forelse ($rows as $r)
            <tr>
                <td>@if ($canExport && $r->siap)<input type="checkbox" name="ids[]" value="{{ $r->id }}" aria-label="Pilih {{ $r->nomor }}">@endif</td>
                <td>{{ \Carbon\Carbon::parse($r->tanggal)->format('d/m/Y') }}</td>
                <td>{{ $r->nomor }}</td>
                <td>{{ $r->pembeli ?: '—' }}</td>
                <td>{{ $r->pembeli_npwp ?: '—' }}</td>
                <td class="r">{{ number_format((float) $r->dpp, 0, ',', '.') }}</td>
                <td class="r">{{ number_format((float) $r->total_pajak, 0, ',', '.') }}</td>
                <td>
                    @if ($r->siap)
                        <x-ui.badge tone="ok">Siap</x-ui.badge>
                    @else
                        <x-ui.badge tone="off">Belum lengkap</x-ui.badge>
                    @endif
                    @foreach ($r->masalah as $m)<div class="hint">{{ $m }}</div>@endforeach
                    @foreach ($r->peringatan as $m)<div class="hint">Perhatian: {{ $m }}</div>@endforeach
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="empty">Belum ada faktur penjualan posted ber-PPN pada rentang ini.</td></tr>
        @endforelse
    </x-table>
    @if ($canExport && $rows->isNotEmpty())
        <div class="actions"><button type="submit" class="btn btn-brand">Unduh XML Coretax (faktur terpilih)</button></div>
    @endif
</form>
@endsection
