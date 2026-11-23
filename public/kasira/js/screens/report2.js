/* Tahap 10: laporan baru di Daftar Laporan: Arus Kas, Laporan Penjualan, Laporan Pembelian.
   Dipasang lewat RREPORTS milik report.js (tidak ada file lama yang diubah), jadi dimuat SETELAH report.js. Memakai pembantu report.js:
   rTitle, rAmt, rDash, rInt, rNum, rTgl, rBtns, rWire, rErr, rDrillAttr, rBindDrill, rBulanAwal, RBLN, invToday.
   Semua angka resmi dari server; layar hanya menampilkan. Izin: Arus Kas = laporan_keuangan; Laporan Penjualan = umur_piutang;
   Laporan Pembelian = umur_utang (sama dengan laporan umur, sehingga Kasir dan Purchasing hanya melihat laporan transaksinya).
   SPT PPN belum dipasang di sini (bentuk datanya menunggu backend proyek). */
(function () {
  if (typeof RREPORTS === "undefined" || typeof rTitle === "undefined") { console.warn("report2.js: report.js belum dimuat; laporan Tahap 10 tidak dipasang."); return; }

  const rQty = v => rNum(v).toLocaleString("id-ID", { maximumFractionDigits: 4 });
  const rBln = b => { const p = String(b || "").split("-"); return p.length === 2 ? RBLN[+p[1] - 1] + " " + p[0] : (b || "-"); };
  const errMsg = e => e.first ? e.first() : (e.message || "Gagal memuat laporan.");

  /* ---------------------------------------------------------------- Arus Kas */
  const AK = [["operasi", "Aktivitas operasi"], ["investasi", "Aktivitas investasi"], ["pendanaan", "Aktivitas pendanaan"]];

  function arusKasView(ctx) {
    const { host, alive } = ctx, H = s => host.querySelector(s);
    const S = { dari: rBulanAwal(), sampai: invToday(), mode: "ringkas", D: null, loading: true, err: null, seq: 0 };
    arusKasView.last = S;   // dipakai pengujian

    async function load() {
      const seq = ++S.seq; S.err = null;
      if (!S.dari || !S.sampai) { S.D = null; S.loading = false; drawBody(); return; }
      if (S.sampai < S.dari) { S.D = null; S.loading = false; S.err = "Tanggal akhir tidak boleh lebih awal dari tanggal awal."; drawBody(); return; }
      S.loading = true; drawBody();
      try {
        const r = await API.get("/reports/cash-flow?dari=" + S.dari + "&sampai=" + S.sampai + "&mode=" + S.mode);
        if (!alive() || seq !== S.seq) return;
        S.D = r.data;
      } catch (e) { if (!alive() || seq !== S.seq) return; S.D = null; S.err = errMsg(e); }
      S.loading = false; drawBody();
    }

    function drawBody() {
      const el = H("#rb"); if (!el || !alive()) return;
      if (S.loading) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
      if (S.err) { el.innerHTML = rErr(S, "rt"); H("#rt").onclick = load; return; }
      if (!S.D) { el.innerHTML = `<div class="card"><div class="empty">Pilih rentang tanggal untuk melihat arus kas.</div></div>`; return; }
      const D = S.D, rinci = D.mode === "rinci", dari = D.periode.dari, sampai = D.periode.sampai;
      const sec = AK.map(([k, judul]) => {
        const a = D.aktivitas[k];
        return `<tr class="sub"><td colspan="2"><b>${esc(judul)}</b></td></tr>
          ${rinci ? (a.rincian || []).map(r => `<tr${rDrillAttr(r.account_id, dari, sampai)}><td style="padding-left:22px">${esc(r.kode)} ${esc(r.nama)}</td><td class="num">${rAmt(r.efek_kas)}</td></tr>`).join("") : ""}
          <tr><td style="padding-left:22px">Kas masuk</td><td class="num">${rDash(a.masuk)}</td></tr>
          <tr><td style="padding-left:22px">Kas keluar</td><td class="num">${rInt(a.keluar) === 0 ? "-" : rAmt(-rNum(a.keluar))}</td></tr>
          <tr class="tt"><td>Arus kas bersih ${esc(judul.toLowerCase().replace("aktivitas ", "dari "))}</td><td class="num">${rAmt(a.bersih)}</td></tr>`;
      }).join("");
      const beda = rInt(D.selisih_cek) !== 0;
      el.innerHTML = `<div class="card">${rTitle("Laporan Arus Kas", rTgl(dari) + " s.d. " + rTgl(sampai) + " · metode langsung")}
        <div class="tw" style="margin-top:12px"><table class="rtb"><thead><tr><th>Keterangan</th><th class="num">Jumlah</th></tr></thead><tbody>
        <tr class="sub"><td>Saldo kas dan bank awal</td><td class="num">${rAmt(D.saldo_awal)}</td></tr>
        ${sec}
        <tr class="tt"><td>Kenaikan (penurunan) bersih kas dan bank</td><td class="num">${rAmt(D.kenaikan_bersih)}</td></tr>
        <tr class="tt"><td>Saldo kas dan bank akhir</td><td class="num">${rAmt(D.saldo_akhir)}</td></tr></tbody></table></div>
        ${beda ? `<div class="warn e">Pemeriksaan tidak cocok: saldo akhir berbeda ${rAmt(D.selisih_cek)} dari saldo awal ditambah kenaikan bersih. Ada jurnal kas yang belum terklasifikasi; periksa jurnal yang menyentuh akun kas/bank.</div>` : ""}
        <div class="ft"><span>${rinci ? "Rinci per akun lawan" + (rDrillAttr(1, "", "") ? " (klik baris untuk Histori Akun)" : "") : "Ringkas"}</span><span>Dalam Rupiah</span></div>
        <div class="warn i">ⓘ Dibaca dari jurnal: efek kas tiap jurnal diatribusikan ke akun lawannya. Transfer antar kas/bank tidak tampil (netral). Pendanaan = ekuitas dan pinjaman, investasi = aset tetap dan pelepasannya, selebihnya operasi. Jurnal saldo awal masuk ke saldo awal, bukan arus.</div></div>`;
      rBindDrill(el);
    }

    function csv() {
      if (!S.D || S.loading || S.err) return null;
      const D = S.D, out = [["Keterangan", "Jumlah"], ["Saldo kas dan bank awal", rInt(D.saldo_awal)]];
      AK.forEach(([k, judul]) => {
        const a = D.aktivitas[k]; out.push([judul, ""]);
        (a.rincian || []).forEach(r => out.push(["  " + r.kode + " " + r.nama, rInt(r.efek_kas)]));
        out.push(["  Kas masuk", rInt(a.masuk)], ["  Kas keluar", -rInt(a.keluar)], ["  Arus kas bersih", rInt(a.bersih)]);
      });
      out.push(["Kenaikan (penurunan) bersih", rInt(D.kenaikan_bersih)], ["Saldo kas dan bank akhir", rInt(D.saldo_akhir)]);
      return out;
    }

    host.innerHTML = rBtns(ctx.slug) + `<div class="card noprint"><div class="fl rf">
      <label><span>Dari tanggal</span><input id="fd" type="date" value="${esc(S.dari)}"></label>
      <label><span>Sampai tanggal</span><input id="fe" type="date" value="${esc(S.sampai)}"></label>
      <label><span>Tampilan</span><select id="fm"><option value="ringkas">Ringkas</option><option value="rinci">Rinci (per akun lawan)</option></select></label></div></div><div id="rb"></div>`;
    H("#fd").onchange = e => { S.dari = e.target.value; load(); };
    H("#fe").onchange = e => { S.sampai = e.target.value; load(); };
    H("#fm").onchange = e => { S.mode = e.target.value; load(); };
    rWire(host, "arus_kas", csv);
    load();
  }

  /* ----------------------------------------------------- Laporan Penjualan / Pembelian */
  const SP = {
    penjualan: { path: "/reports/sales", party: "Pelanggan", judul: "Laporan Penjualan", dok: "faktur penjualan", file: "laporan_penjualan", kosong: "Belum ada penjualan terposting pada rentang ini." },
    pembelian: { path: "/reports/purchases", party: "Pemasok", judul: "Laporan Pembelian", dok: "faktur pembelian", file: "laporan_pembelian", kosong: "Belum ada pembelian terposting pada rentang ini." },
  };
  const KEL = [["kontak", p => "Per " + p.toLowerCase()], ["bulan", () => "Per bulan"], ["barang", () => "Per barang"]];

  function salesPurchaseView(cfg, ctx) {
    const { host, alive } = ctx, H = s => host.querySelector(s);
    const S = { dari: rBulanAwal(), sampai: invToday(), kelompok: "kontak", D: null, loading: true, err: null, seq: 0 };
    salesPurchaseView.last = S;   // dipakai pengujian

    async function load() {
      const seq = ++S.seq; S.err = null;
      if (!S.dari || !S.sampai) { S.D = null; S.loading = false; drawBody(); return; }
      if (S.sampai < S.dari) { S.D = null; S.loading = false; S.err = "Tanggal akhir tidak boleh lebih awal dari tanggal awal."; drawBody(); return; }
      S.loading = true; drawBody();
      try {
        const r = await API.get(cfg.path + "?dari=" + S.dari + "&sampai=" + S.sampai + "&kelompok=" + S.kelompok);
        if (!alive() || seq !== S.seq) return;
        S.D = r.data;
      } catch (e) { if (!alive() || seq !== S.seq) return; S.D = null; S.err = errMsg(e); }
      S.loading = false; drawBody();
    }

    const finRow = (label, r) => `<tr><td>${label}</td><td class="num">${rAmt(r.dpp)}</td><td class="num">${rAmt(r.pajak)}</td><td class="num">${rAmt(r.total)}</td><td class="num">${rDash(r.retur_total)}</td><td class="num"><b>${rAmt(r.neto_total)}</b></td></tr>`;

    function table(D) {
      const T = D.total;
      if (D.kelompok === "barang") {
        return `<table class="rtb"><thead><tr><th>Barang</th><th class="num">Qty</th><th class="num">Jumlah</th><th class="num">Retur qty</th><th class="num">Retur jumlah</th><th class="num">Neto qty</th><th class="num">Neto jumlah</th></tr></thead><tbody>
          ${D.rows.map(r => `<tr><td><b>${esc(r.nama)}</b>${r.kode ? ` <small style="color:var(--mut)">${esc(r.kode)}</small>` : ""}</td><td class="num">${rQty(r.qty)}</td><td class="num">${rAmt(r.jumlah)}</td><td class="num">${rNum(r.retur_qty) === 0 ? "-" : rQty(r.retur_qty)}</td><td class="num">${rDash(r.retur_jumlah)}</td><td class="num">${rQty(r.neto_qty)}</td><td class="num"><b>${rAmt(r.neto_jumlah)}</b></td></tr>`).join("")}</tbody></table>`;
      }
      const head = D.kelompok === "bulan" ? "Bulan" : cfg.party;
      const label = r => D.kelompok === "bulan" ? `<b>${esc(rBln(r.bulan))}</b> <small style="color:var(--mut)">· ${r.jumlah_faktur} faktur${r.jumlah_retur ? ", " + r.jumlah_retur + " retur" : ""}</small>`
        : `<b>${esc(r.nama)}</b>${r.kode ? ` <small style="color:var(--mut)">${esc(r.kode)}</small>` : ""} <small style="color:var(--mut)">· ${r.jumlah_faktur} faktur${r.jumlah_retur ? ", " + r.jumlah_retur + " retur" : ""}</small>`;
      return `<table class="rtb"><thead><tr><th>${esc(head)}</th><th class="num">DPP</th><th class="num">Pajak</th><th class="num">Total</th><th class="num">Retur</th><th class="num">Neto</th></tr></thead><tbody>
        ${D.rows.map(r => finRow(label(r), r)).join("")}
        ${D.rows.length ? `<tr class="tt"><td>Total</td><td class="num">${rAmt(T.dpp)}</td><td class="num">${rAmt(T.pajak)}</td><td class="num">${rAmt(T.total)}</td><td class="num">${rDash(T.retur_total)}</td><td class="num">${rAmt(T.neto_total)}</td></tr>` : ""}</tbody></table>`;
    }

    function drawBody() {
      const el = H("#rb"); if (!el || !alive()) return;
      if (S.loading) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
      if (S.err) { el.innerHTML = rErr(S, "rt"); H("#rt").onclick = load; return; }
      if (!S.D) { el.innerHTML = `<div class="card"><div class="empty">Pilih rentang tanggal untuk melihat laporan.</div></div>`; return; }
      const D = S.D, T = D.total;
      el.innerHTML = `<div class="card">${rTitle(cfg.judul, rTgl(D.periode.dari) + " s.d. " + rTgl(D.periode.sampai) + " · " + KEL.find(k => k[0] === D.kelompok)[1](cfg.party).toLowerCase())}
        <div class="rsum"><div><span>Total ${esc(cfg.dok)}</span><b class="num">${rAmt(T.total)}</b></div><div><span>Retur</span><b class="num">${rAmt(T.retur_total)}</b></div><div><span>Neto (setelah retur)</span><b class="num">${rAmt(T.neto_total)}</b></div><div><span>Jumlah ${esc(cfg.dok.split(" ")[0])}</span><b class="num">${T.jumlah_faktur}${T.jumlah_retur ? " + " + T.jumlah_retur + " retur" : ""}</b></div></div>
        <div class="tw" style="margin-top:10px">${table(D)}</div>
        ${!D.rows.length ? `<div class="empty">${esc(cfg.kosong)}</div>` : ""}
        <div class="ft"><span>${D.rows.length} baris</span><span>Dalam Rupiah</span></div>
        <div class="warn i">ⓘ Hanya dokumen berstatus Posted pada rentang tanggal; dokumen Void tidak dihitung. Neto = ${esc(cfg.dok)} dikurangi retur (masing-masing menurut tanggalnya).${D.kelompok === "barang" ? " Tampilan per barang memakai jumlah baris (setelah diskon baris, sebelum diskon header dan pajak), jadi totalnya bisa berbeda dari total di atas." : ""}</div></div>`;
    }

    function csv() {
      if (!S.D || S.loading || S.err) return null;
      const D = S.D, T = D.total;
      if (D.kelompok === "barang") {
        return [["Kode", "Barang", "Qty", "Jumlah", "Retur qty", "Retur jumlah", "Neto qty", "Neto jumlah"]]
          .concat(D.rows.map(r => [r.kode || "", r.nama, rNum(r.qty), rInt(r.jumlah), rNum(r.retur_qty), rInt(r.retur_jumlah), rNum(r.neto_qty), rInt(r.neto_jumlah)]));
      }
      const bulan = D.kelompok === "bulan";
      return [[bulan ? "Bulan" : "Kode", bulan ? "Jumlah faktur" : cfg.party, bulan ? "Jumlah retur" : "Jumlah faktur", bulan ? "DPP" : "Jumlah retur", ...(bulan ? ["Pajak", "Total", "Retur", "Neto"] : ["DPP", "Pajak", "Total", "Retur", "Neto"])]]
        .concat(D.rows.map(r => (bulan ? [r.bulan, r.jumlah_faktur, r.jumlah_retur] : [r.kode || "", r.nama, r.jumlah_faktur, r.jumlah_retur]).concat(bulan ? [rInt(r.dpp), rInt(r.pajak), rInt(r.total), rInt(r.retur_total), rInt(r.neto_total)] : [rInt(r.dpp), rInt(r.pajak), rInt(r.total), rInt(r.retur_total), rInt(r.neto_total)])))
        .concat([bulan ? ["Total", T.jumlah_faktur, T.jumlah_retur, rInt(T.dpp), rInt(T.pajak), rInt(T.total), rInt(T.retur_total), rInt(T.neto_total)] : ["", "Total", T.jumlah_faktur, T.jumlah_retur, rInt(T.dpp), rInt(T.pajak), rInt(T.total), rInt(T.retur_total), rInt(T.neto_total)]]);
    }

    host.innerHTML = rBtns(ctx.slug) + `<div class="card noprint"><div class="fl rf">
      <label><span>Dari tanggal</span><input id="fd" type="date" value="${esc(S.dari)}"></label>
      <label><span>Sampai tanggal</span><input id="fe" type="date" value="${esc(S.sampai)}"></label>
      <label><span>Kelompokkan</span><select id="fk">${KEL.map(k => `<option value="${k[0]}">${esc(k[1](cfg.party))}</option>`).join("")}</select></label></div></div><div id="rb"></div>`;
    H("#fd").onchange = e => { S.dari = e.target.value; load(); };
    H("#fe").onchange = e => { S.sampai = e.target.value; load(); };
    H("#fk").onchange = e => { S.kelompok = e.target.value; load(); };
    rWire(host, cfg.file, csv);
    load();
  }

  /* ---------------------------------------------------------------- pemasangan */
  const add = (item, before) => {
    if (RREPORTS.some(x => x.key === item.key)) return;   // sudah ada (mis. proyek sudah memasangnya sendiri)
    const i = before ? RREPORTS.findIndex(x => x.key === before) : -1;
    i < 0 ? RREPORTS.push(item) : RREPORTS.splice(i, 0, item);
  };
  add({ key: "arus_kas", slug: "laporan_keuangan", grp: "Laporan keuangan", t: "Arus Kas", mount: c => arusKasView(c) }, "umur_piutang");
  add({ key: "laporan_penjualan", slug: "umur_piutang", grp: "Penjualan", t: "Laporan Penjualan", mount: c => salesPurchaseView(SP.penjualan, c) }, "kartu_stok");
  add({ key: "laporan_pembelian", slug: "umur_utang", grp: "Pembelian", t: "Laporan Pembelian", mount: c => salesPurchaseView(SP.pembelian, c) }, "kartu_stok");

  // catatan kaki lama di Daftar Laporan menyebut Arus Kas/Penjualan/Pembelian "belum punya layar": sesuaikan
  const orig = SCREENS["daftar_laporan"];
  if (typeof orig === "function" && !orig.r2) {
    const wrap = function () {
      const r = orig.apply(this, arguments);
      const n = Array.from(pg.querySelectorAll(".warn.i")).find(el => /Arus Kas, Penjualan, Pembelian/.test(el.textContent));
      if (n) { if (RREPORTS.some(x => x.key === "spt_ppn")) n.remove(); else n.textContent = "ⓘ SPT PPN belum punya layar di langkah ini."; }
      return r;
    };
    wrap.r2 = true; SCREENS["daftar_laporan"] = wrap;
  }
})();
