/* Uji layar Persediaan lanjutan (langkah 6): Pemindahan Barang, Perintah Stok Opname, Hasil Stok Opname.
   Server tiruan meniru bentuk respons controller B4 (dibungkus { data }, paginasi before_id) dan aturan utamanya. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/persediaan.e2e.cjs <folder-proyek-laravel> [folder-screenshot] */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const WH = [{ id: 1, kode: "GD-01", nama: "Gudang Utama" }, { id: 2, kode: "GD-02", nama: "Gudang Cabang" }];
const ITEMS = [{ id: 10, kode: "BRG-1", nama: "Kopi <i>Arabika</i>", tipe: "barang", unit_id: 1 }, { id: 11, kode: "BRG-2", nama: "Gula", tipe: "barang", unit_id: 1 }, { id: 12, kode: "BRG-3", nama: "Teh", tipe: "barang", unit_id: 1 }];
const SYS = { 10: "100.0000", 11: "7.2500", 12: "50.0000" };
const g = (f, a) => ({ fitur: f, aksi: a });
const ALL = ["pemindahan_barang", "perintah_stok_opname", "hasil_stok_opname"].flatMap(f => ["view", "create", "update", "delete", "post", "void"].map(a => g(f, a)));
const PERMS = { Owner: [...ALL, g("gudang", "view"), g("barang_jasa", "view"), g("dashboard", "view")],
  Lihat: [g("pemindahan_barang", "view"), g("perintah_stok_opname", "view"), g("hasil_stok_opname", "view"), g("gudang", "view"), g("barang_jasa", "view"), g("dashboard", "view")] };

let ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, DB;
const resetDb = () => { DB = { trf: [], trfN: 0, ord: [], ordN: 0, res: [], resN: 0 }; };
resetDb();
const hdr = d => { const o = { ...d }; delete o.lines; o.jumlah_baris = (d.lines || []).length; return o; };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams, M = req.method;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  const bad = (msg, errors) => json({ message: msg, errors: errors || {} }, 422);
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; resetDb(); return json({}); }
  if (p === "/__log") return json({ log: LOG, posts: POSTS });
  if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/app") { const html = fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1"); res.writeHead(200, { "Content-Type": "text/html" }); return res.end(html); }
  if (p.startsWith("/kasira/")) { const f = path.join(ROOT, "public", p); if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); } res.writeHead(200, { "Content-Type": f.endsWith(".css") ? "text/css" : "text/javascript" }); return res.end(fs.readFileSync(f)); }
  if (p === "/sanctum/csrf-cookie") { res.writeHead(204); return res.end(); }
  const a = p.slice(8), body = raw ? JSON.parse(raw) : {};
  if (!/^(auth\/me|session|company|dashboard)/.test(a)) (M === "GET" ? LOG.push(a + (u.search || "")) : POSTS.push(M + " " + a + " " + raw));
  const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code); }
  let m;
  if (a === "auth/me") return json({ data: { id: 1, name: "Budi", email: "b@x.id", companies: [{ public_id: "co1", nama: "PT Contoh", role: ROLE }] } });
  if (a === "session/company") return json({ data: {} });
  if (a === "company") return json({ data: { nama: "PT Contoh" } });
  if (a === "company/permissions") return json({ data: PERMS[ROLE] });
  if (a === "dashboard") return json({ data: { tanggal: "2026-11-23", widgets: {} } });
  if (a === "warehouses") return json({ data: WH, next_after_id: null });
  if (a === "items") return json({ data: ITEMS, next_after_id: null });
  if (a === "units") return json({ data: [{ id: 1, kode: "pcs", nama: "Pcs" }], next_after_id: null });
  const list = (arr, extra) => { let r = arr.slice().reverse(); if (q.get("status")) r = r.filter(x => x.status === q.get("status")); if (q.get("before_id")) r = r.filter(x => x.id < +q.get("before_id")); const pg = 2, more = r.length > pg; r = r.slice(0, pg); return json({ data: r.map(extra || hdr), next_before_id: more ? r[r.length - 1].id : null }); };
  const now = () => "2026-11-23T10:00:00+07:00";
  /* ---- pemindahan ---- */
  if (a === "stock-transfers" && M === "GET") return list(DB.trf);
  if (a === "stock-transfers" && M === "POST") {
    if (body.gudang_asal_id === body.gudang_tujuan_id) return bad("Gudang asal dan tujuan tidak boleh sama.");
    const ids = body.lines.map(l => l.item_id); if (new Set(ids).size !== ids.length) return bad("Baris 2: barang sudah ada di baris lain; gabungkan qty-nya.");
    const d = { id: ++DB.trfN, nomor: null, status: "draft", version: 1, alasan_void: null, ...body, lines: body.lines.map((l, i) => ({ line_no: i + 1, ...l, harga_satuan: "0.0000", nilai: "0.0000" })) };
    DB.trf.push(d); return json({ data: d }, 201);
  }
  if ((m = a.match(/^stock-transfers\/(\d+)$/))) {
    const d = DB.trf.find(x => x.id === +m[1]); if (!d) return json({ message: "Tidak ditemukan" }, 404);
    if (M === "GET") return json({ data: d });
    if (M === "PUT") { if (body.version !== d.version) return json({ message: "Dokumen sudah diubah orang lain. Muat ulang." }, 409); Object.assign(d, body, { version: d.version + 1, lines: body.lines.map((l, i) => ({ line_no: i + 1, ...l, harga_satuan: "0.0000", nilai: "0.0000" })) }); return json({ data: d }); }
    if (M === "DELETE") { DB.trf = DB.trf.filter(x => x !== d); return json(null, 204); }
  }
  if ((m = a.match(/^documents\/stock_transfer\/(\d+)\/(post|void)$/))) {
    const d = DB.trf.find(x => x.id === +m[1]);
    if (m[2] === "post") { if (d.lines.some(l => +l.qty > 50)) return bad("Stok BRG-1 di gudang asal tidak cukup."); d.status = "posted"; d.nomor = "PB/0001"; d.lines.forEach(l => { l.harga_satuan = "12000.0000"; l.nilai = String((+l.qty * 12000).toFixed(4)); }); }
    else { d.status = "void"; d.alasan_void = body.alasan; }
    return json({ data: { status: d.status, nomor: d.nomor } });
  }
  /* ---- perintah ---- */
  if (a === "stock-opname-orders" && M === "GET") return list(DB.ord);
  if (a === "stock-opname-orders" && M === "POST") {
    const ids = body.mode === "pilihan" ? body.item_ids : ITEMS.map(x => x.id);
    const d = { id: ++DB.ordN, nomor: "OPN/000" + DB.ordN, status: "berjalan", version: 1, catatan: body.catatan, tanggal: body.tanggal, warehouse_id: body.warehouse_id, lines: ids.map(i => { const it = ITEMS.find(x => x.id === i); return { item_id: i, kode: it.kode, nama: it.nama, qty_sistem: SYS[i] }; }) };
    DB.ord.push(d); return json({ data: d }, 201);
  }
  if ((m = a.match(/^stock-opname-orders\/(\d+)(\/cancel)?$/))) {
    const d = DB.ord.find(x => x.id === +m[1]); if (!d) return json({ message: "Tidak ditemukan" }, 404);
    if (m[2]) { if (DB.res.some(r => r.order_id === d.id && r.status !== "void")) return bad("Perintah ini sudah punya Hasil Stok Opname. Hapus atau void hasilnya dulu."); d.status = "batal"; }
    return json({ data: d });
  }
  /* ---- hasil ---- */
  const mk = (b, d) => ({ ...d, ...b, warehouse_id: DB.ord.find(o => o.id === b.order_id).warehouse_id, lines: b.lines.map((l, i) => { const sis = SYS[l.item_id]; return { line_no: i + 1, item_id: l.item_id, deskripsi: l.deskripsi, qty_sistem: sis, qty_fisik: l.qty_fisik, qty_selisih: (l.qty_fisik - sis).toFixed(4), harga_satuan: l.harga_satuan, nilai: "0.0000" }; }) });
  if (a === "stock-opname-results" && M === "GET") return list(DB.res);
  if (a === "stock-opname-results" && M === "POST") {
    const o = DB.ord.find(x => x.id === body.order_id);
    if (DB.res.some(r => r.order_id === o.id && r.status !== "void")) return bad("Perintah ini sudah punya Hasil Stok Opname yang aktif.");
    const d = mk(body, { id: ++DB.resN, nomor: null, status: "draft", version: 1, alasan_void: null, journal_id: null });
    DB.res.push(d); return json({ data: d }, 201);
  }
  if ((m = a.match(/^stock-opname-results\/(\d+)$/))) {
    const d = DB.res.find(x => x.id === +m[1]);
    if (M === "GET") return json({ data: d });
    if (M === "PUT") { Object.assign(d, mk(body, d), { version: d.version + 1 }); return json({ data: d }); }
    if (M === "DELETE") { DB.res = DB.res.filter(x => x !== d); return json(null, 204); }
  }
  if ((m = a.match(/^documents\/stock_opname_result\/(\d+)\/(post|void)$/))) {
    const d = DB.res.find(x => x.id === +m[1]);
    if (m[2] === "post") { d.status = "posted"; d.nomor = "HSO/0001"; d.journal_id = 55; DB.ord.find(o => o.id === d.order_id).status = "selesai"; d.lines.forEach(l => { l.nilai = String((+l.qty_selisih * 9000).toFixed(4)); }); }
    else { d.status = "void"; d.alasan_void = body.alasan; DB.ord.find(o => o.id === d.order_id).status = "berjalan"; }
    return json({ data: { status: d.status, nomor: d.nomor } });
  }
  return json({ message: "tidak ada: " + a }, 404);
}

let pass = 0, fail = 0; const failures = [];
const ok = (c, n) => { c ? pass++ : (fail++, failures.push(n)); console.log((c ? "  ok   " : "  GAGAL ") + n); };
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r));
  const base = "http://127.0.0.1:" + server.address().port, get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const errors = [];
  async function open(role, hash) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const px = await ctx.newPage();
    px.on("pageerror", e => errors.push(hash + ": " + e.message));
    px.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(hash + ": " + m.text()); });
    await px.goto(base + "/app#/" + hash); await px.waitForSelector("#pg .hd", { timeout: 5000 }); return px;
  }
  const T = (px, s) => px.locator(s).innerText();
  const posts = async () => (await get("/__log")).posts;
  const gone = async (px, ms = 80) => sleep(ms);
  const shot = async (px, n) => { if (OUT) await px.screenshot({ path: path.join(OUT, n + ".png") }); };
  const dlgOk = async px => { await px.waitForSelector("#dlg #ok"); };

  /* ===== Pemindahan Barang ===== */
  console.log("Pemindahan Barang");
  let p = await open("Owner", "pemindahan_barang");
  await p.waitForSelector(".empty");
  ok((await T(p, "#pg")).includes("Belum ada pemindahan barang"), "daftar kosong menampilkan pesan");
  await p.click("#ad"); await p.waitForSelector("[data-f=gudang_asal_id]");
  await p.selectOption("[data-f=gudang_asal_id]", "1"); await p.selectOption("[data-f=gudang_tujuan_id]", "1");
  await p.selectOption("[data-l='0:item_id']", "10"); await p.fill("[data-l='0:qty']", "5");
  ok((await T(p, "#un0")) === "Pcs" || (await T(p, "#un0")) === "pcs", "satuan barang tampil setelah memilih barang");
  await p.click("#sv"); ok((await T(p, "#me")).includes("tidak boleh sama"), "gudang asal = tujuan ditolak di layar");
  ok((await posts()).length === 0, "validasi layar tidak memanggil server");
  await p.selectOption("[data-f=gudang_tujuan_id]", "2"); await p.fill("[data-l='0:qty']", "0");
  await p.click("#sv"); ok((await T(p, "#me")).includes("qty harus lebih dari 0"), "qty 0 ditolak");
  await p.click("#al"); await p.selectOption("[data-l='1:item_id']", "10"); await p.fill("[data-l='0:qty']", "5"); await p.fill("[data-l='1:qty']", "2");
  await p.click("#sv"); ok((await T(p, "#me")).includes("sudah ada di baris lain"), "barang dobel ditolak di layar");
  await p.selectOption("[data-l='1:item_id']", "11");
  await p.click("#sv"); await p.waitForSelector("#po");
  let ps = await posts(); const body = JSON.parse(ps[0].split(" ").slice(2).join(" "));
  ok(ps[0].startsWith("POST stock-transfers ") && body.gudang_asal_id === 1 && body.gudang_tujuan_id === 2 && body.lines.length === 2 && body.lines[0].qty === "5" && body.lines[0].item_id === 10, "Simpan draft mengirim payload yang benar (id integer, qty string)");
  ok((await T(p, "#pg")).includes("Draft") && (await p.locator("#dl").count()) === 1, "setelah simpan tampil tombol Posting dan Hapus draft");
  await p.fill("[data-l='0:qty']", "60"); await p.click("#po");
  await p.waitForFunction(() => document.querySelector("#me") && document.querySelector("#me").textContent.includes("tidak cukup"));
  ok((await T(p, "#me")).includes("Stok BRG-1"), "galat stok tidak cukup dari server ditampilkan");
  ok((await posts()).some(x => x.startsWith("PUT stock-transfers/1 ")), "perubahan dikirim lewat PUT dengan version");
  await p.fill("[data-l='0:qty']", "5"); await p.click("#po");
  await p.waitForFunction(() => document.querySelector("#pg").textContent.includes("PB/0001"));
  let t = await T(p, "#pg");
  ok(t.includes("Diposting") && t.includes("Total nilai dipindahkan") && t.includes("Rp 60.000"), "setelah posting: read-only, kolom HPP/nilai dan total tampil (5×12.000)");
  ok((await p.locator("[data-l]:not([disabled])").count()) === 0 && (await p.locator("#sv").count()) === 0, "dokumen posted tidak bisa diedit");
  await shot(p, "pemindahan_posted");
  await p.click("#vd"); await dlgOk(p); ok(await p.locator("#dlg #ok").isDisabled(), "tombol Void nonaktif tanpa alasan");
  await p.fill("#rs", "Salah gudang"); await p.click("#dlg #ok");
  await p.waitForFunction(() => document.querySelector("#pg").textContent.includes("Dibatalkan: Salah gudang"));
  ok(true, "Void dengan alasan menampilkan keterangan pembatalan");
  await p.click("#bk"); await p.waitForSelector(".row");
  ok((await T(p, ".row")).includes("Void") && (await T(p, ".row")).includes("Gudang Utama"), "daftar menampilkan status dan nama gudang");
  // hapus draft + paginasi
  for (let i = 0; i < 2; i++) { await p.click("#ad"); await p.waitForSelector("[data-f=gudang_asal_id]"); await p.selectOption("[data-f=gudang_asal_id]", "1"); await p.selectOption("[data-f=gudang_tujuan_id]", "2"); await p.selectOption("[data-l='0:item_id']", "12"); await p.fill("[data-l='0:qty']", "1"); await p.click("#sv"); await p.waitForSelector("#dl"); await p.click("#bk"); await p.waitForSelector(".row"); }
  ok((await p.locator(".row").count()) === 2 && (await p.locator("#more").count()) === 1, "paginasi: 2 baris dan Muat lainnya");
  await p.click("#more"); await p.waitForFunction(() => document.querySelectorAll(".row").length === 3); ok(true, "Muat lainnya menambah baris ke-3");
  await p.selectOption("#fs", "draft"); await p.waitForFunction(() => document.querySelectorAll(".row").length === 2);
  ok((await get("/__log")).log.some(x => x.includes("status=draft")), "filter status dikirim ke server");
  await p.locator(".row").first().click(); await p.waitForSelector("#dl"); await p.click("#dl"); await dlgOk(p); await p.click("#dlg #ok");
  await p.waitForSelector("#ad"); ok((await posts()).some(x => x.startsWith("DELETE stock-transfers/")), "Hapus draft memanggil DELETE");
  await p.close();

  /* hak akses */
  p = await open("Lihat", "pemindahan_barang");
  ok((await p.locator("#ad").count()) === 0, "tanpa hak create tidak ada tombol baru");
  await p.close();

  /* ===== Perintah Stok Opname ===== */
  console.log("Perintah Stok Opname");
  p = await open("Owner", "perintah_stok_opname"); await p.waitForSelector(".empty");
  await p.click("#ad"); await p.waitForSelector("[data-n=warehouse_id]");
  await p.click("#sv"); ok((await T(p, "#me")).includes("Gudang wajib"), "gudang wajib");
  await p.selectOption("[data-n=warehouse_id]", "1"); await p.check("[name=md][value=pilihan]");
  await p.click("#sv"); ok((await T(p, "#me")).includes("minimal satu barang"), "mode pilihan tanpa barang ditolak");
  await p.check("[data-pi='10']"); await p.check("[data-pi='12']");
  ok((await T(p, "#pc")).includes("2 barang dipilih"), "penghitung barang pilihan");
  await p.click("#sv"); await p.waitForSelector("#hs");
  ps = await posts(); const ob = JSON.parse(ps[0].split(" ").slice(2).join(" "));
  ok(ob.mode === "pilihan" && JSON.stringify(ob.item_ids) === "[10,12]" && ob.warehouse_id === 1, "payload perintah: mode pilihan + item_ids");
  t = await T(p, "#pg");
  ok(t.includes("OPN/0001") && t.includes("Berjalan") && t.includes("100") && t.includes("Teh") && !t.includes("Gula"), "lembar hitung memuat barang terpilih dan qty sistem");
  ok(t.includes("Kopi <i>Arabika</i>") && (await p.locator("#pg td i").count()) === 0, "nama barang di-escape");
  await shot(p, "perintah_opname");
  await p.click("#hs");
  await p.waitForSelector("[data-l]");
  ok((await p.evaluate(() => location.hash)) === "#/hasil_stok_opname", "tombol Buat Hasil membuka layar Hasil");
  ok((await T(p, "[data-o]")).includes("OPN/0001") && (await p.locator("[data-o]").inputValue()) === "1", "perintah terpilih otomatis");
  ok((await p.locator("[data-l$=':qty_fisik']").count()) === 2, "dua baris hitung dari perintah");

  /* ===== Hasil Stok Opname ===== */
  console.log("Hasil Stok Opname");
  await p.click("#sv"); ok((await T(p, "#me")).includes("minimal satu barang"), "qty fisik kosong semua ditolak");
  await p.fill("[data-l='0:qty_fisik']", "95"); await p.fill("[data-l='1:qty_fisik']", "52");
  ok((await T(p, "#sl0")) === "-5" && (await T(p, "#sl1")) === "+2", "selisih dihitung langsung (-5, +2)");
  ok(await p.locator("[data-l='0:harga_satuan']").isDisabled() && !(await p.locator("[data-l='1:harga_satuan']").isDisabled()), "harga hanya aktif untuk selisih plus");
  ok((await T(p, "#sm")).includes("1 lebih, 1 kurang, 0 sama"), "ringkasan selisih");
  await p.fill("[data-l='1:harga_satuan']", "8000");
  await p.fill("[data-f=tanggal]", "2026-01-01"); await p.click("#sv");
  ok((await T(p, "#me")).includes("lebih awal dari tanggal perintah"), "tanggal sebelum tanggal perintah ditolak di layar");
  await p.fill("[data-f=tanggal]", "2026-11-23");
  await p.click("#sv"); await p.waitForSelector("#dl");
  ps = await posts(); const hb = JSON.parse(ps.find(x => x.startsWith("POST stock-opname-results ")).split(" ").slice(2).join(" "));
  ok(hb.order_id === 1 && hb.lines.length === 2 && hb.lines[0].qty_fisik === "95" && hb.lines[0].harga_satuan === null && hb.lines[1].harga_satuan === "8000", "payload hasil: harga hanya untuk selisih plus");
  ok((await p.locator("[data-o]").count()) === 0 && (await p.locator("[data-f=tanggal]").count()) === 1, "setelah disimpan perintah tidak bisa diganti");
  await p.click("#po"); await p.waitForFunction(() => document.querySelector("#pg").textContent.includes("HSO/0001"));
  t = await T(p, "#pg");
  ok(t.includes("jurnal #55") && t.includes("Nilai") && t.includes("Rp 18.000") || t.includes("Rp 45.000"), "posted: nilai selisih dan jurnal tampil");
  ok((await p.locator("#fa").count()) === 0 && (await p.locator("[data-l]:not([disabled])").count()) === 0, "posted read-only");
  await shot(p, "hasil_posted");
  await p.click("#vd"); await dlgOk(p); await p.fill("#rs", "Hitung ulang"); await p.click("#dlg #ok");
  await p.waitForFunction(() => document.querySelector("#pg").textContent.includes("Dibatalkan: Hitung ulang")); ok(true, "Void hasil dengan alasan");
  await p.click("#bk"); await p.waitForSelector(".row");
  ok((await T(p, ".row")).includes("OPN/0001") && (await T(p, ".row")).includes("Void"), "daftar hasil menampilkan nomor perintah dan status");
  // perintah kembali berjalan setelah void; Isi semua
  await p.click("#ad"); await p.waitForSelector("[data-o]");
  ok((await p.locator("[data-o] option").count()) === 2, "hanya perintah berjalan yang bisa dipilih");
  await p.selectOption("[data-o]", "1"); await p.waitForSelector("#fa"); await p.click("#fa");
  ok((await p.inputValue("[data-l='0:qty_fisik']")) === "100" && (await T(p, "#sm")).includes("0 lebih, 0 kurang, 2 sama"), "Isi semua = qty sistem");
  await p.close();

  p = await open("Owner", "hasil_stok_opname"); await p.waitForSelector(".empty");
  ok((await T(p, "#pg")).includes("Belum ada hasil stok opname"), "daftar hasil kosong");
  await p.close();

  /* ===== Perintah: batal ===== */
  p = await open("Owner", "perintah_stok_opname"); await p.waitForSelector("#ad");
  await p.click("#ad"); await p.selectOption("[data-n=warehouse_id]", "2"); await p.click("#sv"); await p.waitForSelector("#cn");
  ok((await T(p, "#pg")).includes("Gula") && (await T(p, "#pg")).includes("Teh"), "mode semua memuat semua barang");
  await p.click("#cn"); await p.waitForSelector("#dlg #ok"); await p.click("#dlg #ok");
  await p.waitForFunction(() => document.querySelector("#pg").textContent.includes("Dibatalkan"));
  ok((await p.locator("#cn").count()) === 0 && (await p.locator("#hs").count()) === 0, "perintah batal: tombol aksi hilang");
  await p.click("#bk"); await p.waitForSelector(".row"); await p.selectOption("#fs", "batal");
  await p.waitForFunction(() => document.querySelectorAll(".row").length === 1);
  ok((await get("/__log")).log.some(x => x.includes("stock-opname-orders?limit=50&status=batal")), "filter status perintah dikirim");
  await p.close();

  p = await open("Lihat", "perintah_stok_opname"); await p.waitForSelector(".empty");
  ok((await p.locator("#ad").count()) === 0, "peran lihat saja: tidak ada tombol perintah baru");
  await p.close();

  await browser.close(); server.close();
  console.log(errors.length ? "\nGalat konsol/halaman:\n" + errors.join("\n") : "\nTidak ada galat konsol.");
  ok(errors.length === 0, "tanpa galat JavaScript");
  console.log(`\n${pass} lulus, ${fail} gagal`); if (fail) { console.log(failures.join("\n")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
