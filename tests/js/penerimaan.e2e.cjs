/* Uji layar Penerimaan Penjualan (langkah 4j) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru SalesReceiptService/SalesReceiptPostingHandler: faktur terbuka urut jatuh tempo, saran alokasi (ALG-06),
   alokasi manual harus sama dengan nominal, kelebihan nominal ditolak saat posting, void mengembalikan sisa tagihan.
   Juga memeriksa Pembayaran Pembelian (mesin yang sama) tidak berubah perilakunya. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/penerimaan.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const BANKS = [{ id: 1, nama_bank: "BCA", kode_akun: "1-1120", nama_akun: "Bank BCA", is_aktif: true }, { id: 2, nama_bank: "Mandiri", kode_akun: "1-1130", nama_akun: "Bank Mandiri", is_aktif: false }];
const CUST = [{ contact_id: 10, kode: "C-0001", nama: "CV Sinar <i>Jaya</i>" }, { contact_id: 11, kode: "C-0002", nama: "Toko Kosong" }];
const SUPP = [{ contact_id: 20, kode: "S-0001", nama: "PT Pemasok Jaya" }];
const g = (f, a) => ({ fitur: f, aksi: a });
const feat = (f, as) => as.map(a => g(f, a));
const PERMS = {
  Owner: [g("dashboard", "view"), ...feat("penerimaan_penjualan", ["view", "create", "update", "delete", "post", "void"]), ...feat("pembayaran_pembelian", ["view", "create", "update", "delete", "post", "void"])],
  Kasir: [g("dashboard", "view"), ...feat("penerimaan_penjualan", ["view", "create", "update", "post"])],
  Viewer: [g("dashboard", "view"), g("penerimaan_penjualan", "view")],
};
const U = v => Math.round(parseFloat(v) * 10000), S4 = n => String(Math.floor(n / 10000)) + "." + String(n % 10000).padStart(4, "0");
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {};
const fresh = () => ({
  next: 3, seq: 1,
  inv: [   // urutan id (C, B, A) berbeda dari urutan jatuh tempo (C, A, B)
    { id: 1, nomor: "INV/2026/03/00001", tanggal: "2026-03-01", jatuh_tempo: "2026-03-01", total: 55500000000, sisa: 55500000000 },
    { id: 2, nomor: "INV/2026/03/00002", tanggal: "2026-03-05", jatuh_tempo: "2026-04-04", total: 22200000000, sisa: 22200000000 },
    { id: 3, nomor: "INV/2026/03/00003", tanggal: "2026-03-10", jatuh_tempo: "2026-03-17", total: 111000000000, sisa: 111000000000 },
  ],
  docs: [
    { id: 1, nomor: "RC/2026/03/00001", tanggal: "2026-03-18", status: "posted", contact_id: 10, rekening_id: 1, nominal: 10000000000, memo: null, version: 1, alasan_void: null, journal_id: 5, alokasi: [{ sales_invoice_id: 1, nominal: 10000000000 }] },
    { id: 2, nomor: null, tanggal: "2026-03-19", status: "draft", contact_id: 10, rekening_id: 1, nominal: 5000000000, memo: "uang muka?", version: 1, alasan_void: null, journal_id: null, alokasi: [] },
  ],
});
ST = fresh(); ST.inv[0].sisa -= 10000000000;
const due = i => i.jatuh_tempo || i.tanggal;
const openFor = (tgl) => ST.inv.filter(i => i.sisa > 0 && (!tgl || i.tanggal <= tgl)).sort((a, b) => due(a).localeCompare(due(b)) || a.tanggal.localeCompare(b.tanggal) || a.id - b.id);
const auto = (nom, rows) => { let left = nom; const al = []; for (const r of rows) { if (left <= 0) break; const n = Math.min(left, r.sisa); al.push({ invoice_id: r.id, nominal: S4(n) }); left -= n; } return { al, left }; };
const pres = d => ({ id: d.id, public_id: "p" + d.id, nomor: d.nomor, tanggal: d.tanggal, status: d.status, contact_id: d.contact_id, rekening_id: d.rekening_id, nominal: S4(d.nominal), memo: d.memo, journal_id: d.journal_id, version: d.version, alasan_void: d.alasan_void, alokasi: d.alokasi.map(a => ({ sales_invoice_id: a.sales_invoice_id, nominal: S4(a.nominal) })) });
const fromBody = (b, id) => ({ id, nomor: null, tanggal: b.tanggal, status: "draft", contact_id: b.contact_id, rekening_id: b.rekening_id, nominal: U(b.nominal), memo: b.memo, version: 1, alasan_void: null, journal_id: null,
  alokasi: (b.allocations || []).map(a => ({ sales_invoice_id: a.sales_invoice_id, nominal: U(a.nominal) })) });

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; ST = fresh(); ST.inv[0].sisa -= 10000000000; return json({}); }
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
    case a === "bank-accounts": return json({ data: { as_of: "2026-11-19", rekening: BANKS, total: "0.0000" } });
    case a === "customers": return json({ data: CUST });
    case a === "suppliers": return json({ data: SUPP });
    case a === "sales-receipts/open-invoices": {
      const rows = openFor(q.get("tanggal")).filter(() => +q.get("contact_id") === 10);
      const out = { faktur: rows.map(i => ({ id: i.id, nomor: i.nomor, tanggal: i.tanggal, jatuh_tempo: due(i), total: S4(i.total), sisa: S4(i.sisa) })), total_sisa: S4(rows.reduce((s, r) => s + r.sisa, 0)) };
      if (q.get("nominal")) { const r = auto(U(q.get("nominal")), rows); out.saran_alokasi = r.al; out.belum_teralokasi = S4(r.left); }
      return json({ data: out });
    }
    case a === "sales-receipts" && req.method === "GET": {
      let l = ST.docs.slice().reverse(); if (q.get("status")) l = l.filter(d => d.status === q.get("status")); if (q.get("q")) l = l.filter(d => (d.nomor || "").startsWith(q.get("q")));
      return json({ data: l.map(pres), next_before_id: null });
    }
    case a === "sales-receipts" && req.method === "POST": { const d = fromBody(body, ST.next++); ST.docs.push(d); return json({ data: pres(d) }, 201); }
    case !!(m = a.match(/^sales-receipts\/(\d+)$/)): {
      const d = ST.docs.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (req.method === "GET") return json({ data: pres(d) });
      if (req.method === "PUT") { if (d.status !== "draft") return err("Dokumen tidak bisa diubah.", "not_draft"); Object.assign(d, fromBody(body, d.id), { version: d.version + 1 }); return json({ data: pres(d) }); }
      if (req.method === "DELETE") { if (d.status !== "draft") return err("Dokumen tidak bisa dihapus.", "not_draft"); ST.docs = ST.docs.filter(x => x !== d); return json(null, 204); }
      break;
    }
    case !!(m = a.match(/^sales-invoices\/(\d+)$/)): { const i = ST.inv.find(x => x.id === +m[1]); return i ? json({ data: { id: i.id, nomor: i.nomor } }) : json({ message: "tidak ada" }, 404); }
    case !!(m = a.match(/^documents\/sales_receipt\/(\d+)\/(post|void)$/)): {
      const d = ST.docs.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (m[2] === "post") {
        if (d.status !== "draft") return err("Hanya draft yang bisa diposting.", "not_draft");
        const rows = openFor(d.tanggal); let fin;
        if (d.alokasi.length) {
          if (d.alokasi.reduce((s, x) => s + x.nominal, 0) !== d.nominal) return err("Jumlah alokasi harus sama dengan nominal.", "allocation_invalid");
          fin = d.alokasi.map(x => ({ invoice_id: x.sales_invoice_id, nominal: x.nominal }));
          for (const x of fin) { const r = rows.find(y => y.id === x.invoice_id); if (!r || x.nominal > r.sisa) return err("Alokasi melebihi sisa tagihan.", "allocation_invalid"); }
        } else {
          let left = d.nominal; fin = []; for (const r of rows) { if (left <= 0) break; const n = Math.min(left, r.sisa); fin.push({ invoice_id: r.id, nominal: n }); left -= n; }
          if (left > 0) return err(`Nominal melebihi total sisa tagihan pelanggan (kelebihan ${S4(left)}). Kurangi nominal; kelebihan terima sebagai uang muka belum didukung.`, "posting_rule");
        }
        fin.forEach(x => { ST.inv.find(i => i.id === x.invoice_id).sisa -= x.nominal; });
        d.alokasi = fin.map(x => ({ sales_invoice_id: x.invoice_id, nominal: x.nominal })); d.status = "posted"; d.nomor = "RC/2026/03/" + String(++ST.seq).padStart(5, "0"); d.journal_id = 90 + d.id;
        return json({ data: { doc_type: "sales_receipt", id: d.id, nomor: d.nomor, status: "posted" } });
      }
      if (!body.alasan) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
      if (d.status !== "posted") return err("Hanya dokumen terposting yang bisa di-void.", "not_posted");
      d.alokasi.forEach(x => { ST.inv.find(i => i.id === x.sales_invoice_id).sisa += x.nominal; }); d.status = "void"; d.alasan_void = body.alasan;
      return json({ data: { doc_type: "sales_receipt", id: d.id, status: "void" } });
    }
    case a === "purchase-payments" && req.method === "GET": return json({ data: [{ id: 51, nomor: "PY/2026/03/00001", tanggal: "2026-03-20", status: "posted", contact_id: 20, rekening_id: 1, nominal: "1000.0000" }], next_before_id: null });
    case a === "purchase-payments/open-invoices": return json({ data: { faktur: [{ id: 7, nomor: "PI/00007", no_faktur_pemasok: "S-77", tanggal: "2026-03-01", jatuh_tempo: "2026-03-31", total: "5000.0000", sisa: "5000.0000" }], total_sisa: "5000.0000", ...(q.get("nominal") ? { saran_alokasi: [{ invoice_id: 7, nominal: S4(U(q.get("nominal"))) }], belum_teralokasi: "0.0000" } : {}) } });
    case a === "purchase-payments" && req.method === "POST": return json({ data: { id: 60, nomor: null, tanggal: body.tanggal, status: "draft", contact_id: body.contact_id, rekening_id: body.rekening_id, nominal: body.nominal, memo: null, version: 1, alokasi: (body.allocations || []).map(x => ({ purchase_invoice_id: x.purchase_invoice_id, nominal: x.nominal })) } }, 201);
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
    await pgx.goto(base + "/app#/" + (slug || "penerimaan_penjualan"));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();
  const nums = t => (t.match(/\d[\d.,]*/g) || []).map(x => x.replace(/[.,]/g, ""));

  /* ===== daftar ===== */
  console.log("Daftar");
  let p = await open("Owner");
  await p.waitForSelector(".row");
  const lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 2, "daftar memuat dua penerimaan");
  ok(lt.includes("RC/2026/03/00001") && lt.includes("(Draft)"), "nomor tampil, draft bertanda (Draft)");
  ok(lt.includes("Pelanggan") && lt.includes("Rekening penerimaan") && !lt.includes("Pemasok"), "judul kolom memakai istilah penjualan");
  ok(lt.includes("CV Sinar <i>Jaya</i>") && (await cnt(p, ".row i")) === 0, "nama pelanggan di-escape (tidak menjadi HTML)");
  ok(lt.includes("1-1120 - Bank BCA"), "rekening tampil dengan kode akun");
  ok((await log()).some(x => x.startsWith("sales-receipts?")) && !(await log()).some(x => x.includes("purchase-payments")), "memanggil endpoint sales-receipts, bukan purchase-payments");
  await p.selectOption("#fs", "draft"); await sleep(150);
  ok((await cnt(p, ".row")) === 1 && (await text(p, ".row")).includes("(Draft)"), "filter status draft");
  await p.selectOption("#fs", ""); await sleep(150);

  /* ===== form baru, saran alokasi otomatis, jurnal ===== */
  console.log("Form baru dan alokasi otomatis");
  await p.click("#ad"); await p.waitForSelector("#pc");
  ok((await text(p, ".hd")).includes("Penerimaan") && (await text(p, "#pg")).includes("Rekening penerimaan") && (await text(p, "#pg")).includes("Nominal diterima"), "label form: Rekening penerimaan, Nominal diterima");
  ok((await cnt(p, '[data-f=contact_id] option')) === 3, "pemilih pelanggan memuat daftar pelanggan");
  ok((await cnt(p, '[data-f=rekening_id] option')) === 2, "rekening nonaktif tidak ditawarkan");
  ok((await text(p, "#pc")).includes("Pilih pelanggan"), "sebelum memilih pelanggan: ajakan memilih pelanggan");
  await p.selectOption("[data-f=contact_id]", "10"); await p.waitForSelector("#pc table");
  const urut = await p.locator("#pc tbody tr td:first-child").allInnerTexts();
  ok(urut.map(t => t.trim()).join() === "INV/2026/03/00001,INV/2026/03/00003,INV/2026/03/00002", "faktur terbuka urut jatuh tempo (bukan urut id)");
  ok(nums(await p.locator("#pc tbody tr").first().innerText()).includes("4550000"), "sisa faktur pertama = total dikurangi penerimaan terposting (4.550.000)");
  await p.selectOption("[data-f=rekening_id]", "1");
  await p.fill("[data-f=nominal]", "8000000"); await sleep(500);
  const rows = await p.locator("#pc tbody tr").allInnerTexts();
  ok(nums(rows[0]).filter(x => x === "4550000").length >= 2 && nums(rows[1]).includes("3450000") && nums(rows[1]).includes("11100000"), "saran: faktur 1 penuh (4.550.000), faktur 2 (jatuh tempo 17/03) 3.450.000");
  ok(nums(rows[2]).filter(x => x === "2220000").length === 2, "faktur jatuh tempo terakhir tidak disentuh (sisa 2.220.000 = sisa setelah)");
  ok((await log()).some(x => /sales-receipts\/open-invoices\?.*contact_id=10/.test(x) && /nominal=8000000/.test(x)), "saran diminta ke server dengan nominal");
  ok((await text(p, "#jr")).replace(/\s+/g, " ").startsWith("Dr 1-1120 - Bank BCA") && (await text(p, "#jr")).includes("Cr Piutang Usaha") && !(await text(p, "#jr")).includes("Utang Usaha"), "pratinjau jurnal: Dr Kas/Bank, Cr Piutang Usaha");
  ok((await text(p, "#aw")).includes("dihitung final oleh server"), "catatan: alokasi otomatis final dihitung server");
  await shot(p, "penerimaan_form");

  /* ===== simpan & posting ===== */
  console.log("Simpan dan posting");
  await p.fill("[data-f=memo]", "pelunasan Maret");
  await p.click("#po"); await p.waitForSelector("#vd", { timeout: 4000 });
  let ps = await posts();
  const cr = ps.find(x => x.startsWith("POST sales-receipts ")), crb = JSON.parse(cr.slice(cr.indexOf("{")));
  ok(crb.contact_id === 10 && crb.rekening_id === 1 && crb.nominal === "8000000" && crb.memo === "pelunasan Maret" && Array.isArray(crb.allocations) && crb.allocations.length === 0, "mode otomatis: allocations kosong, nama field backend benar");
  ok(ps.some(x => x.startsWith("POST documents/sales_receipt/") && x.includes("/post")), "posting lewat /documents/sales_receipt/{id}/post");
  ok(!ps.some(x => x.includes("purchase")), "tidak ada panggilan purchase");
  ok((await text(p, ".hd")).includes("RC/2026/03/00002") || (await text(p, "#pg")).includes("RC/2026/03/00002"), "nomor hasil posting tampil");
  await p.waitForSelector("#pc table");
  const lk = await text(p, "#pc");
  ok(lk.includes("INV/2026/03/00001") && lk.includes("INV/2026/03/00003") && !lk.includes("Faktur #"), "alokasi tersimpan tampil dengan nomor faktur (bukan #id)");
  ok((await cnt(p, "#sv")) === 0 && (await cnt(p, '[data-f=nominal]:not([disabled])')) === 0, "dokumen terposting terkunci");
  ok((await text(p, "#pc")).includes("Dr 1-1120 - Bank BCA") && (await text(p, "#pc")).includes("Cr Piutang Usaha"), "jurnal dokumen terposting: Dr Bank, Cr Piutang Usaha");
  const st1 = await get("/__state");
  ok(st1.inv[0].sisa === 0 && st1.inv[2].sisa === 76500000000 && st1.inv[1].sisa === 22200000000, "server: faktur terlunasi sesuai urutan jatuh tempo (C lunas, A sebagian, B utuh)");

  /* ===== void ===== */
  console.log("Void");
  await p.click("#vd"); await p.waitForSelector("#ok");
  ok(await p.locator("#ok").isDisabled(), "Void nonaktif tanpa alasan");
  await p.fill("#rs", "salah nominal"); await p.click("#ok"); await sleep(400);
  ps = await posts();
  ok(ps.some(x => x.startsWith("POST documents/sales_receipt/") && x.includes("/void") && x.includes("salah nominal")), "void mengirim alasan ke /documents/sales_receipt/{id}/void");
  ok((await text(p, "#pg")).includes("Dibatalkan: salah nominal"), "tampil status batal dengan alasan");
  const st2 = await get("/__state");
  ok(st2.inv[0].sisa === 45500000000 && st2.inv[2].sisa === 111000000000, "server: sisa tagihan faktur pulih setelah void");
  await p.context().close();

  /* ===== alokasi manual ===== */
  console.log("Alokasi manual");
  p = await open("Owner");
  await p.click("#ad"); await p.waitForSelector("#pc");
  await p.selectOption("[data-f=contact_id]", "10"); await p.waitForSelector("#pc table");
  await p.selectOption("[data-f=rekening_id]", "1"); await p.fill("[data-f=nominal]", "3000000"); await sleep(500);
  await p.selectOption("[data-f=mode]", "man");
  ok((await cnt(p, "[data-n]")) === 3, "mode manual: satu kolom isian per faktur");
  ok((await p.inputValue('[data-n="1"]')) === "3000000", "manual mulai dari saran otomatis");
  await p.fill('[data-n="1"]', "2000000"); await p.fill('[data-n="3"]', "1000000");
  await p.click("#sv"); await sleep(400);
  ps = await posts(); const mb = JSON.parse(ps.find(x => x.startsWith("POST sales-receipts ")).split(" ").slice(2).join(" "));
  ok(mb.allocations.length === 2 && mb.allocations[0].sales_invoice_id === 1 && mb.allocations[1].sales_invoice_id === 3 && !JSON.stringify(mb).includes("purchase_invoice_id"), "payload manual memakai sales_invoice_id");
  await p.waitForSelector("#po"); ok((await cnt(p, "#po")) === 1 && (await cnt(p, "#dl")) === 1, "draft tersimpan: tombol Posting dan Hapus draft muncul");
  /* validasi sisi klien */
  await p.fill('[data-n="1"]', "9000000"); await sleep(100);
  ok((await text(p, "#aw")).includes("melebihi sisa tagihan"), "alokasi melebihi sisa faktur diperingatkan");
  const n0 = (await posts()).length; await p.click("#sv"); await sleep(200);
  ok((await posts()).length === n0 && (await text(p, "#me")).includes("melebihi sisa tagihan"), "simpan diblokir bila alokasi melebihi sisa faktur");
  await p.fill('[data-n="1"]', "500000"); await sleep(100);
  await p.click("#sv"); await sleep(200);
  ok((await posts()).length === n0 && (await text(p, "#me")).includes("harus sama dengan nominal"), "simpan diblokir bila jumlah alokasi != nominal");
  await p.context().close();

  /* ===== kelebihan nominal, galat server ===== */
  console.log("Kelebihan nominal");
  p = await open("Owner");
  await p.click("#ad"); await p.waitForSelector("#pc");
  await p.selectOption("[data-f=contact_id]", "10"); await p.waitForSelector("#pc table");
  await p.selectOption("[data-f=rekening_id]", "1"); await p.fill("[data-f=nominal]", "999000000"); await sleep(500);
  ok((await text(p, "#aw")).includes("Kelebihan") && (await text(p, "#aw")).includes("uang muka"), "peringatan kelebihan terima (uang muka belum didukung)");
  await p.click("#po"); await sleep(500);
  ok((await text(p, "#me")).includes("melebihi total sisa tagihan"), "galat posting dari server tampil di form");
  ok((await cnt(p, "#po")) === 1 && (await cnt(p, "#vd")) === 0, "draft tersimpan; tombol Posting tetap tersedia untuk diulang");
  await p.context().close();
  p = await open("Owner");
  await p.click("#ad"); await p.waitForSelector("#pc");
  await p.selectOption("[data-f=contact_id]", "11"); await sleep(400);
  ok((await text(p, "#pc")).includes("tidak punya faktur terbuka") && (await text(p, "#pc")).includes("Penerimaan tidak bisa diposting"), "pelanggan tanpa faktur terbuka: pesan memakai kata Penerimaan");
  await p.context().close();

  /* ===== buka draft lalu hapus ===== */
  console.log("Draft dan hapus");
  p = await open("Owner"); await p.waitForSelector(".row");
  await p.click(".row:has-text('(Draft)')"); await p.waitForSelector("#dl");
  ok((await p.inputValue("[data-f=nominal]")) === "500000" && (await p.inputValue("[data-f=memo]")) === "uang muka?", "draft dibuka dengan isian dari server");
  await p.waitForSelector("#pc table");
  await p.click("#dl"); await p.waitForSelector("#ok"); await p.click("#ok"); await sleep(400);
  ok((await posts()).some(x => x.startsWith("DELETE sales-receipts/2")) && (await cnt(p, ".row")) === 1, "hapus draft memanggil DELETE dan daftar menyusut");
  await p.context().close();

  /* ===== hak akses ===== */
  console.log("Hak akses");
  p = await open("Viewer"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "hak lihat saja: tanpa tombol Penerimaan baru");
  await p.click(".row:has-text('RC/2026')"); await p.waitForSelector("#pc");
  ok((await cnt(p, "#vd")) === 0 && (await cnt(p, "#sv")) === 0 && (await cnt(p, "#dl")) === 0, "hak lihat saja: tanpa Void/Simpan/Hapus");
  await p.context().close();
  p = await open("Kasir"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 1, "Kasir bisa membuat penerimaan baru");
  await p.click(".row:has-text('RC/2026')"); await p.waitForSelector("#pc");
  ok((await cnt(p, "#vd")) === 0, "Kasir tanpa hak void: tanpa tombol Void");
  await p.context().close();

  /* ===== regresi: Pembayaran Pembelian tetap memakai endpoint dan jurnal pembelian ===== */
  console.log("Regresi Pembayaran Pembelian");
  p = await open("Owner", "pembayaran_pembelian"); await p.waitForSelector(".row");
  const pl = await text(p, ".card.tw");
  ok(pl.includes("Pemasok") && pl.includes("Rekening pembayaran") && pl.includes("PT Pemasok Jaya"), "daftar pembayaran memakai istilah pembelian");
  await p.click("#ad"); await p.waitForSelector("#pc");
  await p.selectOption("[data-f=contact_id]", "20"); await p.waitForSelector("#pc table");
  ok((await text(p, "#pc")).includes("S-77"), "nomor faktur pemasok tetap tampil di tabel faktur terbuka");
  await p.selectOption("[data-f=rekening_id]", "1"); await p.fill("[data-f=nominal]", "3000"); await sleep(500);
  ok((await text(p, "#jr")).replace(/\s+/g, " ").startsWith("Dr Utang Usaha") && (await text(p, "#jr")).includes("Cr 1-1120 - Bank BCA"), "jurnal pembelian: Dr Utang Usaha, Cr Bank");
  await p.selectOption("[data-f=mode]", "man"); await p.click("#sv"); await sleep(400);
  const pb = (await posts()).find(x => x.startsWith("POST purchase-payments "));
  ok(!!pb && pb.includes("purchase_invoice_id") && !pb.includes("sales_invoice_id"), "alokasi manual pembelian tetap memakai purchase_invoice_id");
  await p.context().close();

  /* ===== layar sempit ===== */
  p = await open("Owner", null, { width: 390, height: 800 }); await p.waitForSelector(".row");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "daftar tidak bergulir ke samping di layar sempit");
  await p.click("#ad"); await p.waitForSelector("#pc"); await p.selectOption("[data-f=contact_id]", "10"); await p.waitForSelector("#pc table");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "form tidak bergulir ke samping di layar sempit");
  await shot(p, "penerimaan_mobile");
  await p.context().close();

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
