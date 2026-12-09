@extends('layouts.app')
@section('title', 'RAB ' . ($req->nomor ?? '(draft)'))
@section('content')
@include('pages.approvals._style')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $tgl = fn ($v) => $v ? \App\Support\Web\Fmt::tgl($v->toDateString()) : '-';
    [$tone, $label] = $status[$req->status] ?? ['off', $req->status];
    $stIkon = ['menunggu' => ['&#9719;', 'Menunggu', 'pending'], 'disetujui' => ['&#10003;', 'Disetujui', 'approved'], 'ditolak' => ['&#10007;', 'Ditolak', 'rejected'], 'dilewati' => ['&#8631;', 'Dilewati', 'cancelled'], 'batal' => ['&#8856;', 'Dibatalkan', 'cancelled']];
    $adaSebelumnya = $req->lines->contains(fn ($l) => $l->nominal_sebelumnya !== null);
    $adaDampak = $dampak !== [];
    $span = 2 + ($adaDampak ? 2 : 0) + ($adaSebelumnya ? 1 : 0);
@endphp
<div class="head">
    <h2>{{ $req->judul }} <x-ui.badge :tone="$tone">{{ $label }}</x-ui.badge></h2>
    <span>
        @if ($bisaCetak)
            <a href="{{ route('web.ledger.budget-requests.print', $req->id) }}" target="_blank" rel="noopener" class="btn">Cetak PDF</a>
            <a href="{{ route('web.ledger.budget-requests.print', [$req->id, 'unduh' => 1]) }}" class="btn">Unduh</a>
        @endif
        <a href="{{ route('web.ledger.budget-requests.index') }}" class="btn">&larr; Daftar RAB</a>
    </span>
</div>

<div class="card">
    <div class="grid2">
        <p><b>Nomor:</b> {{ $req->nomor ?? 'Belum diajukan' }}</p>
        <p><b>Tahun anggaran:</b> {{ $req->tahun }}</p>
        <p><b>Total:</b> {{ $rp($req->total) }}</p>
        <p><b>Dibuat oleh:</b> {{ $nama[$req->created_by] ?? '—' }}</p>
        @if ($req->diajukan_oleh)<p><b>Diajukan oleh:</b> {{ $nama[$req->diajukan_oleh] ?? '—' }}, {{ $tgl($req->diajukan_pada) }}</p>@endif
        @if ($req->diterapkan_pada)<p><b>Diterapkan ke Anggaran:</b> {{ $tgl($req->diterapkan_pada) }}</p>@endif
    </div>
    @if ($req->keterangan)<p><b>Keterangan:</b> {{ $req->keterangan }}</p>@endif
    @if ($req->status === 'ditolak' && $req->alasan_tolak)<div class="alert alert-err" role="status">Ditolak: {{ $req->alasan_tolak }}</div>@endif
    @if ($req->status === 'disetujui')<div class="alert alert-ok" role="status">Disetujui final. Rincian di bawah sudah tertulis di menu Anggaran dengan nama “{{ $req->judul }}”.</div>@endif
</div>

<h3 style="margin:1.2rem 0 .5rem">Rincian anggaran @if ($req->status === 'disetujui' && $bisaMonitor)<a class="btn btn-sm" style="margin-left:.5rem" href="{{ route('web.ledger.budget-monitor', ['tahun' => $req->tahun, 'nama' => $req->judul]) }}">Lihat di Monitor Anggaran</a>@endif</h3>
@if ($adaDampak)<p class="hint">Anggaran saat ini = nominal aktif di menu Anggaran untuk nama, akun, dan bulan yang sama (0 bila belum ada). Realisasi = dari jurnal pada bulan itu. Dua kolom ini hanya pembanding bagi penyetuju.</p>@endif
<x-table>
    <x-slot:head><tr><th>Akun</th><th>Bulan</th>@if ($adaDampak)<th class="r">Anggaran saat ini</th><th class="r">Realisasi bulan itu</th>@endif @if ($adaSebelumnya)<th class="r">Sebelumnya</th>@endif<th class="r">Nominal</th><th>Catatan</th></tr></x-slot:head>
    @foreach ($req->lines as $l)
        @php $a = $akun->get($l->account_id); @endphp
        <tr>
            <td>{{ $a ? "{$a->kode} - {$a->nama}" : '?' }}</td>
            <td>{{ $bulan[$l->periode] ?? $l->periode }}</td>
            @if ($adaDampak)<td class="r">{{ $rp($dampak[$l->id]['saat_ini'] ?? 0) }}</td><td class="r">{{ $rp($dampak[$l->id]['realisasi'] ?? 0) }}</td>@endif
            @if ($adaSebelumnya)<td class="r">{{ $l->nominal_sebelumnya === null ? 'Baru' : $rp($l->nominal_sebelumnya) }}</td>@endif
            <td class="r">{{ $rp($l->nominal) }}</td>
            <td>{{ $l->catatan }}</td>
        </tr>
    @endforeach
    <tr><td colspan="{{ $span }}"><b>Total</b></td><td class="r"><b>{{ $rp($req->total) }}</b></td><td></td></tr>
</x-table>


<h3 style="margin:1.2rem 0 .5rem">Lampiran @if ($lampiran->isNotEmpty())<span class="ap-sub" style="display:inline">({{ $lampiran->count() }} dari {{ config('rab.lampiran.maks_berkas') }})</span>@endif</h3>
<div class="card" style="padding:0">
    <div class="tbl-wrap">
        <table class="tbl">
            <thead><tr><th>Nama berkas</th><th class="r">Ukuran</th><th>Diunggah</th><th class="r">Aksi</th></tr></thead>
            <tbody>
                @forelse ($lampiran as $f)
                    <tr>
                        <td>{{ $f->nama }}</td>
                        <td class="r">{{ number_format($f->ukuran_byte / 1024, 0, ',', '.') }} KB</td>
                        <td>{{ $nama[$f->created_by] ?? '—' }}, {{ \App\Support\Web\Fmt::tgl(substr((string) $f->created_at, 0, 10)) }}</td>
                        <td class="r">
                            <a class="btn btn-sm" href="{{ route('web.ledger.budget-requests.attachments.download', [$req->id, $f->id]) }}">Unduh</a>
                            @if ($act['edit'])
                                <form method="POST" action="{{ route('web.ledger.budget-requests.attachments.destroy', [$req->id, $f->id]) }}" class="inline" onsubmit="return confirm('Hapus lampiran ini?')">
                                    @csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Belum ada lampiran.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if ($act['edit'] && $lampiran->count() < (int) config('rab.lampiran.maks_berkas'))
    <form method="POST" action="{{ route('web.ledger.budget-requests.attachments.store', $req->id) }}" enctype="multipart/form-data" class="card" style="margin-top:.6rem">
        @csrf
        <label class="label" for="berkas">Tambah lampiran</label>
        <input id="berkas" name="berkas" type="file" class="input @error('berkas') is-invalid @enderror" required accept=".{{ implode(',.', config('rab.lampiran.ekstensi')) }}">
        <p class="hint">{{ strtoupper(implode(', ', config('rab.lampiran.ekstensi'))) }}; maksimal {{ number_format(config('rab.lampiran.maks_kb') / 1024, 0) }} MB per berkas.</p>
        @error('berkas')<p class="err">{{ $message }}</p>@enderror
        <div class="actions"><button type="submit" class="btn btn-sm btn-brand">Unggah</button></div>
    </form>
@endif

@if ($act['edit'] || $act['submit'] || $act['withdraw'] || $act['delete'] || $act['decide'])
<div class="card" style="margin-top:1rem">
    <div class="ap-act" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
        @if ($act['decide'] && $aktif)
            <div>
                <p><b>Giliran Anda: {{ $aktif->label }}</b></p>
                <form method="POST" action="{{ route('web.ledger.budget-requests.approve', $req->id) }}" onsubmit="return confirm('{{ $akhir ? 'Setujui FINAL? RAB langsung diterapkan ke menu Anggaran.' : 'Setujui dan teruskan ke tahap berikutnya?' }}')">
                    @csrf
                    <label class="label" for="catatan">Catatan (opsional)</label>
                    <input id="catatan" name="catatan" class="input" maxlength="500">
                    <button type="submit" class="btn btn-brand btn-sm" style="margin-top:.5rem">Setujui</button>
                </form>
            </div>
            <div>
                <details @if ($errors->has('alasan')) open @endif>
                    <summary class="btn btn-danger btn-sm">Tolak</summary>
                    <form method="POST" action="{{ route('web.ledger.budget-requests.reject', $req->id) }}">
                        @csrf
                        <label class="label" for="alasan">Alasan penolakan (wajib)</label>
                        <textarea id="alasan" name="alasan" rows="2" maxlength="500" required class="input @error('alasan') is-invalid @enderror">{{ old('alasan') }}</textarea>
                        @error('alasan')<p class="err">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-danger btn-sm">Kirim penolakan</button>
                    </form>
                </details>
            </div>
        @endif
        @if ($act['submit'])
            <form method="POST" action="{{ route('web.ledger.budget-requests.submit', $req->id) }}" onsubmit="return confirm('Ajukan RAB ini untuk persetujuan?')">
                @csrf<button type="submit" class="btn btn-brand btn-sm">{{ $req->status === 'ditolak' ? 'Ajukan ulang' : 'Ajukan' }}</button>
            </form>
        @endif
        @if ($act['edit'])<div><a class="btn btn-sm" href="{{ route('web.ledger.budget-requests.edit', $req->id) }}">Ubah</a></div>@endif
        @if ($act['withdraw'])
            <form method="POST" action="{{ route('web.ledger.budget-requests.withdraw', $req->id) }}" onsubmit="return confirm('Tarik pengajuan? RAB kembali menjadi draft.')">
                @csrf<button type="submit" class="btn btn-sm">Tarik kembali</button>
            </form>
        @endif
        @if ($act['delete'])
            <form method="POST" action="{{ route('web.ledger.budget-requests.destroy', $req->id) }}" onsubmit="return confirm('Hapus draft ini?')">
                @csrf @method('DELETE')<button type="submit" class="btn btn-danger btn-sm">Hapus draft</button>
            </form>
        @endif
    </div>
</div>
@elseif ($req->status === 'menunggu' && $aktif)
    <p class="ap-note" style="margin-top:1rem">Menunggu persetujuan {{ $aktif->label }}.</p>
@endif

@if ($riwayat->isNotEmpty())
<h3 style="margin:1.2rem 0 .5rem">Riwayat persetujuan</h3>
@foreach ($riwayat as $ronde => $steps)
    <div class="card" style="margin-bottom:.8rem">
        <p><b>Pengajuan ke-{{ $ronde }}</b>@if ($ronde == $req->ronde) <span class="ap-sub" style="display:inline">(terbaru)</span>@endif</p>
        <ol style="margin:.4rem 0 0;padding-left:1.2rem">
            @foreach ($steps as $s)
                @php [$ik, $tx, $cls] = $stIkon[$s->status] ?? ['', $s->status, 'cancelled']; @endphp
                <li style="margin-bottom:.4rem">
                    <b>{{ $s->label }}</b>
                    <span class="ap-st {{ $cls }}"><span aria-hidden="true">{!! $ik !!}</span>{{ $tx }}</span>
                    @if ($s->keputusan_oleh)<span class="ap-sub">oleh {{ $nama[$s->keputusan_oleh] ?? '—' }}, {{ $tgl($s->keputusan_pada) }}</span>@endif
                    @if ($s->catatan)<span class="ap-sub">{{ $s->catatan }}</span>@endif
                </li>
            @endforeach
        </ol>
    </div>
@endforeach
@endif
@endsection
