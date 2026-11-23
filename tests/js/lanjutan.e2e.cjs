/* Uji layar langkah 4n-4q di Chromium sungguhan dengan server tiruan: Disposisi Aset Tetap, Penomoran, Saldo Awal, Preferensi (+Akun Sistem), Jurnal Koreksi.
   Server tiruan meniru aturan controller (format penomoran, kunci posting saldo awal, 422 metode persediaan, dll). PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/lanjutan.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });
const g = (f, a) => ({ fitur: f, aksi: a });
const CRUD = f => ["view", "create", "update", "delete", "post", "void"].map(a => g(f, a));
const PERMS = {
  Owner: [g("dashboard", "view"), ...CRUD("disposisi_aset_tetap"), ...CRUD("jurnal_umum"), g("penomoran", "view"), g("penomoran", "update"), g("preferensi", "view"), g("khusus", "ubah_preferensi"), g("khusus", "jurnal_koreksi")],
  Kasir: [g("dashboard", "view"), g("disposisi_aset_tetap", "view"), g("jurnal_umum", "view"), g("penomoran", "view"), g("preferensi", "view")],
};
const ACC = [{ id: 11, kode: "1-1100", nama: "Kas", tipe: "asset", is_header: false, is_aktif: true }, { id: 12, kode: "1-1200", nama: "Piutang", tipe: "asset", is_header: false, is_aktif: true }, { id: 13, kode: "1-1000", nama: "Aset Induk", tipe: "asset", is_header: true, is_aktif: true }, { id: 21, kode: "2-1100", nama: "Utang", tipe: "liability", is_header: false, is_aktif: true }];
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {};
const fresh = () => ({
  num: [{ doc_type: "journal", label: "Jurnal", prefix: "JU", format: "{PREFIX}/{YYYY}/{MM}/{SEQ:5}", reset: "monthly", contoh_berikut: "JU/2026/11/00001" }, { doc_type: "sales_invoice", label: "Faktur Penjualan", prefix: "INV", format: "{PREFIX}/{YYYY}/{MM}/{SEQ:5}", reset: "monthly", contoh_berikut: "INV/2026/11/00001" }],
  cfg: { mode_pajak: "pkp", metode_persediaan: "average", izinkan_stok_minus: false, toleransi_kirim_persen: 5, aturan_awal_penyusutan: "acquisition_month", tanggal_void_periode_terkunci: "today", kebijakan_draft_akhir_bulan: "warn" },
  sys: [{ kunci_akun: "piutang_usaha", label: "Piutang Usaha", tipe_diizinkan: ["asset"], account: { id: 12, kode: "1-1200", nama: "Piutang" } }, { kunci_akun: "utang_usaha", label: "Utang Usaha", tipe_diizinkan: ["liability"], account: null }],
  ob: { status: "draft", nomor: null, rows: [] }, os: { rows: [] },
  disp: [], nextD: 1,
  jr: [{ id: 7, nomor: "JU/2026/11/00007", tanggal: "2026-11-10", tipe: "general", status: "posted", memo: "Uji", total_debit: "100000", total_kredit: "100000", lines: [{ kode: "1-1100", nama: "Kas", debit: "100000.0000", kredit: "0", memo: "" }, { kode: "4-1000", nama: "Penjualan", debit: "0", kredit: "100000.0000", memo: "" }] }],
});
ST = fresh();
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
const dpres = d => ({ id: d.id, nomor: d.nomor, status: d.status, tanggal: d.tanggal, asset: { id: 1, kode: "AST-001", nama: "Laptop" }, nilai_pelepasan: d.nilai_pelepasan, akun_penerimaan_id: d.akun_penerimaan_id, alasan: d.alasan, memo: d.memo, harga_perolehan: d.harga_perolehan || null, akumulasi: d.akumulasi || null, nilai_buku: d.nilai_buku || null, laba_rugi: d.laba_rugi || null, journal_id: null, version: d.version, alasan_void: d.alasan_void || null });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; ST = fresh(); return json({}); }
  if (p === "/__log") return json(LOG); if (p === "/__posts") return json(POSTS); if (p === "/__state") return json(ST);
  if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/app") { const html = fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1"); res.writeHead(200, { "Content-Type": "text/html" }); return res.end(html); }
  if (p.startsWith("/kasira/")) { const f = path.join(ROOT, "public", p); if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); } res.writeHead(200, { "Content-Type": MIME[path.extname(f)] || "text/plain" }); return res.end(fs.readFileSync(f)); }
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
    case a.startsWith("customers"): return json({ data: [{ id: 1, contact_id: 5, kode: "C1", nama: "Budi Pelanggan" }] });
    case a.startsWith("suppliers"): return json({ data: [{ id: 2, contact_id: 6, kode: "S1", nama: "Sari Pemasok" }] });
    case a.startsWith("contacts"): return err("tidak ada: contacts", 404);
    case a.startsWith("items"): return json({ data: [{ id: 3, kode: "BRG1", nama: "Beras", unit_id: 1 }] });
    case a.startsWith("warehouses"): return json({ data: [{ id: 4, kode: "GD1", nama: "Gudang Utama" }] });
    case a.startsWith("fixed-assets"): return json({ data: [{ id: 1, kode: "AST-001", nama: "Laptop", status: "aktif" }], next_before_id: null });
    // numbering
    case a === "numbering": return json({ data: ST.num });
    case !!(m = a.match(/^numbering\/(\w+)$/)): { const r = ST.num.find(x => x.doc_type === m[1]); if (!/\{SEQ(:\d+)?\}/.test(body.format)) return err("Format wajib memuat {SEQ} atau {SEQ:n}.", 422); Object.assign(r, body, { contoh_berikut: body.prefix + "/0001" }); return json({ data: r }); }
    // settings + system accounts
    case a === "settings" && req.method === "GET": return json({ data: ST.cfg });
    case a === "settings": { if (ROLE !== "Owner") return err("Tidak ada hak.", 403); if (body.metode_persediaan && body.metode_persediaan !== ST.cfg.metode_persediaan && FAIL.__lock) return err("Metode persediaan tidak bisa diganti setelah ada transaksi stok.", 422); Object.assign(ST.cfg, body); return json({ data: ST.cfg }); }
    case a === "system-accounts": return json({ data: ST.sys });
    case !!(m = a.match(/^system-accounts\/(\w+)$/)): { const r = ST.sys.find(x => x.kunci_akun === m[1]); const ac = ACC.find(x => x.id === body.account_id); if (r.tipe_diizinkan.indexOf(ac.tipe) < 0) return err("Tipe akun tidak sesuai.", 422); r.account = { id: ac.id, kode: ac.kode, nama: ac.nama }; return json({ data: ST.sys }); }
    // saldo awal
    case a === "opening-balances" && req.method === "GET": return json({ data: ST.ob });
    case a === "opening-balances" && req.method === "PUT": { ST.ob.rows = body.rows.map((r, i) => ({ id: i + 1, ...r, kode: "x", nama: "x" })); return json({ data: { baris: body.rows.length } }); }
    case a === "opening-stock" && req.method === "GET": return json({ data: { status: ST.ob.status, rows: ST.os.rows } });
    case a === "opening-stock": { ST.os.rows = body.rows; return json({ data: { baris: body.rows.length } }); }
    case a === "opening-balances/post": { const need = ST.ob.rows.find(r => r.account_id === 12 && !r.contact_id); if (need) return err("Akun 1-1200 wajib memilih kontak.", 422); ST.ob.status = "posted"; ST.ob.nomor = "SA/0001"; return json({ data: { journal_id: 9, nomor: "SA/0001" } }, 201); }
    case a === "opening-balances/void": ST.ob.status = "draft"; ST.ob.nomor = null; return json({ data: { journal_id: 10 } });
    // disposisi
    case a === "asset-disposals/preview": return json({ data: { asset_id: 1, tanggal: q.get("tanggal"), nilai_pelepasan: q.get("nilai_pelepasan"), harga_perolehan: "12000000.0000", akumulasi: "3000000.0000", nilai_buku: "9000000.0000", laba_rugi: String(+q.get("nilai_pelepasan") - 9000000) + ".0000", jurnal: [{ sisi: "D", kode: "1-2190", nama: "Akum", jumlah: "3000000.0000" }, { sisi: "K", kode: "1-2100", nama: "Aset", jumlah: "12000000.0000" }] } });
    case a === "asset-disposals" && req.method === "GET": return json({ data: ST.disp.map(dpres), next_before_id: null });
    case a === "asset-disposals": { const d = { id: ST.nextD++, nomor: null, status: "draft", version: 1, ...body }; ST.disp.push(d); return json({ data: dpres(d) }, 201); }
    case !!(m = a.match(/^asset-disposals\/(\d+)$/)): { const d = ST.disp.find(x => x.id === +m[1]); if (req.method === "DELETE") { ST.disp = ST.disp.filter(x => x !== d); return json({ data: { deleted: true } }); } if (req.method === "PUT") { Object.assign(d, body, { version: d.version + 1 }); } return json({ data: dpres(d) }); }
    case !!(m = a.match(/^documents\/asset_disposal\/(\d+)\/(post|void)$/)): { const d = ST.disp.find(x => x.id === +m[1]); if (m[2] === "post") { d.status = "posted"; d.nomor = "DSP/0001"; d.harga_perolehan = "12000000.0000"; d.akumulasi = "3000000.0000"; d.nilai_buku = "9000000.0000"; d.laba_rugi = "-1000000.0000"; } else { d.status = "void"; d.alasan_void = body.alasan; } return json({ data: { status: d.status, nomor: d.nomor } }); }
    // jurnal + koreksi
    case a === "journals" && req.method === "GET": return json({ data: ST.jr, next_before_id: null });
    case !!(m = a.match(/^journals\/(\d+)$/)): return json({ data: ST.jr.find(x => x.id === +m[1]) });
    case a === "journal-corrections": { if (ROLE !== "Owner") return err("Tidak ada hak.", 403); ST.jr.push({ id: 8, nomor: "KR/0001", tanggal: body.tanggal, tipe: "correction", status: "posted", memo: "Koreksi", lines: [] }); return json({ data: { id: 8, nomor: "KR/0001", tanggal: body.tanggal } }, 201); }
  }
  return json({ message: "tidak ada: " + a }, 404);
}
let pass = 0, fail = 0; const failures = [];
const ok = (cond, name) => { cond ? pass++ : (fail++, failures.push(name)); console.log((cond ? "  ok   " : "  GAGAL ") + name); };
(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r));
  const base = "http://127.0.0.1:" + server.address().port, get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const errors = [];
  async function open(role, hash, vp) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 } });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", mm => { if (mm.type() === "error" && !/Failed to load resource|net::ERR/.test(mm.text())) errors.push(role + ": " + mm.text()); });
    await pgx.goto(base + "/app" + (hash || "")); await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const txt = (p, sel) => p.locator(sel).innerText(), cnt = (p, sel) => p.locator(sel).count();
  const posts = () => get("/__posts"), log = () => get("/__log");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const body = (s, pre) => JSON.parse(s.slice(pre.length));
  const ver = async (p, w) => { await p.waitForTimeout(w || 250); };

  console.log("Penomoran");
  let p = await open("Owner", "#/penomoran"); await p.waitForSelector("tbody tr");
  ok((await cnt(p, "tbody tr")) === 2 && /JU\/2026\/11\/00001/.test(await txt(p, "tbody")), "dua jenis dokumen dan contoh nomor tampil");
  await p.fill("#q", "faktur"); ok((await cnt(p, "tbody tr")) === 1, "pencarian menyaring jenis dokumen");
  await p.click("[data-t=sales_invoice]"); await p.fill("#nf", "{PREFIX}/{YYYY}"); await p.click("#ok");
  ok(/SEQ/.test(await txt(p, "#de")) && (await posts()).length === 0, "format tanpa {SEQ} ditolak di layar, tidak dikirim");
  await p.fill("#nf", "{PREFIX}/{YYYY}/{SEQ:4}"); await p.selectOption("#nr", "monthly"); await p.click("#ok");
  ok(/bulan/i.test(await txt(p, "#de")), "reset bulanan tanpa {MM} ditolak di layar");
  await p.fill("#nf", "{PREFIX}/{YYYY}/{MM}/{SEQ:4}"); await p.fill("#np", "FJ!"); await p.click("#ok");
  ok(/Awalan/.test(await txt(p, "#de")), "awalan dengan karakter terlarang ditolak");
  await p.fill("#np", "FJ"); await p.click("#ok"); await p.waitForSelector("#de", { state: "detached" }).catch(() => {});
  await ver(p); const ps = await posts();
  ok(ps.length === 1 && /^PUT numbering\/sales_invoice /.test(ps[0]) && body(ps[0], "PUT numbering/sales_invoice ").prefix === "FJ", "PUT numbering/sales_invoice berisi awalan baru");
  ok(/FJ\/0001/.test(await txt(p, "tbody")), "daftar menampilkan contoh nomor baru");
  await shot(p, "penomoran");
  p = await open("Kasir", "#/penomoran"); await p.waitForSelector("tbody tr");
  ok((await cnt(p, "[data-t]")) === 0, "Kasir tidak punya tombol Ubah");

  console.log("Preferensi dan Akun Sistem");
  p = await open("Owner", "#/preferensi"); await p.waitForSelector("[data-p=mode_pajak]");
  ok((await p.inputValue("[data-p=mode_pajak]")) === "pkp" && (await p.inputValue("[data-p=toleransi_kirim_persen]")) === "5", "nilai pengaturan dimuat");
  ok(await p.locator("#sv").isDisabled(), "Simpan nonaktif sebelum ada perubahan");
  await p.selectOption("[data-p=mode_pajak]", "non_pkp"); await p.fill("[data-p=toleransi_kirim_persen]", "150"); await p.click("#sv");
  ok(/0 sampai 100/.test(await txt(p, "#me")) && (await posts()).length === 0, "toleransi di atas 100 ditolak di layar");
  await p.fill("[data-p=toleransi_kirim_persen]", "5"); await p.selectOption("[data-p=izinkan_stok_minus]", "1"); await p.click("#sv"); await ver(p);
  const pb = JSON.parse((await posts())[0].slice("PUT settings ".length));
  ok(JSON.stringify(pb) === JSON.stringify({ mode_pajak: "non_pkp", izinkan_stok_minus: true }), "PUT hanya mengirim isian yang berubah (boolean sungguhan)");
  ok(/Belum diatur/.test(await txt(p, "tbody")), "akun sistem yang belum diatur ditandai");
  const sel = await p.$$eval("[data-k=utang_usaha] option", o => o.map(x => x.textContent));
  ok(sel.some(x => /Utang/.test(x)) && !sel.some(x => /Kas|Induk/.test(x)), "pilihan akun disaring menurut tipe dan bukan induk");
  const selA = await p.$$eval("[data-k=piutang_usaha] option", o => o.map(x => x.textContent));
  ok(selA.some(x => /Kas/.test(x)) && !selA.some(x => /Induk/.test(x)), "akun induk (header) tidak ditawarkan untuk akun sistem bertipe aset");
  ok(await p.locator("[data-sv=utang_usaha]").isDisabled(), "Simpan akun nonaktif sampai ada pilihan");
  await p.selectOption("[data-k=utang_usaha]", "21"); await p.click("[data-sv=utang_usaha]"); await ver(p);
  ok(/PUT system-accounts\/utang_usaha \{"account_id":21\}/.test((await posts()).join("\n")) && !/Belum diatur/.test(await txt(p, "tbody")), "akun sistem tersimpan dan tanda hilang");
  await shot(p, "preferensi");
  p = await open("Kasir", "#/preferensi"); await p.waitForSelector("[data-p=mode_pajak]");
  ok((await cnt(p, "#sv")) === 0 && await p.locator("[data-p=mode_pajak]").isDisabled() && (await cnt(p, "[data-sv]")) === 0, "Kasir hanya bisa melihat");

  console.log("Saldo Awal");
  p = await open("Owner", "#/jurnal_umum"); await p.waitForSelector("#so"); await p.click("#so"); await p.waitForSelector("[data-tab=akun]");
  ok(location_hash_ok(await p.evaluate(() => location.hash)), "tombol Saldo awal membuka #/saldo_awal");
  ok(!(await log()).some(x => x.startsWith("contacts")) && (await log()).some(x => x.startsWith("customers")) && (await log()).some(x => x.startsWith("suppliers")), "kontak diambil dari customers dan suppliers");
  await p.click("#aa"); await p.selectOption("[data-a='0:account_id']", "12"); await p.fill("[data-a='0:jumlah']", "1.500.000"); await p.click("#sv");
  ok(/tanpa pemisah ribuan/.test(await txt(p, "#me")) && (await posts()).length === 0, "jumlah dengan pemisah ribuan ditolak di layar");
  await p.fill("[data-a='0:jumlah']", "1500000"); await p.click("#po"); await p.waitForFunction(() => /kontak/.test(document.querySelector("#me").innerText));
  ok(/wajib memilih kontak/.test(await txt(p, "#me")) && (await posts()).some(x => x.startsWith("POST opening-balances/post")), "posting tanpa kontak: draf tersimpan lalu pesan server tampil");
  const kon = await p.$$eval("[data-a='0:contact_id'] option", o => o.map(x => x.textContent));
  ok(kon.some(x => /Budi Pelanggan \(Pelanggan\)/.test(x)) && kon.some(x => /Sari Pemasok \(Pemasok\)/.test(x)), "pilihan kontak memuat pelanggan dan pemasok");
  await p.selectOption("[data-a='0:contact_id']", "5");
  await p.click("[data-tab=stok]"); await p.click("#as");
  await p.selectOption("[data-s='0:item_id']", "3"); await p.selectOption("[data-s='0:warehouse_id']", "4"); await p.fill("[data-s='0:qty']", "10"); await p.fill("[data-s='0:harga_satuan']", "2500");
  ok(/Rp 25\.000/.test(await txt(p, "#sn0")), "nilai baris stok dihitung (10 x 2500)");
  await p.click("#po"); await p.waitForSelector(".bd.ok"); await ver(p);
  const ps2 = await posts(), put1 = ps2.filter(x => x.startsWith("PUT opening-balances ")).pop(), put2 = ps2.filter(x => x.startsWith("PUT opening-stock ")).pop();
  ok(put1 && JSON.stringify(body(put1, "PUT opening-balances ").rows) === JSON.stringify([{ account_id: 12, contact_id: 5, jumlah: "1500000" }]), "PUT opening-balances berisi baris akun bertipe benar");
  ok(put2 && JSON.stringify(body(put2, "PUT opening-stock ").rows) === JSON.stringify([{ item_id: 3, warehouse_id: 4, qty: "10", harga_satuan: "2500" }]), "PUT opening-stock berisi baris stok");
  ok(/Diposting/.test(await txt(p, "#pg")) && (await cnt(p, "#sv")) === 0 && (await cnt(p, "#po")) === 0 && (await cnt(p, "#vd")) === 1, "setelah posting: hanya bisa dibaca, ada Void");
  await shot(p, "saldo_awal");
  await p.click("#vd"); ok(await p.locator("#ok").isDisabled(), "Void meminta alasan"); await p.fill("#rs", "salah input"); await p.click("#ok"); await ver(p);
  ok(/POST opening-balances\/void \{"alasan":"salah input"\}/.test((await posts()).join("\n")) && (await cnt(p, "#po")) === 1, "Void terkirim dan draf bisa diedit lagi");
  p = await open("Kasir", "#/saldo_awal"); await p.waitForSelector("[data-tab=akun]");
  ok((await cnt(p, "#sv")) === 0 && (await cnt(p, "#po")) === 0 && (await cnt(p, "#aa")) === 0, "Kasir tidak bisa mengubah saldo awal");

  console.log("Disposisi Aset Tetap");
  p = await open("Owner", "#/disposisi_aset_tetap"); await p.waitForSelector("#ad"); await p.click("#ad"); await p.waitForSelector("[data-f=asset_id]");
  await p.selectOption("[data-f=asset_id]", "1"); await p.fill("[data-f=tanggal]", "2026-11-20"); await p.fill("[data-f=alasan]", "Dijual"); await p.fill("[data-f=nilai_pelepasan]", "8.000.000"); await p.click("#sv");
  ok(/tanpa pemisah ribuan/.test(await txt(p, "#me")), "nilai dengan pemisah ribuan ditolak");
  await p.fill("[data-f=nilai_pelepasan]", "8000000"); await p.click("#sv");
  ok(/Akun penerimaan wajib/.test(await txt(p, "#me")) && (await posts()).length === 0, "nilai > 0 tanpa akun penerimaan ditolak di layar");
  await p.click("#pv"); await p.waitForSelector("#pvc table");
  ok(/Rp 9\.000\.000/.test(await txt(p, "#pvc")) && /Rugi/.test(await txt(p, "#pvc")) && /Akum/.test(await txt(p, "#pvc")), "pratinjau: nilai buku, rugi, dan jurnal tampil");
  ok(/asset_id=1/.test((await log()).find(x => x.startsWith("asset-disposals/preview")) || ""), "pratinjau memanggil endpoint dengan asset_id");
  await p.selectOption("[data-f=akun_penerimaan_id]", "11"); ok(await p.locator("#pvc").isHidden(), "mengubah isian menyembunyikan pratinjau lama");
  await p.click("#po"); await p.waitForSelector(".bd.ok"); await ver(p);
  const pp = await posts(), pc = pp.find(x => x.startsWith("POST asset-disposals "));
  ok(pc && JSON.stringify(body(pc, "POST asset-disposals ")) === JSON.stringify({ tanggal: "2026-11-20", asset_id: 1, nilai_pelepasan: "8000000", akun_penerimaan_id: 11, alasan: "Dijual", memo: null }), "POST asset-disposals berisi nilai sebagai string");
  ok(pp.some(x => x.startsWith("POST documents/asset_disposal/1/post")) && /DSP\/0001/.test(await txt(p, "#pg")), "Simpan & posting memanggil endpoint dokumen generik");
  ok(/Angka saat posting/.test(await txt(p, "#pg")) && (await cnt(p, "#sv")) === 0 && (await cnt(p, "#vd")) === 1, "dokumen diposting: angka snapshot tampil, hanya bisa dibaca");
  await shot(p, "disposisi");
  await p.click("#vd"); await p.fill("#rs", "salah aset"); await p.click("#ok"); await ver(p);
  ok(/POST documents\/asset_disposal\/1\/void \{"alasan":"salah aset"\}/.test((await posts()).join("\n")) && /Dibatalkan: salah aset/.test(await txt(p, "#pg")), "Void mengirim alasan dan alasan tampil");
  p = await open("Kasir", "#/disposisi_aset_tetap"); await p.waitForSelector("#pg .card");
  ok((await cnt(p, "#ad")) === 0, "Kasir tidak punya tombol Disposisi baru");

  console.log("Jurnal Koreksi");
  p = await open("Owner", "#/jurnal_umum"); await p.waitForSelector("tr.row"); await p.click("tr.row"); await p.waitForSelector("#kr");
  await p.click("#kr"); await p.waitForSelector("[data-f=alasan]");
  ok(/Jurnal koreksi untuk JU\/2026\/11\/00007/.test(await txt(p, "#pg")) && /Jurnal asal/.test(await txt(p, "#pg")), "form koreksi menampilkan jurnal asal");
  await p.selectOption("[data-l='0:account_id']", "11"); await p.fill("[data-l='0:debit']", "5000"); await p.selectOption("[data-l='1:account_id']", "12"); await p.fill("[data-l='1:kredit']", "5000");
  await p.click("#po"); ok(/Alasan koreksi wajib/.test(await txt(p, "#me")) && (await posts()).length === 0, "tanpa alasan ditolak di layar");
  await p.fill("[data-f=alasan]", "salah akun"); await p.click("#po"); await ver(p, 400);
  const kp = (await posts()).find(x => x.startsWith("POST journal-corrections ")), kb = kp && body(kp, "POST journal-corrections ");
  ok(kb && kb.journal_asal_id === 7 && kb.alasan === "salah akun" && !("memo" in kb) && kb.lines.length === 2, "POST journal-corrections berisi journal_asal_id dan alasan, tanpa memo");
  ok(!(await posts()).some(x => x.startsWith("POST journals ")), "koreksi tidak dikirim ke /journals");
  await shot(p, "koreksi");
  p = await open("Owner", "#/jurnal_umum"); await p.waitForSelector("tr.row"); await p.click("tr.row"); await p.waitForSelector("#kr"); await p.click("#kr"); await p.waitForSelector("#bk"); await p.click("#bk");
  ok((await cnt(p, "#kr")) === 1, "Kembali dari form koreksi menuju jurnal asal");
  p = await open("Kasir", "#/jurnal_umum"); await p.waitForSelector("tr.row"); await p.click("tr.row"); await p.waitForSelector("#bk");
  ok((await cnt(p, "#kr")) === 0, "Kasir tidak melihat tombol Buat koreksi");

  ok(errors.length === 0, "tidak ada galat JavaScript di konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(2); });
function location_hash_ok(h) { return h === "#/saldo_awal"; }
