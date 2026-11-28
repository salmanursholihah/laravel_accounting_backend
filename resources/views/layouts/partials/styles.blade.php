{{-- Gaya panel Web. Palet dan bentuk mengikuti "Kasira - Prototipe Terpadu" (rail ikon, panel fitur, kartu bulat). Tanpa CDN selain font. --}}
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script>try{var t=localStorage.getItem('kasira-tema');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
<style>
    :root{--bg:#F2F5F2;--sf:#fff;--ink:#14211E;--mut:#5E6F6A;--ln:#DDE5E1;--rail:#0E2B26;--rail2:#16413A;--ac:#F2A93B;--pri:#0E7C66;--ok:#1F7A45;--okb:#E3F4E9;--wb:#FFF1CC;--wt:#8A5A00;--bad:#B93232;--badb:#FBE3E3;--gb:#E8ECEA;--bl:#E2ECFA;--blt:#2A64C4;
        --t:#23864F;--tb:#E3F4E9;--m:#2A64C4;--mb:#E2ECFA;--l:#7447B5;--lb:#EDE5F8;--k:#C9620F;--kb:#FBE9D8;
        /* nama lama tetap hidup supaya tampilan inline di halaman lama ikut berubah */
        --brand:var(--pri);--brand-soft:var(--okb);--muted:var(--mut);--line:var(--ln);--danger:var(--bad);}
    @media (prefers-color-scheme:dark){:root:not([data-theme="light"]){color-scheme:dark;--bg:#0B1412;--sf:#13201D;--ink:#E7F0EC;--mut:#93A8A1;--ln:#25362F;--rail:#071A17;--rail2:#10302A;--pri:#35C2A1;--ok:#7BDDA0;--okb:#16301F;--wb:#3A2F0E;--wt:#EBC25A;--bad:#F28A8A;--badb:#3C1B1B;--gb:#22302B;--bl:#16243D;--blt:#8FB3F2;--t:#5FD08A;--tb:#16301F;--m:#7FAAF0;--mb:#16243D;--l:#B793EE;--lb:#261C3B;--k:#F0A15B;--kb:#3A2512}}
    :root[data-theme="dark"]{color-scheme:dark;--bg:#0B1412;--sf:#13201D;--ink:#E7F0EC;--mut:#93A8A1;--ln:#25362F;--rail:#071A17;--rail2:#10302A;--pri:#35C2A1;--ok:#7BDDA0;--okb:#16301F;--wb:#3A2F0E;--wt:#EBC25A;--bad:#F28A8A;--badb:#3C1B1B;--gb:#22302B;--bl:#16243D;--blt:#8FB3F2;--t:#5FD08A;--tb:#16301F;--m:#7FAAF0;--mb:#16243D;--l:#B793EE;--lb:#261C3B;--k:#F0A15B;--kb:#3A2512}
    *{box-sizing:border-box}
    html{height:100%}
    body{margin:0;height:100%;background:var(--bg);color:var(--ink);font:14px/1.5 "Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
    a{color:var(--pri);text-decoration:none}
    button,input,select,textarea{font:inherit;color:inherit}button{cursor:pointer}
    :focus-visible{outline:2px solid var(--ac);outline-offset:2px}
    h1{margin:0;font-size:22px;font-weight:800;line-height:1.25}h2{font-weight:800}h3{margin:0 0 8px;font-size:15px}

    /* kerangka: rail ikon + area utama */
    .app{display:grid;grid-template-columns:76px 1fr;height:100%}
    .rail{background:var(--rail);display:flex;flex-direction:column;align-items:center;padding:10px 4px;gap:3px;z-index:30;overflow-y:auto}
    .logo{width:40px;height:40px;border-radius:12px;background:var(--ac);color:#3a2600;font-weight:800;font-size:18px;display:grid;place-items:center;margin-bottom:8px;flex:none}
    .rb{position:relative;width:100%;border:0;background:none;border-radius:10px;color:#9FC1B8;padding:6px 1px;font-size:10px;font-weight:600;line-height:1.15;display:grid;gap:1px;justify-items:center;text-align:center;text-decoration:none}
    .rb svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
    .rb.on,.rb:hover{background:var(--rail2);color:#fff}
    .rb.on::before{content:"";position:absolute;left:-4px;top:8px;bottom:8px;width:4px;border-radius:0 4px 4px 0;background:var(--ac)}
    .fly{position:fixed;left:76px;top:0;bottom:0;width:min(620px,calc(100vw - 76px));background:var(--sf);border-right:1px solid var(--ln);box-shadow:12px 0 40px rgba(0,0,0,.18);padding:20px 22px;overflow-y:auto;transform:translateX(-12px);opacity:0;pointer-events:none;transition:.18s;z-index:20;visibility:hidden}
    .fly.open{transform:none;opacity:1;pointer-events:auto;visibility:visible}
    .fly h2{margin:0;font-size:19px}.fly .bar{height:3px;width:52px;background:var(--ac);border-radius:3px;margin:7px 0 14px}
    .fpane{display:none}.fpane.on{display:block}
    .grp{margin-bottom:14px}.grp h3{margin:0 0 7px;font-size:12px;font-weight:700;color:var(--mut)}
    .cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(108px,1fr));gap:9px}
    .fc{border:1px solid var(--cc);border-radius:12px;padding:10px 6px;min-height:68px;display:grid;place-items:center;text-align:center;font-size:12px;font-weight:600;background:var(--cb);color:var(--ink);position:relative;transition:.12s}
    .fc:hover{transform:translateY(-2px);box-shadow:0 6px 14px rgba(0,0,0,.12)}
    .fc.cur{outline:2px solid var(--cc);outline-offset:1px}
    .ty{--cc:var(--t);--cb:var(--tb)}.mm{--cc:var(--m);--cb:var(--mb)}.ll{--cc:var(--l);--cb:var(--lb)}.kk{--cc:var(--k);--cb:var(--kb)}
    .scrim{position:fixed;inset:0;left:76px;z-index:10;display:none}.scrim.on{display:block}
    .main{display:flex;flex-direction:column;min-width:0;height:100%;overflow:hidden}

    /* top bar */
    .top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:9px 18px;background:var(--sf);border-bottom:1px solid var(--ln);position:relative}
    .top h1{font-size:16px;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .co{border:1px solid var(--ln);background:var(--bg);border-radius:10px;padding:6px 10px;font-weight:700;white-space:nowrap;color:var(--ink);display:inline-flex;align-items:center;gap:7px}
    .co i{font-style:normal;width:22px;height:22px;border-radius:6px;background:var(--pri);color:#fff;font-size:11px;display:grid;place-items:center}
    .sr{flex:0 1 380px;position:relative}.sr input{width:100%;padding-right:64px}
    .sr kbd{position:absolute;right:8px;top:7px;font:600 11px inherit;border:1px solid var(--ln);border-radius:6px;padding:0 6px;background:var(--sf);color:var(--mut)}
    .dd{position:absolute;left:0;right:0;top:40px;background:var(--sf);border:1px solid var(--ln);border-radius:12px;box-shadow:0 12px 30px rgba(0,0,0,.18);padding:6px;display:none;z-index:40;max-height:340px;overflow:auto}
    .dd a{display:flex;justify-content:space-between;gap:8px;padding:7px 10px;border-radius:8px;color:var(--ink);font-weight:600}.dd a:hover{background:var(--bg)}.dd small{color:var(--mut);font-weight:500}
    .top .r{display:flex;gap:8px;align-items:center}
    .ib{width:36px;height:36px;border-radius:10px;border:1px solid var(--ln);background:var(--sf)}
    .av{display:flex;align-items:center;gap:8px;padding-left:6px}
    .av i{width:34px;height:34px;border-radius:50%;background:var(--ac);color:#3a2600;font-style:normal;font-weight:800;display:grid;place-items:center}
    .av small{display:block;color:var(--mut);font-size:11.5px}.av b{display:block;line-height:1.2}
    .page{flex:1;overflow-y:auto;padding:20px 24px 40px;width:100%}
    .page>*{max-width:72rem}

    /* kartu, tabel, tombol, form (nama kelas lama dipertahankan) */
    .card{background:var(--sf);border:1px solid var(--ln);border-radius:14px;padding:16px}
    .card+.card{margin-top:14px}
    .tbl-wrap{overflow-x:auto}
    .tbl{width:100%;border-collapse:collapse}
    .tbl th{text-align:left;padding:8px;font-size:12.5px;font-weight:700;color:var(--mut);border-bottom:1px solid var(--ln);white-space:nowrap}
    .tbl td{padding:9px 8px;border-bottom:1px solid var(--ln);vertical-align:middle}
    .tbl tr:last-child td{border-bottom:0}
    .tbl tbody tr:hover{background:var(--bg)}
    .tbl .r,.r{text-align:right;white-space:nowrap}
    .btn{display:inline-flex;align-items:center;gap:.4rem;border:1px solid var(--ln);background:var(--sf);color:var(--ink);border-radius:10px;padding:7px 13px;font-weight:600;font-size:14px}
    .btn:hover{background:var(--bg)}
    .btn-brand{background:var(--pri);border-color:var(--pri);color:#fff}.btn-brand:hover{background:var(--pri);filter:brightness(1.08)}
    .btn-danger{background:var(--bad);border-color:var(--bad);color:#fff}.btn-danger:hover{background:var(--bad);filter:brightness(1.08)}
    .btn-sm{padding:5px 10px;font-size:13px}
    .btn:disabled{opacity:.45;cursor:not-allowed}
    .field{margin-bottom:12px}
    .label{display:block;margin-bottom:3px;font-size:12.5px;font-weight:600;color:var(--mut)}
    .input,input:not([type=checkbox]):not([type=radio]),select,textarea{background:var(--bg);border:1px solid var(--ln);border-radius:9px;padding:7px 10px;min-width:0}
    .input{width:100%}
    .input:focus,input:focus,select:focus,textarea:focus{outline:2px solid var(--pri);outline-offset:-1px;border-color:transparent}
    .input.is-invalid{border-color:var(--bad)}
    .hint{margin:.3rem 0 0;font-size:12.5px;color:var(--mut)}
    .err{margin:.3rem 0 0;font-size:12.5px;color:var(--bad);font-weight:600}
    .check{display:flex;align-items:center;gap:.5rem;font-weight:600}
    .grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
    .actions{display:flex;gap:.6rem;margin-top:.5rem;flex-wrap:wrap}
    .alert{border-radius:10px;padding:9px 13px;margin-bottom:14px;font-weight:600}
    .alert-ok{background:var(--okb);color:var(--ok)}.alert-err{background:var(--badb);color:var(--bad)}
    .badge{display:inline-flex;align-items:center;border-radius:20px;padding:2px 10px;font-size:12px;font-weight:700;background:var(--gb);color:var(--mut)}
    .badge-ok{background:var(--okb);color:var(--ok)}.badge-off{background:var(--gb);color:var(--mut)}
    .empty{padding:36px;text-align:center;color:var(--mut)}
    .head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px}
    .head h2{margin:0;font-size:19px}
    .inline{display:inline}
    .guest{min-height:100%;display:flex;align-items:center;justify-content:center;padding:24px}
    .guest .card{width:100%;max-width:24rem}
    .brand{font-weight:800;font-size:1.15rem}
    .toast{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:var(--ink);color:var(--sf);padding:10px 18px;border-radius:10px;font-weight:600;z-index:60}
    @media (max-width:860px){
        .app{grid-template-columns:1fr;grid-template-rows:auto 1fr}
        .rail{flex-direction:row;padding:6px;overflow-x:auto}.logo{display:none}.rb{min-width:66px}
        .fly{left:0;top:74px;width:100%}.scrim{left:0;top:74px}
        .page{padding:14px}.grid2{grid-template-columns:1fr}
    }
    @media (max-width:760px){.av div,.co span{display:none}}
    @media (prefers-reduced-motion:reduce){*{transition:none!important}}
</style>
