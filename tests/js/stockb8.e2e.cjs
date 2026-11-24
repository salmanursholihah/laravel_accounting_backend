/* Uji layar Permintaan Barang, Pekerjaan Pesanan (+Penyelesaian), Penambahan Bahan Baku (Batch D) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru ItemRequestService, WorkOrderService, WorkOrderAdditionService, WorkOrderCompletionService, handler posting StockB8
   (void ditolak bila ada turunan aktif, penyelesaian menandai pekerjaan selesai), DraftDocController (daftar status/before_id/limit), routes_b8.php
   dan endpoint generik /documents/{jenis}/{id}/post|void. Jurnal, HPP rata-rata asli, dan persetujuan tidak dijalankan; PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/stockb8.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const ITEMS = [{ id: 1, kode: "TPG", nama: "Tepung <b>Terigu</b>", unit_id: 1, is_aktif: true }, { id: 2, kode: "GLA", nama: "Gula Pasir", unit_id: 1, is_aktif: true }, { id: 3, kode: "KUE", nama: "Kue Jadi", unit_id: 1, is_aktif: true }];
const WHS = [{ id: 1, kode: "GD-1", nama: "Gudang Utama" }, { id: 2, kode: "GD-2", nama: "Gudang Cabang" }];
const HPP = { 1: 10000, 2: 15000 };
const g = (f, a) => ({ fitur: f, aksi: a });
const feat = (f, as) => as.map(a => g(f, a));
const ALL = ["view", "create", "update", "delete", "post", "void"], NOVOID = ["view", "create", "update", "post"];
const F3 = ["permintaan_barang", "pekerjaan_pesanan", "penambahan_bahan_baku"];
const PERMS = {
  Owner: [g("dashboard", "view"), ...F3.flatMap(f => feat(f, ALL))],
  Gudang: [g("dashboard", "view"), ...F3.flatMap(f => feat(f, NOVOID))],
  Viewer: [g("dashboard", "view"), ...F3.map(f => g(f, "view"))],
  NoAdd: [g("dashboard", "view"), ...feat("pekerjaan_pesanan", ALL)],
};
const U = v => Math.round(parseFloat(v) * 10000), S4 = n => String(Math.floor(n / 10000)) + "." + String(n % 10000).padStart(4, "0");
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, PAGE = 100;
const mat = (no, item, wh, qty) => ({ line_no: no, item_id: item, warehouse_id: wh, deskripsi: null, qty: S4(qty * 10000), nilai: S4(qty * HPP[item] * 10000) });
const fresh = () => ({
  next: { ir: 4, wo: 4, ad: 3, cp: 2 }, seq: { ir: 1, wo: 2, ad: 1, cp: 1 },
  ir: [
    { id: 1, nomor: "PB/2026/11/00001", status: "open", tanggal: "2026-11-10", kebutuhan_tanggal: "2026-11-20", warehouse_id: 1, pemohon_id: 7, keterangan: "untuk produksi", alasan_batal: null, version: 2, lines: [{ line_no: 1, item_id: 1, deskripsi: null, qty: "10.0000", qty_dipenuhi: "2.0000" }] },
    { id: 2, nomor: null, status: "draft", tanggal: "2026-11-12", kebutuhan_tanggal: null, warehouse_id: null, pemohon_id: 7, keterangan: null, alasan_batal: null, version: 1, lines: [{ line_no: 1, item_id: 2, deskripsi: "gula halus", qty: "3.0000", qty_dipenuhi: "0.0000" }] },
    { id: 3, nomor: "PB/2026/11/00000", status: "canceled", tanggal: "2026-11-01", kebutuhan_tanggal: null, warehouse_id: null, pemohon_id: 7, keterangan: null, alasan_batal: "salah input", version: 3, lines: [{ line_no: 1, item_id: 1, deskripsi: null, qty: "1.0000", qty_dipenuhi: "0.0000" }] },
  ],
  wo: [
    { id: 1, nomor: "WO/2026/11/00001", status: "posted", tanggal: "2026-11-10", item_hasil_id: 3, warehouse_hasil_id: 1, qty_rencana: "100.0000", is_selesai: false, tanggal_selesai: null, memo: null, journal_id: 5, alasan_void: null, version: 1, materials: [mat(1, 1, 1, 10)] },
    { id: 2, nomor: null, status: "draft", tanggal: "2026-11-14", item_hasil_id: 3, warehouse_hasil_id: 2, qty_rencana: "20.0000", is_selesai: false, tanggal_selesai: null, memo: "draft kerja", journal_id: null, alasan_void: null, version: 1, materials: [{ line_no: 1, item_id: 2, warehouse_id: 1, deskripsi: null, qty: "4.0000", nilai: "0.0000" }] },
    { id: 3, nomor: "WO/2026/11/00000", status: "posted", tanggal: "2026-11-02", item_hasil_id: 3, warehouse_hasil_id: 1, qty_rencana: "50.0000", is_selesai: true, tanggal_selesai: "2026-11-08", memo: null, journal_id: 4, alasan_void: null, version: 1, materials: [mat(1, 1, 1, 10)] },
  ],
  ad: [
    { id: 1, nomor: "AD/2026/11/00001", status: "posted", work_order_id: 1, tanggal: "2026-11-11", memo: "tambah gula", journal_id: 6, alasan_void: null, version: 1, lines: [{ line_no: 1, item_id: 2, warehouse_id: 1, deskripsi: null, qty: "2.0000", nilai: "30000.0000" }] },
    { id: 2, nomor: null, status: "draft", work_order_id: 1, tanggal: "2026-11-12", memo: null, journal_id: null, alasan_void: null, version: 1, lines: [{ line_no: 1, item_id: 1, warehouse_id: 1, deskripsi: null, qty: "1.0000", nilai: "0.0000" }] },
  ],
  cp: [{ id: 1, nomor: "PY/2026/11/00001", status: "posted", work_order_id: 3, warehouse_id: 1, qty_hasil: "50.0000", harga_satuan: "2000.0000", nilai: "100000.0000", memo: null, journal_id: 9, alasan_void: null, version: 1 }],
});
ST = fresh();
const bodyErr = (message, code) => ({ message, code });
const QTY = /^\d{1,14}(\.\d{1,4})?$/;
const vErr = (field, msg) => ({ message: msg, errors: { [field]: [msg] } });
const item = id => ITEMS.find(i => i.id === id), wh = id => WHS.find(w => w.id === id);

const irPresent = (d, full) => { const o = { id: d.id, public_id: "p" + d.id, nomor: d.nomor, tanggal: d.tanggal, kebutuhan_tanggal: d.kebutuhan_tanggal, status: d.status, warehouse_id: d.warehouse_id, pemohon_id: d.pemohon_id, keterangan: d.keterangan, alasan_batal: d.alasan_batal, version: d.version }; if (full) o.lines = d.lines; return o; };
const woPresent = (d, full) => { const o = { id: d.id, public_id: "p" + d.id, nomor: d.nomor, tanggal: d.tanggal, status: d.status, item_hasil_id: d.item_hasil_id, warehouse_hasil_id: d.warehouse_hasil_id, qty_rencana: d.qty_rencana, is_selesai: d.is_selesai, tanggal_selesai: d.tanggal_selesai, memo: d.memo, journal_id: d.journal_id, version: d.version, alasan_void: d.alasan_void }; if (full) o.materials = d.materials; return o; };
const adPresent = (d, full) => { const o = { id: d.id, public_id: "p" + d.id, nomor: d.nomor, tanggal: d.tanggal, status: d.status, work_order_id: d.work_order_id, memo: d.memo, journal_id: d.journal_id, version: d.version, alasan_void: d.alasan_void }; if (full) o.lines = d.lines; return o; };
const cpPresent = d => ({ id: d.id, public_id: "p" + d.id, nomor: d.nomor, tanggal: d.tanggal, status: d.status, work_order_id: d.work_order_id, warehouse_id: d.warehouse_id, qty_hasil: d.qty_hasil, harga_satuan: d.harga_satuan, nilai: d.nilai, memo: d.memo, journal_id: d.journal_id, version: d.version, alasan_void: d.alasan_void });

function checkLines(arr, needWh) {
  if (!Array.isArray(arr) || !arr.length) return { v: vErr("lines", "The lines field is required.") };
  const out = [];
  for (const [i, l] of arr.entries()) {
    if (!QTY.test(String(l.qty))) return { v: vErr("lines." + i + ".qty", "The lines." + i + ".qty field format is invalid.") };
    const it = item(l.item_id); if (!it) return { err: bodyErr("Baris " + (i + 1) + ": barang tidak ditemukan atau bertipe jasa.", "not_stock_item") };
    if (needWh && !wh(l.warehouse_id)) return { err: bodyErr("Gudang tidak ditemukan.", "warehouse_not_found") };
    if (U(l.qty) <= 0) return { err: bodyErr("Baris " + (i + 1) + ": qty harus lebih dari 0.", "qty_zero") };
    out.push({ line_no: i + 1, item_id: it.id, warehouse_id: needWh ? l.warehouse_id : undefined, deskripsi: l.deskripsi || null, qty: S4(U(l.qty)) });
  }
  return { lines: out };
}
function irPrepare(b) {
  if (!b.tanggal) return { v: vErr("tanggal", "The tanggal field is required.") };
  if (b.kebutuhan_tanggal && b.kebutuhan_tanggal < b.tanggal) return { v: vErr("kebutuhan_tanggal", "The kebutuhan tanggal field must be a date after or equal to tanggal.") };
  const r = checkLines(b.lines, false); if (r.v || r.err) return r;
  return { header: { tanggal: b.tanggal, kebutuhan_tanggal: b.kebutuhan_tanggal || null, warehouse_id: b.warehouse_id || null, keterangan: b.keterangan || null, pemohon_id: 1 }, lines: r.lines.map(l => ({ line_no: l.line_no, item_id: l.item_id, deskripsi: l.deskripsi, qty: l.qty, qty_dipenuhi: "0.0000" })) };
}
function woPrepare(b) {
  if (!b.tanggal || !b.item_hasil_id || !b.warehouse_hasil_id || !QTY.test(String(b.qty_rencana))) return { v: vErr("qty_rencana", "The qty rencana field format is invalid.") };
  if (!item(b.item_hasil_id)) return { err: bodyErr("Baris 0: barang tidak ditemukan atau bertipe jasa.", "not_stock_item") };
  if (!wh(b.warehouse_hasil_id)) return { err: bodyErr("Gudang hasil tidak ditemukan.", "warehouse_not_found") };
  const r = checkLines(b.materials, true); if (r.v || r.err) return r;
  return { header: { tanggal: b.tanggal, item_hasil_id: b.item_hasil_id, warehouse_hasil_id: b.warehouse_hasil_id, qty_rencana: S4(U(b.qty_rencana)), memo: b.memo || null }, materials: r.lines.map(l => ({ line_no: l.line_no, item_id: l.item_id, warehouse_id: l.warehouse_id, deskripsi: l.deskripsi, qty: l.qty, nilai: "0.0000" })) };
}
const running = w => w && w.status === "posted" && !w.is_selesai;
function adPrepare(b) {
  if (!b.tanggal || !b.work_order_id) return { v: vErr("work_order_id", "The work order id field is required.") };
  const w = ST.wo.find(x => x.id === b.work_order_id);
  if (!running(w)) return { err: bodyErr("Pekerjaan Pesanan harus sudah diposting dan belum selesai.", "wo_not_running") };
  if (b.tanggal < w.tanggal) return { err: bodyErr("Tanggal penambahan tidak boleh sebelum tanggal Pekerjaan Pesanan.", "before_wo") };
  const r = checkLines(b.lines, true); if (r.v || r.err) return r;
  return { header: { work_order_id: w.id, tanggal: b.tanggal, memo: b.memo || null }, lines: r.lines.map(l => ({ line_no: l.line_no, item_id: l.item_id, warehouse_id: l.warehouse_id, deskripsi: l.deskripsi, qty: l.qty, nilai: "0.0000" })) };
}
function cpPrepare(b, selfId) {
  if (!b.tanggal || !b.work_order_id || !QTY.test(String(b.qty_hasil))) return { v: vErr("qty_hasil", "The qty hasil field format is invalid.") };
  const w = ST.wo.find(x => x.id === b.work_order_id);
  if (!running(w)) return { err: bodyErr("Pekerjaan Pesanan harus sudah diposting dan belum selesai.", "wo_not_running") };
  if (b.tanggal < w.tanggal) return { err: bodyErr("Tanggal penyelesaian tidak boleh sebelum tanggal Pekerjaan Pesanan.", "before_wo") };
  if (ST.cp.some(c => c.work_order_id === w.id && c.status !== "void" && c.id !== selfId)) return { err: bodyErr("Pekerjaan Pesanan ini sudah punya dokumen Penyelesaian aktif.", "dup_completion") };
  if (U(b.qty_hasil) <= 0) return { err: bodyErr("Qty hasil harus lebih dari 0.", "qty_zero") };
  return { header: { work_order_id: w.id, tanggal: b.tanggal, warehouse_id: b.warehouse_id || w.warehouse_hasil_id, qty_hasil: S4(U(b.qty_hasil)), memo: b.memo || null } };
}
const bahanTotal = id => ST.wo.find(w => w.id === id).materials.reduce((a, l) => a + U(l.nilai), 0) + ST.ad.filter(a => a.work_order_id === id && a.status === "posted").reduce((a, d) => a + d.lines.reduce((x, l) => x + U(l.nilai), 0), 0);
const costOf = id => { const w = ST.wo.find(x => x.id === id), awal = w.materials.reduce((a, l) => a + U(l.nilai), 0), tb = bahanTotal(id) - awal; return { bahan_awal: S4(awal), bahan_tambahan: S4(tb), total_bdp: S4(awal + tb) }; };

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function crud(a, req, q, body, json, err, o) {   // daftar/buat/ubah/hapus generik untuk satu koleksi; o = { key, base, present, prepare, extra }
  let m;
  if (a === o.base) {
    if (req.method === "GET") {
      let l = ST[o.key].slice().sort((x, y) => y.id - x.id); if (q.get("status")) l = l.filter(d => d.status === q.get("status")); if (q.get("before_id")) l = l.filter(d => d.id < +q.get("before_id"));
      const lim = Math.min(+q.get("limit") || 50, PAGE), page = l.slice(0, lim);
      return json({ data: page.map(d => o.present(d, false)), next_before_id: l.length > lim ? page[page.length - 1].id : null });
    }
    const r = o.prepare(JSON.parse(raw0)); if (r.v) return json(r.v, 422); if (r.err) return err(r.err);
    const d = Object.assign({ id: ST.next[o.key === "ir" ? "ir" : o.key]++, nomor: null, status: "draft", journal_id: null, alasan_void: null, alasan_batal: null, is_selesai: false, tanggal_selesai: null, version: 1 }, r.header, r.lines ? { lines: r.lines } : {}, r.materials ? { materials: r.materials } : {});
    ST[o.key].push(d); return json({ data: o.present(d, true) }, 201);
  }
  if ((m = a.match(new RegExp("^" + o.base + "/(\\d+)$")))) {
    const d = ST[o.key].find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
    if (req.method === "GET") return json({ data: o.present(d, true) });
    if (d.status !== "draft") return err(bodyErr("Hanya Draft yang bisa diubah atau dihapus. Dokumen yang sudah diproses tidak boleh diedit.", "not_draft"));
    if (req.method === "DELETE") { ST[o.key] = ST[o.key].filter(x => x !== d); return json(null, 204); }
    const body0 = JSON.parse(raw0);
    if (body0.version && body0.version !== d.version) return err(bodyErr("Dokumen sudah diubah pengguna lain. Muat ulang lalu coba lagi.", "conflict"), 409);
    const r = o.prepare(body0, d.id); if (r.v) return json(r.v, 422); if (r.err) return err(r.err);
    Object.assign(d, r.header, r.lines ? { lines: r.lines } : {}, r.materials ? { materials: r.materials } : {}, { version: d.version + 1 }); return json({ data: o.present(d, true) });
  }
  return null;
}
let raw0 = "";
function handle(req, res, raw) {
  raw0 = raw || "{}";
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; PAGE = 100; ST = fresh(); return json({}); }
  if (p === "/__page") { PAGE = +q.get("n"); return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__posts") return json(POSTS);
  if (p === "/__state") return json(ST);
  if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/app") {
    const html = fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1");
    res.writeHead(200, { "Content-Type": "text/html" }); return res.end(html);
  }
  if (p.startsWith("/kasira/")) {
    const f = path.join(ROOT, "public", p);
    if (!f.startsWith(path.join(ROOT, "public")) || !fs.existsSync(f)) { res.writeHead(404); return res.end(); }
    res.writeHead(200, { "Content-Type": MIME[path.extname(f)] || "text/plain" }); return res.end(fs.readFileSync(f));
  }
  if (p === "/sanctum/csrf-cookie") { res.writeHead(204); return res.end(); }
  if (!p.startsWith("/api/v1/")) { res.writeHead(404); return res.end(); }
  const a = p.slice(8), body = raw ? JSON.parse(raw) : {};
  if (!/^(auth\/me|session|company|dashboard)/.test(a)) (req.method === "GET" ? LOG.push(a + (u.search || "")) : POSTS.push(req.method + " " + a + " " + raw));
  const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code); }
  const err = (e, st = 422) => json(e, st);
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} });
    case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] });
    case a === "dashboard": return json({ data: { tanggal: "2026-11-24", widgets: {} } });
    case a === "items": return json({ data: ITEMS });
    case a === "warehouses": return json({ data: WHS });
    case a === "units": return json({ data: [{ id: 1, kode: "KG", nama: "Kilogram" }] });
    case !!(m = a.match(/^item-requests\/(\d+)\/(open|close|cancel)$/)): {
      const d = ST.ir.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      const need = { open: "draft", close: "open", cancel: "open" }[m[2]];
      if (d.status !== need) return err(bodyErr("Dokumen berstatus '" + d.status + "' tidak bisa diproses dengan aksi '" + m[2] + "'.", "bad_status"));
      if (m[2] === "cancel" && !body.alasan) return json(vErr("alasan", "The alasan field is required."), 422);
      if (m[2] === "open") { d.status = "open"; if (!d.nomor) d.nomor = "PB/2026/11/" + String(++ST.seq.ir).padStart(5, "0"); }
      if (m[2] === "close") d.status = "closed";
      if (m[2] === "cancel") { d.status = "canceled"; d.alasan_batal = body.alasan; }
      d.version++; return json({ data: irPresent(d, true) });
    }
    case !!(m = a.match(/^work-orders\/(\d+)\/cost$/)): return json({ data: costOf(+m[1]) });
    case a === "item-requests" || /^item-requests\/\d+$/.test(a): return crud(a, req, q, body, json, err, { key: "ir", base: "item-requests", present: irPresent, prepare: irPrepare });
    case a === "work-orders" || /^work-orders\/\d+$/.test(a): return crud(a, req, q, body, json, err, { key: "wo", base: "work-orders", present: woPresent, prepare: woPrepare });
    case a === "work-order-additions" || /^work-order-additions\/\d+$/.test(a): return crud(a, req, q, body, json, err, { key: "ad", base: "work-order-additions", present: adPresent, prepare: adPrepare });
    case a === "work-order-completions" || /^work-order-completions\/\d+$/.test(a): return crud(a, req, q, body, json, err, { key: "cp", base: "work-order-completions", present: cpPresent, prepare: cpPrepare });
    case !!(m = a.match(/^documents\/(work_order|work_order_addition|work_order_completion)\/(\d+)\/(post|void)$/)): {
      const kind = m[1], list = { work_order: ST.wo, work_order_addition: ST.ad, work_order_completion: ST.cp }[kind], d = list.find(x => x.id === +m[2]);
      if (!d) return json({ message: "tidak ada" }, 404);
      const pref = { work_order: "WO", work_order_addition: "AD", work_order_completion: "PY" }[kind], sk = { work_order: "wo", work_order_addition: "ad", work_order_completion: "cp" }[kind];
      if (m[3] === "post") {
        if (d.status !== "draft") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa diposting.", "not_draft"));
        if (kind === "work_order_addition" && !running(ST.wo.find(w => w.id === d.work_order_id))) return err(bodyErr("Pekerjaan Pesanan harus berstatus Posted dan belum selesai.", "posting_rule"));
        if (kind === "work_order_completion") {
          const w = ST.wo.find(x => x.id === d.work_order_id);
          if (!running(w)) return err(bodyErr("Pekerjaan Pesanan harus berstatus Posted dan belum selesai.", "posting_rule"));
          if (bahanTotal(w.id) <= 0) return err(bodyErr("Nilai bahan Pekerjaan Pesanan nol; barang jadi tidak bisa dinilai.", "posting_rule"));
          d.harga_satuan = S4(Math.round(bahanTotal(w.id) / (U(d.qty_hasil) / 10000))); d.nilai = S4(Math.round(bahanTotal(w.id) / (U(d.qty_hasil) / 10000)) * (U(d.qty_hasil) / 10000));
          w.is_selesai = true; w.tanggal_selesai = d.tanggal;
        } else {
          const rows = d.materials || d.lines; rows.forEach(l => { l.nilai = S4(U(l.qty) * HPP[l.item_id]); });
        }
        d.nomor = pref + "/2026/11/" + String(++ST.seq[sk]).padStart(5, "0"); d.status = "posted"; d.journal_id = 40 + d.id;
        return json({ data: { id: d.id, status: "posted", nomor: d.nomor } });
      }
      if (d.status !== "posted") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa di-void.", "not_posted"));
      if (!body.alasan) return json(vErr("alasan", "The alasan field is required."), 422);
      if (kind === "work_order") {
        const blk = [...ST.ad.filter(x => x.work_order_id === d.id && x.status !== "void"), ...ST.cp.filter(x => x.work_order_id === d.id && x.status !== "void")];
        if (blk.length) return err(bodyErr("Void ditolak: masih ada dokumen turunan aktif (" + blk.map(x => x.nomor || "draft").join(", ") + ").", "has_descendants"));
      }
      if (kind === "work_order_addition" && ST.cp.some(x => x.work_order_id === d.work_order_id && x.status !== "void")) return err(bodyErr("Void ditolak: Pekerjaan Pesanan sudah diselesaikan.", "has_descendants"));
      if (kind === "work_order_completion") { const w = ST.wo.find(x => x.id === d.work_order_id); w.is_selesai = false; w.tanggal_selesai = null; }
      d.status = "void"; d.alasan_void = body.alasan; return json({ data: { id: d.id, status: "void", nomor: d.nomor } });
    }
  }
  return json({ message: "tidak ada: " + a }, 404);
}

let pass = 0, fail = 0; const failures = [];
const ok = (cond, name) => { cond ? pass++ : (fail++, failures.push(name)); console.log((cond ? "  ok   " : "  GAGAL ") + name); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r));
  const base = "http://127.0.0.1:" + server.address().port;
  const get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const errors = [];
  async function open(role, slug, vp) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, deviceScaleFactor: 1 });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(role + ": " + m.text()); });
    await pgx.goto(base + "/app#/" + (slug || "permintaan_barang"));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();
  const lastPost = async re => { const ps = await posts(); return ps.filter(x => re.test(x)).pop(); };
  const bodyOf = s => JSON.parse(s.slice(s.indexOf("{")));
  const state = () => get("/__state");

  /* ===== Permintaan Barang ===== */
  console.log("Permintaan Barang: daftar");
  let p = await open("Owner", "permintaan_barang");
  await p.waitForSelector(".row");
  let lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 3, "daftar memuat tiga permintaan");
  ok(lt.includes("PB/2026/11/00001") && lt.includes("(Draft)") && lt.includes("2026-11-20") && lt.includes("Gudang Utama"), "nomor, draft, tanggal dibutuhkan, dan gudang tampil");
  ok(lt.includes("Open") && lt.includes("Dibatalkan") && lt.includes("Draft"), "badge status Open, Dibatalkan, Draft");
  let lg = await log();
  ok(lg.some(x => x.startsWith("item-requests?")) && lg.some(x => /^items\?.*tipe=barang/.test(x)) && lg.some(x => x.startsWith("warehouses?")), "memuat permintaan, barang (tipe barang), gudang");
  await p.selectOption("#fs", "open"); await sleep(200);
  ok((await cnt(p, ".row")) === 1 && (await log()).some(x => /item-requests\?.*status=open/.test(x)), "filter status Open dikirim ke server");
  await p.selectOption("#fs", ""); await sleep(150);
  await get("/__page?n=2"); await p.selectOption("#fs", "draft"); await sleep(120); await p.selectOption("#fs", ""); await sleep(250);
  ok((await cnt(p, ".row")) === 2 && (await cnt(p, "#more")) === 1, "halaman terbatas: tombol Muat lainnya muncul");
  await p.click("#more"); await sleep(250);
  ok((await cnt(p, ".row")) === 3 && (await log()).some(x => /before_id=2/.test(x)), "Muat lainnya memakai before_id");

  console.log("Permintaan Barang: buat, buka, tutup, batalkan");
  await get("/__page?n=100");
  await p.click("#ad"); await p.waitForSelector("[data-f=tanggal]");
  ok((await cnt(p, "#po")) === 0 && (await cnt(p, "#op")) === 0 && (await cnt(p, "#sv")) === 1, "form baru: hanya Simpan draft (Buka muncul setelah tersimpan)");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("barang wajib dipilih") && !(await lastPost(/^POST item-requests /)), "tanpa barang: ditolak klien, tidak ada permintaan ke server");
  await p.selectOption("[data-l='0:item_id']", "1"); await p.fill("[data-l='0:qty']", "5.5");
  ok((await text(p, "#un0")).includes("KG"), "satuan barang tampil setelah pilih barang");
  await p.fill("[data-f=kebutuhan_tanggal]", "2000-01-01"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("tidak boleh lebih awal") && !(await lastPost(/^POST item-requests /)), "tanggal dibutuhkan sebelum tanggal ditolak klien");
  await p.fill("[data-f=kebutuhan_tanggal]", "2026-12-31"); await p.fill("[data-f=keterangan]", "restock <b>x</b>");
  await p.selectOption("[data-f=warehouse_id]", "2"); await p.click("#al"); await p.selectOption("[data-l='1:item_id']", "2"); await p.fill("[data-l='1:qty']", "2");
  await p.click("#sv"); await sleep(250);
  let b = bodyOf(await lastPost(/^POST item-requests /));
  ok(b.warehouse_id === 2 && b.kebutuhan_tanggal === "2026-12-31" && b.lines.length === 2 && b.lines[0].qty === "5.5" && b.lines[1].qty === "2" && b.keterangan === "restock <b>x</b>" && b.version === undefined, "payload simpan: gudang, tanggal, dua baris, qty string, tanpa version");
  ok((await cnt(p, "#op")) === 1 && (await cnt(p, "#dl")) === 1, "setelah tersimpan: tombol Buka dan Hapus draft muncul");
  await shot(p, "ir_form");
  await p.click("#op"); await sleep(300);
  ok((await text(p, "#pg")).includes("PB/2026/11/00002") && (await cnt(p, "#cs")) === 1 && (await cnt(p, "#cn")) === 1 && (await cnt(p, "#sv")) === 0, "dibuka: nomor diberikan, tombol Tutup dan Batalkan, form terkunci");
  ok(await p.locator("[data-f=tanggal]").isDisabled() && (await text(p, "#pg")).includes("Qty dipenuhi"), "form terkunci dan kolom Qty dipenuhi tampil");
  ok((await lastPost(/item-requests\/\d+\/open/)) !== undefined, "memanggil /open");
  await p.click("#cs"); await sleep(300);
  ok((await text(p, "#pg")).includes("Ditutup") && (await state()).ir.find(x => x.id === 4).status === "closed", "Tutup permintaan: status closed");

  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "PB/2026/11/00001" }).click(); await p.waitForSelector("#cn");
  ok((await p.locator("[data-l='0:qty']").inputValue()) === "10" && (await p.locator("table.ln tbody td.num").first().innerText()) === "2", "detail Open memuat qty 10 dan qty dipenuhi 2");
  await p.click("#cn"); await p.waitForSelector("#rs");
  ok(await p.locator("#ok").isDisabled(), "Batalkan: tombol konfirmasi nonaktif tanpa alasan");
  await p.fill("#rs", "tidak jadi"); await p.click("#ok"); await sleep(300);
  ok((await text(p, "#pg")).includes("Dibatalkan: tidak jadi") && bodyOf(await lastPost(/item-requests\/1\/cancel/)).alasan === "tidak jadi", "batal dengan alasan: status canceled dan alasan tampil");

  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("[data-l='0:qty']");
  ok((await p.locator("[data-l='0:qty']").inputValue()) === "3" && (await p.locator("[data-l='0:deskripsi']").inputValue()) === "gula halus", "draft lama: qty dan deskripsi dimuat");
  await p.fill("[data-l='0:qty']", "4"); await p.click("#sv"); await sleep(250);
  b = bodyOf(await lastPost(/^PUT item-requests\/2 /));
  ok(b.version === 1 && b.lines[0].qty === "4" && (await state()).ir.find(x => x.id === 2).version === 2, "ubah draft: PUT membawa version, versi server naik");
  await p.fill("[data-l='0:qty']", "6");
  await get("/__fail?p=" + encodeURIComponent("item-requests/2") + "&code=409&msg=" + encodeURIComponent("Dokumen sudah diubah pengguna lain."));
  await p.click("#sv"); await sleep(250);
  ok((await text(p, "#me")).includes("diubah pengguna lain"), "konflik versi: pesan server tampil");
  await p.click("#dl"); await p.waitForSelector("#ok"); await p.click("#ok"); await sleep(300);
  ok((await cnt(p, ".row")) === 3 && !(await state()).ir.some(x => x.id === 2), "Hapus draft: kembali ke daftar, draft hilang di server");
  await p.context().close();

  console.log("Permintaan Barang: izin dan escape");
  p = await open("Viewer", "permintaan_barang"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "Viewer: tanpa tombol baru");
  await p.locator(".row", { hasText: "PB/2026/11/00001" }).click(); await p.waitForSelector("[data-f=tanggal]");
  ok((await cnt(p, "#cs")) + (await cnt(p, "#cn")) === 0, "Viewer: permintaan Open tanpa tombol Tutup/Batalkan");
  await p.context().close();
  p = await open("Owner", "permintaan_barang"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("[data-l='0:item_id']");
  ok((await cnt(p, "[data-l='0:item_id'] option")) > 1 && !(await p.locator("[data-l='0:item_id']").innerHTML()).includes("<b>Terigu"), "nama barang di-escape pada pilihan");
  await p.context().close();

  /* ===== Pekerjaan Pesanan ===== */
  console.log("Pekerjaan Pesanan: daftar");
  p = await open("Owner", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 3 && lt.includes("WO/2026/11/00001") && lt.includes("(Draft)") && lt.includes("Kue Jadi") && lt.includes("100"), "daftar: nomor, barang hasil, qty rencana");
  ok(lt.includes("Berjalan") && lt.includes("Selesai") && lt.includes("2026-11-08"), "posted menampilkan Berjalan atau Selesai beserta tanggal selesai");
  await p.selectOption("#fs", "draft"); await sleep(200);
  ok((await cnt(p, ".row")) === 1 && (await log()).some(x => /work-orders\?.*status=draft/.test(x)), "filter status draft dikirim ke server");
  await p.selectOption("#fs", ""); await sleep(150);

  console.log("Pekerjaan Pesanan: buat dan posting");
  await p.click("#ad"); await p.waitForSelector("[data-f=tanggal]");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Barang hasil wajib") && !(await lastPost(/^POST work-orders /)), "tanpa barang hasil: ditolak klien");
  await p.fill("[data-f=tanggal]", "2026-11-20"); await p.selectOption("[data-f=item_hasil_id]", "3"); await p.selectOption("[data-f=warehouse_hasil_id]", "1"); await p.fill("[data-f=qty_rencana]", "40");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("barang wajib dipilih"), "bahan baku kosong ditolak klien");
  await p.selectOption("[data-l='0:item_id']", "1"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("gudang wajib dipilih"), "gudang baris wajib");
  await p.selectOption("[data-l='0:warehouse_id']", "1"); await p.fill("[data-l='0:qty']", "8");
  await p.click("#po"); await sleep(400);
  b = bodyOf(await lastPost(/^POST work-orders /));
  ok(b.item_hasil_id === 3 && b.warehouse_hasil_id === 1 && b.qty_rencana === "40" && b.materials.length === 1 && b.materials[0].warehouse_id === 1 && b.materials[0].qty === "8" && !b.lines, "payload: item hasil, gudang hasil, materials (bukan lines)");
  ok((await lastPost(/documents\/work_order\/\d+\/post/)) !== undefined, "Simpan & posting memanggil /documents/work_order/{id}/post");
  ok((await text(p, "#pg")).includes("WO/2026/11/00003") && (await cnt(p, "#vd")) === 1 && (await text(p, "#pg")).includes("Berjalan"), "posted: nomor, tombol Void, status Berjalan");
  ok((await text(p, "body")).includes("Biaya bahan") && (await text(p, "body")).includes("Total BDP") && (await text(p, "body")).includes("Penyelesaian"), "panel biaya bahan, penambahan, dan penyelesaian tampil");
  ok((await log()).some(x => /work-orders\/4\/cost/.test(x)), "biaya bahan dimuat dari /work-orders/{id}/cost");
  ok((await text(p, "#pg")).includes("Nilai") && (await text(p, "table.ln")).includes("80.000"), "kolom nilai bahan tampil setelah posting (8 x 10.000)");
  await p.context().close();

  console.log("Pekerjaan Pesanan: biaya, penambahan, penyelesaian");
  p = await open("Owner", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("#nc");
  let bt = await text(p, "body");
  const dis = await p.evaluate(() => [...document.querySelectorAll("#pg input:disabled")].map(i => i.value));
  ok(dis.includes("Rp 100.000") && dis.includes("Rp 30.000") && dis.includes("Rp 130.000"), "biaya: bahan awal 100.000 + tambahan 30.000 = 130.000");
  ok((await cnt(p, ".arow")) === 2 && bt.includes("AD/2026/11/00001"), "dua penambahan milik pekerjaan ini tampil (posted dan draft)");
  ok((await cnt(p, "#na")) === 1 && (await cnt(p, "#nc")) === 1, "pekerjaan berjalan: tombol + Penambahan dan Buat penyelesaian");
  await p.click("#vd"); await p.waitForSelector("#rs"); await p.fill("#rs", "salah"); await p.click("#ok"); await sleep(300);
  ok((await text(p, "#de")).includes("dokumen turunan aktif") && (await state()).wo.find(x => x.id === 1).status === "posted", "void pekerjaan ditolak server saat ada turunan: pesan tampil, status tetap");
  await p.click("#x");
  await p.click("#nc"); await p.waitForSelector("#cpq");
  ok((await p.locator("#cpq").inputValue()) === "100" && (await p.locator("#cpw").inputValue()) === "1" && (await p.locator("#cpt").inputValue()) >= "2026-11-10", "dialog penyelesaian: qty hasil = rencana, gudang hasil, tanggal bawaan");
  await p.fill("#cpt", "2026-11-01"); await p.click("#cps"); await sleep(150);
  ok((await text(p, "#de")).includes("tidak boleh sebelum tanggal") && !(await lastPost(/^POST work-order-completions/)), "tanggal sebelum pekerjaan ditolak klien");
  await p.fill("#cpt", "2026-11-15"); await p.fill("#cpq", "0"); await p.click("#cps"); await sleep(150);
  ok((await text(p, "#de")).includes("Qty hasil harus") && !(await lastPost(/^POST work-order-completions/)), "qty hasil 0 ditolak klien");
  await p.fill("#cpq", "65"); await p.fill("#cpm", "batch 1"); await p.click("#cps"); await sleep(400);
  b = bodyOf(await lastPost(/^POST work-order-completions/));
  ok(b.work_order_id === 1 && b.tanggal === "2026-11-15" && b.qty_hasil === "65" && b.warehouse_id === 1 && b.memo === "batch 1" && b.version === undefined, "payload penyelesaian: work_order_id, tanggal, qty_hasil, gudang, memo");
  ok((await cnt(p, "#cp")) === 1 && (await cnt(p, "#ce")) === 1 && (await cnt(p, "#cd")) === 1 && (await cnt(p, "#nc")) === 0, "draft penyelesaian: Ubah, Posting, Hapus; tombol buat hilang");
  await p.click("#ce"); await p.waitForSelector("#cpq"); await p.fill("#cpq", "60"); await p.click("#cps"); await sleep(400);
  b = bodyOf(await lastPost(/^PUT work-order-completions\/2/));
  ok(b.qty_hasil === "60" && b.version === 1, "ubah draft penyelesaian: PUT membawa version");
  await p.click("#cp"); await sleep(400);
  bt = await text(p, "body");
  ok(bt.includes("PY/2026/11/00002") && (await cnt(p, "#cv")) === 1, "posting penyelesaian: nomor tampil dan tombol Void penyelesaian");
  const stt = await state(), wo1 = stt.wo.find(x => x.id === 1);
  ok(wo1.is_selesai === true && wo1.tanggal_selesai === "2026-11-15", "server menandai pekerjaan selesai");
  ok((await cnt(p, "#na")) === 0 && (await text(p, "#pg")).includes("Pekerjaan selesai pada 2026-11-15"), "pekerjaan selesai: tombol + Penambahan hilang dan banner tampil");
  bt = await text(p, "body");
  ok(bt.includes("Rp 2.167") && bt.includes("Rp 130.000"), "harga satuan (130.000 / 60) dan nilai penyelesaian tampil dari server");
  await shot(p, "wo_selesai");
  await p.click("#cv"); await p.waitForSelector("#rs"); await p.fill("#rs", "salah hitung"); await p.click("#ok"); await sleep(400);
  ok((await state()).wo.find(x => x.id === 1).is_selesai === false && (await cnt(p, "#nc")) === 1, "void penyelesaian: pekerjaan berjalan lagi, tombol buat muncul");
  ok(bodyOf(await lastPost(/work_order_completion\/2\/void/)).alasan === "salah hitung", "void penyelesaian mengirim alasan");
  await p.context().close();

  console.log("Pekerjaan Pesanan: draft, hapus, izin");
  p = await open("Owner", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("[data-l='0:qty']");
  ok((await p.locator("[data-f=memo]").inputValue()) === "draft kerja" && (await p.locator("[data-l='0:qty']").inputValue()) === "4" && (await cnt(p, "#nc")) === 0, "draft lama dimuat; tanpa panel penyelesaian");
  await p.fill("[data-l='0:qty']", "5"); await p.click("#sv"); await sleep(300);
  b = bodyOf(await lastPost(/^PUT work-orders\/2 /));
  ok(b.version === 1 && b.materials[0].qty === "5" && b.materials.length === 1, "ubah draft: PUT dengan version dan materials");
  await p.click("#dl"); await p.waitForSelector("#ok"); await p.click("#ok"); await sleep(300);
  ok(!(await state()).wo.some(x => x.id === 2), "hapus draft pekerjaan");
  await p.context().close();
  p = await open("Gudang", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00000" }).click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#vd")) === 0 && (await cnt(p, "#cv")) === 0, "Gudang: tanpa izin void, tombol Void tidak ada (pekerjaan dan penyelesaian)");
  await p.context().close();
  p = await open("Viewer", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#ad")) + (await cnt(p, "#na")) + (await cnt(p, "#nc")) + (await cnt(p, "#vd")) === 0, "Viewer: tanpa tombol aksi");
  await p.context().close();
  p = await open("NoAdd", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#na")) === 0 && (await cnt(p, "#nc")) === 1, "tanpa izin penambahan: tombol + Penambahan tidak ada, penyelesaian tetap ada");
  await p.context().close();

  /* ===== Penambahan Bahan Baku ===== */
  console.log("Penambahan Bahan Baku: daftar dan buat");
  p = await open("Owner", "penambahan_bahan_baku"); await p.waitForSelector(".row");
  lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 2 && lt.includes("AD/2026/11/00001") && lt.includes("WO/2026/11/00001") && lt.includes("tambah gula"), "daftar: nomor, nomor pekerjaan, memo");
  lg = await log();
  ok(lg.some(x => /work-orders\?.*status=posted/.test(x)), "memuat pekerjaan Posted untuk pemilih");
  await p.click("#ad"); await p.waitForSelector("[data-f=work_order_id]");
  const opts = await p.locator("[data-f=work_order_id] option").allInnerTexts();
  ok(opts.some(o => o.includes("WO/2026/11/00001")) && !opts.some(o => o.includes("WO/2026/11/00000")), "pemilih hanya memuat pekerjaan yang belum selesai");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Pekerjaan pesanan wajib"), "tanpa pekerjaan: ditolak klien");
  await p.selectOption("[data-f=work_order_id]", "1"); await p.fill("[data-f=tanggal]", "2026-11-01"); await p.selectOption("[data-l='0:item_id']", "2"); await p.selectOption("[data-l='0:warehouse_id']", "2"); await p.fill("[data-l='0:qty']", "3");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("tidak boleh sebelum tanggal Pekerjaan Pesanan") && !(await lastPost(/^POST work-order-additions/)), "tanggal sebelum pekerjaan ditolak klien");
  await p.fill("[data-f=tanggal]", "2026-11-18"); await p.fill("[data-f=memo]", "tambah lagi"); await p.click("#po"); await sleep(400);
  b = bodyOf(await lastPost(/^POST work-order-additions/));
  ok(b.work_order_id === 1 && b.tanggal === "2026-11-18" && b.lines[0].warehouse_id === 2 && b.lines[0].qty === "3" && b.memo === "tambah lagi", "payload penambahan: work_order_id, tanggal, lines dengan gudang");
  ok((await text(p, "#pg")).includes("AD/2026/11/00002") && (await cnt(p, "#vd")) === 1 && (await text(p, "table.ln")).includes("45.000"), "posted: nomor, Void, nilai 3 x 15.000 = 45.000");
  await p.click("#vd"); await p.waitForSelector("#rs"); await p.fill("#rs", "keliru"); await p.click("#ok"); await sleep(400);
  ok((await text(p, "#pg")).includes("Dibatalkan: keliru") && (await state()).ad.find(x => x.id === 3).status === "void", "void penambahan dengan alasan");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("[data-l='0:qty']");
  ok((await p.locator("[data-f=work_order_id]").inputValue()) === "1" && (await p.locator("[data-l='0:qty']").inputValue()) === "1", "draft lama dimuat dengan pekerjaan dan baris");
  await p.click("#dl"); await p.waitForSelector("#ok"); await p.click("#ok"); await sleep(300);
  ok(!(await state()).ad.some(x => x.id === 2), "hapus draft penambahan");
  await p.context().close();

  console.log("Penambahan Bahan Baku: dari pekerjaan, penyelesaian menghalangi");
  p = await open("Owner", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("#na");
  await p.click("#na"); await p.waitForSelector("[data-f=work_order_id]");
  ok((await p.locator("[data-f=work_order_id]").inputValue()) === "1" && (await p.locator("[data-f=tanggal]").inputValue()) >= "2026-11-10", "pintasan dari pekerjaan: form baru dengan pekerjaan terisi");
  await p.context().close();
  p = await open("Owner", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("#na");
  await p.locator(".arow", { hasText: "AD/2026/11/00001" }).click(); await p.waitForSelector("[data-l='0:qty']");
  ok((await text(p, "#pg")).includes("AD/2026/11/00001"), "klik baris penambahan membuka dokumennya");
  await p.context().close();
  p = await open("Owner", "penambahan_bahan_baku"); await p.waitForSelector(".row");
  await get("/__fail?p=" + encodeURIComponent("work-order-additions") + "&code=500&msg=" + encodeURIComponent("Server error")); await p.selectOption("#fs", "draft"); await sleep(250);
  ok((await text(p, ".card.tw")).includes("Server error") && (await cnt(p, "#rt")) === 1, "galat memuat daftar: pesan dan Coba lagi tampil");
  await p.context().close();
  p = await open("Owner", "pekerjaan_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("#nc");
  await p.click("#nc"); await p.waitForSelector("#cpq"); await p.click("#cpp"); await sleep(500);
  ok((await cnt(p, "#cv")) === 1 && (await state()).wo.find(x => x.id === 1).is_selesai === true, "Simpan & posting penyelesaian langsung memposting dan menyelesaikan pekerjaan");
  await p.evaluate(() => { location.hash = "#/penambahan_bahan_baku"; }); await p.waitForSelector("#ad"); await p.click("#ad"); await p.waitForSelector("[data-f=work_order_id]");
  ok((await p.locator("[data-f=work_order_id] option").count()) === 1, "setelah pekerjaan selesai, tidak ada pekerjaan yang bisa ditambah bahannya");
  await p.context().close();

  /* ===== layar sempit ===== */
  console.log("Layar sempit");
  for (const slug of ["permintaan_barang", "pekerjaan_pesanan", "penambahan_bahan_baku"]) {
    p = await open("Owner", slug, { width: 390, height: 800 }); await p.waitForSelector(".row");
    ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "daftar " + slug + " tidak bergulir ke samping di layar sempit");
    await p.click("#ad"); await p.waitForSelector("[data-f=tanggal]");
    ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "form " + slug + " tidak bergulir ke samping di layar sempit");
    await shot(p, slug + "_mobile"); await p.context().close();
  }
  p = await open("Owner", "pekerjaan_pesanan", { width: 390, height: 800 }); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "WO/2026/11/00001" }).click(); await p.waitForSelector("#nc");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "detail pekerjaan posted tidak bergulir ke samping di layar sempit");
  await p.context().close();

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
