{{-- Panel tab Jurnal, Dokumen Terkait, Pembayaran, Riwayat. Butuh: $extra. --}}
@php
    $uang = fn ($v) => number_format((float) $v, 2, ',', '.');
    $stLabel = [
        'draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void', 'open' => 'Open',
        'partial' => 'Sebagian', 'closed' => 'Ditutup', 'canceled' => 'Dibatalkan',
    ];
    $stNada = fn ($s) => in_array($s, ['posted', 'open', 'partial', 'closed'], true) ? 'ok' : 'off';
    $aksiLabel = ['create' => 'Dibuat', 'update' => 'Diubah', 'post' => 'Diposting', 'void' => 'Di-void', 'cancel' => 'Dibatalkan', 'open' => 'Dibuka', 'close' => 'Ditutup', 'delete' => 'Dihapus'];
@endphp

{{-- Jurnal --}}
<div class="tabpane" data-pane="jurnal" role="tabpanel" hidden>
    @forelse ($extra['journals'] as $j)
        <div class="card">
            <div class="head" style="margin-bottom:.5rem">
                <h3 style="margin:0;font-size:15px">{{ $j['nomor'] ?: '(tanpa nomor)' }} <small class="muted">{{ $j['tanggal'] }}</small></h3>
                <div>
                    @if ($j['pembalik'])<x-ui.badge tone="off">Jurnal pembalik</x-ui.badge>@endif
                    @if ($j['dibalik'])<x-ui.badge tone="off">Sudah dibalik</x-ui.badge>@endif
                </div>
            </div>
            @if ($j['memo'])<p class="hint" style="margin-top:0">{{ $j['memo'] }}</p>@endif
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><th>Akun</th><th>Memo</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                    <tbody>
                        @foreach ($j['lines'] as $l)
                            <tr>
                                <td>{{ $l['akun'] }}</td><td>{{ $l['memo'] ?: '' }}</td>
                                <td class="r">{{ $l['debit'] > 0 ? $uang($l['debit']) : '' }}</td>
                                <td class="r">{{ $l['kredit'] > 0 ? $uang($l['kredit']) : '' }}</td>
                            </tr>
                        @endforeach
                        <tr><td colspan="2"><b>Total</b></td>
                            <td class="r"><b>{{ $uang(collect($j['lines'])->sum('debit')) }}</b></td>
                            <td class="r"><b>{{ $uang(collect($j['lines'])->sum('kredit')) }}</b></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card"><p class="hint" style="margin:0">Belum ada jurnal. Jurnal terbentuk saat dokumen diposting.</p></div>
    @endforelse
</div>

{{-- Dokumen Terkait --}}
<div class="tabpane" data-pane="terkait" role="tabpanel" hidden>
    @php $grupTerkait = ['Berasal dari' => $extra['related']['asal'], 'Dokumen turunan' => $extra['related']['turunan']]; @endphp
    @if (! count($extra['related']['asal']) && ! count($extra['related']['turunan']))
        <div class="card"><p class="hint" style="margin:0">Dokumen ini belum punya dokumen asal maupun turunan.</p></div>
    @else
        @foreach ($grupTerkait as $judul => $daftar)
            @continue(! count($daftar))
            <div class="card">
                <h3 style="margin:0 0 .5rem;font-size:14px">{{ $judul }}</h3>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Jenis</th><th>Nomor</th><th>Tanggal</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($daftar as $r)
                            <tr>
                                <td>{{ $r['label'] }}</td>
                                <td>@if ($r['url'])<a href="{{ $r['url'] }}">{{ $r['nomor'] }}</a>@else{{ $r['nomor'] }}@endif</td>
                                <td>{{ $r['tanggal'] }}</td>
                                <td><x-ui.badge :tone="$stNada($r['status'])">{{ $stLabel[$r['status']] ?? $r['status'] }}</x-ui.badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        @endforeach
    @endif
</div>

{{-- Pembayaran (hanya faktur) --}}
@if ($extra['show_payments'])
    <div class="tabpane" data-pane="pembayaran" role="tabpanel" hidden>
        <div class="card">
            @if (! count($extra['payments']))
                <p class="hint" style="margin:0">Belum ada pembayaran yang dialokasikan ke faktur ini.</p>
            @else
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Nomor</th><th>Tanggal</th><th>Status</th><th class="r">Dialokasikan</th></tr></thead>
                    <tbody>
                        @foreach ($extra['payments'] as $p)
                            <tr>
                                <td>@if ($p['url'])<a href="{{ $p['url'] }}">{{ $p['nomor'] }}</a>@else{{ $p['nomor'] }}@endif</td>
                                <td>{{ $p['tanggal'] }}</td>
                                <td><x-ui.badge :tone="$stNada($p['status'])">{{ $stLabel[$p['status']] ?? $p['status'] }}</x-ui.badge></td>
                                <td class="r">{{ $uang($p['nominal']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
    </div>
@endif

{{-- Riwayat --}}
<div class="tabpane" data-pane="riwayat" role="tabpanel" hidden>
    <div class="card">
        @if (! count($extra['history']))
            <p class="hint" style="margin:0">Belum ada catatan aktivitas untuk dokumen ini.</p>
        @else
            <ol class="timeline">
                @foreach ($extra['history'] as $h)
                    <li>
                        <b>{{ $aksiLabel[$h['aksi']] ?? $h['aksi'] }}</b> oleh {{ $h['user'] }}
                        <small class="muted">{{ $h['waktu'] }} WIB</small>
                        @if ($h['alasan'])<div class="hint">Alasan: {{ $h['alasan'] }}</div>@endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</div>

<script>
    (function () {
        var bar = document.querySelector('.doctabs');
        if (!bar) { return; }
        function buka(nama) {
            bar.querySelectorAll('[role=tab]').forEach(function (b) {
                var on = b.dataset.pane === nama;
                b.classList.toggle('on', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.querySelectorAll('.tabpane').forEach(function (p) {
                var on = p.dataset.pane === nama;
                p.classList.toggle('on', on);
                p.hidden = !on;
            });
        }
        bar.addEventListener('click', function (e) {
            var b = e.target.closest('[role=tab]');
            if (b) { buka(b.dataset.pane); }
        });
    })();
</script>
