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
    <a href="{{ route('web.ledger.budget-requests.excel', $req->id) }}" class="btn">Unduh Excel</a>
@endif
        <a href="{{ route('web.ledger.budget-requests.index') }}" class="btn">&larr; Daftar RAB</a>
    </span>
</div>

<div class="card">
    <div class="grid2">
        <p><b>Nomor:</b> {{ $req->nomor ?? 'Belum diajukan' }}</p>
        <p><b>Jenis:</b> {{ ['ringkas' => 'RAB (ringkas)', 'tahunan' => 'RAB Tahunan', 'bulanan' => 'RAB Bulanan'][$req->jenis] ?? $req->jenis }}</p>
        <p><b>Tahun anggaran:</b> {{ $req->tahun }}</p>
        <p><b>Total:</b> {{ $rp($req->total) }}</p>
        <p><b>Dibuat oleh:</b> {{ $nama[$req->created_by] ?? '—' }}</p>
        @if ($req->diajukan_oleh)<p><b>Diajukan oleh:</b> {{ $nama[$req->diajukan_oleh] ?? '—' }}, {{ $tgl($req->diajukan_pada) }}</p>@endif
        @if ($req->diterapkan_pada)<p><b>Diterapkan ke Anggaran:</b> {{ $tgl($req->diterapkan_pada) }}</p>@endif
    </div>
    @if ($req->keterangan)<p><b>Keterangan:</b> {{ $req->keterangan }}</p>@endif
    @if ($req->status === 'ditolak' && $req->alasan_tolak)<div class="alert alert-err" role="status">Ditolak: {{ $req->alasan_tolak }}</div>@endif
    @if ($req->jenis === 'tahunan' && $plan)
        @php $rv = $plan['revisi']; @endphp
        @if ($req->revisi_ke > 0 && $rv['dari'])<div class="alert alert-ok" role="status">Revisi ke-{{ $req->revisi_ke }} dari <a href="{{ route('web.ledger.budget-requests.show', $rv['dari']->id) }}">{{ $rv['dari']->nomor ?? 'RAB sebelumnya' }}</a>. RAB sebelumnya tetap berlaku sampai revisi ini disetujui final.@if ($rv['terkunci'] !== []) {{ count($rv['terkunci']) }} item sudah dipakai RAB Bulanan dan terkunci (tidak bisa dihapus; uraian, volume, harga, dan kode akun tetap).@endif</div>@endif
        @if ($rv['oleh'])<div class="alert alert-err" role="status">Arsip: RAB ini sudah digantikan oleh <a href="{{ route('web.ledger.budget-requests.show', $rv['oleh']->id) }}">revisi ke-{{ $rv['oleh']->revisi_ke }}{{ $rv['oleh']->nomor ? ' (' . $rv['oleh']->nomor . ')' : '' }}</a> dan tidak lagi menjadi acuan RAB Bulanan.</div>@endif
        @if ($rv['berjalan'])<div class="alert alert-ok" role="status">Revisi ke-{{ $rv['berjalan']->revisi_ke }} sedang berjalan (<a href="{{ route('web.ledger.budget-requests.show', $rv['berjalan']->id) }}">{{ $rv['berjalan']->nomor ?? 'draft' }}</a>). RAB ini tetap menjadi acuan sampai revisi disetujui final.</div>@endif
        @if ($rv['bisa'] && ($bisaBuat ?? false))
            <form method="POST" action="{{ route('web.ledger.budget-plans.revise', $req->id) }}" style="margin:.6rem 0" onsubmit="return confirm('Buat revisi dari RAB Tahunan ini? RAB ini tetap berlaku sampai revisi disetujui final.')">@csrf<button type="submit" class="btn">Buat revisi RAB Tahunan</button></form>
        @endif
    @endif
    @if ($req->status === 'disetujui' && $req->jenis === 'tahunan' && ! $req->isSuperseded())<div class="alert alert-ok" role="status">Disetujui final. RAB Tahunan ini menjadi acuan RAB Bulanan divisi pada tahun {{ $req->tahun }}. Menu Anggaran baru terisi saat RAB Bulanan disetujui.</div>@elseif ($req->status === 'disetujui' && $req->jenis === 'bulanan')<div class="alert alert-ok" role="status">Disetujui final. Jumlah per akun sudah ditambahkan ke menu Anggaran untuk bulan {{ $bulan[$req->bulan] ?? $req->bulan }} {{ $req->tahun }}.</div>@elseif ($req->status === 'disetujui')<div class="alert alert-ok" role="status">Disetujui final. Rincian di bawah sudah tertulis di menu Anggaran dengan nama “{{ $req->judul }}”.</div>@endif
</div>

@if (in_array($req->jenis, ['tahunan', 'bulanan'], true))
@include('pages.budget-plans._items', ['req' => $req, 'plan' => $plan, 'rp' => $rp, 'bulan' => $bulan])
@else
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


@endif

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

@php $review = $aktif && \App\Services\Ledger\Budgets\BudgetPlanReview::isReviewStep($aktif->kode); @endphp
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
                    <button type="submit" class="btn btn-brand btn-sm" style="margin-top:.5rem">{{ $review ? 'Teruskan ke tahap berikutnya' : 'Setujui' }}</button>
                </form>
            </div>
            <div>
                <details @if ($errors->has('alasan')) open @endif>
                    <summary class="btn btn-danger btn-sm">{{ $review ? 'Kembalikan ke staf' : 'Tolak' }}</summary>
                    <form method="POST" action="{{ route('web.ledger.budget-requests.reject', $req->id) }}">
                        @csrf
                        <label class="label" for="alasan">{{ $review ? 'Catatan pengembalian (wajib)' : 'Alasan penolakan (wajib)' }}</label>
                        <textarea id="alasan" name="alasan" rows="2" maxlength="500" required class="input @error('alasan') is-invalid @enderror">{{ old('alasan') }}</textarea>
                        @error('alasan')<p class="err">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-danger btn-sm">{{ $review ? 'Kirim pengembalian' : 'Kirim penolakan' }}</button>
                    </form>
                </details>
            </div>
        @endif
        @if ($act['submit'])
            <form method="POST" action="{{ route('web.ledger.budget-requests.submit', $req->id) }}" onsubmit="return confirm('Ajukan RAB ini untuk persetujuan?')">
                @csrf<button type="submit" class="btn btn-brand btn-sm">{{ $req->status === 'ditolak' ? 'Ajukan ulang' : 'Ajukan' }}</button>
            </form>
        @endif
        @if (($plan['bisaReview'] ?? false))<div><a class="btn btn-sm" href="{{ route('web.ledger.budget-plans.edit', $req->id) }}">Ubah (review)</a></div>@endif
        @if ($act['edit'])<div><a class="btn btn-sm" href="{{ (['tahunan' => route('web.ledger.budget-plans.edit', $req->id), 'bulanan' => route('web.ledger.budget-monthly.edit', $req->id)][$req->jenis] ?? route('web.ledger.budget-requests.edit', $req->id)) }}">Ubah</a></div>@endif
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
