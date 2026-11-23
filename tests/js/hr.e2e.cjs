/* Uji layar 8a (Kontak, Karyawan, Gaji/Tunjangan) di Chromium dengan server tiruan. Menyajikan public/kasira dan resources/views/kasira/app.blade.php dari folder proyek.
   Jalankan: node tests/js/hr.e2e.cjs <folder-proyek> [folder-screenshot]  (perlu Playwright; opsional CHROMIUM_PATH). Blade harus memuat screens/hr.js setelah master.js. */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null; if (OUT) fs.mkdirSync(OUT, { recursive: true });
const g = (f, a) => ({ fitur: f, aksi: a }), CRUD = f => ["view", "create", "update", "delete"].map(a => g(f, a));
const PERMS = { Owner: [g("dashboard", "view"), ...CRUD("kontak"), ...CRUD("karyawan"), ...CRUD("gaji_tunjangan"), ...CRUD("pencatatan_gaji"), g("pencatatan_gaji", "post"), g("pencatatan_gaji", "void"), ...CRUD("transaksi_berulang")], Kasir: [g("dashboard", "view"), g("kontak", "view"), g("karyawan", "view"), g("gaji_tunjangan", "view"), g("pencatatan_gaji", "view"), g("transaksi_berulang", "view")] };
const ACC = [{ id: 51, kode: "6-1100", nama: "Beban Gaji", tipe: "expense", is_header: false, is_aktif: true }, { id: 50, kode: "6-0000", nama: "Beban Induk", tipe: "expense", is_header: true, is_aktif: true }];
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {};
const fresh = () => ({
  contacts: [{ id: 1, kode: "K-1", nama: "CV Maju", alamat: "Jl. A", kota: "Solo", telepon: null, email: null, npwp: null, is_aktif: true, peran: { pelanggan: true, pemasok: true, karyawan: false } }],
  emps: [{ id: 5, contact_id: 9, kode: "E-1", nama: "Sari", nik: "123", jabatan: "Staf", departemen: "Admin", tanggal_masuk: "2024-01-02", gaji_pokok: "5000000.0000", status: "aktif" }, { id: 6, contact_id: 10, kode: "E-2", nama: "Rudi", nik: null, jabatan: null, departemen: null, tanggal_masuk: null, gaji_pokok: "0", status: "nonaktif" }],
  comps: [{ id: 3, kode: "TJ-1", nama: "Tunjangan Transport", tipe: "tunjangan", akun_id: 51, kena_pajak: true, is_aktif: true }, { id: 4, kode: "BPJS-1", nama: "BPJS Kesehatan", tipe: "bpjs", akun_id: null, kena_pajak: false, is_aktif: true }], next: 20, pr: [], nextPr: 1, recs: [{ id: 1, nama: "Gaji bulanan", doc_type: "payroll_run", frekuensi: "bulanan", interval: 1, mulai: "2026-01-01", selesai: null, run_berikut: "2026-02-01", terakhir_run: "2026-01-01", status: "aktif", template: { dari_karyawan: true }, riwayat: [{ tanggal_run: "2026-01-01", status: "ok", dokumen_hasil_id: 7, error: null }] }], nextRec: 2,
});
ST = fresh();
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams, json = (o, c = 200) => { res.writeHead(c, { "Content-Type": "application/json" }); res.end(c === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); } if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; ST = fresh(); return json({}); }
  if (p === "/__log") return json(LOG); if (p === "/__posts") return json(POSTS); if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/app") { const html = fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1"); res.writeHead(200, { "Content-Type": "text/html" }); return res.end(html); }
  if (p.startsWith("/kasira/")) { const f = path.join(ROOT, "public", p); if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); } res.writeHead(200, { "Content-Type": p.endsWith(".css") ? "text/css" : "text/javascript" }); return res.end(fs.readFileSync(f)); }
  if (p === "/sanctum/csrf-cookie") { res.writeHead(204); return res.end(); } if (!p.startsWith("/api/v1/")) { res.writeHead(404); return res.end(); }
  const a = p.slice(8), body = raw ? JSON.parse(raw) : {}; if (!/^(auth\/me|session|company|dashboard)/.test(a)) (req.method === "GET" ? LOG.push(a + (u.search || "")) : POSTS.push(req.method + " " + a + " " + raw));
  const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code) }
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { public_id: "u1", name: "Budi", email: "x@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} }); case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] }); case a === "dashboard": return json({ data: { tanggal: "2026-11-20", widgets: {} } });
    case a.startsWith("accounts"): return json({ data: ACC });
    case a === "contacts" && req.method === "GET": return json({ data: ST.contacts, next_after_id: null });
    case a === "contacts": { const c = { id: ST.next++, alamat: null, kota: null, telepon: null, email: null, npwp: null, is_aktif: true, peran: { pelanggan: false, pemasok: false, karyawan: false }, ...body }; ST.contacts.push(c); return json({ data: c }, 201); }
    case !!(m = a.match(/^contacts\/(\d+)$/)): { const c = ST.contacts.find(x => x.id === +m[1]); Object.assign(c, body); return json({ data: c }); }
    case a.startsWith("employees") && req.method === "GET" && !/\d$/.test(a): { const st = q.get("status"); return json({ data: ST.emps.filter(e => !st || e.status === st), next_after_id: null }); }
    case a === "employees": { const e = { id: ST.next++, contact_id: 99, nik: null, jabatan: null, departemen: null, tanggal_masuk: null, status: "aktif", ...body }; ST.emps.push(e); return json({ data: e }, 201); }
    case !!(m = a.match(/^employees\/(\d+)$/)): { const e = ST.emps.find(x => x.id === +m[1]); Object.assign(e, body); return json({ data: e }); }
    case a === "salary-components" && req.method === "GET": return json({ data: ST.comps, next_after_id: null });
    case a === "salary-components": { if (body.tipe === "tunjangan" && !body.akun_id) return json({ message: "Komponen bertipe tunjangan wajib punya akun." }, 422); const c = { id: ST.next++, is_aktif: true, ...body }; ST.comps.push(c); return json({ data: c }, 201); }
    case !!(m = a.match(/^salary-components\/(\d+)$/)): { const c = ST.comps.find(x => x.id === +m[1]); if (req.method === "DELETE") return json({ message: "Komponen sudah dipakai; nonaktifkan saja (is_aktif = false)." }, 422); Object.assign(c, body); return json({ data: c }); }
    case a.startsWith("bank-accounts"): return json({ data: { rekening: [{ id: 1, nama: "BCA Operasional", is_kas: false }] } });
    case a === "payroll-runs" && req.method === "GET": return json({ data: ST.pr.map(prs), next_before_id: null });
    case a === "payroll-runs": {
      const act = ST.emps.filter(e => e.status === "aktif"), src = body.dari_karyawan ? act.map(e => ({ employee_id: e.id, gaji_pokok: e.gaji_pokok, components: [] })) : body.lines;
      if (ST.pr.find(r => r.periode_gaji === body.periode_gaji && r.status !== "void") && !FAIL.__x) return json({ message: "Sebagian karyawan sudah punya gaji periode " + body.periode_gaji + " di dokumen GJ/0001." }, 422);
      const d = { id: ST.nextPr++, nomor: null, status: "draft", version: 1, ...body, lines: src }; ST.pr.push(d); return json({ data: prs(d, true) }, 201); }
    case !!(m = a.match(/^payroll-runs\/(\d+)$/)): { const d = ST.pr.find(x => x.id === +m[1]); if (req.method === "DELETE") { ST.pr = ST.pr.filter(x => x !== d); return json(null, 204); } if (req.method === "PUT") { Object.assign(d, body, { version: d.version + 1 }); } return json({ data: prs(d, true) }); }
    case !!(m = a.match(/^documents\/payroll_run\/(\d+)\/(post|void)$/)): { const d = ST.pr.find(x => x.id === +m[1]); if (m[2] === "post") { d.status = "posted"; d.nomor = "GJ/0001"; } else { d.status = "void"; } return json({ data: { status: d.status, nomor: d.nomor } }); }
    case a === "recurring-templates" && req.method === "GET": return json({ data: ST.recs.map(r => ({ ...r, template: undefined, riwayat: undefined })), next_after_id: null });
    case a === "recurring-templates": { const r = { id: ST.nextRec++, interval: 1, selesai: null, run_berikut: body.mulai, terakhir_run: null, status: "aktif", riwayat: [], ...body }; ST.recs.push(r); return json({ data: r }, 201); }
    case !!(m = a.match(/^recurring-templates\/(\d+)\/run$/)): return json({ data: FAIL.__run ? [{ tanggal: "2026-02-01", status: "gagal", error: "Pembuat template tidak ditemukan." }] : [{ tanggal: "2026-02-01", status: "ok", dokumen_id: 11 }] });
    case !!(m = a.match(/^recurring-templates\/(\d+)$/)): { const r = ST.recs.find(x => x.id === +m[1]); if (req.method === "DELETE") { ST.recs = ST.recs.filter(x => x !== r); return json(null, 204); } if (req.method === "PUT") Object.assign(r, body); return json({ data: r }); }
  }
  return json({ message: "tidak ada: " + a }, 404);
}
const prs = (d, w) => { const o = { id: d.id, nomor: d.nomor, tanggal: d.tanggal, periode_gaji: d.periode_gaji, tanggal_bayar: d.tanggal_bayar || null, rekening_pembayaran_id: d.rekening_pembayaran_id || null, status: d.status, version: d.version, total_bruto: "5000000.0000", total_potongan: "0.0000", total_bersih: "5000000.0000", memo: d.memo || null, journal_id: null };
  if (w) o.lines = (d.lines || []).map((l, i) => { const e = ST.emps.find(x => x.id === l.employee_id) || {}; const comps = (l.components || []).map(c => { const k = ST.comps.find(x => x.id === c.component_id) || {}; return { component_id: c.component_id, nama: k.nama, tipe: k.tipe, nominal: c.nominal }; }); return { line_no: i + 1, employee_id: l.employee_id, nama: e.nama, gaji_pokok: String(l.gaji_pokok), total_tunjangan: "0", total_potongan: "0", bersih: String(l.gaji_pokok), components: comps }; }); return o; };
let pass = 0, fail = 0; const failures = []; const ok = (c, n) => { c ? pass++ : (fail++, failures.push(n)); console.log((c ? "  ok   " : "  GAGAL ") + n); };
(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r)); const base = "http://127.0.0.1:" + server.address().port, get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}); const errors = [];
  async function open(role, hash) {
    await get("/__role?r=" + role); await get("/__reset"); const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } }); await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pg = await ctx.newPage(); pg.on("pageerror", e => errors.push(role + ": " + e.message)); pg.on("console", mm => { if (mm.type() === "error" && !/Failed to load resource|net::ERR/.test(mm.text())) errors.push(role + ": " + mm.text()); });
    await pg.goto(base + "/app" + hash); await pg.waitForSelector("#pg .hd", { timeout: 5000 }); return pg;
  }
  const posts = () => get("/__posts"), log = () => get("/__log"), txt = (p, s) => p.locator(s).innerText(), cnt = (p, s) => p.locator(s).count(), shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  console.log("Kontak");
  let p = await open("Owner", "#/kontak"); await p.waitForSelector("tr.row");
  ok(/Pelanggan, Pemasok/.test(await txt(p, "tbody")), "kolom peran menampilkan Pelanggan, Pemasok");
  await p.click("#ad"); await p.fill("#mf_kode", "K-2"); await p.fill("#mf_nama", "Toko Baru"); await p.click("#sv"); await p.waitForSelector("tr.row >> nth=1");
  const pc = (await posts()).find(x => x.startsWith("POST contacts ")); ok(pc && JSON.parse(pc.slice(14)).kode === "K-2", "POST contacts berisi kode dan nama");
  await p.click("tr.row >> nth=0"); await p.click("#nf"); await p.waitForTimeout(250);
  ok(/PUT contacts\/1 \{"is_aktif":false\}/.test((await posts()).join("\n")), "Nonaktifkan mengirim hanya is_aktif");
  await shot(p, "kontak");
  console.log("Karyawan");
  p = await open("Owner", "#/karyawan"); await p.waitForSelector("tr.row");
  ok((await cnt(p, "tr.row")) === 2 && /Rp\s*5\.000\.000/.test(await txt(p, "tbody")) && /Nonaktif/.test(await txt(p, "tbody")), "daftar karyawan: gaji pokok dan status tampil");
  await p.selectOption("#ma", "1"); await p.waitForTimeout(500);
  ok((await log()).some(x => /employees\?.*status=aktif/.test(x)) && (await cnt(p, "tr.row")) === 1, "filter Aktif memakai parameter status=aktif");
  await p.click("tr.row >> nth=0"); await p.fill("#mf_jabatan", "Manajer"); await p.click("#sv"); await p.waitForTimeout(300);
  const pu = (await posts()).find(x => x.startsWith("PUT employees/5 ")), bu = pu && JSON.parse(pu.slice("PUT employees/5 ".length));
  ok(bu && bu.jabatan === "Manajer" && !("alamat" in bu) && !("telepon" in bu) && !("email" in bu) && !("npwp" in bu), "ubah karyawan tidak mengirim alamat/telepon/email/NPWP (tidak mengosongkan data kontak)");
  ok(bu && bu.gaji_pokok === "5000000.0000" && bu.status === "aktif", "gaji pokok dan status ikut terkirim apa adanya");
  ok((await cnt(p, "#nf")) === 0, "tidak ada tombol Nonaktifkan bawaan (status diatur lewat isian Status)");
  await p.click("#ad"); await p.fill("#mf_kode", "E-9"); await p.fill("#mf_nama", "Dewi"); await p.fill("#mf_gaji_pokok", "4500000"); await p.selectOption("#mf_status", "nonaktif"); await p.click("#sv"); await p.waitForTimeout(300);
  const pn = (await posts()).find(x => x.startsWith("POST employees ")), bn = pn && JSON.parse(pn.slice(15));
  ok(bn && bn.kode === "E-9" && bn.gaji_pokok === "4500000" && bn.status === "nonaktif" && bn.tanggal_masuk === null, "POST employees: gaji sebagai teks, status terpilih, tanggal kosong dikirim null");
  await shot(p, "karyawan");
  p = await open("Kasir", "#/karyawan"); await p.waitForSelector("tr.row"); ok((await cnt(p, "#ad")) === 0, "Kasir tidak punya tombol + Baru");
  await p.click("tr.row >> nth=0"); ok((await cnt(p, "#sv")) === 0, "Kasir tidak bisa menyimpan");
  console.log("Gaji/Tunjangan");
  p = await open("Owner", "#/gaji_tunjangan"); await p.waitForSelector("tr.row");
  ok(/Tunjangan Transport/.test(await txt(p, "tbody")) && /Ya/.test(await txt(p, "tbody")), "daftar komponen: tipe dan kena pajak tampil");
  await p.click("#ad"); const tp = await p.$$eval("#mf_tipe option", o => o.map(x => x.value)); ok(JSON.stringify(tp) === JSON.stringify(["tunjangan", "pph21", "bpjs", "potongan_lain"]), "pilihan tipe sama dengan backend");
  const ac = await p.$$eval("#mf_akun_id option", o => o.map(x => x.textContent)); ok(ac.some(x => /Beban Gaji/.test(x)) && !ac.some(x => /Induk/.test(x)), "akun induk tidak ditawarkan");
  await p.fill("#mf_kode", "TJ-2"); await p.fill("#mf_nama", "Tunjangan Makan"); await p.click("#sv"); await p.waitForTimeout(300);
  ok(/wajib punya akun/.test(await txt(p, "#pg")), "tunjangan tanpa akun: pesan server tampil");
  await p.selectOption("#mf_akun_id", "51"); await p.selectOption("#mf_kena_pajak", "1"); await p.click("#sv"); await p.waitForTimeout(300);
  const pg2 = (await posts()).filter(x => x.startsWith("POST salary-components ")).pop(), bg = JSON.parse(pg2.slice(23));
  ok(bg.akun_id === 51 && bg.kena_pajak === true && bg.tipe === "tunjangan", "POST salary-components: akun_id angka, kena_pajak boolean");
  await p.click("tr.row >> nth=0"); await p.click("#dl"); await p.click("#ok"); await p.waitForTimeout(300);
  ok(/sudah dipakai/.test(await txt(p, "#de")), "hapus komponen terpakai: pesan server tampil di dialog");
  await shot(p, "gaji_tunjangan");
  console.log("Pencatatan Gaji");
  p = await open("Owner", "#/pencatatan_gaji"); await p.waitForSelector("#ad"); await p.click("#ad"); await p.waitForSelector("#au");
  ok(await p.locator("#au").isChecked() && !(await cnt(p, "[data-l]")), "baru: isi otomatis dicentang, editor baris disembunyikan");
  await p.fill("[data-f=periode]", "2026-11"); await p.click("#sv"); await p.waitForTimeout(400);
  const pa = (await posts()).find(x => x.startsWith("POST payroll-runs ")), ba = pa && JSON.parse(pa.slice(18));
  ok(ba && ba.dari_karyawan === true && ba.periode_gaji === "2026-11" && !("lines" in ba), "POST payroll-runs: dari_karyawan true tanpa lines");
  await p.waitForSelector("[data-l]"); ok((await cnt(p, "[data-l$=':employee_id']")) === 1 && /belum bernomor/.test(await txt(p, "h3 >> nth=0")), "setelah simpan: baris karyawan aktif dibuat server dan tampil");
  await p.click("[data-ac='0']"); await p.selectOption("[data-c='0:0:component_id']", "3"); await p.fill("[data-c='0:0:nominal']", "1.500.000"); await p.click("#sv");
  ok(/tanpa pemisah ribuan/.test(await txt(p, "#me")), "nominal komponen dengan pemisah ribuan ditolak di layar");
  await p.fill("[data-c='0:0:nominal']", "250000"); await p.click("#sv"); await p.waitForTimeout(400);
  const pu2 = (await posts()).filter(x => x.startsWith("PUT payroll-runs/1 ")).pop(), bu2 = pu2 && JSON.parse(pu2.slice("PUT payroll-runs/1 ".length));
  ok(bu2 && bu2.version === 1 && JSON.stringify(bu2.lines) === JSON.stringify([{ employee_id: 5, gaji_pokok: "5000000", components: [{ component_id: 3, nominal: "250000" }] }]), "PUT payroll-runs: version, baris lengkap dengan komponen");
  await p.click("#al"); await p.selectOption("[data-l='1:employee_id']", "5"); await p.click("#sv");
  ok(/dobel/.test(await txt(p, "#me")), "karyawan dobel dalam satu dokumen ditolak di layar");
  await p.click("[data-rl='1']"); await p.click("[data-ac='0']"); await p.selectOption("[data-c='0:1:component_id']", "4"); await p.fill("[data-c='0:1:nominal']", "9000000"); await p.click("#sv");
  ok(/melebihi penghasilan/.test(await txt(p, "#me")), "potongan melebihi penghasilan ditolak di layar");
  await p.fill("[data-c='0:1:nominal']", "100000"); ok(/Bersih Rp\s*5\.150\.000/.test(await txt(p, "#ln0")), "bersih per baris dihitung (5.000.000 + 250.000 - 100.000)");
  await p.click("#po"); await p.waitForSelector(".bd.ok"); await p.waitForTimeout(300);
  ok((await posts()).some(x => x.startsWith("POST documents/payroll_run/1/post")) && /GJ\/0001/.test(await txt(p, "#pg")), "Posting memanggil endpoint dokumen generik dan nomor tampil");
  ok((await cnt(p, "#sv")) === 0 && (await cnt(p, "#po")) === 0 && (await cnt(p, "[data-l]:not([disabled])")) === 0 && (await cnt(p, "#vd")) === 1, "setelah posting: hanya bisa dibaca, ada Void");
  await shot(p, "gaji_posted");
  await p.click("#bk"); await p.waitForSelector("#ad"); await p.click("#ad"); await p.waitForSelector("#au"); await p.fill("[data-f=periode]", "2026-11"); await p.click("#sv"); await p.waitForTimeout(400);
  ok(/sudah punya gaji periode 2026-11/.test(await txt(p, "#me")), "periode ganda: pesan server tampil dan form tetap terbuka");
  await p.click("#bk"); await p.waitForSelector("tr.row"); await p.click("tr.row >> nth=0"); await p.waitForSelector("#vd");
  await p.click("#vd"); ok(await p.locator("#ok").isDisabled(), "Void meminta alasan"); await p.fill("#rs", "salah periode"); await p.click("#ok"); await p.waitForTimeout(300);
  ok(/POST documents\/payroll_run\/1\/void \{"alasan":"salah periode"\}/.test((await posts()).join("\n")), "Void mengirim alasan");
  p = await open("Kasir", "#/pencatatan_gaji"); await p.waitForSelector("#pg .card"); ok((await cnt(p, "#ad")) === 0, "Kasir tidak punya tombol Gaji baru");
  console.log("Transaksi Berulang");
  p = await open("Owner", "#/transaksi_berulang"); await p.waitForSelector("tr.row");
  ok(/Gaji bulanan/.test(await txt(p, "tbody")) && /Pencatatan Gaji/.test(await txt(p, "tbody")) && /Bulanan/.test(await txt(p, "tbody")), "daftar template: nama, jenis dokumen, jadwal");
  await p.click("tr.row >> nth=0"); await p.waitForSelector("[data-f=tpl]");
  ok(await p.locator("[data-f=mulai]").isDisabled() && /Draf dibuat/.test(await txt(p, "#pg")) && /Dokumen #7/.test(await txt(p, "#pg")), "template yang pernah jalan: mulai terkunci, riwayat tampil");
  await p.click("#bk"); await p.waitForSelector("#ad"); await p.click("#ad"); await p.waitForSelector("[data-f=tpl]");
  ok(/dari_karyawan/.test(await p.inputValue("[data-f=tpl]")), "template baru diisi kerangka sesuai jenis dokumen");
  await p.fill("[data-f=nama]", "Sewa kantor"); await p.fill("[data-f=tpl]", "{rusak"); await p.click("#sv");
  ok(/JSON yang sah/.test(await txt(p, "#me")) && (await posts()).length === 0, "JSON rusak ditolak di layar");
  await p.fill("[data-f=tpl]", "[1,2]"); await p.click("#sv"); ok(/objek JSON/.test(await txt(p, "#me")), "template berupa array ditolak");
  await p.fill("[data-f=tpl]", '{"memo":"Sewa"}'); await p.fill("[data-f=mulai]", "2026-12-01"); await p.fill("[data-f=selesai]", "2026-11-01"); await p.click("#sv");
  ok(/sebelum tanggal mulai/.test(await txt(p, "#me")), "selesai sebelum mulai ditolak di layar");
  await p.fill("[data-f=selesai]", ""); await p.selectOption("[data-f=doc_type]", "expense"); await p.fill("[data-f=tpl]", '{"memo":"Sewa"}'); await p.selectOption("[data-f=frekuensi]", "bulanan"); await p.fill("[data-f=interval]", "2"); await p.click("#sv"); await p.waitForTimeout(400);
  const rc = (await posts()).find(x => x.startsWith("POST recurring-templates ")), rb = rc && JSON.parse(rc.slice(25));
  ok(rb && rb.doc_type === "expense" && rb.interval === 2 && rb.mulai === "2026-12-01" && rb.selesai === null && rb.template.memo === "Sewa" && rb.status === "aktif", "POST recurring-templates: interval angka, selesai null, template objek");
  await p.click("#rn"); await p.waitForSelector("#x"); ok(/Draf dibuat/.test(await txt(p, "#dlg, .dlg, dialog, [role=dialog]").catch(() => "")) || /Draf dibuat/.test(await txt(p, "body")), "Jalankan sekarang: hasil per tanggal tampil");
  await p.click("#x"); await get("/__fail?p=x&code=0&msg=x");
  p = await open("Kasir", "#/transaksi_berulang"); await p.waitForSelector("#pg .card"); ok((await cnt(p, "#ad")) === 0, "Kasir tidak punya tombol Template baru");
  await p.click("tr.row >> nth=0"); ok((await cnt(p, "#sv")) === 0 && (await cnt(p, "#rn")) === 0 && (await cnt(p, "#dl")) === 0, "Kasir tidak bisa simpan, jalankan, atau hapus");
  ok(errors.length === 0, "tidak ada galat JavaScript" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close(); console.log(`\n${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(2); });
