/* Uji layar Kotak Persetujuan (langkah 4k) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru ApprovalService/ApprovalController: tab waiting/mine/history, pembuat tidak boleh memutuskan pengajuannya
   sendiri (403), alasan tolak wajib, posting gagal membatalkan keputusan (pengajuan tetap pending), pengajuan yang sudah diputuskan
   ditolak 409, dan dokumen kembali Draft saat ditolak. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/persetujuan.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const g = (f, a) => ({ fitur: f, aksi: a });
const PERMS = {
  Owner: [g("dashboard", "view"), g("faktur_penjualan", "view"), g("faktur_pembelian", "view")],
  Kasir: [g("dashboard", "view")],
  Gudang: [g("dashboard", "view")],
};
/* Pengguna login per peran: Owner (id 1), Kasir (id 2), Gudang (id 3). approver_role: 1 = Owner, 2 = Akuntan (tidak ada yang login sebagai Akuntan). */
const USER = { Owner: 1, Kasir: 2, Gudang: 3 };
const NAMES = { 1: "Budi Santoso", 2: "Sari <b>Kasir</b>", 3: "Gani Gudang" };
const ROLES = { 1: "Owner", 2: "Akuntan" };
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, DASH = false;
const fresh = () => ({
  docs: { // status dokumen sumber, untuk memeriksa efek setuju/tolak
    "sales_invoice:7": "pending_approval", "purchase_invoice:3": "pending_approval", "sales_invoice:9": "posted", "stock_adjustment:4": "pending_approval", "sales_receipt:2": "pending_approval", "cash_receipt:5": "pending_approval",
  },
  reqs: [
    { id: 1, doc_type: "sales_invoice", doc_id: 7, aksi: "post", status: "pending", pengaju: 2, approver_role_id: 1, approver_id: null, alasan_void: null, alasan_tolak: null, diajukan_pada: "2026-11-19T08:30:00+07:00", diputuskan_pada: null, dokumen: { nomor: "INV/2026/11/00007", tanggal: "2026-11-19", nominal: 75000000 } },
    { id: 2, doc_type: "sales_invoice", doc_id: 9, aksi: "void", status: "pending", pengaju: 2, approver_role_id: 1, approver_id: null, alasan_void: "Salah <i>pelanggan</i>", alasan_tolak: null, diajukan_pada: "2026-11-19T09:00:00+07:00", diputuskan_pada: null, dokumen: { nomor: "INV/2026/11/00009", tanggal: "2026-11-10", nominal: 12000000 } },
    { id: 3, doc_type: "purchase_invoice", doc_id: 3, aksi: "post", status: "pending", pengaju: 1, approver_role_id: 1, approver_id: null, alasan_void: null, alasan_tolak: null, diajukan_pada: "2026-11-18T10:00:00+07:00", diputuskan_pada: null, dokumen: { nomor: null, tanggal: "2026-11-18", nominal: 90000000 } },
    { id: 4, doc_type: "stock_adjustment", doc_id: 4, aksi: "post", status: "rejected", pengaju: 3, approver_role_id: 1, approver_id: 1, alasan_void: null, alasan_tolak: "Selisih belum dicek ulang", diajukan_pada: "2026-11-15T10:00:00+07:00", diputuskan_pada: "2026-11-15T14:00:00+07:00", dokumen: { nomor: null, tanggal: "2026-11-15", nominal: 3000000 } },
    { id: 5, doc_type: "sales_receipt", doc_id: 2, aksi: "post", status: "approved", pengaju: 2, approver_role_id: 1, approver_id: 1, alasan_void: null, alasan_tolak: null, diajukan_pada: "2026-11-14T10:00:00+07:00", diputuskan_pada: "2026-11-14T11:00:00+07:00", dokumen: { nomor: "RC/2026/11/00002", tanggal: "2026-11-14", nominal: 30000000 } },
  ],
  nextReq: 6,
});
ST = fresh();
const me = () => USER[ROLE];
const present = r => ({ ...r, milik_saya: r.pengaju === me(), pengaju_nama: NAMES[r.pengaju] || null, approver_nama: r.approver_id ? NAMES[r.approver_id] : null, role_penyetuju: ROLES[r.approver_role_id] || null });
const inbox = (tab, before, limit) => {
  let l = ST.reqs.slice().sort((a, b) => b.id - a.id);
  if (before) l = l.filter(r => r.id < before);
  if (tab === "waiting") l = l.filter(r => r.status === "pending" && r.pengaju !== me() && (ROLE === "Owner" || r.approver_role_id === 2));
  else if (tab === "mine") l = l.filter(r => r.pengaju === me());
  else l = l.filter(r => r.status !== "pending" && (ROLE === "Owner" || r.pengaju === me() || r.approver_id === me()));
  return l.slice(0, limit);
};

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; DASH = false; ST = fresh(); return json({}); }
  if (p === "/__dash") { DASH = true; return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__posts") return json(POSTS);
  if (p === "/__state") return json(ST);
  if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/__many") { for (let i = 0; i < 120; i++) ST.reqs.push({ id: 100 + i, doc_type: "cash_receipt", doc_id: 5, aksi: "post", status: "pending", pengaju: 2, approver_role_id: 1, approver_id: null, alasan_void: null, alasan_tolak: null, diajukan_pada: "2026-11-19T08:30:00+07:00", diputuskan_pada: null, dokumen: { nomor: null, tanggal: "2026-11-19", nominal: 1000 } }); return json({}); }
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
  const err = (message, code, st) => json({ message, code }, st);
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { public_id: "u" + me(), name: NAMES[me()], email: "x@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} });
    case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] });
    case a === "dashboard": return json({ data: { tanggal: "2026-11-19", widgets: DASH ? { menunggu_persetujuan: { jumlah: inbox("waiting", null, 100).length, batas: 100 } } : {} } });
    case a === "approvals": {
      const tab = q.get("tab") || "waiting", lim = +q.get("limit") || 50, rows = inbox(tab, +q.get("before_id") || 0, lim);
      return json({ data: rows.map(present), next_before_id: rows.length === lim ? rows[rows.length - 1].id : null });
    }
    case !!(m = a.match(/^approvals\/(\d+)\/(approve|reject|cancel)$/)): {
      const r = ST.reqs.find(x => x.id === +m[1]); if (!r) return json({ message: "tidak ada" }, 404);
      if (r.status !== "pending") return err(`Pengajuan sudah berstatus '${r.status}' dan tidak bisa diproses lagi.`, "approval_not_pending", 409);
      const key = r.doc_type + ":" + r.doc_id;
      if (m[2] === "cancel") {
        if (r.pengaju !== me() && ROLE !== "Owner") return err("Anda bukan penyetuju yang ditetapkan untuk pengajuan ini.", "approval_not_approver", 403);
        if (r.aksi === "post") ST.docs[key] = "draft"; r.status = "cancelled"; r.alasan_tolak = "Dibatalkan oleh pengaju."; r.diputuskan_pada = "2026-11-19T12:00:00+07:00"; return json({ data: present(r) });
      }
      if (r.pengaju === me()) return err("Anda tidak boleh menyetujui atau menolak pengajuan Anda sendiri.", "approval_self", 403);
      if (ROLE !== "Owner") return err("Anda bukan penyetuju yang ditetapkan untuk pengajuan ini.", "approval_not_approver", 403);
      if (m[2] === "reject") {
        if (!String(body.alasan || "").trim()) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
        if (r.aksi === "post") ST.docs[key] = "draft"; Object.assign(r, { status: "rejected", approver_id: me(), alasan_tolak: body.alasan, diputuskan_pada: "2026-11-19T12:00:00+07:00" }); return json({ data: present(r) });
      }
      ST.docs[key] = r.aksi === "post" ? "posted" : "void"; Object.assign(r, { status: "approved", approver_id: me(), diputuskan_pada: "2026-11-19T12:00:00+07:00" });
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
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log"), state = () => get("/__state");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();
  const bell = p => p.evaluate(() => { const n = document.querySelector("#bl .n"); return n && getComputedStyle(n).display !== "none" ? n.textContent : ""; });

  /* ===== lonceng dan pintu masuk ===== */
  console.log("Lonceng dan pintu masuk");
  let p = await open("Owner");
  await sleep(300);
  ok((await bell(p)) === "2", "lonceng menampilkan jumlah pengajuan yang menunggu Owner (2, bukan pengajuan miliknya sendiri)");
  await p.click("#bl"); await p.waitForSelector(".chk");
  ok((await p.evaluate(() => location.hash)) === "#/persetujuan", "klik lonceng membuka #/persetujuan");
  ok((await text(p, ".hd h1")) === "Kotak Persetujuan", "judul layar");
  ok((await cnt(p, ".rb.on")) === 0, "tidak ada modul di rail yang menyala");
  ok(!(await text(p, "#pg")).includes("Tidak ada akses") && !(await text(p, "#pg")).includes("Belum tersambung"), "bukan layar tolak akses / belum tersambung");
  await p.context().close();

  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  ok((await cnt(p, ".chk")) === 2, "alamat langsung #/persetujuan memuat tab Menunggu saya (2 baris)");
  ok((await text(p, ".tabs button.on")).includes("Menunggu saya (2)"), "tab aktif Menunggu saya dengan jumlah (2)");
  await p.context().close();

  /* ===== Menunggu saya: isi baris ===== */
  console.log("Menunggu saya");
  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  const t1 = await text(p, "#pg .card");
  ok(t1.includes("Faktur Penjualan INV/2026/11/00007") && t1.includes("Rp 75.000.000"), "pengajuan posting: nama dokumen, nomor, nominal");
  ok(t1.includes("Diajukan oleh Sari <b>Kasir</b>") && (await cnt(p, ".chk strong b")) === 0 && (await cnt(p, ".chk b")) === 0, "nama pengaju tampil apa adanya dan di-escape (tidak jadi HTML)");
  ok(t1.includes("Alasan pembatalan: Salah <i>pelanggan</i>") && (await cnt(p, ".chk i")) === 0, "alasan void di-escape");
  ok(t1.includes("Posting") && t1.includes("Pembatalan"), "jenis aksi (Posting / Pembatalan) ditandai");
  ok((await cnt(p, "[data-a]")) === 2 && (await cnt(p, "[data-r]")) === 2, "tiap baris punya Setujui dan Tolak");
  const b1 = await p.locator('[data-a="1"]').innerText(), b2 = await p.locator('[data-a="2"]').innerText();
  ok(b1.includes("posting") && b2.includes("batalkan"), "tombol setuju: 'Setujui & posting' untuk posting, 'Setujui & batalkan' untuk void");
  ok(!t1.includes("Pembelian") , "pengajuan milik Owner sendiri (Faktur Pembelian) tidak tampil di Menunggu saya");
  ok((await cnt(p, "[data-o]")) === 2, "Buka dokumen tersedia karena Owner boleh melihat Faktur Penjualan");
  await shot(p, "persetujuan_menunggu");
  await p.click('[data-o="1"]'); await sleep(200);
  ok((await p.evaluate(() => location.hash)) === "#/faktur_penjualan", "Buka dokumen menuju layar Faktur Penjualan");
  await p.context().close();

  /* ===== Setujui ===== */
  console.log("Setujui");
  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  await p.click('[data-a="1"]'); await p.waitForSelector("#dok");
  ok((await text(p, "#dlg")).includes("INV/2026/11/00007") && (await text(p, "#dlg")).includes("langsung diposting"), "dialog konfirmasi menyebut dokumen dan efeknya");
  ok((await posts()).length === 0, "belum ada permintaan sebelum dikonfirmasi");
  await p.click("#dx"); await sleep(100);
  ok((await posts()).length === 0 && (await cnt(p, ".chk")) === 2, "Batal tidak mengirim apa pun");
  await p.click('[data-a="1"]'); await p.waitForSelector("#dok");
  await p.dblclick("#dok"); await sleep(400);
  const ps = await posts();
  ok(ps.filter(x => x.startsWith("POST approvals/1/approve")).length === 1, "klik ganda hanya mengirim satu persetujuan");
  ok((await state()).docs["sales_invoice:7"] === "posted", "dokumen diposting oleh persetujuan");
  ok((await cnt(p, ".chk")) === 1 && !(await text(p, "#pg .card")).includes("INV/2026/11/00007"), "baris hilang dari Menunggu saya");
  ok((await text(p, ".tabs button.on")).includes("Menunggu saya (1)"), "angka tab turun menjadi 1");
  ok((await bell(p)) === "1", "angka lonceng ikut turun");
  ok((await text(p, "#ts")).includes("diposting"), "toast keberhasilan");
  // void
  await p.click('[data-a="2"]'); await p.waitForSelector("#dok");
  ok((await text(p, "#dlg")).includes("dibatalkan") && (await text(p, "#dlg")).includes("jurnal pembalik"), "dialog void menjelaskan pembatalan dan jurnal pembalik");
  await p.click("#dok"); await sleep(300);
  ok((await state()).docs["sales_invoice:9"] === "void", "persetujuan void membatalkan dokumen");
  ok((await bell(p)) === "", "lonceng kosong bila tidak ada yang menunggu");
  ok((await text(p, "#pg .card")).includes("Tidak ada pengajuan yang menunggu keputusan Anda."), "keadaan kosong menjelaskan");
  await p.context().close();

  /* ===== Setujui gagal di server ===== */
  console.log("Setujui gagal");
  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  await get("/__fail?p=" + encodeURIComponent("approvals/1/approve") + "&code=422&msg=" + encodeURIComponent("Periode November 2026 sudah ditutup."));
  await p.click('[data-a="1"]'); await p.waitForSelector("#dok"); await p.click("#dok"); await sleep(300);
  ok((await text(p, "#dlg")).includes("Periode November 2026 sudah ditutup."), "galat server tampil di dialog");
  ok((await cnt(p, "#dok:not([disabled])")) === 1, "tombol aktif lagi untuk dicoba ulang");
  ok((await cnt(p, ".chk")) === 2, "pengajuan tetap menunggu di daftar");
  await p.click("#dok"); await sleep(300);
  ok((await state()).docs["sales_invoice:7"] === "posted" && (await cnt(p, ".chk")) === 1, "coba ulang berhasil setelah masalah diperbaiki");
  await p.context().close();

  /* ===== sudah diputuskan orang lain (409) ===== */
  console.log("Pengajuan sudah diputuskan");
  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  const rq = ST => 0; // (state di server; ubah lewat permintaan lain)
  await fetch(base + "/api/v1/approvals/1/reject", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ alasan: "oleh orang lain" }) });
  await p.click('[data-a="1"]'); await p.waitForSelector("#dok"); await p.click("#dok"); await sleep(400);
  ok((await text(p, "#dlg")).includes("tidak bisa diproses lagi"), "pesan 409 ditampilkan");
  ok((await cnt(p, ".chk")) === 1, "daftar disegarkan di belakang dialog (pengajuan itu hilang)");
  await p.context().close();

  /* ===== Tolak ===== */
  console.log("Tolak");
  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  await p.click('[data-r="1"]'); await p.waitForSelector("#al");
  ok(await p.locator("#dok").isDisabled(), "Tolak nonaktif selama alasan kosong");
  await p.fill("#al", "   "); ok(await p.locator("#dok").isDisabled(), "alasan hanya spasi tetap nonaktif");
  await p.fill("#al", "  Diskon terlalu besar  "); ok(!(await p.locator("#dok").isDisabled()), "aktif setelah alasan diisi");
  await p.click("#dok"); await sleep(300);
  const rj = (await posts()).find(x => x.startsWith("POST approvals/1/reject"));
  ok(rj && JSON.parse(rj.split(" ").slice(2).join(" ")).alasan === "Diskon terlalu besar", "alasan dikirim apa adanya tanpa spasi tepi");
  ok((await state()).docs["sales_invoice:7"] === "draft", "dokumen kembali Draft");
  ok((await text(p, "#ts")).includes("Draft"), "toast menyebut dokumen kembali ke Draft");
  await p.click('[data-r="2"]'); await p.waitForSelector("#al");
  ok((await text(p, "#dlg")).includes("tetap berstatus Posted"), "dialog tolak pengajuan void: dokumen tetap Posted");
  await p.fill("#al", "Tidak perlu"); await p.click("#dok"); await sleep(300);
  ok((await state()).docs["sales_invoice:9"] === "posted", "tolak pengajuan void: dokumen tetap posted");
  await p.context().close();

  /* ===== Diajukan saya ===== */
  console.log("Diajukan saya");
  p = await open("Kasir", "#/persetujuan"); await p.waitForSelector(".chk, .empty");
  ok((await bell(p)) === "", "Kasir tidak punya apa-apa yang menunggu keputusannya: lonceng kosong");
  ok((await text(p, "#pg .card")).includes("Tidak ada pengajuan yang menunggu keputusan Anda."), "Menunggu saya kosong untuk Kasir");
  ok(!(await text(p, "#pg")).includes("Tidak ada akses"), "Kasir tetap boleh membuka kotak");
  await p.click('[data-t="mine"]'); await p.waitForSelector(".chk");
  ok((await cnt(p, ".chk")) === 3, "tiga pengajuan milik Kasir (dua menunggu, satu disetujui)");
  ok((await cnt(p, "[data-a]")) === 0 && (await cnt(p, "[data-r]")) === 0, "tidak ada tombol Setujui/Tolak pada pengajuan sendiri");
  ok((await cnt(p, "[data-c]")) === 2, "pengajuan yang masih menunggu punya Tarik kembali");
  ok((await text(p, "#pg .card")).includes("Menunggu Owner"), "keterangan menyebut peran penyetuju");
  ok((await text(p, "#pg .card")).includes("Disetujui"), "pengajuan yang sudah diputuskan menampilkan status");
  ok((await cnt(p, "[data-o]")) === 0, "Buka dokumen tidak tampil untuk fitur yang tidak boleh dilihat Kasir");
  await shot(p, "persetujuan_diajukan");
  await p.click('[data-c="1"]'); await p.waitForSelector("#dok");
  ok((await text(p, "#dlg")).includes("kembali ke Draft"), "dialog tarik kembali menjelaskan efeknya");
  await p.click("#dok"); await sleep(300);
  ok((await state()).docs["sales_invoice:7"] === "draft", "dokumen kembali Draft setelah ditarik");
  ok((await text(p, "#pg .card")).includes("Dibatalkan"), "baris menampilkan status Dibatalkan");
  // Kasir mencoba memutuskan lewat server (tombol memang tidak ada) -> 403 dari server, bukan hanya disembunyikan
  const r403 = await fetch(base + "/api/v1/approvals/3/approve", { method: "POST", headers: { "Content-Type": "application/json" }, body: "{}" });
  ok(r403.status === 403, "server tetap menolak keputusan oleh yang bukan penyetuju");
  await p.context().close();

  /* ===== Riwayat ===== */
  console.log("Riwayat");
  p = await open("Owner", "#/persetujuan"); await p.waitForSelector(".chk");
  await p.click('[data-t="history"]'); await p.waitForSelector(".chk");
  const ht = await text(p, "#pg .card");
  ok((await cnt(p, ".chk")) === 2 && ht.includes("Ditolak") && ht.includes("Disetujui"), "Riwayat memuat yang disetujui dan ditolak");
  ok(ht.includes("Alasan penolakan: Selisih belum dicek ulang"), "alasan penolakan tampil");
  ok(ht.includes("Diputuskan oleh Budi Santoso"), "penyetuju tampil");
  ok((await cnt(p, "[data-a], [data-r], [data-c]")) === 0, "tanpa tombol aksi di Riwayat");
  ok((await log()).some(x => x.startsWith("approvals?tab=history")), "memanggil tab=history");
  await p.context().close();

  /* ===== Muat lainnya dan 100+ ===== */
  console.log("Banyak data");
  p = await open("Owner", "#/persetujuan", null, () => get("/__many")); await p.waitForSelector(".chk");
  ok((await cnt(p, ".chk")) === 50 && (await cnt(p, "#more")) === 1, "halaman pertama 50 baris dengan Muat lainnya");
  ok((await text(p, ".tabs button.on")).includes("(100+)") && (await bell(p)) === "100+", "angka tab dan lonceng memakai 100+ bila melebihi batas");
  await p.click("#more"); await sleep(300);
  ok((await cnt(p, ".chk")) === 100, "Muat lainnya menambahkan 50 baris");
  ok((await log()).some(x => /approvals\?tab=waiting&limit=50&before_id=\d+/.test(x)), "halaman berikutnya memakai before_id");
  await p.context().close();

  /* ===== Beranda ===== */
  console.log("Beranda");
  p = await open("Owner", "", null, () => get("/__dash")); await sleep(500);
  const li = p.locator('li:has-text("menunggu persetujuan")');
  ok((await li.count()) === 1, "Beranda: 'Perlu perhatian' memuat item menunggu persetujuan");
  if (await li.count()) { await li.click(); await sleep(300); }
  ok((await p.evaluate(() => location.hash)) === "#/persetujuan" && (await cnt(p, ".tabs")) === 1, "klik item itu membuka Kotak Persetujuan");
  await p.goBack(); await sleep(300);
  ok((await cnt(p, ".tabs button[data-t]")) === 0, "tombol Kembali meninggalkan kotak (kembali ke Beranda)");
  await p.context().close();

  /* ===== layar sempit ===== */
  p = await open("Owner", "#/persetujuan", { width: 390, height: 800 }); await p.waitForSelector(".chk");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "tidak bergulir ke samping di layar sempit");
  await shot(p, "persetujuan_mobile");
  await p.context().close();

  /* ===== galat memuat ===== */
  p = await open("Owner", "#/persetujuan", null); await p.waitForSelector(".chk");
  await get("/__fail?p=" + encodeURIComponent("approvals") + "&code=500&msg=" + encodeURIComponent("Server sedang bermasalah"));
  await p.click('[data-t="history"]'); await p.waitForSelector(".warn.e");
  ok((await text(p, ".warn.e")).includes("Server sedang bermasalah"), "galat memuat ditampilkan dengan Coba lagi");
  await p.click("#rt"); await p.waitForSelector(".chk");
  ok((await cnt(p, ".chk")) === 2, "Coba lagi memuat ulang tab");
  await p.context().close();

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
