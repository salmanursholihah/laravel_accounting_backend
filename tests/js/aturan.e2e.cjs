/* Uji layar Aturan Persetujuan (langkah 4l) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru ApprovalRuleController: satu aturan per (doc_type, aksi) (422 bila ganda), kunci kondisi tak dikenal ditolak,
   DELETE hanya menonaktifkan, jenis dokumen/aksi tidak berubah lewat PUT, hak khusus ubah_preferensi (403 tanpa hak). PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/aturan.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const g = (f, a) => ({ fitur: f, aksi: a });
const PERMS = { Owner: [g("dashboard", "view"), g("khusus", "ubah_preferensi")], Admin: [g("dashboard", "view"), g("khusus", "ubah_preferensi")], Kasir: [g("dashboard", "view")] };
const ROLES = [{ id: 1, nama: "Owner" }, { id: 2, nama: "Akuntan" }, { id: 3, nama: "Kasir" }, { id: 4, nama: "Gudang <b>X</b>" }];
const TYPES = ["bank_transfer", "cash_payment", "sales_invoice", "stock_adjustment", "tipe_baru"];
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {};
const fresh = () => ({
  rules: [
    { id: 1, doc_type: "cash_payment", aksi: "post", kondisi_json: { amount_gte: 5000000 }, approver_role_id: 2, is_aktif: true },
    { id: 2, doc_type: "stock_adjustment", aksi: "post", kondisi_json: null, approver_role_id: 2, is_aktif: true },
    { id: 3, doc_type: "*", aksi: "void", kondisi_json: null, approver_role_id: 1, is_aktif: true },
    { id: 4, doc_type: "sales_invoice", aksi: "post", kondisi_json: { amount_gte: 10000000, creator_role_not_in: ["Akuntan", "Gudang <b>X</b>"] }, approver_role_id: 1, is_aktif: false },
    { id: 5, doc_type: "tipe_lama", aksi: "post", kondisi_json: { kunci_baru: 1 }, approver_role_id: 99, is_aktif: true },
  ], next: 6,
});
ST = fresh();
const nm = id => (ROLES.find(r => r.id === id) || {}).nama || null;
const present = r => ({ ...r, approver_role_nama: nm(r.approver_role_id) });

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
  if (!/^(auth\/me|session|company|dashboard|approvals)/.test(a)) (req.method === "GET" ? LOG.push(a) : POSTS.push(req.method + " " + a + " " + raw));
  const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code); }
  const v422 = (k, m) => json({ message: m, errors: { [k]: [m] } }, 422);
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { public_id: "u1", name: "Budi", email: "x@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} });
    case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] });
    case a === "dashboard": return json({ data: { tanggal: "2026-11-20", widgets: {} } });
    case a.startsWith("approvals"): return json({ data: [], next_before_id: null });
  }
  if (a.startsWith("approval-rules") && !PERMS[ROLE].some(x => x.fitur === "khusus")) return json({ message: "Tidak ada hak." }, 403);
  switch (true) {
    case a === "approval-rules" && req.method === "GET": return json({ data: ST.rules.map(present) });
    case a === "approval-rules/options": return json({ data: { roles: ROLES, doc_types: TYPES } });
    case a === "approval-rules" && req.method === "POST": {
      if (ST.rules.some(r => r.doc_type === body.doc_type && r.aksi === body.aksi)) return v422("doc_type", "Aturan untuk dokumen dan aksi ini sudah ada; ubah aturan yang ada.");
      if (!ROLES.some(r => r.id === body.approver_role_id)) return v422("approver_role_id", "Role penyetuju tidak ditemukan.");
      const k = body.kondisi_json; if (k && Object.keys(k).some(x => !["amount_gte", "creator_role_not_in"].includes(x))) return v422("kondisi_json", "Kunci kondisi tidak dikenal.");
      const r = { id: ST.next++, doc_type: body.doc_type, aksi: body.aksi, kondisi_json: k || null, approver_role_id: body.approver_role_id, is_aktif: body.is_aktif !== false };
      ST.rules.push(r); return json({ data: present(r) }, 201);
    }
    case !!(m = a.match(/^approval-rules\/(\d+)$/)): {
      const r = ST.rules.find(x => x.id === +m[1]); if (!r) return json({ message: "tidak ada" }, 404);
      if (req.method === "DELETE") { r.is_aktif = false; return json({ data: present(r) }); }
      if ("kondisi_json" in body) r.kondisi_json = body.kondisi_json;
      if ("approver_role_id" in body) r.approver_role_id = body.approver_role_id;
      if ("is_aktif" in body) r.is_aktif = !!body.is_aktif;
      return json({ data: present(r) });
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
  async function open(role, hash, vp) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, deviceScaleFactor: 1 });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(role + ": " + m.text()); });
    await pgx.goto(base + "/app" + (hash || ""));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), state = () => get("/__state");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();
  const rows = p => p.$$eval("tbody tr", t => t.map(r => r.innerText.replace(/\s+/g, " ").trim()));

  /* ===== pintu masuk dan daftar ===== */
  console.log("Pintu masuk dan daftar");
  let p = await open("Owner", "#/persetujuan");
  ok((await cnt(p, "#al")) === 1, "Kotak Persetujuan menampilkan tombol Aturan persetujuan untuk pemegang hak ubah_preferensi");
  await p.click("#al"); await p.waitForSelector("tbody tr");
  ok((await p.evaluate(() => location.hash)) === "#/aturan_persetujuan", "tombol membuka #/aturan_persetujuan");
  let r = await rows(p);
  ok(r.length === 5, "lima aturan tampil");
  ok(/Pembayaran Kas\/Bank.*Posting.*Nominal mulai Rp 5\.000\.000.*Akuntan.*Aktif/.test(r[0]), "aturan nominal: dokumen, aksi, ambang, penyetuju, status");
  ok(/Penyesuaian Persediaan.*Selalu berlaku/.test(r.find(x => /Penyesuaian/.test(x))), "tanpa kondisi tampil Selalu berlaku");
  ok(/Semua dokumen.*Pembatalan.*Selalu berlaku.*Owner/.test(r.find(x => /Semua dokumen/.test(x))), "aturan * untuk void tampil sebagai Semua dokumen");
  const off = r.find(x => /Faktur Penjualan/.test(x));
  ok(/Nominal mulai Rp 10\.000\.000/.test(off) && /selain Akuntan, Gudang <b>X<\/b>/.test(off) && /Nonaktif/.test(off), "kondisi pembuat tampil sebagai teks (tidak dieksekusi sebagai HTML) dan aturan nonaktif ditandai");
  ok(/tipe_lama/.test(r[r.length - 1]) && /Ketentuan lain: kunci_baru/.test(r[r.length - 1]) && /Peran #99/.test(r[r.length - 1]), "jenis dokumen, kunci kondisi, dan peran yang tidak dikenal tidak membuat layar gagal");
  ok((await cnt(p, "tbody b")) === 0, "tidak ada elemen <b> hasil injeksi dari nama peran");
  ok((await cnt(p, "[data-v]")) === 1 && (await cnt(p, "[data-x]")) === 4, "aturan nonaktif punya Aktifkan, aturan aktif punya Nonaktifkan");
  await shot(p, "aturan_daftar");

  /* ===== tambah ===== */
  console.log("Tambah aturan");
  await p.click("#rn"); await p.waitForSelector("#dlg #fd");
  await p.click("#dok");
  ok(/Pilih jenis dokumen/.test(await text(p, "#de")), "jenis dokumen wajib");
  await p.selectOption("#fd", "bank_transfer"); await p.click("#dok");
  ok(/Pilih peran penyetuju/.test(await text(p, "#de")), "peran penyetuju wajib");
  await p.selectOption("#fp", "2"); await p.fill("#fn", "abc"); await p.click("#dok");
  ok(/angka nol atau lebih/.test(await text(p, "#de")), "nominal bukan angka ditolak di layar");
  ok((await posts()).length === 0, "validasi layar tidak mengirim permintaan");
  await p.selectOption("#fd", "cash_payment"); await p.fill("#fn", "1000"); await p.click("#dok");
  ok(/sudah ada/.test(await text(p, "#de")) && (await posts()).length === 0, "aturan ganda dicegah di layar sebelum dikirim");
  await p.selectOption("#fd", "bank_transfer"); await p.fill("#fn", "7500000");
  ok((await cnt(p, "#dlg [data-rn]")) === 4, "empat peran tampil sebagai pilihan pembuat");
  await p.check('#dlg [data-rn="2"]');
  await p.click("#dok"); await p.waitForFunction(() => !document.querySelector("#ov.on"));
  let ps = await posts();
  ok(ps.length === 1 && /^POST approval-rules /.test(ps[0]), "satu POST dikirim");
  let b = JSON.parse(ps[0].replace(/^POST approval-rules /, ""));
  ok(b.doc_type === "bank_transfer" && b.aksi === "post" && b.approver_role_id === 2 && b.kondisi_json.amount_gte === 7500000 && b.kondisi_json.creator_role_not_in.length === 1 && b.kondisi_json.creator_role_not_in[0] === "Kasir", "isi POST: jenis, aksi, penyetuju, ambang angka, pembuat selain Kasir");
  await p.waitForFunction(() => document.querySelectorAll("tbody tr").length === 6);
  ok((await rows(p)).some(x => /Transfer Bank.*7\.500\.000.*Kasir/.test(x)), "aturan baru muncul di daftar");
  ok(/Aturan ditambahkan/.test(await text(p, "#ts")), "toast sukses");

  await p.click("#rn"); await p.waitForSelector("#dlg #fd");
  await p.selectOption("#fd", "*"); await p.selectOption("#fa", "post"); await p.selectOption("#fp", "1");
  await p.click("#dok"); await p.waitForFunction(() => !document.querySelector("#ov.on"));
  b = JSON.parse((await posts())[1].replace(/^POST approval-rules /, ""));
  ok(b.doc_type === "*" && b.kondisi_json === null, "tanpa nominal dan tanpa peran pembuat, kondisi dikirim null");

  /* galat server tampil di dialog */
  await p.click("#rn"); await p.waitForSelector("#dlg #fd");
  await get("/__fail?p=approval-rules&code=422&msg=" + encodeURIComponent("Role penyetuju tidak ditemukan."));
  await p.selectOption("#fd", "tipe_baru"); await p.selectOption("#fp", "1"); await p.click("#dok");
  await p.waitForSelector("#de .warn");
  ok((await posts()).length === 3 && /Role penyetuju tidak ditemukan/.test(await text(p, "#de")) && (await cnt(p, "#ov.on")) === 1, "galat server tampil di dialog dan dialog tetap terbuka");
  ok(!(await p.locator("#dok").isDisabled()), "tombol Simpan bisa dicoba lagi setelah galat");
  await p.click("#dx");

  /* ===== ubah ===== */
  console.log("Ubah aturan");
  await get("/__reset"); await p.reload(); await p.waitForSelector("tbody tr");
  await p.click('[data-e="1"]'); await p.waitForSelector("#dlg #fn");
  ok((await cnt(p, "#fd")) === 0 && (await p.locator("#dlg input[disabled]").count()) === 2, "jenis dokumen dan aksi tidak bisa diubah (dikunci)");
  ok((await p.inputValue("#fn")) === "5000000" && (await p.inputValue("#fp")) === "2" && (await p.isChecked("#fo")), "form terisi dari aturan");
  await p.fill("#fn", "2.500.000"); await p.click("#dok");
  ok(/tanpa pemisah ribuan/.test(await text(p, "#de")), "pemisah ribuan ditolak, bukan dibaca salah");
  await p.fill("#fn", ""); await p.selectOption("#fp", "1"); await p.uncheck("#fo"); await p.click("#dok");
  await p.waitForFunction(() => !document.querySelector("#ov.on"));
  b = JSON.parse((await posts())[0].replace(/^PUT approval-rules\/1 /, ""));
  ok(b.kondisi_json === null && b.approver_role_id === 1 && b.is_aktif === false && !("doc_type" in b) && !("aksi" in b), "PUT: kondisi dikosongkan (null), penyetuju diganti, nonaktif, tanpa jenis/aksi");
  await p.waitForFunction(() => /Nonaktif/.test(document.querySelector('tr[data-id="1"] .bd').innerText));
  ok(/Selalu berlaku/.test((await rows(p))[0]) && /Owner/.test((await rows(p))[0]), "daftar menampilkan kondisi kosong, penyetuju baru, dan status nonaktif");

  /* peran penyetuju yang tidak ada di pilihan tetap bisa dilihat dan dipertahankan */
  await p.click('[data-e="5"]'); await p.waitForSelector("#dlg #fp");
  ok((await p.inputValue("#fp")) === "99" && /Peran #99/.test(await text(p, "#fp")), "peran yang tak ada di daftar pilihan tetap terpilih dan tidak diganti diam-diam");
  await p.click("#dx");

  /* ===== nonaktifkan dan aktifkan ===== */
  console.log("Nonaktifkan dan aktifkan");
  await get("/__reset"); await p.reload(); await p.waitForSelector("tbody tr");
  await p.click('[data-x="3"]'); await p.waitForSelector("#dlg .btn.d");
  ok(/tidak punya aturan khusus bisa dibatalkan tanpa persetujuan/.test(await text(p, "#dlg")), "dialog aturan * menjelaskan akibatnya");
  await p.click("#dx"); ok((await posts()).length === 0, "Batal tidak mengirim apa pun");
  await p.click('[data-x="3"]'); await p.click("#dok"); await p.waitForFunction(() => !document.querySelector("#ov.on"));
  ps = await posts(); ok(ps.length === 1 && ps[0] === "DELETE approval-rules/3 ", "DELETE /approval-rules/3 dikirim sekali");
  await p.waitForFunction(() => /Nonaktif/.test(document.querySelector('tr[data-id="3"] .bd').innerText));
  ok((await state()).rules.length === 5 && (await state()).rules.find(x => x.id === 3).is_aktif === false, "aturan tidak dihapus, hanya nonaktif");
  await p.click('[data-v="3"]'); await p.waitForFunction(() => /Aktif/.test(document.querySelector('tr[data-id="3"] .bd').innerText) && !/Nonaktif/.test(document.querySelector('tr[data-id="3"] .bd').innerText));
  ps = await posts(); ok(/^PUT approval-rules\/3 \{"is_aktif":true\}$/.test(ps[1]), "Aktifkan mengirim PUT is_aktif true");
  await get("/__fail?p=approval-rules/2&code=500&msg=Server%20gagal");
  await p.click('[data-x="2"]'); await p.click("#dok"); await p.waitForSelector("#de .warn");
  ok(/Server gagal/.test(await text(p, "#de")) && (await cnt(p, "#ov.on")) === 1, "galat saat menonaktifkan tampil di dialog");
  await p.click("#dx");

  /* ===== hak akses ===== */
  console.log("Hak akses");
  p = await open("Kasir", "#/persetujuan");
  ok((await cnt(p, "#al")) === 0, "Kasir tidak melihat tombol Aturan persetujuan");
  await p.goto(base + "/app#/aturan_persetujuan"); await p.waitForSelector("#pg .hd");
  ok(/Tidak ada akses/.test(await text(p, "#pg")) && (await cnt(p, "#rn")) === 0, "alamat langsung ditolak untuk Kasir, tanpa tombol tambah");
  ok(!(await (await get("/__log")).some(x => /approval-rules/.test(x))), "Kasir tidak memanggil /approval-rules");
  p = await open("Admin", "#/aturan_persetujuan");
  await p.waitForSelector("tbody tr");
  ok((await rows(p)).length === 5, "Admin (hak ubah_preferensi) bisa membuka layar dari alamat langsung");
  await p.click("#rb"); await p.waitForSelector(".tabs");
  ok((await p.evaluate(() => location.hash)) === "#/persetujuan", "tautan kembali menuju Kotak Persetujuan");
  await p.goBack(); await p.waitForSelector("tbody tr");
  ok((await p.evaluate(() => location.hash)) === "#/aturan_persetujuan", "tombol kembali peramban memulihkan layar aturan");

  /* galat muat */
  p = await open("Owner");
  await get("/__fail?p=approval-rules/options&code=500&msg=Gagal%20memuat");
  await p.goto(base + "/app#/aturan_persetujuan"); await p.waitForSelector("#rt");
  ok(/Gagal memuat/.test(await text(p, ".warn.e")) && await p.locator("#rn").isDisabled(), "galat muat: pesan + Coba lagi, tombol Tambah nonaktif");
  await p.click("#rt"); await p.waitForSelector("tbody tr");
  ok((await rows(p)).length === 5 && !(await p.locator("#rn").isDisabled()), "Coba lagi memulihkan daftar");

  /* layar sempit */
  p = await open("Owner", "#/aturan_persetujuan", { width: 390, height: 800 });
  await p.waitForSelector("tbody tr");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "layar sempit: halaman tidak melebar (tabel menggulir di dalam wadahnya)");
  await p.click("#rn"); await p.waitForSelector("#dlg #fd"); await shot(p, "aturan_form_sempit");
  ok(await p.evaluate(() => { const d = document.querySelector("#dlg").getBoundingClientRect(); return d.left >= 0 && d.right <= window.innerWidth + 1; }), "layar sempit: dialog form muat di layar");

  ok(errors.length === 0, "tidak ada galat konsol/halaman" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log(failures.join("\n")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(2); });
