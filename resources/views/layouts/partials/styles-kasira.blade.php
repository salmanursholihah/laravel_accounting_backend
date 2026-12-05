{{-- Token dan badge status dari prototipe Kasira yang belum ada di styles.blade.php. Dimuat sesudah styles. --}}
<style>
    :root{--warn:#B77905;--lun:#0F5F34;--lunb:#CDEFDB}
    @media (prefers-color-scheme:dark){:root:not([data-theme="light"]){--warn:#E9B948;--lun:#A5EFC3;--lunb:#1C4A31}}
    :root[data-theme="dark"]{--warn:#E9B948;--lun:#A5EFC3;--lunb:#1C4A31}
    .badge-draft{background:var(--gb);color:var(--mut)}
    .badge-pending,.badge-warn{background:var(--wb);color:var(--wt)}
    .badge-posted{background:var(--okb);color:var(--ok)}
    .badge-lunas{background:var(--lunb);color:var(--lun)}
    .badge-void{background:var(--badb);color:var(--bad);text-decoration:line-through}
    .badge-info{background:var(--bl);color:var(--blt)}
    .badge-bad{background:var(--badb);color:var(--bad)}
</style>
