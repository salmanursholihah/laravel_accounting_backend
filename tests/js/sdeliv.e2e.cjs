/* Uji layar Pengiriman Pesanan dan Uang Muka Penjualan (Batch C) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru SalesDeliveryService, SalesDeliveryPostingHandler, SalesDownPaymentService, routes_b6.php dan endpoint generik
   /documents/{jenis}/{id}/post|void: pengiriman hanya dari Pesanan Open/Partial, qty <= sisa pesanan, gudang baris > header > baris pesanan,
   draft dari server hanya memuat so_line_id (tanpa so_line_no), posting mengurangi sisa pesanan dan void mengembalikannya;
   uang muka: pelanggan sama dengan pesanan, total uang muka aktif <= total pesanan, rekening aktif. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/sdeliv.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const CUST = [{ contact_id: 10, kode: "C-0001", nama: "CV Sinar <i>Jaya</i>" }, { contact_id: 11, kode: "C-0002", nama: "Toko Makmur" }];
const ITEMS = [{ id: 1, kode: "BRS", nama: "Beras 5kg", unit_id: 1, is_aktif: true }, { id: 2, kode: "GLA", nama: "Gula 1kg", unit_id: 1, is_aktif: true }];
const BANKS = [{ id: 1, nama_bank: "BCA", kode_akun: "1-1120", nama_akun: "Bank BCA", is_aktif: true }, { id: 2, nama_bank: "Mandiri", kode_akun: "1-1130", nama_akun: "Bank Mandiri", is_aktif: false }];
const HARGA = { 1: 60000, 2: 15000 };
const g = (f, a) => ({ fitur: f, aksi: a });
const feat = (f, as) => as.map(a => g(f, a));
const ALL = ["view", "create", "update", "delete", "post", "void"], NOVOID = ["view", "create", "update", "post"];
const PERMS = {
  Owner: [g("dashboard", "view"), ...feat("pengiriman_pesanan", ALL), ...feat("uang_muka_penjualan", ALL)],
  Gudang: [g("dashboard", "view"), ...feat("pengiriman_pesanan", NOVOID), ...feat("uang_muka_penjualan", NOVOID)],
  Viewer: [g("dashboard", "view"), g("pengiriman_pesanan", "view"), g("uang_muka_penjualan", "view")],
  NoSO: [g("dashboard", "view"), ...feat("pengiriman_pesanan", ["view", "create", "update"])],
};
const U = v => Math.round(parseFloat(v) * 10000), S4 = n => String(Math.floor(n / 10000)) + "." + String(n % 10000).padStart(4, "0");
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, PAGE = 100;
const soLine = (no, item, qty, sisa, wh) => ({ line_no: no, item_id: item, deskripsi: null, unit_id: 1, qty: S4(qty * 10000), qty_dikirim: S4((qty - sisa) * 10000), qty_sisa: S4(sisa * 10000), warehouse_id: wh, harga: HARGA[item] });
const dlLine = (no, soLineId, item, qty, wh) => ({ line_no: no, so_line_id: soLineId, item_id: item, deskripsi: null, qty: S4(qty * 10000), unit_id: 1, harga: String(HARGA[item]), diskon_persen: "0.0000", tax_code_id: null, jumlah: S4(qty * HARGA[item] * 10000), warehouse_id: wh });
const fresh = () => ({
  next: { dl: 4, dp: 3 }, seq: { dl: 1, dp: 1 },
  so: [
    { id: 1, nomor: "SO/2026/11/00001", status: "open", contact_id: 10, tanggal: "2026-11-10", total: "666000.0000", lines: [soLine(1, 1, 10, 6, 1), soLine(2, 2, 5, 5, null), soLine(3, 1, 3, 3, 1)] },
    { id: 2, nomor: "SO/2026/11/00002", status: "partial", contact_id: 11, tanggal: "2026-11-12", total: "100000.0000", lines: [soLine(1, 2, 4, 1, 1)] },
    { id: 3, nomor: "SO/2026/11/00003", status: "closed", contact_id: 10, tanggal: "2026-11-01", total: "50000.0000", lines: [soLine(1, 2, 2, 0, 1)] },
    { id: 4, nomor: null, status: "draft", contact_id: 10, tanggal: "2026-11-15", total: "10000.0000", lines: [soLine(1, 2, 1, 1, 1)] },
  ],
  dl: [
    { id: 1, nomor: "DL/2026/11/00001", status: "posted", contact_id: 10, sales_order_id: 1, tanggal: "2026-11-12", gudang_asal_id: 1, shipping_method_id: null, no_resi: "JNE123", status_faktur: "belum", memo: null, journal_id: 7, alasan_void: null, version: 1, lines: [dlLine(1, 101, 1, 4, 1)] },
    { id: 2, nomor: null, status: "draft", contact_id: 10, sales_order_id: 1, tanggal: "2026-11-13", gudang_asal_id: null, shipping_method_id: 3, no_resi: "RESI-D2", status_faktur: null, memo: "draft kirim", journal_id: null, alasan_void: null, version: 1, lines: [dlLine(1, 102, 2, 2, 1)] },
    { id: 3, nomor: null, status: "draft", contact_id: 10, sales_order_id: 1, tanggal: "2026-11-14", gudang_asal_id: null, shipping_method_id: null, no_resi: "RESI-D3", status_faktur: null, memo: null, journal_id: null, alasan_void: null, version: 1, lines: [dlLine(1, 103, 1, 1, 1)] },
  ],
  dp: [
    { id: 1, nomor: "UM/2026/11/00001", status: "posted", contact_id: 10, rekening_penerimaan_id: 1, sales_order_id: 1, nominal: "100000.0000", sisa_belum_dipakai: "100000.0000", tanggal: "2026-11-12", memo: null, journal_id: 8, alasan_void: null, version: 1 },
    { id: 2, nomor: null, status: "draft", contact_id: 11, rekening_penerimaan_id: 1, sales_order_id: null, nominal: "50000.0000", sisa_belum_dipakai: "50000.0000", tanggal: "2026-11-13", memo: "dp awal", journal_id: null, alasan_void: null, version: 1 },
  ],
});
ST = fresh();

const dlPresent = (d, full) => { const o = { id: d.id, public_id: "p" + d.id, nomor: d.nomor, status: d.status, contact_id: d.contact_id, sales_order_id: d.sales_order_id, gudang_asal_id: d.gudang_asal_id, shipping_method_id: d.shipping_method_id, no_resi: d.no_resi, status_faktur: d.status_faktur, memo: d.memo, journal_id: d.journal_id, alasan_void: d.alasan_void, version: d.version, tanggal: d.tanggal };
  if (full) o.lines = d.lines.map(l => ({ line_no: l.line_no, so_line_id: l.so_line_id, item_id: l.item_id, deskripsi: l.deskripsi, qty: l.qty, unit_id: l.unit_id, harga: l.harga, diskon_persen: l.diskon_persen, tax_code_id: l.tax_code_id, jumlah: l.jumlah, warehouse_id: l.warehouse_id })); return o; };
const dpPresent = d => ({ id: d.id, public_id: "p" + d.id, nomor: d.nomor, status: d.status, contact_id: d.contact_id, rekening_penerimaan_id: d.rekening_penerimaan_id, sales_order_id: d.sales_order_id, nominal: d.nominal, sisa_belum_dipakai: d.sisa_belum_dipakai, memo: d.memo, journal_id: d.journal_id, alasan_void: d.alasan_void, version: d.version, tanggal: d.tanggal });
const soByLine = id => { const so = ST.so.find(s => s.id === Math.floor(id / 100)); return so && { so, l: so.lines.find(l => l.line_no === id % 100) }; };
const soStatus = so => { const sisa = so.lines.reduce((a, l) => a + U(l.qty_sisa), 0), kirim = so.lines.reduce((a, l) => a + U(l.qty_dikirim), 0); so.status = sisa === 0 ? "closed" : kirim > 0 ? "partial" : "open"; };
const bodyErr = (message, code) => ({ message, code });

/* Validasi + penyusunan draft pengiriman. Mengembalikan { err } atau { header, lines }. */
function dlPrepare(b, selfId) {
  if (!b.tanggal || !b.sales_order_id || !Array.isArray(b.lines) || !b.lines.length) return { v: { message: "The given data was invalid.", errors: { lines: ["The lines field is required."] } } };
  for (const l of b.lines) if (!/^\d+(\.\d{1,4})?$/.test(String(l.qty))) return { v: { message: "The lines.0.qty field format is invalid.", errors: { "lines.0.qty": ["The lines.0.qty field format is invalid."] } } };
  const so = ST.so.find(s => s.id === b.sales_order_id);
  if (!so) return { err: bodyErr("Pesanan penjualan tidak ditemukan.", "not_found") };
  if (!["open", "partial"].includes(so.status)) return { err: bodyErr("Pesanan " + so.nomor + " berstatus " + so.status + "; pengiriman hanya dari Pesanan Open atau Partial.", "so_not_open") };
  if (b.tanggal < so.tanggal) return { err: bodyErr("Tanggal pengiriman tidak boleh lebih awal dari tanggal pesanan.", "date_before_so") };
  const lines = [], seen = {};
  for (const [i, l] of b.lines.entries()) {
    const n = i + 1, sl = so.lines.find(x => x.line_no === l.so_line_no);
    if (!sl) return { err: bodyErr("Baris " + n + ": baris pesanan #" + l.so_line_no + " tidak ada.", "so_line_not_found") };
    if (seen[sl.line_no]) return { err: bodyErr("Baris " + n + ": baris pesanan #" + sl.line_no + " dobel.", "duplicate_line") };
    seen[sl.line_no] = true;
    const qty = U(l.qty);
    if (qty <= 0) return { err: bodyErr("Baris " + n + ": qty harus lebih dari 0.", "line_qty") };
    if (qty > U(sl.qty_sisa)) return { err: bodyErr("Baris " + n + ": qty " + S4(qty) + " melebihi sisa pesanan " + sl.qty_sisa + ".", "qty_exceeds_so") };
    const wh = l.warehouse_id || b.gudang_asal_id || sl.warehouse_id;
    if (!wh) return { err: bodyErr("Baris " + n + ": gudang tidak ditemukan atau nonaktif.", "warehouse_invalid") };
    lines.push({ line_no: n, so_line_id: so.id * 100 + sl.line_no, item_id: sl.item_id, deskripsi: l.deskripsi || sl.deskripsi, qty: S4(qty), unit_id: 1, harga: String(sl.harga), diskon_persen: "0.0000", tax_code_id: null, jumlah: S4(qty * sl.harga), warehouse_id: wh });
  }
  return { header: { tanggal: b.tanggal, contact_id: so.contact_id, sales_order_id: so.id, gudang_asal_id: b.gudang_asal_id || null, shipping_method_id: b.shipping_method_id || null, no_resi: b.no_resi || null, memo: b.memo || null }, lines };
}
function dpPrepare(b, selfId) {
  if (!b.tanggal || !b.contact_id || !b.rekening_penerimaan_id || !/^\d{1,15}(\.\d{1,4})?$/.test(String(b.nominal))) return { v: { message: "The given data was invalid.", errors: { nominal: ["The nominal field format is invalid."] } } };
  if (!CUST.find(c => c.contact_id === b.contact_id)) return { err: bodyErr("Pelanggan tidak ditemukan.", "customer_not_found") };
  const bank = BANKS.find(x => x.id === b.rekening_penerimaan_id);
  if (!bank) return { err: bodyErr("Rekening kas/bank tidak ditemukan.", "bank_account_not_found") };
  if (!bank.is_aktif) return { err: bodyErr("Rekening kas/bank nonaktif tidak bisa dipakai transaksi.", "bank_account_inactive") };
  const nominal = U(b.nominal);
  if (nominal <= 0) return { err: bodyErr("Nominal uang muka harus lebih dari 0.", "nominal_zero") };
  if (b.sales_order_id) {
    const so = ST.so.find(s => s.id === b.sales_order_id);
    if (!so) return { err: bodyErr("Pesanan penjualan tidak ditemukan.", "not_found") };
    if (!["open", "partial"].includes(so.status)) return { err: bodyErr("Pesanan " + so.nomor + " berstatus " + so.status + "; uang muka hanya untuk Pesanan Open atau Partial.", "so_not_open") };
    if (so.contact_id !== b.contact_id) return { err: bodyErr("Pelanggan uang muka berbeda dari pelanggan pesanan.", "so_customer_mismatch") };
    const dipakai = ST.dp.filter(d => d.sales_order_id === so.id && d.status !== "void" && d.id !== selfId).reduce((a, d) => a + U(d.nominal), 0);
    if (dipakai + nominal > U(so.total)) return { err: bodyErr("Total uang muka (" + S4(dipakai) + " + " + S4(nominal) + ") melebihi total pesanan " + so.nomor + " (" + so.total + ").", "dp_exceeds_order") };
  }
  return { header: { tanggal: b.tanggal, contact_id: b.contact_id, rekening_penerimaan_id: b.rekening_penerimaan_id, sales_order_id: b.sales_order_id || null, nominal: S4(nominal), sisa_belum_dipakai: S4(nominal), memo: b.memo || null } };
}

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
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
    case a === "customers": return json({ data: CUST });
    case a === "items": return json({ data: ITEMS });
    case a === "warehouses": return json({ data: [{ id: 1, kode: "GD-1", nama: "Gudang Utama" }, { id: 2, kode: "GD-2", nama: "Gudang Cabang" }] });
    case a === "bank-accounts": return json({ data: { as_of: "2026-11-24", rekening: BANKS, total: "0.0000" } });
    case a === "sales-orders": if (ROLE === "NoSO") return json({ message: "Forbidden" }, 403);
      return json({ data: ST.so.map(s => ({ id: s.id, nomor: s.nomor, status: s.status, contact_id: s.contact_id, tanggal: s.tanggal, total: s.total })), next_before_id: null });
    case !!(m = a.match(/^sales-deliveries\/deliverable\/(\d+)$/)): {
      const so = ST.so.find(s => s.id === +m[1]); if (!so) return json({ message: "tidak ada" }, 404);
      return json({ data: { sales_order_id: so.id, nomor: so.nomor, status: so.status, contact_id: so.contact_id, lines: so.lines.filter(l => U(l.qty_sisa) > 0).map(l => ({ so_line_no: l.line_no, item_id: l.item_id, kode: ITEMS.find(i => i.id === l.item_id).kode, deskripsi: l.deskripsi, unit_id: 1, qty_pesanan: l.qty, qty_dikirim: l.qty_dikirim, qty_sisa: l.qty_sisa, warehouse_id: l.warehouse_id })) } });
    }
    case a === "sales-deliveries": {
      if (req.method === "GET") {
        let l = ST.dl.slice().sort((x, y) => y.id - x.id); if (q.get("status")) l = l.filter(d => d.status === q.get("status")); if (q.get("before_id")) l = l.filter(d => d.id < +q.get("before_id"));
        const lim = Math.min(+q.get("limit") || 50, PAGE), page = l.slice(0, lim);
        return json({ data: page.map(d => dlPresent(d, false)), next_before_id: l.length > lim ? page[page.length - 1].id : null });
      }
      const r = dlPrepare(body); if (r.v) return json(r.v, 422); if (r.err) return err(r.err);
      const d = Object.assign({ id: ST.next.dl++, nomor: null, status: "draft", status_faktur: null, journal_id: null, alasan_void: null, version: 1 }, r.header, { lines: r.lines }); ST.dl.push(d);
      return json({ data: dlPresent(d, true) }, 201);
    }
    case !!(m = a.match(/^sales-deliveries\/(\d+)$/)): {
      const d = ST.dl.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (req.method === "GET") return json({ data: dlPresent(d, true) });
      if (d.status !== "draft") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa diubah/dihapus.", "not_draft"));
      if (req.method === "DELETE") { ST.dl = ST.dl.filter(x => x !== d); return json(null, 204); }
      if (body.version && body.version !== d.version) return err(bodyErr("Dokumen sudah diubah pengguna lain.", "conflict"), 409);
      if (body.sales_order_id !== d.sales_order_id) return err(bodyErr("Pesanan tidak bisa diganti. Hapus draf lalu buat baru.", "so_locked"));
      const r = dlPrepare(body); if (r.v) return json(r.v, 422); if (r.err) return err(r.err);
      Object.assign(d, r.header, { lines: r.lines, version: d.version + 1 }); return json({ data: dlPresent(d, true) });
    }
    case !!(m = a.match(/^documents\/sales_delivery\/(\d+)\/(post|void)$/)): {
      const d = ST.dl.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (m[2] === "post") {
        if (d.status !== "draft") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa diposting.", "not_draft"));
        for (const l of d.lines) { const x = soByLine(l.so_line_id); if (!x || U(l.qty) > U(x.l.qty_sisa)) return err(bodyErr("Baris " + l.line_no + ": qty " + l.qty + " melebihi sisa pesanan " + (x ? x.l.qty_sisa : "0") + ".", "posting_rule")); }
        for (const l of d.lines) { const x = soByLine(l.so_line_id); x.l.qty_dikirim = S4(U(x.l.qty_dikirim) + U(l.qty)); x.l.qty_sisa = S4(U(x.l.qty_sisa) - U(l.qty)); soStatus(x.so); }
        d.nomor = "DL/2026/11/" + String(++ST.seq.dl).padStart(5, "0"); d.status = "posted"; d.status_faktur = "belum"; d.journal_id = 20 + d.id;
        return json({ data: { id: d.id, status: "posted", nomor: d.nomor } });
      }
      if (d.status !== "posted") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa di-void.", "not_posted"));
      if (!body.alasan) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
      if (d.status_faktur !== "belum") return err(bodyErr("Pengiriman sudah punya Faktur Penjualan aktif.", "has_descendants"));
      for (const l of d.lines) { const x = soByLine(l.so_line_id); x.l.qty_dikirim = S4(U(x.l.qty_dikirim) - U(l.qty)); x.l.qty_sisa = S4(U(x.l.qty_sisa) + U(l.qty)); soStatus(x.so); }
      d.status = "void"; d.alasan_void = body.alasan; return json({ data: { id: d.id, status: "void", nomor: d.nomor } });
    }
    case a === "sales-down-payments": {
      if (req.method === "GET") {
        let l = ST.dp.slice().sort((x, y) => y.id - x.id); if (q.get("status")) l = l.filter(d => d.status === q.get("status")); if (q.get("before_id")) l = l.filter(d => d.id < +q.get("before_id"));
        const lim = Math.min(+q.get("limit") || 50, PAGE), page = l.slice(0, lim);
        return json({ data: page.map(dpPresent), next_before_id: l.length > lim ? page[page.length - 1].id : null });
      }
      const r = dpPrepare(body, null); if (r.v) return json(r.v, 422); if (r.err) return err(r.err);
      const d = Object.assign({ id: ST.next.dp++, nomor: null, status: "draft", journal_id: null, alasan_void: null, version: 1 }, r.header); ST.dp.push(d);
      return json({ data: dpPresent(d) }, 201);
    }
    case !!(m = a.match(/^sales-down-payments\/(\d+)$/)): {
      const d = ST.dp.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (req.method === "GET") return json({ data: dpPresent(d) });
      if (d.status !== "draft") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa diubah/dihapus.", "not_draft"));
      if (req.method === "DELETE") { ST.dp = ST.dp.filter(x => x !== d); return json(null, 204); }
      if (body.version && body.version !== d.version) return err(bodyErr("Dokumen sudah diubah pengguna lain.", "conflict"), 409);
      const r = dpPrepare(body, d.id); if (r.v) return json(r.v, 422); if (r.err) return err(r.err);
      Object.assign(d, r.header, { version: d.version + 1 }); return json({ data: dpPresent(d) });
    }
    case !!(m = a.match(/^documents\/sales_down_payment\/(\d+)\/(post|void)$/)): {
      const d = ST.dp.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (m[2] === "post") {
        if (d.status !== "draft") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa diposting.", "not_draft"));
        const r = dpPrepare({ tanggal: d.tanggal, contact_id: d.contact_id, rekening_penerimaan_id: d.rekening_penerimaan_id, sales_order_id: d.sales_order_id, nominal: d.nominal }, d.id); if (r.err) return err(r.err);
        d.nomor = "UM/2026/11/" + String(++ST.seq.dp).padStart(5, "0"); d.status = "posted"; d.journal_id = 30 + d.id;
        return json({ data: { id: d.id, status: "posted", nomor: d.nomor } });
      }
      if (d.status !== "posted") return err(bodyErr("Dokumen berstatus " + d.status + " tidak bisa di-void.", "not_posted"));
      if (!body.alasan) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
      if (U(d.sisa_belum_dipakai) !== U(d.nominal)) return err(bodyErr("Uang muka sudah dipakai.", "dp_used"));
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
    await pgx.goto(base + "/app#/" + (slug || "pengiriman_pesanan"));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();
  const lastPost = async re => { const ps = await posts(); return ps.filter(x => re.test(x)).pop(); };
  const bodyOf = s => JSON.parse(s.slice(s.indexOf("{")));
  const nums = t => (t.match(/\d[\d.,]*/g) || []).map(x => x.replace(/[.,]/g, ""));
  const rowsText = async p => (await p.locator("table.ln tbody tr").allInnerTexts()).map(t => t.replace(/\s+/g, " ").trim());

  /* ===== Pengiriman: daftar ===== */
  console.log("Pengiriman: daftar");
  let p = await open("Owner", "pengiriman_pesanan");
  await p.waitForSelector(".row");
  let lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 3, "daftar memuat tiga pengiriman");
  ok(lt.includes("DL/2026/11/00001") && lt.includes("(Draft)") && lt.includes("JNE123") && lt.includes("SO/2026/11/00001"), "nomor, draft, resi, dan nomor pesanan tampil");
  ok(["Pelanggan", "Pesanan", "No resi", "Penagihan"].every(x => lt.includes(x)) && !lt.includes("Pemasok"), "judul kolom memakai istilah penjualan");
  ok(lt.includes("Belum ditagih"), "pengiriman posted menampilkan status penagihan");
  ok(lt.includes("CV Sinar <i>Jaya</i>") && (await cnt(p, ".row i")) === 0, "nama pelanggan di-escape (tidak menjadi HTML)");
  const lg = await log();
  ok(lg.some(x => x.startsWith("sales-deliveries?")) && lg.some(x => x.startsWith("sales-orders?")) && lg.some(x => x.startsWith("customers?")) && !lg.some(x => /goods-receipts|purchase/.test(x)), "memuat pengiriman, pesanan, pelanggan; tanpa endpoint pembelian");
  await p.selectOption("#fs", "draft"); await sleep(200);
  ok((await cnt(p, ".row")) === 2 && (await log()).some(x => /sales-deliveries\?.*status=draft/.test(x)), "filter status draft dikirim ke server");
  await p.selectOption("#fs", ""); await sleep(150);
  await get("/__page?n=2"); await p.selectOption("#fs", "posted"); await sleep(120); await p.selectOption("#fs", ""); await sleep(250);
  ok((await cnt(p, ".row")) === 2 && (await cnt(p, "#more")) === 1, "halaman terbatas: tombol Muat lainnya muncul");
  await p.click("#more"); await sleep(250);
  ok((await cnt(p, ".row")) === 3 && (await log()).some(x => /before_id=2/.test(x)), "Muat lainnya memakai before_id");

  /* ===== Pengiriman: form baru ===== */
  console.log("Pengiriman: form baru");
  p = await open("Owner", "pengiriman_pesanan"); await p.waitForSelector(".row");
  await p.click("#ad"); await p.waitForSelector("#pq");
  ok((await cnt(p, "#pq option")) === 3, "pemilih pesanan hanya memuat pesanan Open/Partial (tanpa Closed dan Draft)");
  ok((await text(p, "#pg")).includes("Pilih nomor pesanan untuk memuat barang"), "sebelum pilih pesanan: petunjuk, tanpa baris");
  await p.fill("[data-f=tanggal]", "2026-11-20"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Nomor pesanan wajib dipilih") && !(await posts()).some(x => x.startsWith("POST sales-deliveries")), "pesanan kosong ditolak di klien, tanpa panggilan server");
  await p.selectOption("#pq", "1"); await p.waitForSelector("table.ln");
  ok((await log()).some(x => x === "sales-deliveries/deliverable/1"), "memuat /sales-deliveries/deliverable/{soId}");
  let rt = await rowsText(p);
  ok(rt.length === 3 && rt[0].startsWith("1 ") && rt[1].startsWith("2 ") && rt[2].startsWith("3 "), "tiga baris pesanan dengan kolom # = so_line_no");
  ok((await p.inputValue('[data-l="0:qty"]')) === "6" && (await p.inputValue('[data-l="1:qty"]')) === "5" && (await p.inputValue('[data-l="2:qty"]')) === "3", "qty awal = sisa pesanan");
  ok(rt[0].includes("Beras 5kg") && rt[0].includes("10") && rt[0].includes("6"), "baris menampilkan barang, qty pesanan, sisa pesanan");
  await p.fill("[data-f=tanggal]", "2026-11-01"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("tidak boleh lebih awal dari tanggal pesanan (2026-11-10)"), "tanggal sebelum tanggal pesanan ditolak di klien");
  await p.fill("[data-f=tanggal]", "2026-11-20"); await p.fill('[data-l="0:qty"]', "7"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("melebihi sisa pesanan 6"), "qty melebihi sisa pesanan ditolak di klien");
  await p.fill('[data-l="0:qty"]', "5"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Pilih gudang asal dokumen atau gudang tiap baris") && !(await posts()).some(x => x.startsWith("POST sales-deliveries")), "baris tanpa gudang (pesanan tanpa gudang) ditolak bila gudang dokumen kosong");
  await p.selectOption("[data-f=gudang_asal_id]", "1"); await p.fill('[data-l="2:qty"]', ""); await p.fill("[data-f=no_resi]", "JNT999"); await p.fill("[data-f=memo]", "kirim pagi");
  await p.click("#sv"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Pengiriman Draft"), null, { timeout: 4000 });
  let pc = await lastPost(/^POST sales-deliveries /), pb = bodyOf(pc);
  ok(pb.sales_order_id === 1 && pb.tanggal === "2026-11-20" && pb.gudang_asal_id === 1 && pb.no_resi === "JNT999" && pb.memo === "kirim pagi", "payload header: sales_order_id int, tanggal, gudang_asal_id, no_resi, memo");
  ok(pb.lines.length === 2 && pb.lines[0].so_line_no === 1 && pb.lines[0].qty === "5" && pb.lines[1].so_line_no === 2 && pb.lines[1].qty === "5", "payload baris: so_line_no + qty, baris qty kosong tidak dikirim");
  ok(!("version" in pb) && !("shipping_method_id" in pb) && pb.lines.every(l => !("harga" in l) && !("item_id" in l)), "tanpa version, tanpa shipping_method_id, tanpa harga/item_id (nilai dari pesanan)");
  rt = await rowsText(p);
  ok((await text(p, "#pg")).includes("Pengiriman Draft") && rt.length === 3 && rt.every(r => !r.startsWith("? ")) && !(await text(p, "#pg")).includes("tidak bisa dicocokkan"), "setelah simpan: draft, baris tetap terpetakan (pasti dari payload), tanpa peringatan");
  await shot(p, "pengiriman_form");
  await p.fill('[data-l="0:qty"]', "4"); await p.click("#sv"); await sleep(250);
  pb = bodyOf(await lastPost(/^PUT sales-deliveries\/4/));
  ok(pb.version === 1 && pb.lines[0].so_line_no === 1 && pb.lines[0].qty === "4" && pb.lines.length === 2 && pb.sales_order_id === 1, "ubah draft: PUT dengan version dan sales_order_id yang sama");

  /* ===== Pengiriman: posting dan void ===== */
  console.log("Pengiriman: posting dan void");
  await p.click("#po"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("DL/2026/11/00002"), null, { timeout: 4000 });
  ok((await posts()).some(x => x.startsWith("POST documents/sales_delivery/4/post")), "posting lewat /documents/sales_delivery/{id}/post");
  ok((await cnt(p, "#sv")) + (await cnt(p, "#po")) + (await cnt(p, "#dl")) === 0 && (await cnt(p, "#vd")) === 1, "setelah posting: simpan/posting/hapus hilang, Void ada");
  ok((await p.locator('[data-l="0:qty"]').isDisabled()) && (await p.locator("[data-f=memo]").isDisabled()), "isian terkunci setelah posting");
  ok((await text(p, "#pg")).includes("Nilai jual") && !(await text(p, "#pg")).includes("Sisa pesanan") && (await text(p, "#pg")).includes("Penagihan: Belum ditagih"), "dokumen posted: kolom nilai jual, status penagihan, tanpa kolom sisa pesanan");
  let so1 = (await get("/__state")).so[0];
  ok(so1.lines[0].qty_sisa === "2.0000" && so1.lines[1].qty_sisa === "0.0000" && so1.status === "partial", "server: sisa pesanan berkurang saat posting");
  await p.click("#vd"); await p.waitForSelector("#rs");
  ok(await p.locator("#ok").isDisabled(), "dialog void: tombol nonaktif sampai alasan diisi");
  await p.fill("#rs", "salah kirim"); await p.click("#ok"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Dibatalkan: salah kirim"), null, { timeout: 4000 });
  ok(bodyOf(await lastPost(/documents\/sales_delivery\/4\/void/)).alasan === "salah kirim", "void mengirim alasan ke /documents/sales_delivery/{id}/void");
  so1 = (await get("/__state")).so[0];
  ok(so1.lines[0].qty_sisa === "6.0000" && so1.lines[1].qty_sisa === "5.0000", "server: void mengembalikan sisa pesanan");
  ok((await cnt(p, "#vd")) === 0, "dokumen Void: tanpa tombol aksi");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "DL/2026/11/00001" }).click(); await p.waitForSelector("table.ln");
  await get("/__fail?p=" + encodeURIComponent("documents/sales_delivery/1/void") + "&code=422&msg=" + encodeURIComponent("Pengiriman sudah punya Faktur Penjualan aktif."));
  await p.click("#vd"); await p.waitForSelector("#rs"); await p.fill("#rs", "coba"); await p.click("#ok"); await sleep(250);
  ok((await text(p, "#de")).includes("Faktur Penjualan aktif") && (await cnt(p, "#ok")) === 1, "galat void dari server tampil di dialog");

  /* ===== Pengiriman: draft lama (so_line_id saja) ===== */
  console.log("Pengiriman: draft lama dari server");
  p = await open("Owner", "pengiriman_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "RESI-D2" }).click(); await p.waitForSelector("#dl");
  rt = await rowsText(p);
  ok(rt.length === 3 && rt[1].startsWith("2 ") && rt[0].startsWith("1 ") && rt[2].startsWith("3 "), "draft lama: barang tunggal dipetakan ke baris pesanan #2; baris pesanan lain ditambah (qty kosong)");
  ok((await text(p, "#pg")).includes("dicocokkan dari barangnya") && !(await text(p, "#pg")).includes("tidak bisa dicocokkan dengan satu"), "peringatan: kolom # dicocokkan dari barang, bukan dari server");
  ok((await p.inputValue('[data-l="1:qty"]')) === "2" && (await p.inputValue('[data-l="0:qty"]')) === "" && (await p.inputValue("[data-f=memo]")) === "draft kirim" && (await p.locator("input[disabled]").evaluateAll(els => els.map(e => e.value).join("|"))).includes("#3 (tersimpan"), "draft dimuat ke form; metode pengiriman tersimpan ditampilkan read-only");
  await p.fill("[data-f=memo]", "diubah"); await p.click("#sv"); await sleep(250);
  pb = bodyOf(await lastPost(/^PUT sales-deliveries\/2/));
  ok(pb.version === 1 && pb.memo === "diubah" && pb.shipping_method_id === 3 && pb.lines.length === 1 && pb.lines[0].so_line_no === 2, "ubah draft lama: shipping_method_id dipertahankan, so_line_no hasil pemetaan");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "RESI-D3" }).click(); await p.waitForSelector("#dl");
  rt = await rowsText(p);
  ok(rt.some(r => r.startsWith("? ")) && (await text(p, "#pg")).includes("tidak bisa dicocokkan dengan satu baris pesanan"), "barang ambigu (ada di dua baris pesanan): ditandai ?, peringatan, tidak ditebak");
  await p.fill("[data-f=memo]", "ubah"); await p.click("#sv"); await sleep(200);
  ok((await text(p, "#me")).includes("tidak cocok dengan satu baris pesanan") && !(await posts()).some(x => /^PUT sales-deliveries\/3/.test(x)), "simpan perubahan pada baris ambigu ditolak di klien, tanpa PUT");
  await get("/__fail?p=" + encodeURIComponent("documents/sales_delivery/3/post") + "&code=422&msg=" + encodeURIComponent("Periode 2026-11 sudah ditutup."));
  await p.reload(); await p.waitForSelector(".row"); await p.locator(".row", { hasText: "RESI-D3" }).click(); await p.waitForSelector("#po");
  await p.click("#po"); await sleep(250);
  ok((await text(p, "#me")).includes("Periode 2026-11 sudah ditutup") && (await cnt(p, "#po")) === 1, "galat posting dari server tampil dan draft tetap bisa dicoba lagi");
  await p.click("#po"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("DL/2026/11/00002"), null, { timeout: 4000 });
  ok((await posts()).some(x => x.startsWith("POST documents/sales_delivery/3/post")) && !(await posts()).some(x => /^PUT sales-deliveries\/3/.test(x)), "draft ambigu tanpa perubahan tetap bisa diposting (tanpa PUT)");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "RESI-D2" }).click(); await p.waitForSelector("#dl");
  await p.click("#dl"); await p.click("#ok"); await p.waitForSelector(".row"); await sleep(200);
  ok((await posts()).some(x => x.startsWith("DELETE sales-deliveries/2")) && (await cnt(p, ".row")) === 2, "hapus draft: DELETE, baris hilang dari daftar");

  /* ===== Pengiriman: hak akses ===== */
  console.log("Pengiriman: hak akses");
  p = await open("Gudang", "pengiriman_pesanan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "DL/2026/11/00001" }).click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#vd")) === 0, "tanpa izin void: tombol Void tidak ada");
  await p.click("#bk"); await p.waitForSelector(".row"); await p.locator(".row", { hasText: "RESI-D2" }).click(); await p.waitForSelector("#po");
  ok((await cnt(p, "#po")) === 1 && (await cnt(p, "#dl")) === 0, "tanpa izin hapus: Posting ada, Hapus draft tidak ada");
  p = await open("Viewer", "pengiriman_pesanan"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "Viewer: tanpa tombol baru");
  await p.locator(".row", { hasText: "RESI-D2" }).click(); await p.waitForSelector("table.ln");
  ok((await p.locator("[data-f=memo]").isDisabled()) && (await cnt(p, "#sv")) + (await cnt(p, "#po")) + (await cnt(p, "#dl")) === 0, "Viewer: draft terkunci, tanpa simpan/posting/hapus");
  p = await open("NoSO", "pengiriman_pesanan"); await p.waitForSelector(".row");
  await p.click("#ad"); await p.waitForSelector("#pq");
  ok((await text(p, "#pg")).includes("Daftar Pesanan tidak bisa dimuat") && (await p.locator("#pq").isDisabled()), "tanpa hak lihat pesanan: peringatan dan pemilih pesanan dikunci");
  await p.context().close();

  /* ===== Uang Muka: daftar ===== */
  console.log("Uang Muka: daftar");
  p = await open("Owner", "uang_muka_penjualan"); await p.waitForSelector(".row");
  lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 2 && lt.includes("UM/2026/11/00001") && lt.includes("(Draft)") && lt.includes("SO/2026/11/00001"), "daftar: nomor, draft, nomor pesanan");
  ok(["Pelanggan", "Pesanan", "Nominal", "Sisa belum dipakai"].every(x => lt.includes(x)) && !lt.includes("Pemasok"), "judul kolom uang muka penjualan");
  ok(nums(await p.locator(".row", { hasText: "UM/2026/11/00001" }).innerText()).filter(x => x === "100000").length === 2, "posted: nominal dan sisa belum dipakai tampil");
  ok((await log()).some(x => x.startsWith("sales-down-payments?")) && (await log()).some(x => x === "bank-accounts") && !(await log()).some(x => /purchase/.test(x)), "memanggil sales-down-payments dan bank-accounts, tanpa endpoint pembelian");

  /* ===== Uang Muka: form ===== */
  console.log("Uang Muka: form");
  await p.click("#ad"); await p.waitForSelector("[data-f=contact_id]");
  ok((await cnt(p, "[data-f=rekening_penerimaan_id] option")) === 2, "pemilih rekening hanya memuat rekening aktif");
  ok((await cnt(p, "[data-f=sales_order_id] option")) === 1, "pesanan kosong sebelum pelanggan dipilih");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Pelanggan wajib dipilih") && !(await posts()).some(x => x.startsWith("POST sales-down-payments")), "pelanggan kosong ditolak di klien");
  await p.selectOption("[data-f=contact_id]", "10"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Rekening penerimaan wajib dipilih"), "rekening kosong ditolak di klien");
  await p.selectOption("[data-f=rekening_penerimaan_id]", "1"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Nominal harus lebih dari 0"), "nominal kosong ditolak di klien");
  ok((await cnt(p, "[data-f=sales_order_id] option")) === 2 && (await p.locator("[data-f=sales_order_id]").innerText()).includes("SO/2026/11/00001"), "pesanan dibatasi pelanggan terpilih (Open/Partial)");
  await p.selectOption("[data-f=sales_order_id]", "1"); await p.selectOption("[data-f=contact_id]", "11");
  ok((await p.inputValue("[data-f=sales_order_id]")) === "" && (await p.locator("[data-f=sales_order_id]").innerText()).includes("SO/2026/11/00002") && !(await p.locator("[data-f=sales_order_id]").innerText()).includes("00001"), "ganti pelanggan mengosongkan pesanan dan memuat pesanan pelanggan baru");
  await p.selectOption("[data-f=contact_id]", "10"); await p.selectOption("[data-f=sales_order_id]", "1"); await p.selectOption("[data-f=rekening_penerimaan_id]", "1");
  await p.fill("[data-f=nominal]", "500000"); await p.fill("[data-f=memo]", "DP 75%"); await p.fill("[data-f=tanggal]", "2026-11-20");
  await p.click("#sv"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Uang muka Draft"), null, { timeout: 4000 });
  pc = await lastPost(/^POST sales-down-payments /); pb = bodyOf(pc);
  ok(pb.contact_id === 10 && pb.rekening_penerimaan_id === 1 && pb.sales_order_id === 1 && pb.nominal === "500000" && pb.memo === "DP 75%" && pb.tanggal === "2026-11-20", "payload: contact_id, rekening_penerimaan_id, sales_order_id, nominal, memo, tanggal");
  ok(!("version" in pb) && !("rekening_pembayaran_id" in pb) && !("purchase_order_id" in pb), "tanpa version saat baru; tanpa nama field pembelian");
  ok((await text(p, "#pg")).includes("Uang muka Draft"), "setelah simpan: draft tanpa nomor");
  await shot(p, "uangmuka_form");
  await p.fill("[data-f=nominal]", "800000"); await p.click("#sv"); await sleep(250);
  ok((await text(p, "#me")).includes("melebihi total pesanan") && (await cnt(p, "#po")) === 1, "galat server (melebihi total pesanan) tampil di form, draft tetap ada");
  await p.fill("[data-f=nominal]", "500000"); await p.click("#sv"); await sleep(250);
  pb = bodyOf(await lastPost(/^PUT sales-down-payments\/3/));
  ok(pb.version === 1 && pb.nominal === "500000", "ubah draft: PUT dengan version");
  await p.click("#po"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("UM/2026/11/00002"), null, { timeout: 4000 });
  ok((await posts()).some(x => x.startsWith("POST documents/sales_down_payment/3/post")), "posting lewat /documents/sales_down_payment/{id}/post");
  ok((await text(p, "#pg")).includes("Sisa belum dipakai") && nums(await p.locator("input[disabled]").evaluateAll(els => els.map(e => e.value).join(" "))).includes("500000"), "posted: sisa belum dipakai tampil");
  ok((await cnt(p, "#sv")) + (await cnt(p, "#po")) + (await cnt(p, "#dl")) === 0 && (await cnt(p, "#vd")) === 1 && (await p.locator("[data-f=nominal]").isDisabled()), "posted: terkunci, Void ada");
  await p.click("#vd"); await p.waitForSelector("#rs"); await p.fill("#rs", "salah nominal"); await p.click("#ok");
  await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Dibatalkan: salah nominal"), null, { timeout: 4000 });
  ok(bodyOf(await lastPost(/documents\/sales_down_payment\/3\/void/)).alasan === "salah nominal", "void mengirim alasan ke /documents/sales_down_payment/{id}/void");

  /* ===== Uang Muka: draft lama, hapus, rekening nonaktif, hak akses ===== */
  console.log("Uang Muka: draft lama dan hak akses");
  p = await open("Owner", "uang_muka_penjualan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("#dl");
  ok((await p.inputValue("[data-f=nominal]")) === "50000" && (await p.inputValue("[data-f=memo]")) === "dp awal" && (await p.inputValue("[data-f=contact_id]")) === "11", "draft lama dimuat ke form");
  await p.fill("[data-f=nominal]", "60000"); await p.click("#sv"); await sleep(250);
  pb = bodyOf(await lastPost(/^PUT sales-down-payments\/2/));
  ok(pb.version === 1 && pb.nominal === "60000" && pb.sales_order_id === null, "ubah draft: PUT, pesanan kosong dikirim null");
  await p.click("#dl"); await p.click("#ok"); await p.waitForSelector(".row"); await sleep(200);
  ok((await posts()).some(x => x.startsWith("DELETE sales-down-payments/2")) && (await cnt(p, ".row")) === 1, "hapus draft: DELETE, baris hilang dari daftar");
  p = await open("Gudang", "uang_muka_penjualan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "UM/2026/11/00001" }).click(); await p.waitForSelector("[data-f=nominal]");
  ok((await cnt(p, "#vd")) === 0, "tanpa izin void: tombol Void tidak ada");
  p = await open("Viewer", "uang_muka_penjualan"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "Viewer: tanpa tombol baru");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("[data-f=nominal]");
  ok((await p.locator("[data-f=nominal]").isDisabled()) && (await cnt(p, "#sv")) + (await cnt(p, "#po")) + (await cnt(p, "#dl")) === 0, "Viewer: draft terkunci");
  await p.context().close();

  /* ===== layar sempit ===== */
  console.log("Layar sempit");
  for (const slug of ["pengiriman_pesanan", "uang_muka_penjualan"]) {
    p = await open("Owner", slug, { width: 390, height: 800 }); await p.waitForSelector(".row");
    ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "daftar " + slug + " tidak bergulir ke samping di layar sempit");
    await p.click("#ad"); await p.waitForSelector("[data-f=tanggal]");
    if (slug === "pengiriman_pesanan") { await p.selectOption("#pq", "1"); await p.waitForSelector("table.ln"); }
    ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "form " + slug + " tidak bergulir ke samping di layar sempit");
    await shot(p, slug + "_mobile"); await p.context().close();
  }

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
