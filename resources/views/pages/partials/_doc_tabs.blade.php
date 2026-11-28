{{-- Bilah tab show dokumen. Butuh: $extra (hasil DocumentDetailService::detail). Isi tab Detail dibungkus <div class="tabpane on" data-pane="detail"> oleh halaman. --}}
@php
    $nTerkait = count($extra['related']['asal']) + count($extra['related']['turunan']);
@endphp
<div class="doctabs" role="tablist" aria-label="Rincian dokumen">
    <button type="button" role="tab" class="on" data-pane="detail" aria-selected="true">Detail</button>
    <button type="button" role="tab" data-pane="jurnal" aria-selected="false">Jurnal @if (count($extra['journals'])) <small>({{ count($extra['journals']) }})</small> @endif</button>
    <button type="button" role="tab" data-pane="terkait" aria-selected="false">Dokumen Terkait @if ($nTerkait) <small>({{ $nTerkait }})</small> @endif</button>
    @if ($extra['show_payments'])
        <button type="button" role="tab" data-pane="pembayaran" aria-selected="false">Pembayaran @if (count($extra['payments'])) <small>({{ count($extra['payments']) }})</small> @endif</button>
    @endif
    <button type="button" role="tab" data-pane="riwayat" aria-selected="false">Riwayat</button>
</div>
