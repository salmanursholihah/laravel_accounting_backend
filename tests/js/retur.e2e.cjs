/* Uji layar Retur Penjualan dan Retur Pembelian (langkah 5b dan 5d) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru SalesReturnService/PurchaseReturnService: retur merujuk faktur posted, qty dibatasi sisa yang belum diretur
   (retur posted dan menunggu persetujuan), total dari server, posting mengurangi sisa tagihan, void memulihkannya. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/retur.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const g = (f, a) => ({ fitur: f, aksi: a });
const feat = (f, as) => as.map(a => g(f, a));
const ALL = ["view", "create", "update", "delete", "post", "void"];
const PERMS = {
  Owner: [g("dashboard", "view"), ...feat("retur_penjualan", ALL), ...feat("retur_pembelian", ALL)],
  Kasir: [g("dashboard", "view"), ...feat("retur_penjualan", ["view", "create", "update", "post"])],
  Viewer: [g("dashboard", "view"), g("retur_penjualan", "view")],
};
const P4 = n => (Math.round(n * 10000) / 10000).toFixed(4);
let ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, ST;
const fresh = () => ({
  next: 3, seq: 1,
  sales: {
    party: [{ contact_id: 10, kode: "C-0001", nama: "CV Sinar <i>Jaya</i>" }],
    inv: [{ id: 1, nomor: "INV/2026/11/00041", tanggal: "2026-11-10", contact_id: 10, status: "posted", total: 12000000, sisa: 12000000,
      lines: [{ id: 101, line_no: 1, deskripsi: "Beras 5kg", qty: 10, harga: 1000000, disk: 0, unit_id: 1 }, { id: 102, line_no: 2, deskripsi: "Gula 1kg", qty: 5, harga: 200000, disk: 0, unit_id: 1 }] }],
    docs: [
      { id: 1, nomor: "SR/2026/11/00001", tanggal: "2026-11-12", status: "posted", inv: 1, jenis: "kurangi_piutang", alasan: "rusak", version: 1, lines: [{ src: 101, qty: 2 }], alasan_void: null },
      { id: 2, nomor: null, tanggal: "2026-11-13", status: "draft", inv: 1, jenis: "kurangi_piutang", alasan: "salah kirim", version: 1, lines: [{ src: 102, qty: 1 }], alasan_void: null },
    ],
  },
  purchase: {
    party: [{ contact_id: 20, kode: "S-0001", nama: "PT Pemasok Jaya" }],
    inv: [{ id: 7, nomor: "PI/2026/11/00007", tanggal: "2026-11-05", contact_id: 20, status: "posted", total: 5550000, sisa: 5550000, lines: [{ id: 701, line_no: 1, deskripsi: "Tepung 25kg", qty: 5, harga: 1000000, disk: 0, unit_id: 1 }] }],
    docs: [],
  },
});
ST = fresh();
ST.sales.inv[0].sisa -= 2220000;   // retur posted #1 (2 x 1.000.000 + PPN 11%) sudah mengurangi sisa tagihan

const KIND = { "sales": { ret: "sales-returns", inv: "sales-invoices", key: "sales_invoice_id", doc: "sales_return", pre: "SR" }, "purchase": { ret: "purchase-returns", inv: "purchase-invoices", key: "purchase_invoice_id", doc: "purchase_return", pre: "PR" } };
const returned = (K, lineId, exceptId) => ST[K].docs.filter(d => d.id !== exceptId && ["posted", "pending_approval"].includes(d.status)).reduce((s, d) => s + d.lines.filter(l => l.src === lineId).reduce((a, l) => a + l.qty, 0), 0);
const lineOf = (K, src) => { for (const i of ST[K].inv) { const l = i.lines.find(x => x.id === src); if (l) return l; } };
const calc = (K, lines) => { const sub = lines.reduce((s, l) => s + l.qty * lineOf(K, l.src).harga, 0), pj = Math.round(sub * 0.11); return { subtotal: sub, pajak: pj, total: sub + pj }; };
const presDoc = (K, d, withLines) => { const c = calc(K, d.lines), k = KIND[K], o = { id: d.id, public_id: "p" + d.id, nomor: d.nomor, tanggal: d.tanggal, status: d.status, contact_id: ST[K].inv.find(i => i.id === d.inv).contact_id, [k.key]: d.inv,
  alasan: d.alasan, subtotal: P4(c.subtotal), diskon: "0.0000", dpp: P4(c.subtotal), total_pajak: P4(c.pajak), total: P4(c.total), memo: d.memo || null, journal_id: d.status === "posted" ? 80 + d.id : null, version: d.version, alasan_void: d.alasan_void };
  if (K === "sales") o.jenis_koreksi = d.jenis;
  if (withLines) o.lines = d.lines.map((l, i) => { const s = lineOf(K, l.src); return { line_no: i + 1, source_line_id: l.src, item_id: 1, account_id: null, deskripsi: s.deskripsi, qty: P4(l.qty), unit_id: s.unit_id, harga: P4(s.harga), diskon_persen: "0.0000", tax_code_id: 1, jumlah: P4(l.qty * s.harga), warehouse_id: 1 }; });
  return o; };
const presInv = i => ({ id: i.id, nomor: i.nomor, tanggal: i.tanggal, status: i.status, contact_id: i.contact_id, total: P4(i.total), sisa_tagihan: P4(i.sisa) });

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; ST = fresh(); ST.sales.inv[0].sisa -= 2220000; return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__posts") return json(POSTS);
  if (p === "/__state") return json(ST);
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
  const err = (message, code, st = 422) => json({ message, code }, st);
  let m;
  if (a === "auth/me") return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
  if (a === "session/company") return json({ data: {} });
  if (a === "company") return json({ data: { nama: "PT Contoh Abadi" } });
  if (a === "company/permissions") return json({ data: PERMS[ROLE] });
  if (a === "dashboard") return json({ data: { tanggal: "2026-11-23", widgets: {} } });
  if (a === "customers") return json({ data: ST.sales.party });
  if (a === "suppliers") return json({ data: ST.purchase.party });
  if (a === "units") return json({ data: [{ id: 1, kode: "pcs", nama: "Pieces" }] });
  for (const K of ["sales", "purchase"]) {
    const k = KIND[K], S = ST[K];
    if (a === k.inv) { let l = S.inv.slice().reverse(); if (q.get("status")) l = l.filter(i => i.status === q.get("status")); if (q.get("q")) l = l.filter(i => i.nomor.startsWith(q.get("q"))); return json({ data: l.map(presInv), next_before_id: null }); }
    if ((m = a.match(new RegExp("^" + k.inv + "/(\\d+)$")))) { const i = S.inv.find(x => x.id === +m[1]); return i ? json({ data: presInv(i) }) : json({ message: "tidak ada" }, 404); }
    if ((m = a.match(new RegExp("^" + k.inv + "/(\\d+)/returnable-lines$")))) {
      const i = S.inv.find(x => x.id === +m[1]); if (!i) return json({ message: "tidak ada" }, 404);
      if (i.status !== "posted") return err("Hanya faktur berstatus posted yang bisa diretur.", "invoice_not_posted");
      return json({ data: { faktur: { id: i.id, nomor: i.nomor, contact_id: i.contact_id, sisa_tagihan: P4(i.sisa) }, lines: i.lines.map(l => ({ line_no: l.line_no, source_line_id: l.id, item_id: 1, account_id: null, deskripsi: l.deskripsi,
        qty_faktur: P4(l.qty), qty_bisa_diretur: P4(Math.max(0, l.qty - returned(K, l.id, null))), unit_id: l.unit_id, harga: P4(l.harga), diskon_persen: "0.0000", tax_code_id: 1 })) } });
    }
    const build = (b, id, ver) => { const inv = S.inv.find(i => i.id === b[k.key]); if (!inv) return [null, err("Faktur tidak ditemukan.", "not_found", 404)];
      const lines = []; for (const [n, r] of (b.lines || []).entries()) { const s = inv.lines.find(x => x.line_no === r.line_no); if (!s) return [null, err(`Baris ${n + 1}: faktur tidak punya baris #${r.line_no}.`, "source_line_missing")];
        const sisa = s.qty - returned(K, s.id, id); if (+r.qty > sisa) return [null, err(`Baris ${n + 1}: qty retur ${r.qty} melebihi sisa yang bisa diretur (${sisa}).`, "return_qty_exceeded")]; lines.push({ src: s.id, qty: +r.qty }); }
      return [{ id, nomor: null, tanggal: b.tanggal, status: "draft", inv: inv.id, jenis: b.jenis_koreksi, alasan: b.alasan, memo: b.memo, version: ver, lines, alasan_void: null }, null]; };
    if (a === k.ret && req.method === "GET") { let l = S.docs.slice().reverse(); if (q.get("status")) l = l.filter(d => d.status === q.get("status")); if (q.get("q")) l = l.filter(d => (d.nomor || "").startsWith(q.get("q"))); return json({ data: l.map(d => presDoc(K, d, false)), next_before_id: null }); }
    if (a === k.ret && req.method === "POST") { const [d, e] = build(body, ST.next++, 1); if (e) return e; S.docs.push(d); return json({ data: presDoc(K, d, true) }, 201); }
    if ((m = a.match(new RegExp("^" + k.ret + "/(\\d+)$")))) {
      const d = S.docs.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404);
      if (req.method === "GET") return json({ data: presDoc(K, d, true) });
      if (d.status !== "draft") return err("Dokumen bukan draft.", "not_draft");
      if (req.method === "PUT") { if (body.version !== d.version) return err("Dokumen sudah diubah orang lain.", "conflict", 409); const [n, e] = build(body, d.id, d.version + 1); if (e) return e; Object.assign(d, n); return json({ data: presDoc(K, d, true) }); }
      if (req.method === "DELETE") { S.docs = S.docs.filter(x => x !== d); return json(null, 204); }
    }
    if ((m = a.match(new RegExp("^documents/" + k.doc + "/(\\d+)/(post|void)$")))) {
      const d = S.docs.find(x => x.id === +m[1]); if (!d) return json({ message: "tidak ada" }, 404); const inv = S.inv.find(i => i.id === d.inv), c = calc(K, d.lines);
      if (m[2] === "post") {
        if (d.status !== "draft") return err("Hanya draft yang bisa diposting.", "not_draft");
        if (c.total > inv.sisa && d.jenis !== "kredit_pelanggan") return err("Nilai retur melebihi sisa tagihan faktur.", "return_exceeds_balance");
        if (d.jenis !== "kredit_pelanggan") inv.sisa -= c.total;
        d.status = "posted"; d.nomor = k.pre + "/2026/11/" + String(++S.seq || 1).padStart(5, "0"); S.seq = (S.seq || 1);
        return json({ data: { doc_type: k.doc, id: d.id, nomor: d.nomor, status: "posted" } });
      }
      if (!body.alasan) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
      if (d.status !== "posted") return err("Hanya dokumen terposting yang bisa di-void.", "not_posted");
      if (d.jenis !== "kredit_pelanggan") inv.sisa += c.total; d.status = "void"; d.alasan_void = body.alasan;
      return json({ data: { doc_type: k.doc, id: d.id, status: "void" } });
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
    await pgx.goto(base + "/app#/" + (slug || "retur_penjualan"));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log"), state = () => get("/__state");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();
  const bodyOf = (ps, prefix) => { const x = ps.filter(s => s.startsWith(prefix)).pop(); return JSON.parse(x.slice(x.indexOf("{"))); };

  console.log("Retur Penjualan: daftar");
  let p = await open("Owner");
  await p.waitForSelector(".row");
  const lt = await text(p, ".card.tw");
  ok((await cnt(p, ".row")) === 2, "daftar memuat dua retur");
  ok(lt.includes("SR/2026/11/00001") && lt.includes("(Draft)"), "nomor tampil, draft bertanda (Draft)");
  ok(lt.includes("INV/2026/11/00041"), "kolom Faktur asal menampilkan nomor faktur, bukan id");
  ok(lt.includes("Pelanggan") && !lt.includes("Pemasok") && lt.includes("CV Sinar <i>Jaya</i>") && (await cnt(p, ".row i")) === 0, "istilah Pelanggan dan nama di-escape");
  ok((await log()).some(x => x.startsWith("sales-returns?")) && !(await log()).some(x => x.includes("purchase")), "memanggil sales-returns saja");
  await p.selectOption("#fs", "draft"); await sleep(150);
  ok((await cnt(p, ".row")) === 1, "filter status draft");
  await p.selectOption("#fs", ""); await sleep(150);

  console.log("Retur Penjualan: form baru, validasi, posting");
  await p.click("#ad"); await p.waitForSelector("#fk");
  ok((await cnt(p, "#fk option")) === 2, "pemilih faktur memuat faktur posted + opsi kosong");
  ok((await text(p, "#pg")).includes("Pilih faktur asal"), "sebelum memilih faktur: ajakan memilih faktur");
  ok((await cnt(p, "[data-f=jenis_koreksi]")) === 1, "Retur Penjualan punya pilihan pengaruh ke piutang");
  await p.selectOption("#fk", "1"); await p.waitForSelector("[data-q]");
  ok((await cnt(p, "[data-q]")) === 2, "dua baris faktur bisa diisi qty");
  const row1 = (await p.locator("table.ln tbody tr").first().innerText()).replace(/\s+/g, " ");
  ok(row1.includes("Beras 5kg") && row1.includes("10") && row1.includes("8") && row1.includes("1.000.000"), "baris 1: qty faktur 10, bisa diretur 8 (2 sudah diretur), harga 1.000.000");
  ok((await text(p, "#pg")).includes("Sisa tagihan faktur saat ini Rp 9.780.000"), "info sisa tagihan faktur (setelah retur terposting)");
  await p.click("#sv"); ok((await text(p, "#me")).includes("Alasan retur wajib"), "alasan kosong ditolak di klien");
  await p.fill("[data-f=alasan]", "barang cacat");
  await p.click("#sv"); ok((await text(p, "#me")).includes("minimal pada satu baris"), "tanpa qty ditolak di klien");
  await p.fill('[data-q="101"]', "9"); await p.click("#sv");
  ok((await text(p, "#me")).includes("melebihi sisa") && !(await posts()).some(x => x.startsWith("POST sales-returns")), "qty melebihi sisa ditolak di klien tanpa memanggil server");
  await p.fill('[data-q="101"]', "3"); await sleep(50);
  ok((await text(p, "#est")).includes("3.000.000"), "perkiraan subtotal mengikuti qty (3 x 1.000.000)");
  await shot(p, "retur_penjualan_form");
  await p.click("#po"); await p.waitForSelector("#vd", { timeout: 4000 });
  let ps = await posts(); const b1 = bodyOf(ps, "POST sales-returns");
  ok(b1.sales_invoice_id === 1 && b1.jenis_koreksi === "kurangi_piutang" && b1.alasan === "barang cacat" && b1.memo === null, "payload: sales_invoice_id, jenis_koreksi, alasan, memo null");
  ok(b1.lines.length === 1 && b1.lines[0].line_no === 1 && b1.lines[0].qty === "3" && !("harga" in b1.lines[0]), "payload baris hanya line_no dan qty (harga disalin server)");
  ok(ps.some(x => x.startsWith("POST documents/sales_return/") && x.includes("/post")), "posting lewat /documents/sales_return/{id}/post");
  const t1 = await text(p, "#pg");
  ok(t1.includes("SR/2026/11/00002") || t1.includes("SR/2026/11/00001") === false || t1.includes("Diposting"), "setelah posting dokumen tampil terposting");
  ok(t1.includes("Diposting") && t1.includes("3.330.000") && t1.includes("Total retur"), "total resmi dari server (3.000.000 + PPN 330.000)");
  ok((await cnt(p, "[data-q]")) === 0 && (await cnt(p, "#sv")) === 0, "dokumen terposting read-only (tanpa input qty dan tombol simpan)");
  ok((await state()).sales.inv[0].sisa === 12000000 - 2220000 - 3330000, "sisa tagihan faktur berkurang di server");

  console.log("Retur Penjualan: void");
  await p.click("#vd"); await p.waitForSelector("#rs");
  ok((await p.locator("#ok").isDisabled()), "tombol Void nonaktif sampai alasan diisi");
  ok((await text(p, "#dlg")).includes("kredit pelanggan"), "dialog void menjelaskan dampak (kredit pelanggan)");
  await p.fill("#rs", "salah input"); await p.click("#ok"); await sleep(400);
  ok((await text(p, "#pg")).includes("Dibatalkan: salah input"), "status Void dan alasan tampil");
  ok((await state()).sales.inv[0].sisa === 12000000 - 2220000, "void memulihkan sisa tagihan");

  console.log("Retur Penjualan: edit dan hapus draft");
  await p.click("#bk"); await p.waitForSelector(".row");
  await p.locator(".row", { hasText: "salah kirim" }).count();
  await p.locator(".row").filter({ hasText: "(Draft)" }).first().click(); await p.waitForSelector("[data-q]");
  ok((await p.inputValue('[data-q="102"]')) === "1" && (await p.inputValue("[data-f=alasan]")) === "salah kirim", "draft dibuka dengan qty dan alasan terisi");
  ok((await p.locator("#fk").count()) === 0, "faktur asal terkunci pada draft yang sudah ada");
  await p.fill('[data-q="102"]', "2"); await p.click("#sv"); await sleep(400);
  const pu = bodyOf(await posts(), "PUT sales-returns/2");
  ok(pu.version === 1 && pu.lines.length === 1 && pu.lines[0].line_no === 2 && pu.lines[0].qty === "2", "simpan draft: PUT dengan version dan qty baru");
  ok((await state()).sales.docs.find(d => d.id === 2).lines[0].qty === 2, "server menyimpan qty baru");
  await p.click("#dl"); await p.waitForSelector("#ok"); await p.click("#ok"); await p.waitForSelector(".row");
  ok((await state()).sales.docs.find(d => d.id === 2) === undefined, "hapus draft menghapus di server");

  console.log("Retur Pembelian");
  p = await open("Owner", "retur_pembelian");
  await p.waitForSelector("#ad");
  ok((await text(p, ".card.tw")).includes("Pemasok") && (await log()).some(x => x.startsWith("purchase-returns?")) && !(await log()).some(x => x.startsWith("sales-")), "memakai purchase-returns dan istilah Pemasok");
  await p.click("#ad"); await p.waitForSelector("#fk");
  ok((await cnt(p, "[data-f=jenis_koreksi]")) === 0, "Retur Pembelian tanpa pilihan jenis koreksi");
  await p.selectOption("#fk", "7"); await p.waitForSelector("[data-q]");
  await p.fill("[data-f=alasan]", "barang tidak sesuai"); await p.fill("[data-f=memo]", "retur ke pemasok"); await p.fill('[data-q="701"]', "2");
  await p.click("#po"); await p.waitForSelector("#vd", { timeout: 4000 });
  ps = await posts(); const b2 = bodyOf(ps, "POST purchase-returns");
  ok(b2.purchase_invoice_id === 7 && !("jenis_koreksi" in b2) && !("sales_invoice_id" in b2) && b2.memo === "retur ke pemasok" && b2.lines[0].qty === "2", "payload memakai purchase_invoice_id tanpa jenis_koreksi");
  ok(ps.some(x => x.startsWith("POST documents/purchase_return/") && x.includes("/post")), "posting lewat /documents/purchase_return/{id}/post");
  ok((await text(p, "#pg")).includes("2.220.000"), "total retur pembelian dari server (2.000.000 + PPN 220.000)");
  ok((await state()).purchase.inv[0].sisa === 5550000 - 2220000, "sisa utang faktur berkurang");
  await p.click("#vd"); await p.fill("#rs", "batal"); await p.click("#ok"); await sleep(400);
  ok((await state()).purchase.inv[0].sisa === 5550000 && (await text(p, "#pg")).includes("Dibatalkan: batal"), "void memulihkan sisa utang");

  console.log("Hak akses dan galat");
  p = await open("Kasir"); await p.waitForSelector("#ad");
  await p.locator(".row").first().click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#vd")) === 0, "Kasir tanpa hak void: tombol Void tidak ada");
  p = await open("Viewer"); await p.waitForSelector(".row");
  ok((await cnt(p, "#ad")) === 0, "Viewer tanpa hak tambah: tombol Retur baru tidak ada");
  await p.locator(".row").filter({ hasText: "(Draft)" }).first().click(); await p.waitForSelector("table.ln");
  ok((await cnt(p, "#sv")) === 0 && (await cnt(p, "#po")) === 0 && (await cnt(p, "#dl")) === 0 && (await cnt(p, "[data-q]:not([disabled])")) === 0, "Viewer: draft read-only, tanpa simpan/posting/hapus");
  p = await open("Kasir", "retur_pembelian");
  ok((await text(p, "#pg")).includes("Tidak ada akses"), "Kasir tanpa izin retur_pembelian: halaman Tidak ada akses");

  await browser.close(); server.close();
  console.log("\nGalat konsol/halaman: " + (errors.length ? "\n" + errors.join("\n") : "tidak ada"));
  ok(errors.length === 0, "tidak ada galat JavaScript");
  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
