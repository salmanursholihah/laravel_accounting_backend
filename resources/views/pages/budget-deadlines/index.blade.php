@extends('layouts.app')
@section('title', 'Penutupan Usulan RAB')
@section('content')
@include('pages.approvals._style')
@php
    $tgl = fn ($v) => $v ? \App\Support\Web\Fmt::tgl($v->toDateString()) : '-';
@endphp
<div class="head">
    <h2>Penutupan Usulan RAB</h2>
</div>
<p class="hint">Setelah tanggal tutup, <b>hanya staf divisi</b> yang terkunci (tidak bisa menyusun, mengubah, atau mengajukan RAB Tahunan tahun itu). Owner, Akuntan, dan Admin tidak terpengaruh. Tahun tanpa deadline tidak dibatasi.</p>

<form method="POST" class="card" action="{{ route('web.ledger.budget-deadlines.save') }}">
    @csrf
    @include('pages.partials._form_errors')
    <h3 style="margin:0 0 .5rem">Atur deadline per tahun anggaran</h3>
    <div class="grid2">
        <x-form.input name="tahun" label="Tahun anggaran" type="number" min="2000" max="2100" step="1" :value="old('tahun', $tahunDefault)" required />
        <x-form.input name="catatan" label="Catatan (opsional)" :value="old('catatan')" maxlength="255" />
        <x-form.input name="buka_pada" label="Tanggal buka (opsional)" type="date" :value="old('buka_pada')" />
        <x-form.input name="tutup_pada" label="Tanggal tutup" type="date" :value="old('tutup_pada')" required />
    </div>
    <p class="hint">Menyimpan tahun yang sudah punya deadline akan mengubah deadline tersebut.</p>
    <div class="actions"><button type="submit" class="btn btn-brand">Simpan deadline</button></div>
</form>

<h3 style="margin:1.2rem 0 .5rem">Deadline yang sudah diatur</h3>
<x-table>
    <x-slot:head><tr><th>Tahun</th><th>Buka</th><th>Tutup</th><th>Status</th><th>Catatan</th></tr></x-slot:head>
    @forelse ($rows as $r)
        @php
            $tutup = $r->tutup_pada->copy()->startOfDay();
            $buka = $r->buka_pada?->copy()->startOfDay();
            [$tone, $label] = ($buka && $hariIni->lt($buka)) ? ['off', 'Belum dibuka'] : ($hariIni->gt($tutup) ? ['rejected', 'Ditutup'] : ['posted', 'Terbuka']);
        @endphp
        <tr>
            <td>{{ $r->tahun }}</td><td>{{ $tgl($r->buka_pada) }}</td><td>{{ $tgl($r->tutup_pada) }}</td>
            <td><x-ui.badge :tone="$tone">{{ $label }}</x-ui.badge></td><td>{{ $r->catatan ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada deadline. Semua tahun anggaran tidak dibatasi.</td></tr>
    @endforelse
</x-table>

<h3 style="margin:1.2rem 0 .5rem">Buka kembali untuk satu divisi</h3>
<form method="POST" class="card" action="{{ route('web.ledger.budget-deadlines.reopen') }}">
    @csrf
    <div class="grid2">
        <div>
            <label class="label" for="division_id">Divisi</label>
            <select id="division_id" name="division_id" class="input" required>
                <option value="">— Pilih divisi —</option>
                @foreach ($divisiAktif as $d)<option value="{{ $d->id }}" @selected((int) old('division_id') === (int) $d->id)>{{ $d->kode }} - {{ $d->nama }}</option>@endforeach
            </select>
        </div>
        <x-form.input name="tahun" label="Tahun anggaran" type="number" min="2000" max="2100" step="1" :value="old('tahun', $tahunDefault)" required />
        <x-form.input name="sampai" label="Dibuka sampai tanggal" type="date" :value="old('sampai')" required />
        <x-form.input name="alasan" label="Alasan (wajib)" :value="old('alasan')" maxlength="255" required />
    </div>
    <div class="actions"><button type="submit" class="btn btn-sm">Buka kembali</button></div>
</form>

<x-table>
    <x-slot:head><tr><th>Divisi</th><th>Tahun</th><th>Sampai</th><th>Alasan</th><th class="r">Aksi</th></tr></x-slot:head>
    @forelse ($bukaKembali as $o)
        <tr>
            <td>{{ ($divisi[$o->division_id]->kode ?? '?') . ' - ' . ($divisi[$o->division_id]->nama ?? '—') }}</td>
            <td>{{ $o->tahun }}</td><td>{{ $tgl($o->sampai) }}</td><td>{{ $o->alasan }}</td>
            <td class="r">
                <form method="POST" action="{{ route('web.ledger.budget-deadlines.revoke', $o->id) }}" class="inline" onsubmit="return confirm('Cabut pembukaan kembali ini?')">
                    @csrf @method('DELETE')<button type="submit" class="btn btn-danger btn-sm">Cabut</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Tidak ada divisi yang dibuka kembali.</td></tr>
    @endforelse
</x-table>
@endsection
