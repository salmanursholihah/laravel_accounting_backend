/* Batch E (SalesB9): Komisi Penjual (komisi_penjual), Target Penjualan (target_penjualan), SPT PPN / PPnBM (spt_ppn_ppnbm).
   Backend: app/Modules/Sales (B9MasterController, CommissionController, CommissionService) dan Accounting (VatReturnController, VatReturnService).
   Pola yang ditiru, tanpa mesin baru:
   - Komisi dan Target = masterScreen (master.js) lewat konfigurasi. Panel tambahan Komisi (hitung, riwayat, tetapkan penjual) dipasang di bawah tabel
     master; Pencapaian Target lewat kait cfg.info milik masterScreen.
   - SPT PPN / PPnBM = pola laporan report2.js: dipasang ke RREPORTS (Daftar Laporan) dan juga sebagai layar fitur sendiri.
   Dimuat SETELAH master.js, invoice.js, report.js (dan report2.js bila ada). Tidak ada berkas lama yang diubah.
   Semua angka resmi dari server; layar hanya menampilkan. */
(function () {
  if (typeof masterScreen === "undefined" || typeof SCREENS === "undefined") { console.warn("b9.js: master.js belum dimuat; layar Batch E tidak dipasang."); return; }

  const z2 = n => String(n).padStart(2, "0");
  const b9Today = () => { const d = new Date(); return d.getFullYear() + "-" + z2(d.getMonth() + 1) + "-" + z2(d.getDate()); };   // tanggal lokal, bukan UTC
  const errMsg = e => e && e.first ? e.first() : ((e && e.message) || "Terjadi kesalahan.");
  const num = v => { const n = parseFloat(v); return isFinite(n) ? n : 0; };
  const BLN = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
  const tgl = s => { const d = String(s || "").split("-"); return d.length === 3 ? (+d[2]) + " " + BLN[+d[1] - 1] + " " + d[0] : (s || "-"); };
  const bln = b => { const p = String(b || "").split("-"); return p.length === 2 ? BLN[+p[1] - 1] + " " + p[0] : (b || "-"); };
  const lbl = (list, v) => esc((list.find(x => x[0] === v) || [0, v == null ? "" : v])[1]);

  /* ------------------------------------------------------------------------------------------------
     Normalisasi respons master B9. B9MasterController mengembalikan model apa adanya (toArray), jadi:
     - kolom tanggal bisa berbentuk ISO ("2026-11-01T00:00:00.000000Z"), padahal <input type=date> hanya menerima YYYY-MM-DD.
       Tanpa ini kolom tampil kosong dan simpan berikutnya menghapus tanggal berlaku.
     - persen dan nilai_target datang dengan nol di belakang ("2.500000", "100000000.0000").
     Nilai yang sudah YYYY-MM-DD tidak diubah, jadi aman bila backend kelak diperbaiki.
     ISO tengah malam UTC dibaca apa adanya; ISO lain (zona waktu server bukan UTC) dikonversi ke tanggal lokal peramban. */
  const b9Tgl = v => {
    if (typeof v !== "string" || /^\d{4}-\d{2}-\d{2}$/.test(v)) return v;
    const m = v.match(/^(\d{4}-\d{2}-\d{2})T00:00:00(\.0+)?(Z|\+00:00)$/);
    if (m) return m[1];
    const d = new Date(v);
    return isNaN(d) ? v : d.getFullYear() + "-" + z2(d.getMonth() + 1) + "-" + z2(d.getDate());
  };
  const b9Dec = v => (typeof v === "string" && v.includes(".")) ? v.replace(/0+$/, "").replace(/\.$/, "") : v;
  const TGL_KEYS = ["berlaku_dari", "berlaku_sampai", "periode_awal", "periode_akhir"];
  function b9Fix(o) {
    if (!o || typeof o !== "object") return o;
    TGL_KEYS.forEach(k => { if (o[k]) o[k] = b9Tgl(o[k]); });
    if ("persen" in o) o.persen = b9Dec(o.persen);
    if ("nilai_target" in o) o.nilai_target = b9Dec(o.nilai_target);
    return o;
  }
  const B9_RES = /^\/(commission-rules|sales-targets)(\/\d+)?(\?.*)?$/;
  if (!API.req.b9) {
    const orig = API.req;
    API.req = function (method, path, body, opt) {
      return orig.call(API, method, path, body, opt).then(r => {
        if (B9_RES.test(path) && r && r.data) Array.isArray(r.data) ? r.data.forEach(b9Fix) : b9Fix(r.data);
        return r;
      });
    };
    API.req.b9 = true;
  }

  /* ---------- penjual = kontak berperan karyawan (backend memakai contacts.id) ---------- */
  const B9 = { names: {} };
  async function b9Kontak() {
    try {
      const r = await API.get("/contacts?limit=100&aktif=1", { silent: true });
      const all = r.data || [];
      all.forEach(x => { B9.names[x.id] = x.nama; });
      return all.filter(x => x.peran && x.peran.karyawan);
    } catch (e) { return null; }   // tanpa hak lihat Kontak: nama tampil sebagai #id dan pilihan penjual terkunci
  }
  const penjualNama = id => id == null || id === "" ? "Semua penjual" : esc(B9.names[id] || "#" + id);
  const kar = { path: "/contacts?limit=100&aktif=1", label: x => (x.kode ? x.kode + " - " : "") + x.nama, filter: x => !!(x.peran && x.peran.karyawan) };

  const DASAR = [["dpp", "DPP (sebelum pajak)"], ["subtotal", "Subtotal (sebelum diskon)"], ["total", "Total faktur (termasuk pajak)"]];
  const SAAT = [["posted", "Saat faktur diposting"], ["lunas", "Saat faktur lunas"]];
  const periode = (a, b) => a && b ? tgl(a) + " s.d. " + tgl(b) : a ? "Mulai " + tgl(a) : b ? "Sampai " + tgl(b) : "Selalu";

  /* ================================================================ Komisi Penjual: aturan */
  const KOMISI = {
    path: "/commission-rules", noun: "aturan komisi", paged: false, toggle: true, deletable: false, fullUpdate: true,
    cols: [
      { key: "nama", label: "Nama" },
      { key: "salesperson_id", label: "Penjual", fmt: v => penjualNama(v) },
      { key: "dasar", label: "Dasar", fmt: v => lbl(DASAR, v) },
      { key: "saat", label: "Saat", fmt: v => lbl(SAAT, v) },
      { key: "persen", label: "Komisi", num: true, fmt: v => esc(+v || 0) + "%" },
      { key: "berlaku_dari", label: "Berlaku", fmt: (v, r) => esc(periode(r.berlaku_dari, r.berlaku_sampai)) },
    ],
    fields: [
      { key: "nama", label: "Nama aturan", req: true },
      { key: "salesperson_id", label: "Penjual (kosong = semua penjual)", type: "int", nullable: true, ref: kar },
      { key: "dasar", label: "Dasar perhitungan", req: true, opts: DASAR, def: "dpp" },
      { key: "saat", label: "Komisi dihitung", req: true, opts: SAAT, def: "posted" },
      { key: "persen", label: "Persen komisi (0-100)", type: "num", req: true, min: 0, max: 100, def: "" },
      { key: "berlaku_dari", label: "Berlaku dari", type: "date", nullable: true },
      { key: "berlaku_sampai", label: "Berlaku sampai", type: "date", nullable: true },
    ],
    info: r => r.salesperson_id == null ? `<div class="warn i">ⓘ Aturan umum: dipakai untuk penjual yang tidak punya aturan khusus.</div>` : "",
    note: "Aturan khusus penjual menang atas aturan umum. Aturan tidak dihapus, cukup dinonaktifkan. Mengubah aturan tidak mengubah komisi faktur yang sudah dihitung.",
  };

  /* ================================================================ Target Penjualan */
  const TARGET = {
    path: "/sales-targets", noun: "target penjualan", paged: false, toggle: true, deletable: false, fullUpdate: true,
    cols: [
      { key: "nama", label: "Nama" },
      { key: "periode_awal", label: "Periode", fmt: (v, r) => esc(tgl(r.periode_awal) + " s.d. " + tgl(r.periode_akhir)) },
      { key: "salesperson_id", label: "Penjual", fmt: v => penjualNama(v) },
      { key: "dasar", label: "Dasar", fmt: v => lbl(DASAR, v) },
      { key: "nilai_target", label: "Target", num: true, fmt: v => rp(+v || 0) },
    ],
    fields: [
      { key: "nama", label: "Nama target", req: true },
      { key: "periode_awal", label: "Periode mulai", type: "date", req: true },
      { key: "periode_akhir", label: "Periode selesai", type: "date", req: true },
      { key: "salesperson_id", label: "Penjual (kosong = seluruh penjualan)", type: "int", nullable: true, ref: kar },
      { key: "dasar", label: "Dasar penilaian", req: true, opts: DASAR, def: "dpp" },
      { key: "nilai_target", label: "Nilai target (Rp)", type: "num", req: true, min: 0, def: "" },
    ],
    info: r => { b9Ach(r.id); return `<div id="b9ach" data-id="${esc(r.id)}" style="margin-top:12px"><div class="empty">Memuat pencapaian…</div></div>`; },
    note: "Pencapaian dihitung dari faktur penjualan Posted pada periode target (sebelum retur), per penjual bila penjual diisi. Angka pencapaian memakai target yang sudah tersimpan.",
  };

  function b9Ach(id) {
    setTimeout(async () => {
      const el = () => { const e = document.getElementById("b9ach"); return e && String(e.dataset.id) === String(id) ? e : null; };
      if (!el()) return;
      try {
        const D = (await API.get("/sales-targets/" + id + "/achievement")).data, e = el();
        if (!e) return;
        const pct = Math.max(0, Math.min(100, num(D.persen)));
        e.innerHTML = `<h4 style="margin:0 0 6px">Pencapaian</h4>
          <div class="rbar" role="img" aria-label="Pencapaian target"><i style="width:${pct.toFixed(2)}%;background:var(--t)"></i></div>
          <table class="rtb" style="margin-top:8px"><tbody>
          <tr><td>Target</td><td class="num">${rp(num(D.nilai_target))}</td></tr>
          <tr><td>Realisasi</td><td class="num"><b>${rp(num(D.realisasi))}</b></td></tr>
          <tr><td>Persentase</td><td class="num">${esc(num(D.persen).toLocaleString("id-ID", { minimumFractionDigits: 2, maximumFractionDigits: 2 }))}%</td></tr>
          <tr><td>Sisa</td><td class="num">${rp(num(D.sisa))}</td></tr>
          <tr><td>Status</td><td class="num">${D.status === "Tercapai" ? '<span class="bd ok">Tercapai</span>' : '<span class="bd wn">' + esc(D.status) + "</span>"}</td></tr></tbody></table>
          <small style="color:var(--mut)">Dasar ${esc(lbl(DASAR, D.dasar).replace(/&amp;/g, "&"))} · ${esc(tgl(D.periode.dari))} s.d. ${esc(tgl(D.periode.sampai))}</small>`;
      } catch (err) { const e = el(); if (e) e.innerHTML = `<div class="warn e">${esc(errMsg(err))}</div>`; }
    }, 0);
  }

  /* ================================================================ Panel Komisi: hitung, riwayat, tetapkan penjual */
  const KS = {};
  function komisiReset() {
    const t = b9Today();
    Object.assign(KS, { dari: t.slice(0, 8) + "01", sampai: t, sp: "", calc: null, data: null, rows: [], next: null, loading: false, busy: false, err: null, msg: null, kar: null, inv: undefined, setInv: "", setSp: "", seq: 0, started: false });
  }
  komisiReset();

  const komisiTail = {
    reset: komisiReset,
    mount(host, ctx) {
      KS.alive = ctx.alive;
      draw();
      if (!KS.started) {
        KS.started = true;
        b9Kontak().then(l => { KS.kar = l || []; draw(); });
        if (can("komisi_penjual", "update")) loadInv();
        load(false);
      }
    },
  };

  const H = () => document.getElementById("b9x");

  async function load(more) {
    const seq = ++KS.seq; KS.err = null;
    if (!KS.dari || !KS.sampai) { KS.data = null; KS.rows = []; KS.loading = false; draw(); return; }
    if (KS.sampai < KS.dari) { KS.err = "Tanggal akhir tidak boleh lebih awal dari tanggal awal."; KS.loading = false; draw(); return; }
    KS.loading = true; draw();
    try {
      const q = new URLSearchParams({ dari: KS.dari, sampai: KS.sampai, limit: "50" });
      if (KS.sp) q.set("salesperson_id", KS.sp);
      if (more && KS.next) q.set("before_id", KS.next);
      const r = await API.get("/commissions?" + q);
      if (!KS.alive() || seq !== KS.seq) return;
      KS.data = r.data; KS.rows = more ? KS.rows.concat(r.data.rincian) : r.data.rincian; KS.next = r.data.next_before_id || null;
    } catch (e) { if (!KS.alive() || seq !== KS.seq) return; KS.err = errMsg(e); }
    KS.loading = false; draw();
  }

  async function hitung() {
    if (!KS.dari || !KS.sampai) { KS.err = "Isi tanggal awal dan akhir."; return draw(); }
    if (KS.sampai < KS.dari) { KS.err = "Tanggal akhir tidak boleh lebih awal dari tanggal awal."; return draw(); }
    KS.busy = true; KS.err = null; KS.msg = null; draw();
    try {
      const r = await API.post("/commissions/calculate", { dari: KS.dari, sampai: KS.sampai });
      if (!KS.alive()) return;
      KS.calc = r.data; KS.busy = false; toast("Komisi dihitung");
      return load(false);
    } catch (e) { if (!KS.alive()) return; KS.busy = false; KS.err = errMsg(e); draw(); }
  }

  async function loadInv() {
    try { const r = await API.get("/sales-invoices?status=posted&limit=100", { silent: true }); KS.inv = r.data || []; }
    catch (e) { KS.inv = null; }
    if (KS.alive && KS.alive()) draw();
  }

  async function simpanPenjual() {
    const id = parseInt(KS.setInv, 10);
    if (!id) { KS.err = "Pilih faktur terlebih dahulu."; return draw(); }
    KS.busy = true; KS.err = null; KS.msg = null; draw();
    try {
      await API.put("/sales-invoices/" + id + "/salesperson", { salesperson_id: KS.setSp === "" ? null : parseInt(KS.setSp, 10) });
      if (!KS.alive()) return;
      KS.busy = false; KS.msg = "Penjual faktur disimpan."; toast("Penjual faktur disimpan"); draw();
    } catch (e) { if (!KS.alive()) return; KS.busy = false; KS.err = errMsg(e); draw(); }
  }

  function draw() {
    const el = H(); if (!el || (KS.alive && !KS.alive())) return;
    const canC = can("komisi_penjual", "create"), canU = can("komisi_penjual", "update"), D = KS.data;
    const kar = KS.kar || [], opts = (v) => kar.map(x => `<option value="${esc(x.id)}" ${String(x.id) === String(v) ? "selected" : ""}>${esc((x.kode ? x.kode + " - " : "") + x.nama)}</option>`).join("");
    const sum = D ? D.ringkasan : null;
    const c = KS.calc;
    el.innerHTML = `<div class="card" style="margin-top:14px"><h3>Hitung dan riwayat komisi</h3>
      <div class="fl rf noprint">
        <label><span>Dari tanggal</span><input id="kd" type="date" value="${esc(KS.dari)}"></label>
        <label><span>Sampai tanggal</span><input id="ke" type="date" value="${esc(KS.sampai)}"></label>
        <label><span>Penjual</span><select id="ks"><option value="">Semua penjual</option>${opts(KS.sp)}</select></label>
        <button class="btn" id="kt" ${KS.loading ? "disabled" : ""}>Tampilkan</button>
        ${canC ? `<button class="btn p" id="kh" ${KS.busy ? "disabled" : ""}>${KS.busy ? "Menghitung…" : "Hitung komisi"}</button>` : ""}
      </div>
      ${KS.err ? `<div class="warn e">${esc(KS.err)}</div>` : ""}
      ${c ? `<div class="warn i" id="kc"><span>Hasil hitung: <b>${c.dibuat}</b> komisi dibuat · <b>${c.menunggu_lunas}</b> menunggu lunas · <b>${c.tanpa_aturan}</b> tanpa aturan · <b>${c.di_void}</b> ikut void.</span></div>` : ""}
      ${KS.loading && !D ? `<div class="empty">Memuat…</div>` : ""}
      ${sum ? `<h4 style="margin:12px 0 6px">Ringkasan per penjual · ${esc(tgl(sum.periode.dari))} s.d. ${esc(tgl(sum.periode.sampai))}</h4>
        <div class="tw"><table class="rtb"><thead><tr><th>Penjual</th><th class="num">Faktur</th><th class="num">Dasar</th><th class="num">Komisi</th></tr></thead><tbody>
        ${sum.per_penjual.map(p => `<tr><td><b>${penjualNama(p.salesperson_id)}</b></td><td class="num">${p.jumlah_faktur}</td><td class="num">${rp(num(p.dasar))}</td><td class="num"><b>${rp(num(p.komisi))}</b></td></tr>`).join("")}
        ${sum.per_penjual.length ? `<tr class="tt"><td colspan="3">Total komisi</td><td class="num">${rp(num(sum.total_komisi))}</td></tr>` : ""}</tbody></table></div>
        ${!sum.per_penjual.length ? `<div class="empty">Belum ada komisi terhitung pada rentang ini.${canC ? " Tekan Hitung komisi." : ""}</div>` : ""}
        <h4 style="margin:12px 0 6px">Rincian per faktur</h4>
        <div class="tw"><table class="rtb"><thead><tr><th>Tanggal</th><th>Faktur</th><th>Penjual</th><th class="num">Dasar</th><th class="num">%</th><th class="num">Komisi</th><th>Status</th></tr></thead><tbody>
        ${KS.rows.map(x => `<tr><td>${esc(tgl(x.tanggal))}</td><td>Faktur #${esc(x.sales_invoice_id)}</td><td>${penjualNama(x.salesperson_id)}</td><td class="num">${rp(num(x.dasar_nominal))}</td><td class="num">${esc(+x.persen || 0)}%</td><td class="num"><b>${rp(num(x.nominal))}</b></td><td>${x.status === "terhitung" ? '<span class="bd ok">Terhitung</span>' : '<span class="bd gr">' + esc(x.status === "void" ? "Void" : x.status) + "</span>"}</td></tr>`).join("")}</tbody></table></div>
        <div class="ft"><span>${KS.rows.length} baris</span>${KS.next ? `<a class="lk" id="km">Muat lainnya</a>` : "<span></span>"}</div>` : ""}
      <div class="warn i">ⓘ Komisi dihitung dari faktur penjualan Posted lewat tombol Hitung (aman diulang: satu catatan per faktur). Aturan "saat lunas" dinilai pada saat dihitung, jadi faktur yang belum lunas menunggu hitung berikutnya. Faktur tanpa penjual tidak dihitung. Ringkasan hanya menjumlahkan komisi berstatus Terhitung.</div>
      ${canU ? `<h4 style="margin:14px 0 6px">Tetapkan penjual pada faktur</h4>
        <div class="fl rf noprint">
          <label><span>Faktur (Posted, 100 terbaru)</span>${KS.inv ? `<select id="fi"><option value="">- Pilih faktur -</option>${KS.inv.map(x => `<option value="${esc(x.id)}" ${String(x.id) === String(KS.setInv) ? "selected" : ""}>${esc((x.nomor || "#" + x.id) + " · " + x.tanggal + " · " + rp(num(x.total)))}</option>`).join("")}</select>` : `<input id="fi" type="number" min="1" placeholder="ID faktur" value="${esc(KS.setInv)}">`}</label>
          <label><span>Penjual</span><select id="fp" ${KS.kar && KS.kar.length ? "" : "disabled"}><option value="">- Tanpa penjual -</option>${opts(KS.setSp)}</select></label>
          <button class="btn" id="kp" ${KS.busy ? "disabled" : ""}>Simpan penjual</button>
        </div>
        ${KS.msg ? `<div class="warn i">${esc(KS.msg)}</div>` : ""}
        <div class="warn i">ⓘ Hanya faktur Posted yang belum dihitung komisinya; server menolak bila komisi faktur sudah dihitung. Daftar ini tidak menampilkan penjual yang sudah terpasang.</div>` : ""}
    </div>`;
    bind(el);
  }

  function bind(el) {
    const g = s => el.querySelector(s);
    g("#kd").onchange = e => { KS.dari = e.target.value; };
    g("#ke").onchange = e => { KS.sampai = e.target.value; };
    g("#ks").onchange = e => { KS.sp = e.target.value; load(false); };
    g("#kt").onclick = () => load(false);
    const kh = g("#kh"); if (kh) kh.onclick = hitung;
    const km = g("#km"); if (km) km.onclick = () => load(true);
    const fi = g("#fi"); if (fi) fi.onchange = e => { KS.setInv = e.target.value; };
    const fp = g("#fp"); if (fp) fp.onchange = e => { KS.setSp = e.target.value; };
    const kp = g("#kp"); if (kp) kp.onclick = simpanPenjual;
  }

  /* ================================================================ pemasangan layar master */
  const B9TOK = { n: 0 };
  function b9Screen(cfg, tail) {
    const base = masterScreen(cfg);
    return async function (f, m, j) {
      const tok = ++B9TOK.n, alive = () => tok === B9TOK.n && cur && cur[0] === m && cur[1] === j;
      pg.innerHTML = head(f, m) + `<div class="card"><div class="empty">Memuat…</div></div>`;
      await b9Kontak();                       // nama penjual untuk kolom tabel
      if (!alive()) return;
      if (tail) tail.reset();
      const run = base(f, m, j);
      if (tail) {
        // masterScreen menggambar ulang seluruh #pg pada tiap aksi; panel tambahan dipasang ulang dari state-nya sendiri
        const ensure = () => {
          if (!alive()) return false;
          if (!pg.querySelector("#b9x")) { const d = document.createElement("div"); d.id = "b9x"; pg.appendChild(d); tail.mount(d, { alive }); }
          return true;
        };
        const mo = new MutationObserver(() => { if (!ensure()) mo.disconnect(); });
        mo.observe(pg, { childList: true });
        ensure();
      }
      return run;
    };
  }
  SCREENS["komisi_penjual"] = b9Screen(KOMISI, komisiTail);
  SCREENS["target_penjualan"] = b9Screen(TARGET, null);

  /* ================================================================ SPT PPN / PPnBM (laporan) */
  function sptView(ctx) {
    const { host, alive } = ctx, G = s => host.querySelector(s);
    const S = { masa: b9Today().slice(0, 7), rinci: false, D: null, loading: true, err: null, seq: 0 };
    sptView.last = S;   // dipakai pengujian

    async function load() {
      const seq = ++S.seq; S.err = null;
      if (!/^\d{4}-\d{2}$/.test(S.masa)) { S.D = null; S.loading = false; drawBody(); return; }
      S.loading = true; drawBody();
      try {
        const r = await API.get("/reports/spt-ppn?masa=" + S.masa + "&rinci=" + (S.rinci ? 1 : 0));
        if (!alive() || seq !== S.seq) return;
        S.D = r.data;
      } catch (e) { if (!alive() || seq !== S.seq) return; S.D = null; S.err = errMsg(e); }
      S.loading = false; drawBody();
    }

    const jr = rows => `<div class="tw"><table class="rtb"><thead><tr><th>Jurnal</th><th>Tanggal</th><th>Sumber</th><th class="num">Jumlah</th></tr></thead><tbody>
      ${rows.map(x => `<tr><td>${esc(x.nomor)}</td><td>${esc(tgl(x.tanggal))}</td><td>${esc(x.source_type || "-")}${x.source_id ? " #" + esc(x.source_id) : ""}</td><td class="num">${rAmt(x.jumlah)}</td></tr>`).join("")}
      ${!rows.length ? `<tr><td colspan="4"><div class="empty">Tidak ada jurnal pada masa ini.</div></td></tr>` : ""}</tbody></table></div>`;

    function drawBody() {
      const el = G("#rb"); if (!el || !alive()) return;
      if (S.loading) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
      if (S.err) { el.innerHTML = rErr(S, "rt"); G("#rt").onclick = load; return; }
      if (!S.D) { el.innerHTML = `<div class="card"><div class="empty">Pilih masa pajak (bulan) untuk melihat rekap.</div></div>`; return; }
      const D = S.D, kurang = D.keterangan_hasil === "Kurang bayar";
      el.innerHTML = `<div class="card">${rTitle("Bantuan SPT Masa PPN / PPnBM", bln(D.masa) + " · " + tgl(D.periode.dari) + " s.d. " + tgl(D.periode.sampai))}
        <div class="rsum"><div><span>PPN Keluaran</span><b class="num">${rAmt(D.penjualan.ppn_keluaran)}</b></div><div><span>PPN Masukan</span><b class="num">${rAmt(D.pembelian.ppn_masukan)}</b></div>
          <div><span>PPN ${esc(D.keterangan_hasil)}</span><b class="num">${rAmt(Math.abs(rNum(D.ppn_kurang_lebih_bayar)))}</b></div><div><span>PPnBM penjualan</span><b class="num">${rAmt(D.ppnbm_penjualan)}</b></div></div>
        <div class="tw" style="margin-top:10px"><table class="rtb"><thead><tr><th>Uraian</th><th class="num">DPP</th><th class="num">Pajak</th></tr></thead><tbody>
          <tr><td>Penjualan (PPN Keluaran)</td><td class="num">${rAmt(D.penjualan.dpp)}</td><td class="num">${rAmt(D.penjualan.ppn_keluaran)}</td></tr>
          <tr><td>Pembelian (PPN Masukan)</td><td class="num">${rAmt(D.pembelian.dpp)}</td><td class="num">${rAmt(D.pembelian.ppn_masukan)}</td></tr>
          <tr><td>PPnBM penjualan</td><td class="num">-</td><td class="num">${rAmt(D.ppnbm_penjualan)}</td></tr>
          <tr class="tt"><td>PPN ${esc(D.keterangan_hasil)} (Keluaran dikurangi Masukan)</td><td class="num"></td><td class="num">${kurang ? rAmt(D.ppn_kurang_lebih_bayar) : "(" + rAmt(Math.abs(rNum(D.ppn_kurang_lebih_bayar))) + ")"}</td></tr></tbody></table></div>
        ${(D.peringatan || []).map(w => `<div class="warn e">${esc(w)}</div>`).join("")}
        ${D.rincian ? `<h4 style="margin:12px 0 6px">Rincian jurnal PPN Keluaran</h4>${jr(D.rincian.ppn_keluaran)}<h4 style="margin:12px 0 6px">Rincian jurnal PPN Masukan</h4>${jr(D.rincian.ppn_masukan)}` : ""}
        <div class="ft"><span>${D.rincian ? "Rinci per jurnal" : "Ringkas"}</span><span>Dalam Rupiah</span></div>
        <div class="warn i">ⓘ ${esc(D.catatan)} Ini rekap pendukung, bukan bentuk SPT final dan bukan e-Faktur; konfirmasikan angka dan aturan ke konsultan pajak. DPP diambil dari faktur Posted pada masa ini.</div></div>`;
    }

    function csv() {
      if (!S.D || S.loading || S.err) return null;
      const D = S.D, out = [["Uraian", "DPP", "Pajak"],
        ["Penjualan (PPN Keluaran)", rInt(D.penjualan.dpp), rInt(D.penjualan.ppn_keluaran)], ["Pembelian (PPN Masukan)", rInt(D.pembelian.dpp), rInt(D.pembelian.ppn_masukan)],
        ["PPnBM penjualan", "", rInt(D.ppnbm_penjualan)], ["PPN " + D.keterangan_hasil, "", rInt(D.ppn_kurang_lebih_bayar)]];
      if (D.rincian) [["PPN Keluaran", D.rincian.ppn_keluaran], ["PPN Masukan", D.rincian.ppn_masukan]].forEach(([k, rows]) => { out.push([], [k + " (jurnal)", "Tanggal", "Jumlah"]); rows.forEach(x => out.push([x.nomor, x.tanggal, rInt(x.jumlah)])); });
      return out;
    }

    host.innerHTML = rBtns(ctx.slug) + `<div class="card noprint"><div class="fl rf">
      <label><span>Masa pajak</span><input id="sm" type="month" value="${esc(S.masa)}"></label>
      <label><span>Tampilan</span><select id="sr"><option value="0">Ringkas</option><option value="1">Rinci (per jurnal)</option></select></label></div></div><div id="rb"></div>`;
    G("#sm").onchange = e => { S.masa = e.target.value; load(); };
    G("#sr").onchange = e => { S.rinci = e.target.value === "1"; load(); };
    rWire(host, "spt_ppn_ppnbm", csv);
    load();
  }

  if (typeof rTitle !== "undefined" && typeof rBtns !== "undefined" && typeof rWire !== "undefined" && typeof rAmt !== "undefined") {
    if (typeof RREPORTS !== "undefined" && !RREPORTS.some(x => x.key === "spt_ppn")) {
      const i = RREPORTS.findIndex(x => x.key === "histori_akun");
      const item = { key: "spt_ppn", slug: "spt_ppn_ppnbm", grp: "Pajak", t: "SPT PPN / PPnBM", mount: c => sptView(c) };
      i < 0 ? RREPORTS.push(item) : RREPORTS.splice(i, 0, item);
    }
    SCREENS["spt_ppn_ppnbm"] = function (f, m, j) {
      const tok = ++B9TOK.n;
      pg.innerHTML = head(f, m) + `<div id="b9r"></div>`;
      const host = $("#b9r");
      sptView({ host, slug: f.slug, alive: () => tok === B9TOK.n && host.isConnected && cur && cur[0] === m && cur[1] === j });
    };
  } else console.warn("b9.js: report.js belum dimuat; SPT PPN / PPnBM tidak dipasang.");
})();
