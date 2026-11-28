{{-- Lonceng persetujuan di top bar: jumlah "menunggu saya" (aturan sama dengan Kotak Persetujuan). Angka tampil sebagai teks, bukan warna saja. --}}
@php($menunggu = app(\App\Support\Web\ApprovalBadge::class)->waiting(auth()->user()))
<a class="ib bell" href="{{ route('web.approvals.index') }}" title="Kotak Persetujuan" aria-label="Kotak Persetujuan, {{ $menunggu }} menunggu saya">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 17h12l-1.5-2V10a4.5 4.5 0 00-9 0v5zM10 20a2 2 0 004 0"/></svg>
    @if ($menunggu > 0)<span class="bn">{{ $menunggu > 99 ? '99+' : $menunggu }}</span>@endif
</a>
<style>
    .bell{position:relative;display:inline-grid;place-items:center;color:var(--ink)}
    .bell svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
    .bell .bn{position:absolute;top:-6px;right:-6px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:var(--bad);color:var(--sf);font-size:11px;font-weight:800;line-height:18px;text-align:center}
</style>
