{{-- Banner status dokumen (Tahap 7): menjelaskan MENGAPA dokumen tidak bisa diubah. Butuh: $d (status), $flow ('open' atau 'post'). --}}
@php
    $st = $d->status;
    $teks = null;
    $nada = 'info';
    if ($flow !== 'open' && $st === 'posted') {
        $teks = 'Dokumen ini sudah diposting dan tidak dapat diubah. Untuk mengoreksi, gunakan Retur (barang/nilai) atau Void (batalkan).';
    } elseif ($flow !== 'open' && $st === 'void') {
        $teks = 'Dokumen ini sudah di-void. Jurnal pembalik sudah dibuat dan nomornya tidak dipakai ulang.';
        $nada = 'warn';
    } elseif ($flow !== 'open' && $st === 'pending_approval') {
        $teks = 'Dokumen ini menunggu persetujuan dan tidak dapat diubah. Bila diubah, pengajuan otomatis dibatalkan.';
        $nada = 'warn';
    } elseif ($flow === 'open' && in_array($st, ['open', 'partial'], true)) {
        $teks = 'Dokumen ini sudah dibuka dan tidak dapat diubah. Gunakan Tutup atau Batalkan bila perlu.';
    } elseif ($flow === 'open' && in_array($st, ['closed', 'canceled'], true)) {
        $teks = $st === 'closed' ? 'Dokumen ini sudah ditutup dan tidak diproses lagi.' : 'Dokumen ini sudah dibatalkan.';
        $nada = 'warn';
    }
@endphp
@if ($teks)
    <div class="docbanner {{ $nada }}" role="status">
        <span class="docbanner-i" aria-hidden="true">{{ $nada === 'warn' ? '!' : 'i' }}</span>
        <div>{{ $teks }}@if ($st === 'pending_approval') <a href="{{ route('web.approvals.index') }}">Buka Kotak Persetujuan</a>@endif</div>
    </div>
@endif
