{{-- Hasil Pratinjau Jurnal (fragmen HTML dari endpoint pratinjau). Tidak ada data yang disimpan. --}}
@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="jp-result">
    <div class="jp-head">
        <b>Pratinjau Jurnal</b>
        <span class="hint">Simulasi saja: tidak ada nomor, jurnal, atau stok yang disimpan.</span>
    </div>

    @if (! empty($r['error']))
        <div class="alert alert-err" role="alert">
            <b>Belum bisa diposting:</b> {{ $r['error'] }}
        </div>
    @endif

    @if (! empty($r['note']))
        <p class="hint">{{ $r['note'] }}</p>
    @endif

    @if (! empty($r['approval']))
        <div class="alert" role="status" style="background:#fef3c7;color:#92400e">
            Dokumen ini memenuhi aturan persetujuan: tombol <b>Posting</b> akan menjadi <b>Ajukan Persetujuan</b>, dan baru diposting setelah disetujui.
        </div>
    @endif

    @foreach ($r['journals'] ?? [] as $j)
        <div class="tbl-wrap" style="margin-top:.5rem">
            <table class="tbl">
                <caption style="text-align:left;padding:.25rem 0">
                    Jurnal {{ $j['nomor'] ?: '(nomor dibuat saat posting)' }} &middot; {{ \Carbon\Carbon::parse($j['tanggal'])->format('d/m/Y') }}
                    @if ($j['memo']) &middot; <span class="hint">{{ $j['memo'] }}</span> @endif
                </caption>
                <thead><tr><th>Akun</th><th class="r" style="width:10rem">Debit</th><th class="r" style="width:10rem">Kredit</th></tr></thead>
                <tbody>
                    @foreach ($j['lines'] as $l)
                        <tr>
                            <td @if ((float) $l['kredit'] > 0 && (float) $l['debit'] == 0) style="padding-left:1.75rem" @endif>{{ $l['akun'] }}</td>
                            <td class="r">{{ (float) $l['debit'] != 0 ? $fmt($l['debit']) : '' }}</td>
                            <td class="r">{{ (float) $l['kredit'] != 0 ? $fmt($l['kredit']) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td><b>Total</b> @if ($j['total_debit'] === $j['total_kredit']) <span class="hint">(seimbang)</span> @else <span class="err">(tidak seimbang)</span> @endif</td>
                        <td class="r"><b>{{ $fmt($j['total_debit']) }}</b></td>
                        <td class="r"><b>{{ $fmt($j['total_kredit']) }}</b></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endforeach
</div>
