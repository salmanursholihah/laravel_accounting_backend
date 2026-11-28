{{-- Gaya Kotak Persetujuan. Hanya variabel CSS tema, tanpa warna hex. Status selalu memakai ikon dan teks, bukan warna saja. --}}
@push('styles')
<style>
    .ap-tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 12px}
    .ap-tabs a{padding:7px 14px;border:1px solid var(--ln);border-radius:20px;background:var(--sf);color:var(--ink);font-weight:600}
    .ap-tabs a[aria-current="page"]{background:var(--pri);border-color:var(--pri);color:var(--sf)}
    .ap-n{display:inline-block;min-width:20px;padding:0 6px;margin-left:4px;border-radius:10px;background:var(--ac);color:var(--ink);font-size:12px;font-weight:800;text-align:center}
    .ap-st{display:inline-flex;align-items:center;gap:5px;border-radius:20px;padding:2px 10px;font-size:12px;font-weight:700;white-space:nowrap}
    .ap-st.pending{background:var(--wb);color:var(--wt)}
    .ap-st.approved{background:var(--okb);color:var(--ok)}
    .ap-st.rejected{background:var(--badb);color:var(--bad)}
    .ap-st.cancelled{background:var(--gb);color:var(--mut)}
    .ap-aksi{font-weight:700}
    .ap-sub{display:block;font-size:12.5px;color:var(--mut)}
    .ap-act{display:grid;gap:6px;min-width:190px}
    .ap-act form{margin:0}
    .ap-act details summary{list-style:none;cursor:pointer;display:inline-block}
    .ap-act details summary::-webkit-details-marker{display:none}
    .ap-act textarea{width:100%;margin:6px 0}
    .ap-note{font-size:12.5px;color:var(--mut)}
</style>
@endpush
