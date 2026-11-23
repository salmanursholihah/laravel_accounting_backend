/* Uji layar Aset Tetap dan Kategori Aset (langkah 4m) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru FixedAssetController/AssetCategoryController: filter status/kategori/cari, paginasi before_id, kunci keuangan setelah ada jadwal (409),
   aset dilepas tidak bisa diubah, hapus ditolak bila ada jadwal, kode ganda 409. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/aset.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });


const g = (f, a) => ({ fitur: f, aksi: a });
const ALL = ["view", "create", "update", "delete"].map;
const PERMS = {
  Owner: [g("dashboard", "view"), ...["aset_tetap", "kategori_aset"].flatMap(f => ["view", "create", "update", "delete"].map(a => g(f, a))), g("akun_perkiraan", "view")],
  Kasir: [g("dashboard", "view"), g("aset_tetap", "view")],
};
const ACC = [{ id: 11, kode: "1-2100", nama: "Peralatan", is_header: false }, { id: 12, kode: "1-2190", nama: "Akum. Peralatan", is_header: false }, { id: 13, kode: "6-1500", nama: "Beban Penyusutan", is_header: false }];
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {};
const mk = (id, kode, nama, cat, st, extra) => ({ id, kode, nama, category_id: cat, tanggal_perolehan: "2026-01-15", harga_perolehan: "12000000.0000", nilai_residu: "0.0000", umur_bulan: 48, metode: "garis_lurus", status: st, keterangan: null, ...extra });
const fresh = () => ({
  cats: [{ id: 1, kode: "KEND", nama: "Kendaraan", akun_aset_id: 11, akun_akumulasi_id: 12, akun_beban_id: 13, umur_default_bulan: 96, is_aktif: true }, { id: 2, kode: "ELEK", nama: "Elektronik", akun_aset_id: 11, akun_akumulasi_id: 12, akun_beban_id: 13, umur_default_bulan: null, is_aktif: true }],
  assets: [mk(1, "AST-001", "Laptop <b>Kasir</b>", 2, "aktif", { tanggal_perolehan: "2026-01-15T00:00:00.000000Z" }), mk(2, "AST-002", "Mobil Box", 1, "aktif", { harga_perolehan: "150000000.0000" }), mk(3, "AST-003", "Printer Lama", 2, "dilepas", {})],
  sched: { 2: [{ bulan_ke: 1, periode: "2026-02-01", nilai_penyusutan: "3125000.0000", akumulasi: "3125000.0000", nilai_buku: "146875000.0000", journal_id: 9 }] },
  nextId: 4, nextCat: 3,
});
ST = fresh();
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; ST = fresh(); return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__posts") return json(POSTS);
  if (p === "/__state") return json(ST);
  if (p === "/__many") { for (let i = 0; i < 60; i++) ST.assets.push(mk(100 + i, "BNYK-" + i, "Aset banyak " + i, 1, "aktif", {})); return json({}); }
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
  const err = (m2, code) => json({ message: m2 }, code);
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { public_id: "u1", name: "Budi", email: "x@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} });
    case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] });
    case a === "dashboard": return json({ data: { tanggal: "2026-11-20", widgets: {} } });
    case a.startsWith("accounts"): return json({ data: ACC });
    case a === "asset-categories" && req.method === "GET": return json({ data: ST.cats });
    case a === "asset-categories" && req.method === "POST": { const c = { id: ST.nextCat++, ...body, umur_default_bulan: body.umur_default_bulan ?? null, is_aktif: true }; ST.cats.push(c); return json({ data: c }, 201); }
    case !!(m = a.match(/^asset-categories\/(\d+)$/)): { const c = ST.cats.find(x => x.id === +m[1]); if (!c) return err("tidak ada", 404); if (req.method === "DELETE") { ST.cats = ST.cats.filter(x => x !== c); return json(null, 204); } Object.assign(c, body); return json({ data: c }); }
    case a === "fixed-assets" && req.method === "GET": {
      let l = ST.assets.slice().sort((x, y) => y.id - x.id); const lim = +q.get("limit") || 50;
      if (q.get("status")) l = l.filter(x => x.status === q.get("status"));
      if (q.get("category_id")) l = l.filter(x => x.category_id === +q.get("category_id"));
      if (q.get("q")) l = l.filter(x => (x.kode + x.nama).toLowerCase().includes(q.get("q").toLowerCase()));
      if (q.get("before_id")) l = l.filter(x => x.id < +q.get("before_id"));
      const more = l.length > lim; l = l.slice(0, lim); return json({ data: l, next_before_id: more ? l[l.length - 1].id : null });
    }
    case a === "fixed-assets" && req.method === "POST": {
      if (ST.assets.some(x => x.kode === body.kode)) return err(`Kode aset '${body.kode}' sudah dipakai.`, 409);
      const x = mk(ST.nextId++, body.kode, body.nama, body.category_id, "aktif", { tanggal_perolehan: body.tanggal_perolehan, harga_perolehan: body.harga_perolehan, nilai_residu: body.nilai_residu || "0", umur_bulan: body.umur_bulan || (ST.cats.find(c => c.id === body.category_id) || {}).umur_default_bulan || 48, keterangan: body.keterangan || null });
      ST.assets.push(x); return json({ data: x }, 201);
    }
    case !!(m = a.match(/^fixed-assets\/(\d+)\/schedule$/)): return json({ data: ST.sched[+m[1]] || [] });
    case !!(m = a.match(/^fixed-assets\/(\d+)$/)): {
      const x = ST.assets.find(z => z.id === +m[1]); if (!x) return err("tidak ada", 404);
      if (req.method === "DELETE") { if (ST.sched[x.id]) return err("Aset sudah punya jadwal penyusutan dan tidak bisa dihapus.", 409); ST.assets = ST.assets.filter(z => z !== x); return json(null, 204); }
      if (x.status === "dilepas") return err("Aset sudah dilepas dan tidak bisa diubah. Void disposisinya bila salah.", 409);
      if (["category_id", "harga_perolehan", "nilai_residu", "umur_bulan", "tanggal_perolehan"].some(k => k in body) && ST.sched[x.id]) return err("Aset sudah punya jadwal penyusutan. Harga, residu, umur, tanggal, dan kategori tidak bisa diubah di sini.", 409);
      Object.assign(x, body); return json({ data: x });
    }
  }
  return json({ message: "tidak ada: " + a }, 404);
}
let pass = 0, fail = 0; const failures = [];
const ok = (cond, name) => { cond ? pass++ : (fail++, failures.push(name)); console.log((cond ? "  ok   " : "  GAGAL ") + name); };
(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r));
  const base = "http://127.0.0.1:" + server.address().port;
  const get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const errors = [];
  async function open(role, hash, vp, pre) {
    await get("/__role?r=" + role); await get("/__reset"); if (pre) await pre();
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, deviceScaleFactor: 1 });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(role + ": " + m.text()); });
    await pgx.goto(base + "/app" + (hash || ""));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText(), cnt = (p, sel) => p.locator(sel).count();
  const posts = () => get("/__posts"), log = () => get("/__log"), state = () => get("/__state");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const rows = p => p.$$eval("tbody tr.row", t => t.map(r => r.innerText.replace(/\s+/g, " ").trim()));
  const bodyOf = (s, pre) => JSON.parse(s.slice(pre.length));

  console.log("Daftar Aset Tetap");
  let p = await open("Owner", "#/aset_tetap"); await p.waitForSelector("tr.row");
  let r = await rows(p);
  ok(r.length === 3 && /AST-003/.test(r[0]), "tiga aset tampil, terbaru dulu");
  ok(/2026-01-15/.test(r[2]) && !/T00:00/.test(r[2]), "tanggal ISO dipotong menjadi tanggal murni");
  ok(/Rp 150\.000\.000/.test(r[1]) && /Kendaraan/.test(r[1]), "harga dan nama kategori tampil");
  ok((await cnt(p, "tbody b")) === 0 && /Laptop <b>Kasir<\/b>/.test(r[2]), "nama aset di-escape (tidak jadi elemen HTML)");
  ok(/Dilepas/.test(r[0]) && /Aktif/.test(r[1]), "status Aktif dan Dilepas");
  await p.selectOption("#ms", "dilepas"); await p.waitForFunction(() => document.querySelectorAll("tr.row").length === 1);
  ok((await log()).some(x => /fixed-assets\?.*status=dilepas/.test(x)), "filter status dikirim ke server");
  await p.selectOption("#ms", ""); await p.waitForFunction(() => document.querySelectorAll("tr.row").length === 3);
  await p.selectOption("#mc", "1"); await p.waitForFunction(() => document.querySelectorAll("tr.row").length === 1);
  ok((await log()).some(x => /category_id=1/.test(x)), "filter kategori dikirim ke server");
  await p.selectOption("#mc", "");

  console.log("Detail, jadwal, dan kunci");
  await p.click('tr.row[data-id="2"]'); await p.waitForSelector("#pg h3 + .warn, #pg .tw table th.r");
  await p.waitForFunction(() => /Jadwal penyusutan/.test(document.querySelector("#pg").innerText));
  ok(/Rp 146\.875\.000/.test(await text(p, "#pg")), "jadwal penyusutan tampil dengan nilai buku");
  ok((await p.locator("#fh").isDisabled()) && (await p.locator("#fc").isDisabled()) && !(await p.locator("#fn").isDisabled()), "harga dan kategori terkunci, nama masih bisa diubah");
  await p.fill("#fn", "Mobil Box Baru"); await p.click("#sv"); await p.waitForFunction(() => /Aset diperbarui/.test(document.querySelector("#ts").textContent));
  let ps = await posts(); ok(ps.length === 1 && /^PUT fixed-assets\/2 \{"nama":"Mobil Box Baru"\}$/.test(ps[0]), "PUT hanya berisi isian yang berubah (tanpa kunci keuangan)");
  await p.click('tr.row[data-id="3"]');
  ok((await cnt(p, "#sv")) === 0 && (await p.locator("#fn").isDisabled()) && /sudah dilepas/.test(await text(p, "#pg")), "aset dilepas: baca saja, tanpa tombol Simpan");
  await p.click('tr.row[data-id="1"]'); await p.waitForFunction(() => /Belum ada penyusutan/.test(document.querySelector("#pg").innerText));
  ok(!(await p.locator("#fh").isDisabled()), "aset tanpa jadwal: harga bisa diubah");
  await shot(p, "aset_detail");

  console.log("Tambah aset");
  await p.click("#ad"); await p.waitForSelector("#fk");
  await p.click("#sv"); ok(/Kode wajib/.test(await text(p, "#de")), "kode wajib");
  await p.fill("#fk", "AST-010"); await p.fill("#fn", "Mesin <i>Fotokopi</i>"); await p.click("#sv"); ok(/Pilih kategori/.test(await text(p, "#de")), "kategori wajib");
  await p.selectOption("#fc", "2"); await p.fill("#ft", "2026-03-01"); await p.fill("#fh", "1.500.000"); await p.click("#sv");
  ok(/tanpa pemisah ribuan/.test(await text(p, "#de")), "harga dengan pemisah ribuan ditolak");
  await p.fill("#fh", "0"); await p.click("#sv"); ok(/lebih dari nol/.test(await text(p, "#de")), "harga nol ditolak");
  await p.fill("#fh", "1500000"); await p.fill("#fu", "700"); await p.click("#sv"); ok(/1 sampai 600/.test(await text(p, "#de")), "umur di luar 1-600 ditolak");
  ok((await posts()).length === 1, "validasi layar tidak mengirim permintaan");
  await p.fill("#fu", ""); await p.click("#sv"); await p.waitForFunction(() => /Aset ditambahkan/.test(document.querySelector("#ts").textContent));
  ps = await posts(); let b = bodyOf(ps[1], "POST fixed-assets ");
  ok(b.kode === "AST-010" && b.category_id === 2 && b.harga_perolehan === "1500000" && b.nilai_residu === "0" && !("umur_bulan" in b), "POST: kode, kategori angka, harga string desimal, residu 0, umur dikosongkan (ikut default kategori)");
  await p.waitForFunction(() => document.querySelectorAll("tr.row").length === 4);
  ok((await rows(p)).some(x => /Mesin <i>Fotokopi<\/i>/.test(x)) && (await cnt(p, "tbody i")) === 0, "aset baru muncul di daftar (di-escape)");
  await p.click("#ad"); await p.waitForSelector("#fk");
  await p.fill("#fk", "AST-010"); await p.fill("#fn", "Ganda"); await p.selectOption("#fc", "1"); await p.fill("#ft", "2026-03-01"); await p.fill("#fh", "100"); await p.click("#sv");
  await p.waitForSelector("#de .warn"); ok(/sudah dipakai/.test(await text(p, "#de")) && !(await p.locator("#sv").isDisabled()), "kode ganda dari server tampil di panel dan Simpan bisa dicoba lagi");

  console.log("Hapus");
  await p.click('tr.row[data-id="2"]'); await p.click("#dl"); await p.waitForSelector("#dlg .btn.d");
  await p.click("#dok"); await p.waitForSelector("#dde .warn");
  ok(/jadwal penyusutan dan tidak bisa dihapus/.test(await text(p, "#dde")) && (await cnt(p, "#ov.on")) === 1, "hapus aset berjadwal ditolak server, pesan tampil di dialog");
  await p.click("#dx"); await p.click('tr.row[data-id="1"]'); await p.click("#dl"); await p.click("#dok"); await p.waitForFunction(() => !document.querySelector("#ov.on"));
  ps = await posts(); ok(ps[ps.length - 1] === "DELETE fixed-assets/1 ", "DELETE /fixed-assets/1 dikirim");
  await p.waitForFunction(() => !document.querySelector('tr.row[data-id="1"]'));
  ok(true, "aset hilang dari daftar");

  console.log("Muat lainnya");
  p = await open("Owner", "#/aset_tetap", null, () => get("/__many")); await p.waitForSelector("tr.row");
  ok((await cnt(p, "tr.row")) === 50 && (await cnt(p, "#more")) === 1, "50 baris pertama dan tautan Muat lainnya");
  await p.click("#more"); await p.waitForFunction(() => document.querySelectorAll("tr.row").length === 63);
  ok((await log()).some(x => /before_id=/.test(x)), "halaman berikut memakai before_id");

  console.log("Kategori Aset");
  p = await open("Owner", "#/kategori_aset"); await p.waitForSelector("tr.row");
  ok((await rows(p)).length === 2, "dua kategori tampil");
  await p.click('tr.row >> nth=0'); await p.waitForSelector("#mf_kode");
  ok(await p.locator("#mf_kode").isDisabled(), "kode kategori tidak bisa diubah saat ubah");
  await p.click("#ad"); await p.waitForSelector("#mf_kode");
  await p.fill("#mf_kode", "TNH"); await p.fill("#mf_nama", "Tanah <b>"); await p.selectOption("#mf_akun_aset_id", "11"); await p.selectOption("#mf_akun_akumulasi_id", "12"); await p.selectOption("#mf_akun_beban_id", "13"); await p.fill("#mf_umur_default_bulan", "240");
  await p.click("#sv"); await p.waitForFunction(() => document.querySelectorAll("tr.row").length === 3);
  const pc = (await posts()).find(x => /^POST asset-categories /.test(x)); b = bodyOf(pc, "POST asset-categories ");
  ok(b.kode === "TNH" && b.akun_aset_id === 11 && b.akun_akumulasi_id === 12 && b.akun_beban_id === 13 && b.umur_default_bulan === 240, "POST kategori: kode, tiga akun sebagai angka, umur default angka");
  ok((await cnt(p, "tbody b")) === 0, "nama kategori di-escape");

  console.log("Hak akses");
  p = await open("Kasir", "#/aset_tetap"); await p.waitForSelector("tr.row");
  ok((await cnt(p, "#ad")) === 0, "Kasir (hanya lihat) tidak melihat tombol Baru");
  await p.click('tr.row[data-id="2"]');
  ok((await cnt(p, "#sv")) === 0 && (await cnt(p, "#dl")) === 0, "Kasir tidak melihat Simpan dan Hapus");
  await p.goto(base + "/app#/kategori_aset"); await p.waitForSelector("#pg .hd");
  ok(/Tidak ada akses/.test(await text(p, "#pg")), "kategori aset ditolak untuk Kasir");

  p = await open("Owner", "#/aset_tetap", { width: 390, height: 800 }); await p.waitForSelector("tr.row");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "layar sempit: halaman tidak melebar");
  await shot(p, "aset_sempit");
  ok(errors.length === 0, "tidak ada galat konsol/halaman" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log(failures.join("\n")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(2); });
