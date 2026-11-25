{{-- Gaya dasar panel Web (tanpa CDN). Warna mengikuti merek Kasira; ubah variabel :root untuk tema. --}}
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root { --brand:#1d4ed8; --brand-soft:#e8eefc; --ink:#1e293b; --muted:#64748b; --line:#e2e8f0; --bg:#f4f6fa; --danger:#b91c1c; --ok:#047857; }
    * { box-sizing:border-box; }
    body { margin:0; background:var(--bg); color:var(--ink); font-family:"Plus Jakarta Sans",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; font-size:14px; }
    a { color:var(--brand); text-decoration:none; }
    .shell { display:flex; min-height:100vh; }
    .side { width:15rem; flex:none; background:#fff; border-right:1px solid var(--line); padding:1.25rem .9rem; }
    .brand { font-weight:800; font-size:1.15rem; padding:0 .6rem 1rem; }
    .nav a { display:block; padding:.55rem .7rem; margin-bottom:.15rem; border-radius:.6rem; color:var(--ink); font-weight:600; }
    .nav a:hover { background:var(--bg); }
    .nav a.on { background:var(--brand-soft); color:var(--brand); }
    .nav .sep { margin:.9rem .7rem .4rem; font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--muted); }
    .main { flex:1; min-width:0; }
    .top { display:flex; align-items:center; gap:1rem; padding:.8rem 1.5rem; background:#fff; border-bottom:1px solid var(--line); }
    .top h1 { margin:0; font-size:1.05rem; flex:1; }
    .top .who { text-align:right; line-height:1.25; font-size:.8rem; color:var(--muted); }
    .top .who b { display:block; color:var(--ink); }
    .page { max-width:60rem; margin:0 auto; padding:1.5rem; }
    .card { background:#fff; border:1px solid var(--line); border-radius:1rem; padding:1.25rem; }
    .card + .card { margin-top:1rem; }
    .tbl-wrap { overflow-x:auto; }
    .tbl { width:100%; border-collapse:collapse; }
    .tbl th { text-align:left; padding:.65rem .9rem; font-size:.7rem; letter-spacing:.04em; text-transform:uppercase; color:var(--muted); background:#f8fafc; border-bottom:1px solid var(--line); white-space:nowrap; }
    .tbl td { padding:.7rem .9rem; border-bottom:1px solid #eef1f6; vertical-align:middle; }
    .tbl tr:last-child td { border-bottom:0; }
    .tbl .r { text-align:right; white-space:nowrap; }
    .btn { display:inline-flex; align-items:center; gap:.4rem; border:1px solid var(--line); background:#fff; color:var(--ink); border-radius:.6rem; padding:.5rem .9rem; font:inherit; font-weight:600; font-size:.8rem; cursor:pointer; }
    .btn-brand { background:var(--brand); border-color:var(--brand); color:#fff; }
    .btn-danger { color:var(--danger); border-color:#fecaca; background:#fef2f2; }
    .btn-sm { padding:.3rem .65rem; font-size:.75rem; }
    .field { margin-bottom:1rem; }
    .label { display:block; margin-bottom:.3rem; font-size:.75rem; font-weight:700; color:var(--muted); }
    .input { width:100%; border:1px solid #cbd5e1; border-radius:.6rem; padding:.55rem .75rem; font:inherit; background:#fff; }
    .input:focus { outline:2px solid var(--brand); outline-offset:-1px; border-color:transparent; }
    .input.is-invalid { border-color:#f87171; }
    .hint { margin:.3rem 0 0; font-size:.75rem; color:var(--muted); }
    .err { margin:.3rem 0 0; font-size:.78rem; color:var(--danger); font-weight:600; }
    .check { display:flex; align-items:center; gap:.5rem; font-weight:600; }
    .grid2 { display:grid; grid-template-columns:1fr 1fr; gap:0 1rem; }
    .actions { display:flex; gap:.6rem; margin-top:.5rem; }
    .alert { border-radius:.7rem; padding:.65rem .9rem; margin-bottom:1rem; font-weight:600; }
    .alert-ok { background:#ecfdf5; color:var(--ok); }
    .alert-err { background:#fef2f2; color:var(--danger); }
    .badge { display:inline-block; border-radius:999px; padding:.12rem .6rem; font-size:.7rem; font-weight:700; background:#f1f5f9; color:var(--muted); }
    .badge-ok { background:#ecfdf5; color:var(--ok); }
    .badge-off { background:#f1f5f9; color:var(--muted); }
    .empty { padding:2.5rem 1rem; text-align:center; color:var(--muted); }
    .head { display:flex; align-items:center; justify-content:space-between; margin-bottom:1rem; }
    .head h2 { margin:0; font-size:1.1rem; }
    .guest { min-height:100vh; display:flex; align-items:center; justify-content:center; padding:1.5rem; }
    .guest .card { width:100%; max-width:24rem; }
    .inline { display:inline; }
    @media (max-width:760px) { .shell { flex-direction:column; } .side { width:auto; border-right:0; border-bottom:1px solid var(--line); } .grid2 { grid-template-columns:1fr; } }
</style>
