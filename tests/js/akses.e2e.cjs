/* Uji layar langkah 9: Pengguna, Akses Grup, Log Aktivitas (+Jurnal), Desain Cetakan di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru aturan controller (undangan dengan token sekali, hak khusus, role bawaan, nama desain unik, dll). PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/akses.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });
const g = (f, a) => ({ fitur: f, aksi: a });
const CRUD = f => ["view", "create", "update", "delete"].map(a => g(f, a));
const PERMS = {
  Owner: [g("dashboard", "view"), g("pengguna", "view"), g("akses_grup", "view"), ...CRUD("desain_cetakan"), g("log_aktivitas", "view"), g("log_aktivitas_jurnal", "view"), g("khusus", "kelola_pengguna"), g("khusus", "lihat_log")],
  Kasir: [g("dashboard", "view"), g("pengguna", "view"), g("akses_grup", "view"), g("desain_cetakan", "view"), g("log_aktivitas", "view")],
};
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {};
const fresh = () => ({
  members: [{ id: 1, user_id: 11, name: "Budi", email: "budi@contoh.id", role_id: 1, role: "Owner", status: "active", last_login: "2026-11-20 08:00:00", is_me: true },
    { id: 2, user_id: 12, name: "Sari", email: "sari@contoh.id", role_id: 4, role: "Kasir", status: "active", last_login: null, is_me: false }],
  inv: [{ id: 9, email: "baru@contoh.id", role: "Kasir", kedaluwarsa_pada: "2026-12-01 00:00:00" }],
  roles: [{ id: 1, nama: "Owner", is_sistem: true, jumlah_hak: 50, jumlah_pengguna: 1 }, { id: 4, nama: "Kasir", is_sistem: true, jumlah_hak: 10, jumlah_pengguna: 1 }, { id: 7, nama: "Supervisor", is_sistem: false, jumlah_hak: 2, jumlah_pengguna: 0 }],
  grants: { 4: [{ fitur: "faktur_penjualan", aksi: "view", hanya_miliknya: false, nilai_batas: null }], 7: [{ fitur: "faktur_penjualan", aksi: "view", hanya_miliknya: true, nilai_batas: null }, { fitur: "faktur_penjualan", aksi: "post", hanya_miliknya: false, nilai_batas: "5000000" }] },
  tpl: [{ id: 1, doc_type: "sales_invoice", nama: "Faktur standar", ukuran_kertas: "A4", orientasi: "portrait", is_default: true, is_aktif: true, layout_json: { header: { teks: "FAKTUR", tampil_logo: true, tampil_alamat: false }, kolom: [{ key: "deskripsi", label: "Uraian", lebar: 60 }], footer: { teks: "Terima kasih", tanda_tangan: ["Penerima", "Hormat kami"] } } }], nextT: 2,
  logs: [{ id: 30, user_id: 11, user: "Budi", entity_type: "journal", entity_id: 7, aksi: "post", alasan: null, before: null, after: { status: "posted" }, ip: "10.0.0.1", waktu: "2026-11-20 09:00:00" },
    { id: 29, user_id: 12, user: "Sari", entity_type: "role", entity_id: 4, aksi: "update", alasan: "uji", before: { nama: "A" }, after: { nama: "B" }, ip: null, waktu: "2026-11-19 09:00:00" }],
});
ST = fresh();
const catalog = { modules: [{ kode: "penjualan", fitur: [{ fitur: "faktur_penjualan", aksi: ["view", "create", "post"] }] }], khusus: ["kelola_pengguna", "lihat_log"] };
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; ST = fresh(); return json({}); }
  if (p === "/__log") return json(LOG); if (p === "/__posts") return json(POSTS); if (p === "/__state") return json(ST);
  if (p === "/app") { const html = fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1"); res.writeHead(200, { "Content-Type": "text/html" }); return res.end(html); }
  if (p.startsWith("/kasira/")) { const f = path.join(ROOT, "public", p); if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); } res.writeHead(200, { "Content-Type": MIME[path.extname(f)] || "text/plain" }); return res.end(fs.readFileSync(f)); }
  if (p === "/sanctum/csrf-cookie") { res.writeHead(204); return res.end(); }
  if (!p.startsWith("/api/v1/")) { res.writeHead(404); return res.end(); }
  const a = p.slice(8), body = raw ? JSON.parse(raw) : {};
  if (!/^(auth\/me|session|company|dashboard)/.test(a)) (req.method === "GET" ? LOG.push(a + (u.search || "")) : POSTS.push(req.method + " " + a + " " + raw));
  const fl = FAIL[req.method + " " + a]; if (fl) { delete FAIL[req.method + " " + a]; return json({ message: fl.msg }, fl.code); }
  const err = (m2, code) => json({ message: m2 }, code);
  let m;
  switch (true) {
    case a === "auth/me": return json({ data: { public_id: "u1", name: "Budi", email: "x@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
    case a === "session/company": return json({ data: {} });
    case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
    case a === "company/permissions": return json({ data: PERMS[ROLE] });
    case a === "dashboard": return json({ data: { tanggal: "2026-11-20", widgets: {} } });
    // pengguna
    case a === "users": return json({ data: { members: ST.members, invitations: ST.inv } });
    case a === "users/invitations": { if (ROLE !== "Owner") return err("Tidak ada hak.", 403); return json({ data: { id: 10, email: body.email, role: "Kasir", token: "TOKEN-RAHASIA-123", kedaluwarsa_pada: "2026-12-01 00:00:00" } }, 201); }
    case !!(m = a.match(/^users\/invitations\/(\d+)$/)): ST.inv = ST.inv.filter(i => i.id !== +m[1]); return json({ message: "Undangan dibatalkan." });
    case !!(m = a.match(/^users\/(\d+)\/role$/)): { if (body.role_id === 1) return err("Role Owner hanya bisa diberikan oleh Owner.", 403); const u2 = ST.members.find(x => x.id === +m[1]); u2.role_id = body.role_id; u2.role = ST.roles.find(r => r.id === body.role_id).nama; return json({ message: "ok" }); }
    case !!(m = a.match(/^users\/(\d+)\/status$/)): { ST.members.find(x => x.id === +m[1]).status = body.status; return json({ message: "ok" }); }
    // akses grup
    case a === "access-groups" && req.method === "GET": return json({ data: ST.roles });
    case a === "access-groups": { if (ST.roles.some(r => r.nama === body.nama)) return err("Nama role '" + body.nama + "' sudah dipakai.", 422); const r = { id: 20, nama: body.nama, is_sistem: false, jumlah_hak: 1, jumlah_pengguna: 0 }; ST.roles.push(r); ST.grants[20] = (ST.grants[body.copy_from] || []).slice(); return json({ data: { id: 20, nama: r.nama, is_sistem: false } }, 201); }
    case !!(m = a.match(/^access-groups\/(\d+)$/)): {
      const id = +m[1], r = ST.roles.find(x => x.id === id);
      if (req.method === "GET") return json({ data: { role: { id, nama: r.nama, is_sistem: r.is_sistem }, grants: ST.grants[id] || [], catalog } });
      if (req.method === "PUT") { r.nama = body.nama; ST.grants[id] = body.grants; return json({ data: { id, nama: r.nama, is_sistem: false } }); }
      if (r.jumlah_pengguna > 0) return err("Role masih dipakai pengguna. Pindahkan penggunanya dulu.", 422);
      ST.roles = ST.roles.filter(x => x !== r); return json({ message: "Role dihapus." });
    }
    // log
    case a === "activity-logs": { let rows = ST.logs; if (q.get("aksi")) rows = rows.filter(r => r.aksi === q.get("aksi")); if (q.get("entity_type")) rows = rows.filter(r => r.entity_type === q.get("entity_type")); return json({ data: rows, next_before_id: null }); }
    // desain cetakan
    case a === "print-templates" && req.method === "GET": return json({ data: q.get("doc_type") ? ST.tpl.filter(t => t.doc_type === q.get("doc_type")) : ST.tpl });
    case a === "print-templates": { if (ST.tpl.some(t => t.doc_type === body.doc_type && t.nama === body.nama)) return err("Nama desain sudah dipakai untuk jenis dokumen ini.", 422); const t = { id: ST.nextT++, ...body }; ST.tpl.push(t); return json({ data: t }, 201); }
    case !!(m = a.match(/^print-templates\/(\d+)$/)): {
      const t = ST.tpl.find(x => x.id === +m[1]);
      if (req.method === "GET") return json({ data: t });
      if (req.method === "PUT") { Object.assign(t, body); return json({ data: t }); }
      t.is_aktif = false; t.is_default = false; return json(null, 204);
    }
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
  async function open(role, hash) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", mm => { if (mm.type() === "error" && !/Failed to load resource|net::ERR/.test(mm.text())) errors.push(role + ": " + mm.text()); });
    await pgx.goto(base + "/app" + (hash || "")); await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const txt = (p, sel) => p.locator(sel).innerText(), cnt = (p, sel) => p.locator(sel).count();
  const posts = () => get("/__posts"), log = () => get("/__log"), ver = p => p.waitForTimeout(300);
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const bodyOf = (s, pre) => JSON.parse(s.slice(pre.length));

  console.log("Pengguna");
  let p = await open("Owner", "#/pengguna"); await p.waitForSelector("tbody tr");
  ok(/Budi/.test(await txt(p, "tbody >> nth=0")) && /Anda/.test(await txt(p, "tbody >> nth=0")) && /baru@contoh.id/.test(await txt(p, "#pg")), "anggota, tanda 'Anda', dan undangan tertunda tampil");
  ok((await cnt(p, "[data-role]")) === 1 && (await cnt(p, "[data-st]")) === 1, "baris sendiri tidak punya pilihan role atau tombol status");
  await p.selectOption("[data-role]", "7"); await ver(p);
  ok((await posts()).some(s => /^PUT users\/2\/role /.test(s) && bodyOf(s, "PUT users/2/role ").role_id === 7), "ubah role mengirim PUT users/2/role dengan role_id angka");
  await p.selectOption("[data-role]", "1"); await ver(p);
  ok(/hanya bisa diberikan oleh Owner/.test(await txt(p, "#me")), "pesan galat server saat memberi role Owner tampil");
  await p.click("[data-st]"); await ver(p);
  ok((await posts()).some(s => /^PUT users\/2\/status /.test(s) && bodyOf(s, "PUT users/2/status ").status === "inactive"), "Nonaktifkan mengirim status inactive");
  await p.click("#iv"); await p.fill("#ie", "salah"); await p.click("#ok");
  ok(/Email tidak valid/.test(await txt(p, "#de")) && !(await posts()).some(s => /invitations/.test(s)), "email tidak valid ditolak di layar");
  await p.fill("#ie", "Baru2@Contoh.id"); await p.click("#ok");
  ok(/Pilih grup akses/.test(await txt(p, "#de")), "grup akses wajib dipilih");
  await p.selectOption("#ir", "4"); await p.click("#ok"); await p.waitForSelector("#tk");
  ok((await p.inputValue("#tk")) === "TOKEN-RAHASIA-123", "token undangan ditampilkan sekali di dialog");
  ok((await posts()).filter(s => /POST users\/invitations /.test(s)).length === 1, "undangan dikirim satu kali");
  await p.click("#x"); await p.click("[data-rv]"); await ver(p);
  ok((await posts()).some(s => /^DELETE users\/invitations\/9/.test(s)), "Batalkan undangan memanggil DELETE");
  await shot(p, "pengguna");
  p = await open("Kasir", "#/pengguna"); await p.waitForSelector("tbody tr");
  ok((await cnt(p, "#iv")) + (await cnt(p, "[data-role]")) + (await cnt(p, "[data-st]")) + (await cnt(p, "[data-rv]")) === 0, "Kasir tidak punya kontrol ubah pengguna");

  console.log("Akses Grup");
  p = await open("Owner", "#/akses_grup"); await p.waitForSelector("tbody tr");
  ok((await cnt(p, "tbody tr")) === 3 && /Bawaan/.test(await txt(p, "tbody")), "daftar grup dengan jenis bawaan");
  await p.click("[data-id='4']"); await p.waitForSelector("[data-g]");
  ok((await p.locator("[data-g]").first().isDisabled()) && (await cnt(p, "#dp")) === 1 && (await cnt(p, "#sv")) === 0, "grup bawaan: kotak hak terkunci, hanya Duplikat");
  await p.click("#dp"); await p.fill("#nn", "Kasir"); await p.click("#ok");
  await ver(p);
  ok(/sudah dipakai/.test(await txt(p, "#de")), "nama grup ganda: pesan server tampil");
  await p.fill("#nn", "Kasir Senior"); await p.click("#ok"); await p.waitForSelector("[data-g]"); await ver(p);
  ok((await posts()).some(s => /^POST access-groups /.test(s) && bodyOf(s, "POST access-groups ").copy_from === 4), "Duplikat mengirim copy_from");
  p = await open("Owner", "#/akses_grup"); await p.waitForSelector("tbody tr");
  await p.click("[data-id='7']"); await p.waitForSelector("[data-g]");
  ok(/milik sendiri/.test(await txt(p, "#pg")) && /batas 5000000/.test(await txt(p, "#pg")), "penanda hanya milik sendiri dan batas nilai tampil");
  await p.check("[data-g='faktur_penjualan:create']"); await p.uncheck("[data-g='faktur_penjualan:post']"); await p.fill("#gn", "Supervisor 2"); await p.click("#sv"); await ver(p);
  const put = (await posts()).find(s => /^PUT access-groups\/7 /.test(s)); const pb = put && bodyOf(put, "PUT access-groups/7 ");
  ok(pb && pb.nama === "Supervisor 2" && pb.grants.length === 2, "PUT berisi nama baru dan hak sesudah centang");
  ok(pb && pb.grants.find(x => x.aksi === "view").hanya_miliknya === true, "hak yang dipertahankan tetap hanya_miliknya");
  await p.click("#bk"); await p.waitForSelector("tbody tr"); await p.click("[data-id='1']"); await p.waitForSelector("[data-g]");
  await p.click("#bk"); await p.waitForSelector("#nw"); await p.click("#nw"); await p.fill("#nn", "Baru"); await p.click("#ok");
  ok(/Pilih grup sumber/.test(await txt(p, "#de")), "grup baru wajib memilih sumber hak, tidak dikirim tanpanya");
  await p.keyboard.press("Escape"); 
  p = await open("Owner", "#/akses_grup"); await p.waitForSelector("tbody tr");
  p = await open("Owner", "#/akses_grup"); await p.waitForSelector("tbody tr");
  await p.click("[data-id='7']"); await p.waitForSelector("#dl"); await p.click("#dl"); await p.click("#ok"); await ver(p);
  ok((await posts()).some(s => /^DELETE access-groups\/7/.test(s)), "Hapus grup buatan sendiri memanggil DELETE");
  await shot(p, "akses_grup");
  p = await open("Kasir", "#/akses_grup"); await p.waitForSelector("tbody tr"); await p.click("[data-id='7']"); await p.waitForSelector("[data-g]");
  ok((await cnt(p, "#sv")) + (await cnt(p, "#dl")) + (await cnt(p, "#dp")) === 0 && (await p.locator("[data-g]").first().isDisabled()), "Kasir hanya bisa melihat grup");

  console.log("Log Aktivitas");
  p = await open("Owner", "#/log_aktivitas"); await p.waitForSelector("tbody tr");
  ok((await cnt(p, "tbody tr.row")) === 2, "dua catatan tampil");
  await p.click("tr.row >> nth=0"); ok(/posted/.test(await txt(p, "#pg")), "klik baris menampilkan isi sebelum/sesudah");
  await p.selectOption("#fa", "update"); await p.click("#go"); await ver(p);
  ok((await log()).some(s => /^activity-logs\?/.test(s) && /aksi=update/.test(s)) && (await cnt(p, "tr.row")) === 1, "filter aksi dikirim ke server dan hasil menyempit");
  await p.fill("#fd", "2026-11-10"); await p.fill("#fs", "2026-11-01"); await p.click("#go");
  ok(!(await log()).some(s => /dari=2026-11-10/.test(s)), "tanggal sampai sebelum dari ditolak di layar");
  await shot(p, "log_aktivitas");
  p = await open("Owner", "#/log_aktivitas_jurnal"); await p.waitForSelector("tbody tr");
  ok((await log()).some(s => /entity_type=journal/.test(s)), "Log Aktivitas Jurnal selalu menyaring entity_type=journal");
  await p.fill("#fi", "abc"); await p.click("#go");
  ok(!(await log()).some(s => /entity_id=abc/.test(s)), "ID jurnal bukan angka ditolak di layar");
  p = await open("Kasir", "#/log_aktivitas"); await p.waitForSelector("#pg .card");
  ok(/hak khusus lihat log/i.test(await txt(p, "#pg")) && !(await log()).some(s => /activity-logs/.test(s)), "tanpa hak lihat_log: pesan akses, server tidak dipanggil");

  console.log("Desain Cetakan");
  p = await open("Owner", "#/desain_cetakan"); await p.waitForSelector("tbody tr");
  ok(/Faktur standar/.test(await txt(p, "tbody")) && /Bawaan/.test(await txt(p, "tbody")), "daftar desain dengan penanda bawaan");
  await p.selectOption("#fs", "purchase_invoice"); await ver(p);
  ok((await log()).some(s => /print-templates\?doc_type=purchase_invoice/.test(s)) && /Belum ada desain/.test(await txt(p, "#pg")), "filter jenis dokumen dikirim, daftar kosong menampilkan petunjuk");
  await p.click("#ad"); await p.waitForSelector("[data-f=nama]");
  await p.click("#sv"); ok(/Nama desain wajib/.test(await txt(p, "#me")) && (await posts()).length === 0, "nama wajib diisi sebelum kirim");
  await p.fill("[data-f=nama]", "Desain baru"); await p.fill("[data-k='1:key']", "deskripsi"); await p.click("#sv");
  ok(/dipakai dua kali/.test(await txt(p, "#me")), "kunci kolom ganda ditolak di layar");
  await p.fill("[data-k='1:key']", "qty"); await p.fill("[data-k='1:lebar']", "150"); await p.click("#sv");
  ok(/1 sampai 100/.test(await txt(p, "#me")), "lebar kolom di atas 100 ditolak di layar");
  await p.fill("[data-k='1:lebar']", "20"); await p.check("[data-f=is_default]"); await p.uncheck("[data-f=is_aktif]"); await p.click("#sv");
  ok(/nonaktif tidak boleh dijadikan bawaan/.test(await txt(p, "#me")) && (await posts()).length === 0, "bawaan + nonaktif ditolak di layar");
  await p.check("[data-f=is_aktif]"); await p.fill("[data-ft=ttd]", "Penerima\n\nHormat kami"); await p.click("#sv"); await ver(p);
  const cb = bodyOf((await posts())[0], "POST print-templates ");
  ok(cb.doc_type === "sales_invoice" && cb.nama === "Desain baru" && cb.layout_json.kolom.length === 4 && cb.layout_json.kolom[1].lebar === 20 && typeof cb.layout_json.kolom[1].lebar === "number", "POST berisi isian pokok dan lebar kolom sebagai angka");
  ok(JSON.stringify(cb.layout_json.footer.tanda_tangan) === JSON.stringify(["Penerima", "Hormat kami"]) && cb.is_default === true, "tanda tangan kosong dibuang; bawaan terkirim sebagai boolean");
  await p.waitForSelector("#dl"); await p.click("#dl"); await p.click("#ok"); await ver(p);
  ok((await posts()).some(s => /^DELETE print-templates\/2/.test(s)), "Nonaktifkan memanggil DELETE (bukan hapus sungguhan)");
  await shot(p, "desain_cetakan");
  p = await open("Owner", "#/desain_cetakan"); await p.waitForSelector("tbody tr"); await p.click("tr.row >> nth=0"); await p.waitForSelector("[data-f=nama]");
  ok((await p.inputValue("[data-f=nama]")) === "Faktur standar" && (await p.inputValue("[data-ft=ttd]")) === "Penerima\nHormat kami", "mengedit memuat isian dan tanda tangan dari server");
  await p.fill("[data-f=nama]", "Faktur v2"); await p.click("#sv"); await ver(p);
  const ub = bodyOf((await posts()).find(s => /^PUT print-templates\/1 /.test(s)), "PUT print-templates/1 ");
  ok(ub.nama === "Faktur v2" && ub.doc_type === "sales_invoice" && ub.ukuran_kertas === "A4" && ub.orientasi === "portrait", "PUT selalu mengirim isian pokok lengkap");
  p = await open("Kasir", "#/desain_cetakan"); await p.waitForSelector("tbody tr");
  ok((await cnt(p, "#ad")) === 0, "Kasir tanpa tombol Desain baru");
  await p.click("tr.row >> nth=0"); await p.waitForSelector("[data-f=nama]");
  ok((await cnt(p, "#sv")) + (await cnt(p, "#dl")) === 0 && (await p.locator("[data-f=nama]").isDisabled()), "Kasir hanya melihat desain");

  ok(errors.length === 0, "tidak ada galat JavaScript di konsol" + (errors.length ? ": " + errors[0] : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`); if (fail) { console.log(failures.join("\n")); process.exit(1); }
})();
