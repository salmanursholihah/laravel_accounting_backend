@extends('layouts.app')
@section('title', 'Pencatatan Gaji ' . ($d['nomor'] ?: '(Draft)'))
@section('content')
@php
    $statusLabel = ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head">
    <h2>Pencatatan Gaji {{ $d['nomor'] ?: '(belum bernomor)' }}</h2>
    <div>
        <x-ui.badge :tone="$d['status'] === 'posted' ? 'ok' : 'off'">{{ $statusLabel[$d['status']] ?? $d['status'] }}</x-ui.badge>
        <a href="{{ route('web.hr.payroll.index') }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Tanggal</span><div>{{ \Carbon\Carbon::parse($d['tanggal'])->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">Periode gaji</span><div>{{ $d['periode_gaji'] }}</div></div>
        <div class="field"><span class="label">Tanggal bayar</span><div>{{ $d['tanggal_bayar'] ? \Carbon\Carbon::parse($d['tanggal_bayar'])->format('d/m/Y') : '—' }}</div></div>
        <div class="field"><span class="label">Rekening pembayaran</span><div>{{ $d['rekening_pembayaran_id'] ? ($banks[$d['rekening_pembayaran_id']] ?? '—') : 'Utang Gaji (belum dibayar)' }}</div></div>
        <div class="field"><span class="label">Total bruto</span><div>{{ $rp($d['total_bruto']) }}</div></div>
        <div class="field"><span class="label">Total potongan</span><div>{{ $rp($d['total_potongan']) }}</div></div>
        <div class="field"><span class="label">Total bersih</span><div><b>{{ $rp($d['total_bersih']) }}</b></div></div>
        <div class="field"><span class="label">Memo</span><div>{{ $d['memo'] ?: '—' }}</div></div>
    </div>
</div>

<x-table>
    <x-slot:head>
        <tr><th>#</th><th>Karyawan</th><th class="r">Gaji pokok</th><th>Komponen</th><th class="r">Tunjangan</th><th class="r">Potongan</th><th class="r">Bersih</th></tr>
    </x-slot:head>
    @foreach ($d['lines'] as $l)
        <tr>
            <td>{{ $l['line_no'] }}</td>
            <td>{{ $l['nama'] ?? ('#' . $l['employee_id']) }}</td>
            <td class="r">{{ $rp($l['gaji_pokok']) }}</td>
            <td>
                @forelse ($l['components'] as $c)
                    <div>{{ $c['nama'] }}: {{ $rp($c['nominal']) }}</div>
                @empty
                    —
                @endforelse
            </td>
            <td class="r">{{ $rp($l['total_tunjangan']) }}</td>
            <td class="r">{{ $rp($l['total_potongan']) }}</td>
            <td class="r">{{ $rp($l['bersih']) }}</td>
        </tr>
    @endforeach
</x-table>

<div class="actions" style="margin-top:1rem; flex-wrap:wrap">
    @if ($can['update'])
        <a href="{{ route('web.hr.payroll.edit', $d['id']) }}" class="btn">Ubah</a>
    @endif
    @if ($can['post'])
        <form method="POST" action="{{ route('web.hr.payroll.post', $d['id']) }}" class="inline"
              onsubmit="return confirm('Posting dokumen ini? Nomor dan jurnal akan dibuat, dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-brand">Posting</button>
        </form>
    @endif
    @if ($can['delete'])
        <form method="POST" action="{{ route('web.hr.payroll.destroy', $d['id']) }}" class="inline" onsubmit="return confirm('Hapus draft ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
</div>

@if ($can['void'])
    <form method="POST" action="{{ route('web.hr.payroll.void', $d['id']) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) dokumen ini? Jurnal pembalik akan dibuat.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void dokumen</button></div>
    </form>
@endif
@endsection
