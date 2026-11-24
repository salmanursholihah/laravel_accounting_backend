/* Uji layar Penawaran Penjualan dan Pesanan Penjualan (Batch B) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru AbstractSalesOrderService, SalesQuotationService, SalesOrderService dan routes_b6.php:
   Draft -> Open (nomor keluar saat Open) -> Partial/Closed/Canceled; hanya Draft yang boleh diubah/dihapus; cancel wajib alasan;
   to-order hanya dari Penawaran Open yang belum kedaluwarsa; Pesanan hasil salinan menutup Penawaran saat Open dan membukanya lagi saat dibatalkan.
   Total, DPP, pajak dihitung "server" (PPN 11%). PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/sorder.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const CUST = [{ contact_id: 10, kode: "C-0001", nama: "CV Sinar <i>Jaya</i>" }, { contact_id: 11, kode: "C-0002", nama: "Toko Makmur" }];
const ITEMS = [{ id: 1, kode: "BRS", nama: "Beras 5kg", unit_id: 1, harga_jual: "60000.0000", is_aktif: true }, { id: 2, kode: "GLA", nama: "Gula 1kg", unit_id: 1, harga_jual: "15000.0000", is_aktif: true }];
const g = (f, a) => ({ fitur: f, aksi: a });
const feat = (f, as) => as.map(a => g(f, a));
const ALL = ["view", "create", "update", "delete"];
const PERMS = {
  Owner: [g("dashboard", "view"), ...feat("penawaran_penjualan", ALL), ...feat("pesanan_penjualan", ALL)],
  Viewer: [g("dashboard", "view"), g("penawaran_penjualan", "view"), g("pesanan_penjualan", "view")],
  Penjual: [g("dashboard", "view"), ...feat("penawaran_penjualan", ALL), g("pesanan_penjualan", "view")],
};
const U = v => Math.round(parseFloat(v) * 10000), S4 = n => String(Math.floor(n / 10000)) + "." + String(n % 10000).padStart(4, "0");
const today = () => { const d = new Date(), z = n => String(n).padStart(2, "0"); return d.getFullYear() + "-" + z(d.getMonth() + 1) + "-" + z(d.getDate()); };
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, PAGE = 100;
const mkLines = ls => ls.map((l, i) => ({ line_no: i + 1, item_id: l.item_id, account_id: null, deskripsi: l.deskripsi || null, qty: l.qty, unit_id: 1, harga: l.harga, diskon_persen: l.diskon_persen || "0.0000", tax_code_id: l.tax_code_id || null, jumlah: "0.0000", warehouse_id: 1, qty_dikirim: l.qty_dikirim, qty_ditagih: l.qty_ditagih, qty_sisa: l.qty_sisa }));
const base = (id, nomor, status, o) => Object.assign({ id, public_id: "p" + id, nomor, status, contact_id: 10, tanggal: "2026-11-10", kode_mata_uang: "IDR", subtotal: "600000.0000", diskon: "0.0000", dpp: "600000.0000", total_pajak: "66000.0000", total: "666000.0000", memo: null, alasan_batal: null, source_type: null, source_id: null, version: 1 }, o);
const fresh = () => ({
  next: { q: 5, o: 3 }, seq: { q: 4, o: 2 },
  q: [
    base(1, "QT/2026/11/00001", "open", { berlaku_sampai: "2099-12-31", lines: mkLines([{ item_id: 1, qty: "10.0000", harga: "60000.0000", tax_code_id: 1 }]) }),
    base(2, null, "draft", { berlaku_sampai: null, memo: "draft awal", lines: mkLines([{ item_id: 2, qty: "3.0000", harga: "15000.0000" }]) }),
    base(3, "QT/2026/11/00002", "open", { berlaku_sampai: "2026-01-31", lines: mkLines([{ item_id: 1, qty: "1.0000", harga: "60000.0000" }]) }),
    base(4, "QT/2026/11/00003", "closed", { berlaku_sampai: null, lines: mkLines([{ item_id: 2, qty: "2.0000", harga: "15000.0000" }]) }),
  ],
  o: [
    base(1, "SO/2026/11/00001", "partial", { tanggal_kirim_diminta: "2026-12-01", payment_term_id: 1, salesperson_id: 5, lines: mkLines([{ item_id: 1, qty: "10.0000", harga: "60000.0000", tax_code_id: 1, qty_dikirim: "4.0000", qty_ditagih: "0.0000", qty_sisa: "6.0000" }]) }),
    base(2, null, "draft", { tanggal_kirim_diminta: "2026-12-01", payment_term_id: 2, salesperson_id: 5, memo: "pesanan draft", lines: mkLines([{ item_id: 2, qty: "4.0000", harga: "15000.0000", qty_dikirim: "0.0000", qty_ditagih: "0.0000", qty_sisa: "4.0000" }]) }),
  ],
});
ST = fresh();

const K = {
  "sales-quotations": { key: "q", pre: "QT", dateKey: "berlaku_sampai", label: "Penawaran", order: false },
  "sales-orders": { key: "o", pre: "SO", dateKey: "tanggal_kirim_diminta", label: "Pesanan", order: true },
};
function calc(b) {
  let sub = 0, tax = 0;
  const lines = (b.lines || []).map(l => {
    const it = ITEMS.find(x => x.id === l.item_id), harga = l.harga != null ? U(l.harga) : (it ? U(it.harga_jual) : 0);
    const net = Math.round(U(l.qty) / 10000 * harga * (1 - (U(l.diskon_persen || "0") / 10000) / 100));
    sub += net; if (l.tax_code_id) tax += Math.round(net * 0.11);
    return { ...l, harga: S4(harga), net };
  });
  const dis = b.diskon ? U(b.diskon) : 0, dpp = sub - dis;
  return { lines, subtotal: S4(sub), diskon: S4(dis), dpp: S4(dpp), total_pajak: S4(tax), total: S4(dpp + tax), totalN: dpp + tax };
}
const present = (d, full, kk) => {
  const o = { id: d.id, public_id: d.public_id, nomor: d.nomor, status: d.status, contact_id: d.contact_id, kode_mata_uang: "IDR", subtotal: d.subtotal, diskon: d.diskon, dpp: d.dpp, total_pajak: d.total_pajak, total: d.total, memo: d.memo, alasan_batal: d.alasan_batal, source_type: d.source_type, source_id: d.source_id, version: d.version, tanggal: d.tanggal };
  o[kk.dateKey] = d[kk.dateKey] || null;
  if (kk.order) { o.payment_term_id = d.payment_term_id || null; o.salesperson_id = d.salesperson_id || null; }
  if (full) o.lines = d.lines.map(l => { const r = { ...l }; if (!kk.order) { delete r.qty_dikirim; delete r.qty_ditagih; delete r.qty_sisa; } return r; });
  return o;
};
function fromBody(b, kk, id, old) {
  const c = calc(b), d = base(id, null, "draft", { contact_id: b.contact_id, tanggal: b.tanggal, memo: b.memo, subtotal: c.subtotal, diskon: c.diskon, dpp: c.dpp, total_pajak: c.total_pajak, total: c.total });
  d[kk.dateKey] = b[kk.dateKey] || null;
  if (kk.order) { d.payment_term_id = b.payment_term_id || 1; d.salesperson_id = b.salesperson_id || (old ? 99 : null); }   // 99 = bukti bahwa salesperson direset ke default pelanggan
  d.lines = mkLines(c.lines.map(l => ({ item_id: l.item_id, deskripsi: l.deskripsi, qty: S4(U(l.qty)), harga: l.harga, diskon_persen: l.diskon_persen, tax_code_id: l.tax_code_id,
    qty_dikirim: kk.order ? "0.0000" : undefined, qty_ditagih: kk.order ? "0.0000" : undefined, qty_sisa: kk.order ? S4(U(l.qty)) : undefined })));
  return d;
}
function rules(b, kk) {
  const e = {}; const m = (k, t) => { e[k] = [t]; };
  if (!b.contact_id) m("contact_id", "The contact id field is required.");
  if (!Array.isArray(b.lines) || !b.lines.length) m("lines", "The lines field is required.");
  else b.lines.forEach((l, i) => { if (!/^\d+(\.\d{1,4})?$/.test(String(l.qty || ""))) m("lines." + i + ".qty", "The lines." + i + ".qty field format is invalid."); });
  if (Object.keys(e).length) return { message: Object.values(e)[0][0], errors: e };
  return null;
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
  const err = (message, code, st = 422) => json({ message, code }, st);
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} });
    case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] });
    case a === "dashboard": return json({ data: { tanggal: "2026-11-19", widgets: {} } });
    case a === "customers": return json({ data: CUST });
    case a === "items": return json({ data: ITEMS });
    case a === "units": return json({ data: [{ id: 1, kode: "pcs", nama: "Pieces" }] });
    case a === "warehouses": return json({ data: [{ id: 1, kode: "GD-1", nama: "Gudang Utama" }] });
    case a === "tax-codes": return json({ data: [{ id: 1, kode: "PPN11", nama: "PPN 11%" }] });
    case a === "payment-terms": return json({ data: [{ id: 1, nama: "Net 30" }, { id: 2, nama: "Tunai" }] });
    case !!(m = a.match(/^sales-quotations\/(\d+)\/to-order$/)): {
      const d = ST.q.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (d.status !== "open") return err("Penawaran berstatus " + d.status + "; hanya Open yang bisa dijadikan pesanan.", "quotation_not_open");
      if (d.berlaku_sampai && d.berlaku_sampai < today()) return err("Penawaran sudah melewati batas berlaku.", "quotation_expired");
      const id = ST.next.o++, so = base(id, null, "draft", { contact_id: d.contact_id, tanggal: today(), memo: d.memo, subtotal: d.subtotal, diskon: d.diskon, dpp: d.dpp, total_pajak: d.total_pajak, total: d.total, tanggal_kirim_diminta: null, payment_term_id: 1, salesperson_id: null, source_type: "sales_quotation", source_id: d.id,
        lines: d.lines.map(l => ({ ...l, qty_dikirim: "0.0000", qty_ditagih: "0.0000", qty_sisa: l.qty })) });
      ST.o.push(so); return json({ data: { sales_order_id: id, status: "draft", total: so.total } }, 201);
    }
    case !!(m = a.match(/^(sales-quotations|sales-orders)$/)): {
      const kk = K[m[1]], list = ST[kk.key];
      if (req.method === "GET") {
        let l = list.slice().sort((x, y) => y.id - x.id); if (q.get("status")) l = l.filter(d => d.status === q.get("status")); if (q.get("before_id")) l = l.filter(d => d.id < +q.get("before_id"));
        const lim = Math.min(+q.get("limit") || 50, PAGE), page = l.slice(0, lim);
        return json({ data: page.map(d => present(d, false, kk)), next_before_id: l.length > lim ? page[page.length - 1].id : null });
      }
      const ve = rules(body, kk); if (ve) return json(ve, 422);
      const c = calc(body); if (c.totalN <= 0) return err("Total " + kk.label + " harus lebih dari 0.", "total_zero");
      if (body[kk.dateKey] && body[kk.dateKey] < body.tanggal) return err(kk.order ? "Tanggal kirim diminta tidak boleh lebih awal dari tanggal pesanan." : "Berlaku sampai tidak boleh lebih awal dari tanggal penawaran.", "date_rule");
      const d = fromBody(body, kk, ST.next[kk.key]++); list.push(d); return json({ data: present(d, true, kk) }, 201);
    }
    case !!(m = a.match(/^(sales-quotations|sales-orders)\/(\d+)$/)): {
      const kk = K[m[1]], list = ST[kk.key], d = list.find(x => x.id === +m[2]); if (!d) return json({ message: "tidak ada" }, 404);
      if (req.method === "GET") return json({ data: present(d, true, kk) });
      if (d.status !== "draft") return err("Dokumen berstatus " + d.status + " tidak bisa diubah/dihapus.", "not_draft");
      if (req.method === "DELETE") { ST[kk.key] = list.filter(x => x !== d); return json(null, 204); }
      if (req.method === "PUT") {
        if (body.version && body.version !== d.version) return err("Dokumen sudah diubah pengguna lain.", "conflict", 409);
        const ve = rules(body, kk); if (ve) return json(ve, 422);
        const n = fromBody(body, kk, d.id, d); n.source_type = d.source_type; n.source_id = d.source_id; Object.assign(d, n, { version: d.version + 1 }); return json({ data: present(d, true, kk) });
      }
      break;
    }
    case !!(m = a.match(/^(sales-quotations|sales-orders)\/(\d+)\/(open|cancel|close)$/)): {
      const kk = K[m[1]], d = ST[kk.key].find(x => x.id === +m[2]); if (!d) return json({ message: "tidak ada" }, 404);
      if (m[3] === "open") {
        if (d.status !== "draft") return err("Dokumen berstatus " + d.status + " tidak bisa dibuka.", "not_draft");
        d.nomor = kk.pre + "/2026/11/" + String(++ST.seq[kk.key]).padStart(5, "0"); d.status = "open";
        if (kk.order && d.source_type === "sales_quotation") { const qd = ST.q.find(x => x.id === d.source_id); if (qd && qd.status === "open") qd.status = "closed"; }
        return json({ data: present(d, true, kk) });
      }
      if (!["open", "partial"].includes(d.status)) return err("Dokumen berstatus " + d.status + " tidak bisa " + (m[3] === "cancel" ? "dibatalkan" : "ditutup") + ".", "not_allowed");
      if (m[3] === "cancel") {
        if (!body.alasan) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
        d.status = "canceled"; d.alasan_batal = body.alasan; d.version++;
        if (kk.order && d.source_type === "sales_quotation") { const qd = ST.q.find(x => x.id === d.source_id); if (qd && qd.status === "closed") qd.status = "open"; }
      } else { d.status = "closed"; d.version++; }
      return json({ data: present(d, true, kk) });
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
    await pgx.goto(base + "/app#/" + (slug || "penawaran_penjualan"));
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

  /* ===== Penawaran: daftar ===== */
  console.log("Penawaran: daftar");
  let p = await open("Owner", "penawaran_penjualan");
  await p.waitForSelector(".row");
  let lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 4, "daftar memuat empat penawaran");
  ok(lt.includes("QT/2026/11/00001") && lt.includes("(Draft)"), "nomor tampil, draft bertanda (Draft)");
  ok(lt.includes("Pelanggan") && lt.includes("Berlaku sampai") && !lt.includes("Pemasok") && !lt.includes("Diharapkan"), "judul kolom memakai istilah penjualan");
  ok(lt.includes("CV Sinar <i>Jaya</i>") && (await cnt(p, ".row i")) === 0, "nama pelanggan di-escape (tidak menjadi HTML)");
  ok(lt.includes("Ditutup") && !lt.includes("Selesai"), "penawaran closed berlabel Ditutup");
  ok(!(await p.locator("#fs option").allInnerTexts()).includes("Sebagian"), "filter status penawaran tanpa Sebagian");
  ok((await log()).some(x => x.startsWith("sales-quotations?")) && !(await log()).some(x => x.startsWith("sales-orders")), "memanggil sales-quotations saja");
  ok((await log()).some(x => x.startsWith("customers?")), "memuat daftar pelanggan");
  await p.selectOption("#fs", "draft"); await sleep(200);
  ok((await cnt(p, ".row")) === 1 && (await log()).some(x => /sales-quotations\?.*status=draft/.test(x)), "filter status draft dikirim ke server");
  await p.selectOption("#fs", ""); await sleep(150);
  await get("/__page?n=2"); await p.selectOption("#fs", ""); await p.click("#fs"); await p.selectOption("#fs", "open"); await sleep(150); await p.selectOption("#fs", ""); await sleep(250);
  ok((await cnt(p, ".row")) === 2 && (await cnt(p, "#more")) === 1, "halaman terbatas: tombol Muat lainnya muncul");
  await p.click("#more"); await sleep(250);
  ok((await cnt(p, ".row")) === 4 && (await log()).some(x => /before_id=3/.test(x)), "Muat lainnya memakai before_id");

  /* ===== Penawaran: form baru, validasi, simpan, buka ===== */
  console.log("Penawaran: form baru");
  await p.goto(base + "/app#/penawaran_penjualan"); p = await open("Owner", "penawaran_penjualan"); await p.waitForSelector(".row");
  await p.click("#ad"); await p.waitForSelector("[data-f=contact_id]");
  let pt = await text(p, "#pg");
  ok(pt.includes("Tanggal penawaran") && pt.includes("Berlaku sampai") && pt.includes("Pelanggan *") && !pt.includes("Syarat pembayaran"), "label form penawaran (tanpa syarat pembayaran)");
  ok((await cnt(p, "[data-f=contact_id] option")) === 3, "pemilih pelanggan memuat daftar pelanggan");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Pelanggan wajib dipilih") && !(await posts()).some(x => x.startsWith("POST sales-quotations")), "pelanggan kosong ditolak di klien, tanpa panggilan server");
  await p.selectOption("[data-f=contact_id]", "10");
  await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Baris 1: barang atau jasa wajib dipilih"), "baris tanpa barang ditolak");
  await p.selectOption('[data-l="0:item_id"]', "1");
  ok((await p.inputValue('[data-l="0:harga"]')) === "60000" && (await text(p, "#un0")) === "pcs", "memilih barang mengisi harga jual dan satuan");
  await p.fill('[data-l="0:qty"]', "0"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("qty harus lebih dari 0"), "qty 0 ditolak");
  await p.fill('[data-l="0:qty"]', "2"); await p.fill('[data-l="0:diskon_persen"]', "10");
  ok(nums(await text(p, "#es0")).join("") === "108000" && nums(await text(p, "#est")).join("") === "108000", "perkiraan baris dan dokumen: 2 x 60.000 - 10% = 108.000");
  await p.fill("[data-f=tanggal]", "2026-11-20"); await p.fill("[data-f=tgl2]", "2026-11-10"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("tidak boleh lebih awal"), "berlaku sampai < tanggal ditolak");
  await p.fill("[data-f=tgl2]", "2099-12-31"); await p.selectOption('[data-l="0:tax_code_id"]', "1"); await p.fill("[data-f=memo]", "tawaran Nov");
  await p.click("#al"); await p.selectOption('[data-l="1:item_id"]', "2"); await p.fill('[data-l="1:qty"]', "4");
  ok((await cnt(p, "[data-rm]")) === 2, "tambah baris memunculkan tombol hapus baris");
  await p.click("#sv"); await p.waitForSelector("#op", { timeout: 4000 });
  let pc = await lastPost(/^POST sales-quotations /), pb = bodyOf(pc);
  ok(pb.contact_id === 10 && pb.tanggal === "2026-11-20" && pb.berlaku_sampai === "2099-12-31" && pb.memo === "tawaran Nov", "payload header: contact_id int, tanggal, berlaku_sampai, memo");
  ok(pb.lines.length === 2 && pb.lines[0].item_id === 1 && pb.lines[0].qty === "2" && pb.lines[0].harga === "60000" && pb.lines[0].diskon_persen === "10" && pb.lines[0].tax_code_id === 1 && pb.lines[0].unit_id === null, "payload baris: item_id, qty, harga, diskon_persen, tax_code_id (string 4 desimal maks)");
  ok(!("payment_term_id" in pb) && !("salesperson_id" in pb) && !("version" in pb), "penawaran tidak mengirim payment_term_id, salesperson_id, atau version saat baru");
  ok((await text(p, "#pg")).includes("Penawaran Draft") && !(await text(p, ".hd")).includes("QT/"), "setelah simpan: draft tanpa nomor");
  ok(nums(await text(p, "#pg")).includes("108000") && (await text(p, "#pg")).includes("Total"), "total hasil server tampil setelah simpan");
  await shot(p, "penawaran_form");
  await p.click("#op"); await p.waitForSelector("#cs", { timeout: 4000 });
  ok((await posts()).filter(x => x.startsWith("POST sales-quotations/") && x.includes("/open")).length === 1 && !(await posts()).filter(x => /^PUT/.test(x)).length, "buka dokumen: tanpa PUT bila tidak ada perubahan, satu POST /open");
  ok((await text(p, "#pg")).includes("QT/2026/11/00005"), "nomor dari server tampil setelah Open");
  ok((await cnt(p, "#sv")) + (await cnt(p, "#op")) + (await cnt(p, "#dl")) === 0 && (await cnt(p, "#to")) === 1 && (await cnt(p, "#cn")) === 1, "Open: tombol simpan/buka/hapus hilang; Jadikan Pesanan dan Batalkan ada");
  ok((await p.locator("[data-f=memo]").isDisabled()) && (await p.locator('[data-l="0:qty"]').isDisabled()), "isian terkunci setelah Open");
  ok(!(await text(p, "#pg")).includes("Dikirim"), "penawaran tidak punya kolom Dikirim/Sisa");

  /* ===== Penawaran: Jadikan Pesanan ===== */
  console.log("Jadikan Pesanan");
  await p.click("#to"); await p.waitForSelector("#op", { timeout: 4000 });
  ok((await posts()).some(x => /^POST sales-quotations\/\d+\/to-order/.test(x)), "POST /sales-quotations/{id}/to-order");
  ok(p.url().endsWith("#/pesanan_penjualan"), "berpindah ke layar Pesanan Penjualan");
  pt = await text(p, "#pg");
  ok(pt.includes("Pesanan Draft") && pt.includes("Disalin dari Penawaran") && (await text(p, "#sq")) === "QT/2026/11/00005", "pesanan draft terbuka, menampilkan nomor penawaran asal");
  ok((await p.inputValue('[data-l="0:item_id"]')) === "1" && (await cnt(p, "[data-rm]")) === 2, "baris disalin dari penawaran");
  await p.click("#op"); await p.waitForSelector("#cs", { timeout: 4000 });
  ok((await text(p, "#pg")).includes("SO/2026/11/00003"), "pesanan dibuka, nomor SO dari server");
  ok((await get("/__state")).q.find(x => x.nomor === "QT/2026/11/00005").status === "closed", "server: penawaran asal otomatis Closed saat pesanan dibuka");
  await p.click("#cn"); await p.waitForSelector("#rs");
  ok((await p.locator("#ok").isDisabled()), "dialog batal: tombol nonaktif sampai alasan diisi");
  await p.fill("#rs", "pelanggan mundur"); await p.click("#ok"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Dibatalkan: pelanggan mundur"), null, { timeout: 4000 });
  ok(bodyOf(await lastPost(/\/cancel/)).alasan === "pelanggan mundur", "cancel mengirim alasan");
  ok((await get("/__state")).q.find(x => x.nomor === "QT/2026/11/00005").status === "open", "server: penawaran kembali Open saat pesanan dibatalkan");
  ok((await cnt(p, "#cn")) + (await cnt(p, "#cs")) === 0, "pesanan Canceled: tidak ada tombol aksi");

  /* ===== Penawaran kedaluwarsa dan Tutup manual ===== */
  console.log("Penawaran kedaluwarsa, tutup, hapus draft");
  p = await open("Owner", "penawaran_penjualan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "QT/2026/11/00002" }).click(); await p.waitForSelector("#cn");
  ok((await text(p, "#pg")).includes("melewati batas berlaku") && (await cnt(p, "#to")) === 0, "penawaran kedaluwarsa: peringatan, tanpa tombol Jadikan Pesanan");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "QT/2026/11/00001" }).click(); await p.waitForSelector("#cs");
  await p.click("#cs"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Ditutup"), null, { timeout: 4000 });
  ok((await posts()).some(x => /^POST sales-quotations\/1\/close/.test(x)) && (await cnt(p, "#cs")) === 0, "Tutup penawaran: POST /close, tombol aksi hilang");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("#dl");
  ok((await p.inputValue("[data-f=memo]")) === "draft awal" && (await p.inputValue('[data-l="0:qty"]')) === "3", "draft lama dimuat ke form (memo, qty)");
  await p.fill("[data-f=memo]", "diubah"); await p.click("#sv"); await sleep(250);
  pc = await lastPost(/^PUT sales-quotations\/2/); pb = pc ? bodyOf(pc) : {};
  ok(pc && pb.version === 1 && pb.memo === "diubah", "ubah draft: PUT dengan version");
  await p.click("#dl"); await p.click("#ok"); await p.waitForSelector(".row"); await sleep(200);
  ok((await posts()).some(x => x.startsWith("DELETE sales-quotations/2")) && (await cnt(p, ".row")) === 3, "hapus draft: DELETE, baris hilang dari daftar");

  /* ===== galat server ===== */
  console.log("Galat server");
  p = await open("Owner", "penawaran_penjualan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "QT/2026/11/00001" }).click(); await p.waitForSelector("#to");
  await get("/__fail?p=" + encodeURIComponent("sales-quotations/1/to-order") + "&code=422&msg=" + encodeURIComponent("Penawaran sudah melewati batas berlaku."));
  await p.click("#to"); await sleep(250);
  ok((await text(p, "#me")).includes("melewati batas berlaku") && p.url().endsWith("#/penawaran_penjualan"), "galat to-order tampil di form, tetap di layar penawaran");

  /* ===== Pesanan ===== */
  console.log("Pesanan: daftar dan form");
  p = await open("Owner", "pesanan_penjualan"); await p.waitForSelector(".row");
  lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 2 && lt.includes("Tanggal kirim diminta") && lt.includes("Sebagian") && lt.includes("SO/2026/11/00001"), "daftar pesanan: kolom kirim diminta, status Sebagian");
  ok((await p.locator("#fs option").allInnerTexts()).includes("Sebagian") && (await log()).some(x => x.startsWith("sales-orders?")) && !(await log()).some(x => x.startsWith("sales-quotations")), "filter Sebagian ada; hanya memanggil sales-orders");
  ok((await log()).some(x => x.startsWith("payment-terms")), "pesanan memuat syarat pembayaran");
  await p.locator(".row", { hasText: "SO/2026/11/00001" }).click(); await p.waitForSelector("#cs");
  pt = await text(p, "#pg");
  ok(pt.includes("Dikirim") && pt.includes("Ditagih") && pt.includes("Sisa"), "pesanan terbuka menampilkan kolom Dikirim, Ditagih, Sisa");
  const cells = (await p.locator("table.ln tbody tr").first().locator("td.num").allInnerTexts()).map(t => t.trim());
  ok(cells.includes("4") && cells.includes("0") && cells.includes("6"), "qty dikirim 4, ditagih 0, sisa 6 dari server");
  ok((await cnt(p, "#to")) === 0 && (await cnt(p, "#cn")) === 1 && (await cnt(p, "#cs")) === 1, "pesanan Sebagian: Tutup dan Batalkan, tanpa Jadikan Pesanan");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("#op");
  ok((await p.inputValue("[data-f=payment_term_id]")) === "2" && (await p.inputValue("[data-f=tgl2]")) === "2026-12-01", "draft pesanan memuat syarat pembayaran dan tanggal kirim diminta");
  ok((await text(p, "#pg")).includes("Syarat pembayaran") && !(await text(p, "#pg")).includes("Disalin dari Penawaran"), "form pesanan: ada syarat pembayaran, bukan hasil salinan");
  await p.fill("[data-f=memo]", "ubah memo"); await p.click("#sv"); await sleep(250);
  pb = bodyOf(await lastPost(/^PUT sales-orders\/2/));
  ok(pb.salesperson_id === 5 && pb.payment_term_id === 2 && pb.tanggal_kirim_diminta === "2026-12-01" && pb.version === 1, "ubah draft pesanan: salesperson_id dipertahankan, termin, kirim diminta, version");
  ok(!(await get("/__state")).o.some(x => x.salesperson_id === 99), "server: salesperson tidak direset ke default pelanggan");
  await p.fill("[data-f=tgl2]", "2026-11-01"); await p.click("#sv"); await sleep(150);
  ok((await text(p, "#me")).includes("Tanggal kirim diminta tidak boleh lebih awal"), "tanggal kirim diminta < tanggal pesanan ditolak di klien");
  await p.fill("[data-f=tgl2]", "2026-12-15"); await p.click("#op"); await p.waitForSelector("#cs", { timeout: 4000 });
  ok(bodyOf(await lastPost(/^PUT sales-orders\/2/)).tanggal_kirim_diminta === "2026-12-15" && (await text(p, "#pg")).includes("SO/2026/11/00003"), "Buka Pesanan menyimpan perubahan lalu POST /open");
  await p.click("#cs"); await p.waitForFunction(() => document.querySelector("#pg").innerText.includes("Selesai"), null, { timeout: 4000 });
  ok((await posts()).some(x => /^POST sales-orders\/2\/close/.test(x)), "Tutup pesanan: POST /close, status Selesai");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.click("#ad"); await p.waitForSelector("[data-f=contact_id]");
  await p.selectOption("[data-f=contact_id]", "11"); await p.selectOption('[data-l="0:item_id"]', "2"); await p.fill('[data-l="0:qty"]', "5"); await p.selectOption("[data-f=payment_term_id]", "1"); await p.fill("[data-f=tgl2]", "2099-01-01");
  await p.click("#sv"); await p.waitForSelector("#op", { timeout: 4000 });
  pb = bodyOf(await lastPost(/^POST sales-orders /));
  ok(pb.contact_id === 11 && pb.payment_term_id === 1 && pb.tanggal_kirim_diminta === "2099-01-01" && !("salesperson_id" in pb) && !("berlaku_sampai" in pb), "pesanan baru: termin dan tanggal kirim diminta terkirim; tanpa salesperson_id dan berlaku_sampai");
  await get("/__fail?p=" + encodeURIComponent("sales-orders/3/open") + "&code=422&msg=" + encodeURIComponent("Periode 2026-11 sudah ditutup."));
  await p.click("#op"); await sleep(250);
  ok((await text(p, "#me")).includes("Periode 2026-11 sudah ditutup") && (await cnt(p, "#op")) === 1, "galat Open dari server tampil dan draft tetap bisa dicoba lagi");

  /* ===== hak akses ===== */
  console.log("Hak akses");
  p = await open("Viewer", "pesanan_penjualan"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "Viewer: tanpa tombol baru");
  await p.locator(".row", { hasText: "(Draft)" }).click(); await p.waitForSelector("[data-f=memo]");
  ok((await p.locator("[data-f=memo]").isDisabled()) && (await cnt(p, "#sv")) + (await cnt(p, "#op")) + (await cnt(p, "#dl")) === 0, "Viewer: draft terkunci, tanpa simpan/buka/hapus");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "SO/2026/11/00001" }).click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#cs")) + (await cnt(p, "#cn")) === 0, "Viewer: pesanan Sebagian tanpa Tutup/Batalkan");
  p = await open("Penjual", "penawaran_penjualan"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "QT/2026/11/00001" }).click(); await p.waitForSelector("#cs");
  ok((await cnt(p, "#to")) === 0 && (await cnt(p, "#cn")) === 1, "Penjual tanpa izin buat pesanan: tombol Jadikan Pesanan tidak ada");
  p = await open("Viewer", "pesanan_penjualan");
  p = await open("Viewer", "penawaran_penjualan"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "Viewer penawaran: tanpa tombol baru");
  await p.context().close();

  /* ===== layar sempit ===== */
  console.log("Layar sempit");
  p = await open("Owner", "penawaran_penjualan", { width: 390, height: 800 }); await p.waitForSelector(".row");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "daftar tidak bergulir ke samping di layar sempit");
  await p.click("#ad"); await p.waitForSelector("[data-f=contact_id]");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "form tidak bergulir ke samping di layar sempit");
  await shot(p, "penawaran_mobile");
  await p.context().close();

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
