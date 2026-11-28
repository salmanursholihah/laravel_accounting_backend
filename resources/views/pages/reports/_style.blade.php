{{-- Gaya khusus halaman laporan + aturan cetak. Hanya variabel CSS tema, tanpa warna hex. --}}
@push('styles')
<style>
    .rpt .sec td{font-weight:700;background:var(--bg)}
    .rpt .tot td{font-weight:700;border-top:2px solid var(--ln)}
    .rpt .sub{padding-left:1.4rem}
    .rpt .neg{color:var(--bad)}
    .rpt .kode{color:var(--mut);margin-right:.4rem}
    .rpt a{color:var(--pri);text-decoration:underline}
    .st-ok{color:var(--ok);font-weight:700}
    .st-bad{color:var(--bad);font-weight:700}
    .rpt-note{font-size:12.5px;color:var(--mut);margin:.5rem 0 0}
    .rpt-print-title{display:none}
    @media print{
        .rail,.fly,.scrim,.top,.no-print,.alert-ok,.alert-err{display:none!important}
        .app,.main,.page{display:block!important;height:auto!important;overflow:visible!important;padding:0!important}
        .page>*{max-width:none}
        .rpt-print-title{display:block;margin-bottom:10px}
        .card{border:0;padding:0}
    }
</style>
@endpush
