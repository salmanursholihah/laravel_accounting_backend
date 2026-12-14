{{-- Rincian item RAB Tahunan (dipakai halaman detail pengajuan-anggaran). Butuh: $req, $plan (BudgetPlanService::showData), $rp, $bulan --}}
@php
    $s = $plan['ringkasan'];
    $no = 0;
@endphp
<div class="card">
    <div class="grid2">
        <p><b>Divisi:</b> {{ $plan['divisi'] }}</p>
        @if ($req->jenis === 'bulanan')
            <p><b>Bulan:</b> {{ $bulan[$req->bulan] ?? $req->bulan }} {{ $req->tahun }}</p>
            <p><b>Acuan RAB Tahunan:</b> {{ $plan['acuan']?->nomor ?? '—' }}</p>
        @else
            <p><b>Cadangan tak terduga:</b> {{ rtrim(rtrim($s['persen'], '0'), '.') ?: '0' }}%</p>
        @endif
    </div>
    @if ($s['tanpa_akun'] > 0 && $req->status !== 'disetujui')
        <div class="alert alert-err" role="status">{{ $s['tanpa_akun'] }} item belum punya kode akun. RAB tidak bisa disetujui sebelum semuanya terisi.</div>
    @endif
</div>

@if (isset($plan['realisasi']))
    @php $z = $plan['realisasi']; @endphp
    <h3 style="margin:1.2rem 0 .5rem">Realisasi RAB Bulanan @if ($bisaMonitor ?? false)<a class="btn btn-sm" style="margin-left:.5rem" href="{{ route('web.ledger.budget-monitor', ['tahun' => $req->tahun, 'divisi' => $req->division_id]) }}">Lihat di Monitor Anggaran</a>@endif</h3>
    <div class="card">
        <div class="grid2">
            <p><b>Total RAB Tahunan (sebelum cadangan):</b> {{ $rp($z['rab_total']) }}</p>
            <p><b>Sudah diajukan bulanan:</b> {{ $z['diajukan_item'] }} item, {{ $rp($z['diajukan_nilai']) }}<span class="ap-sub" style="display:block">Disetujui {{ $z['disetujui_item'] }} item ({{ $rp($z['disetujui_nilai']) }}); menunggu {{ $z['menunggu_item'] }} item ({{ $rp($z['menunggu_nilai']) }})</span></p>
            <p><b>Sisa belum diajukan:</b> {{ $z['sisa_item'] }} item, nilai RAB {{ $rp($z['sisa_nilai']) }}</p>
            <p><b>Selisih item yang sudah diajukan terhadap RAB:</b> {{ $rp($z['selisih']) }}@if (bccomp($z['selisih'], '0', 4) > 0) <x-ui.badge tone="bad">Lebih besar dari RAB</x-ui.badge>@endif<span class="ap-sub" style="display:block">Nilai diajukan {{ $rp($z['diajukan_nilai']) }} dibanding nilai RAB item itu {{ $rp($z['diajukan_rab']) }}</span></p>
            <p><b>Di luar RAB (tahun {{ $req->tahun }}):</b> {{ $z['luar_item'] }} item, {{ $rp($z['luar_nilai']) }}<span class="ap-sub" style="display:block">Disetujui {{ $rp($z['luar_disetujui']) }}; menunggu {{ $rp($z['luar_menunggu']) }}</span></p>
        </div>
        <p class="hint" style="margin-bottom:0">Item dihitung "sudah diajukan" bila terkunci di RAB Bulanan yang menunggu atau disetujui. Item yang ditolak atau ditarik kembali bebas lagi dan masuk ke sisa.</p>
    </div>
@endif

@if (isset($plan['banding']) && $plan['banding']['rows'] !== [])
    @php $b = $plan['banding']; @endphp
    <h3 style="margin:1.2rem 0 .5rem">Perbandingan dengan RAB Tahunan</h3>
    <x-table>
        <x-slot:head><tr><th>Item dari RAB Tahunan</th><th class="r">Jumlah RAB</th><th class="r">Jumlah diajukan</th><th class="r">Selisih</th><th>Tanda</th></tr></x-slot:head>
        @foreach ($b['rows'] as $row)
            <tr>
                <td>{{ $row['uraian'] }}</td>
                <td class="r">{{ $rp($row['rab']) }}</td>
                <td class="r">{{ $rp($row['aktual']) }}</td>
                <td class="r">{{ $rp($row['selisih']) }}</td>
                <td>@if ($row['lebih'])<x-ui.badge tone="bad">Lebih besar dari RAB</x-ui.badge>@elseif ($row['sama'])<x-ui.badge tone="ok">Sama dengan RAB</x-ui.badge>@else<x-ui.badge tone="info">Lebih kecil dari RAB</x-ui.badge>@endif</td>
            </tr>
        @endforeach
        <tr><td><b>Total</b></td><td class="r"><b>{{ $rp($b['rab_total']) }}</b></td><td class="r"><b>{{ $rp($b['aktual_total']) }}</b></td><td class="r"><b>{{ $rp($b['selisih_total']) }}</b></td><td>@if ($b['ada_lebih'])<x-ui.badge tone="bad">Ada item melebihi RAB</x-ui.badge>@endif</td></tr>
    </x-table>
    <p class="hint">Item dari RAB Tahunan diajukan utuh. Volume dan harga boleh disesuaikan dengan harga aktual; selisih dihitung terhadap jumlah item di RAB Tahunan. Item DI LUAR RAB tidak ikut dibandingkan.</p>
@endif

<h3 style="margin:1.2rem 0 .5rem">Rincian item</h3>
<x-table>
    <x-slot:head><tr><th>No</th><th>Uraian / spesifikasi</th><th>Kode akun</th><th class="r">Volume</th><th>Satuan</th><th class="r">Harga satuan</th><th class="r">Jumlah</th><th>Bulan</th><th>Sumber harga</th></tr></x-slot:head>
    @foreach ($s['groups'] as $g)
        <tr><td colspan="9"><b>{{ $g['huruf'] }}. {{ $g['kategori'] }}</b></td></tr>
        @foreach ($g['items'] as $it)
            @php $no++; $a = $it->account_id ? $plan['akun']->get($it->account_id) : null; @endphp
            <tr>
                <td>{{ $no }}</td>
                <td>{{ $it->uraian }}@if ($it->is_online) *@endif @if ($it->di_luar_rab)<x-ui.badge tone="bad">DI LUAR RAB</x-ui.badge>@endif
                    @if (isset($plan['realisasi']))
                        @php $pk = $plan['realisasi']['pakai'][$it->id] ?? null; @endphp
                        <span class="ap-sub" style="display:block">@if ($pk)Diajukan di RAB Bulanan {{ $bulan[$pk['bulan']] ?? $pk['bulan'] }} ({{ $pk['status'] === 'disetujui' ? 'disetujui' : 'menunggu' }}){{ $pk['nomor'] ? ' - ' . $pk['nomor'] : '' }}@else Belum diajukan bulanan @endif</span>
                    @endif
                    @if ($it->spesifikasiList() !== [])<ul style="margin:.2rem 0 0 1rem;font-size:.85em;color:#475569">@foreach ($it->spesifikasiList() as $sp)<li>{{ $sp }}</li>@endforeach</ul>@endif
                </td>
                <td>@if ($a){{ $a->kode }} - {{ $a->nama }}@else<span class="err">belum diisi</span>@endif @if ($it->jenis_pengeluaran)<span class="ap-sub">{{ $it->jenis_pengeluaran }}</span>@endif</td>
                <td class="r">{{ rtrim(rtrim((string) $it->volume, '0'), '.') }}</td>
                <td>{{ $it->satuan }}</td>
                <td class="r">{{ $rp($it->harga_satuan) }}</td>
                <td class="r">{{ $rp($it->jumlah) }}</td>
                <td>{{ $it->bulan_rencana ? ($bulan[$it->bulan_rencana] ?? $it->bulan_rencana) : '—' }}</td>
                <td>{{ $it->sumber_harga }}</td>
            </tr>
        @endforeach
        <tr><td colspan="6" class="r"><b>Subtotal {{ $g['huruf'] }}. {{ $g['kategori'] }}</b></td><td class="r"><b>{{ $rp($g['subtotal']) }}</b></td><td colspan="2"></td></tr>
    @endforeach
    @if ($req->jenis === 'bulanan')
        <tr><td colspan="6" class="r"><b>TOTAL RAB BULANAN</b></td><td class="r"><b>{{ $rp($s['total']) }}</b></td><td colspan="2"></td></tr>
    @else
        <tr><td colspan="6" class="r"><b>Total anggaran (sebelum cadangan)</b></td><td class="r"><b>{{ $rp($s['total']) }}</b></td><td colspan="2"></td></tr>
        <tr><td colspan="6" class="r">Cadangan tak terduga ({{ rtrim(rtrim($s['persen'], '0'), '.') ?: '0' }}%)</td><td class="r">{{ $rp($s['cadangan']) }}</td><td colspan="2"></td></tr>
        <tr><td colspan="6" class="r"><b>TOTAL ANGGARAN KESELURUHAN</b></td><td class="r"><b>{{ $rp($s['grand']) }}</b></td><td colspan="2"></td></tr>
    @endif
</x-table>
@if ($req->jenis === 'bulanan')
<p class="hint">Tanda * berarti barang dibeli online. Item bertanda DI LUAR RAB tidak ada di RAB Tahunan acuan.</p>
@else
<p class="hint">Tanda * berarti barang dibeli online. Bulan hanyalah perkiraan; bulan pengeluaran sebenarnya ditentukan saat item diajukan di RAB Bulanan.</p>
@endif

@if ($plan['bisaIsiAkun'])
    <h3 style="margin:1.2rem 0 .5rem">Isi kode akun</h3>
    <form method="POST" action="{{ route('web.ledger.budget-plans.assign', $req->id) }}" class="card">
        @csrf @method('PUT')
        <x-table>
            <x-slot:head><tr><th>Item</th><th>Kode akun (laba rugi)</th><th>Jenis pengeluaran</th></tr></x-slot:head>
            @foreach ($req->items as $i => $it)
                <tr>
                    <td>{{ $it->uraian }}<input type="hidden" name="akun[{{ $i }}][id]" value="{{ $it->id }}"></td>
                    <td>
                        <select class="input" name="akun[{{ $i }}][account_id]" aria-label="Kode akun {{ $it->uraian }}">
                            <option value="">— pilih akun —</option>
                            @foreach ($plan['akunOpsi'] as $aid => $t)<option value="{{ $aid }}" @selected((int) $it->account_id === (int) $aid)>{{ $t }}</option>@endforeach
                        </select>
                    </td>
                    <td>
                        @php $jenisOpsi = \App\Services\Ledger\Budgets\BudgetPlanService::JENIS_PENGELUARAN; @endphp
                        <select class="input" name="akun[{{ $i }}][jenis_pengeluaran]" aria-label="Jenis pengeluaran {{ $it->uraian }}">
                            <option value="">— pilih jenis —</option>
                            @foreach ($jenisOpsi as $j)<option value="{{ $j }}" @selected($it->jenis_pengeluaran === $j)>{{ $j }}</option>@endforeach
                            @if ($it->jenis_pengeluaran && ! in_array($it->jenis_pengeluaran, $jenisOpsi, true))<option value="{{ $it->jenis_pengeluaran }}" selected>{{ $it->jenis_pengeluaran }}</option>@endif
                        </select>
                    </td>
                </tr>
            @endforeach
        </x-table>
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan kode akun</button></div>
    </form>
@endif
