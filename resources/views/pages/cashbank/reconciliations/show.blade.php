@extends('layouts.app')
@section('title', 'Rekonsiliasi Bank')
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $label = ['berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'dibuka_kembali' => 'Dibuka kembali'];
    $tipe = ['otomatis' => 'Otomatis', 'manual' => 'Manual', 'transaksi_baru' => 'Transaksi baru'];
    $arah = ['masuk' => 'Masuk', 'keluar' => 'Keluar'];
    $edit = $can['editable'] && $can['update'];
@endphp
<div class="head">
    <h2>Rekonsiliasi {{ $bank }}</h2>
    <div>
        <x-ui.badge :tone="$f['status'] === 'selesai' ? 'ok' : 'off'">{{ $label[$f['status']] ?? $f['status'] }}</x-ui.badge>
        <a href="{{ route('web.cashbank.recon.index') }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <div class="field"><span class="label">Periode</span><div>{{ \Carbon\Carbon::parse($f['periode_mulai'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($f['periode_selesai'])->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">Saldo koran</span><div>{{ $rp($f['saldo_koran']) }}</div></div>
        <div class="field"><span class="label">Saldo buku (akhir periode)</span><div>{{ $rp($f['saldo_buku']) }}</div></div>
        <div class="field"><span class="label">Transaksi beredar (belum cocok di buku)</span><div>{{ $rp($f['transaksi_beredar']) }}</div></div>
        <div class="field"><span class="label">Saldo buku disesuaikan</span><div>{{ $rp($f['saldo_buku_disesuaikan']) }}</div></div>
        <div class="field"><span class="label">Selisih</span><div><b>{{ $rp($f['selisih']) }}</b></div></div>
        <div class="field"><span class="label">Baris koran belum cocok</span><div>{{ $f['baris_koran_belum_cocok'] }}</div></div>
        <div class="field"><span class="label">Pasangan cocok</span><div>{{ $f['item_cocok'] }}</div></div>
    </div>
    @if ($edit)
        <div class="actions" style="flex-wrap:wrap">
            <form method="POST" action="{{ route('web.cashbank.recon.auto', $f['id']) }}" class="inline" style="display:flex;gap:.5rem;align-items:center">
                @csrf
                <label class="label" for="toleransi" style="margin:0">Toleransi hari</label>
                <input id="toleransi" name="toleransi" type="number" min="0" max="30" value="3" class="input" style="width:5rem">
                <button type="submit" class="btn">Cocokkan otomatis</button>
            </form>
            @if ($f['bisa_selesai'])
                <form method="POST" action="{{ route('web.cashbank.recon.complete', $f['id']) }}" class="inline" onsubmit="return confirm('Selesaikan dan kunci rekonsiliasi ini?')">
                    @csrf
                    <button type="submit" class="btn btn-brand">Selesaikan</button>
                </form>
            @endif
        </div>
    @endif
</div>

@if ($edit)
    <form method="POST" id="matchForm" action="{{ route('web.cashbank.recon.match', $f['id']) }}">
        @csrf
@endif

<h3 style="margin:1rem 0 .5rem">Baris rekening koran belum cocok</h3>
<x-table>
    <x-slot:head>
        <tr>@if ($edit)<th></th>@endif<th>#</th><th>Tanggal</th><th>Deskripsi</th><th>Arah</th><th class="r">Nominal</th></tr>
    </x-slot:head>
    @forelse ($w['koran'] as $k)
        <tr>
            @if ($edit)<td><input type="radio" name="bank_statement_line_id" value="{{ $k['id'] }}"></td>@endif
            <td>{{ $k['line_no'] }}</td>
            <td>{{ \Carbon\Carbon::parse($k['tanggal'])->format('d/m/Y') }}</td>
            <td>{{ $k['deskripsi'] ?: '—' }}</td>
            <td>{{ $arah[$k['arah']] ?? $k['arah'] }}</td>
            <td class="r">{{ $rp($k['nominal']) }}</td>
        </tr>
    @empty
        <tr><td colspan="{{ $edit ? 6 : 5 }}" class="empty">Semua baris koran sudah cocok.</td></tr>
    @endforelse
</x-table>

<h3 style="margin:1rem 0 .5rem">Transaksi buku bank belum cocok</h3>
<x-table>
    <x-slot:head>
        <tr>@if ($edit)<th></th>@endif<th>Tanggal</th><th>Jurnal</th><th>Memo</th><th>Arah</th><th class="r">Nominal</th></tr>
    </x-slot:head>
    @forelse ($w['buku'] as $b)
        <tr>
            @if ($edit)<td><input type="radio" name="journal_line_id" value="{{ $b['journal_line_id'] }}"></td>@endif
            <td>{{ \Carbon\Carbon::parse($b['tanggal'])->format('d/m/Y') }}</td>
            <td>{{ $b['nomor_jurnal'] }}</td>
            <td>{{ $b['memo'] ?: '—' }}</td>
            <td>{{ $arah[$b['arah']] ?? $b['arah'] }}</td>
            <td class="r">{{ $rp($b['nominal']) }}</td>
        </tr>
    @empty
        <tr><td colspan="{{ $edit ? 6 : 5 }}" class="empty">Tidak ada transaksi buku yang belum cocok.</td></tr>
    @endforelse
</x-table>

@if ($edit)
        <div class="card" style="margin-top:1rem">
            <div class="actions"><button type="submit" class="btn btn-brand">Cocokkan baris terpilih</button></div>
            <p class="hint">Pilih satu baris koran dan satu baris buku dengan arah dan nominal yang sama.</p>
            @if ($can['create'])
                <hr style="border:0;border-top:1px solid var(--line);margin:1rem 0">
                <b>Atau buat transaksi dari baris koran terpilih</b> (biaya admin, bunga, dan sejenisnya)
                <div class="grid2" style="margin-top:.5rem">
                    <x-form.select name="account_id" label="Akun lawan" :options="$accounts" :value="null" placeholder="— Pilih akun —" />
                    <x-form.input name="memo" label="Memo (opsional)" :value="null" maxlength="500" />
                </div>
                <div class="actions"><button type="submit" class="btn" formaction="{{ route('web.cashbank.recon.transaction', $f['id']) }}" onclick="return confirm('Buat dan posting transaksi dari baris koran terpilih?')">Buat transaksi dan cocokkan</button></div>
                <p class="hint">Uang masuk dibuat sebagai Penerimaan, uang keluar sebagai Pembayaran, tanggalnya mengikuti baris koran, dan langsung diposting.</p>
            @endif
        </div>
    </form>
@endif

<h3 style="margin:1rem 0 .5rem">Pasangan yang sudah cocok</h3>
<x-table>
    <x-slot:head>
        <tr><th>Koran</th><th>Buku</th><th class="r">Nominal</th><th>Jenis</th>@if ($edit)<th class="r">Aksi</th>@endif</tr>
    </x-slot:head>
    @forelse ($w['item'] as $i)
        <tr>
            <td>@if ($i['koran']) #{{ $i['koran']['line_no'] }} {{ \Carbon\Carbon::parse($i['koran']['tanggal'])->format('d/m/Y') }} {{ $i['koran']['deskripsi'] }} @else — @endif</td>
            <td>@if ($i['buku']) {{ $i['buku']['nomor_jurnal'] }} {{ \Carbon\Carbon::parse($i['buku']['tanggal'])->format('d/m/Y') }} {{ $i['buku']['memo'] }} @else — @endif</td>
            <td class="r">{{ $rp($i['koran']['nominal'] ?? ($i['buku']['nominal'] ?? 0)) }}</td>
            <td>{{ $tipe[$i['tipe_cocok']] ?? $i['tipe_cocok'] }}</td>
            @if ($edit)
                <td class="r">
                    <form method="POST" action="{{ route('web.cashbank.recon.unmatch', [$f['id'], $i['id']]) }}" class="inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm">Batalkan</button>
                    </form>
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="{{ $edit ? 5 : 4 }}" class="empty">Belum ada pasangan.</td></tr>
    @endforelse
</x-table>

<div style="margin-top:1rem; display:flex; gap:1rem; flex-wrap:wrap">
    @if ($f['status'] === 'selesai' && $can['update'])
        <form method="POST" action="{{ route('web.cashbank.recon.reopen', $f['id']) }}" class="card" style="flex:1;min-width:18rem">
            @csrf
            <x-form.input name="alasan" label="Alasan membuka kembali" maxlength="400" :value="null" />
            <div class="actions"><button type="submit" class="btn">Buka kembali</button></div>
        </form>
    @endif
    @if ($f['status'] !== 'selesai' && $can['delete'])
        <form method="POST" action="{{ route('web.cashbank.recon.destroy', $f['id']) }}" onsubmit="return confirm('Hapus sesi rekonsiliasi ini? Semua pasangan dilepas.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus sesi</button>
        </form>
    @endif
</div>
@endsection
