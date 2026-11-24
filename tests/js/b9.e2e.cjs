/* Uji Batch E (Komisi Penjual, Target Penjualan, SPT PPN/PPnBM) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru aturan validasi B9MasterController, CommissionController, dan bentuk respons VatReturnService/CommissionService
   (termasuk tanggal ISO dari toArray() dan angka desimal bernol di belakang). Angka jurnal/komisi tidak dihitung ulang di sini.
   Bila app.blade.php belum memuat b9.js, uji menyisipkannya di memori (setelah cetak.js) supaya bisa dijalankan sebelum dan sesudah pemasangan.
   Jalankan:  node tests/js/b9.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");

const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

/* ---------- fixture ---------- */
const KONTAK = [
  { id: 7, kode: "K-01", nama: "Andi <b>Sales</b>", peran: { pelanggan: false, pemasok: false, karyawan: true } },
  { id: 8, kode: "K-02", nama: "Budi Penjual", peran: { pelanggan: false, pemasok: false, karyawan: true } },
  { id: 9, kode: "C-01", nama: "Toko Pelanggan", peran: { pelanggan: true, pemasok: false, karyawan: false } },
];
const mkRules = () => [
  { id: 1, company_id: 1, nama: "Komisi umum", salesperson_id: null, dasar: "dpp", saat: "posted", persen: "2.500000", berlaku_dari: "2026-11-01T00:00:00.000000Z", berlaku_sampai: null, is_aktif: true },
  { id: 2, company_id: 1, nama: "Khusus <i>Andi</i>", salesperson_id: 7, dasar: "total", saat: "lunas", persen: "5.000000", berlaku_dari: "2026-10-31T17:00:00.000000Z", berlaku_sampai: "2026-11-29T17:00:00.000000Z", is_aktif: true },
  { id: 3, company_id: 1, nama: "Lama", salesperson_id: 8, dasar: "subtotal", saat: "posted", persen: "1.000000", berlaku_dari: null, berlaku_sampai: null, is_aktif: false },
];
const mkTargets = () => [
  { id: 1, company_id: 1, nama: "Target Nov", periode_awal: "2026-11-01T00:00:00.000000Z", periode_akhir: "2026-11-30T00:00:00.000000Z", salesperson_id: 7, dasar: "dpp", nilai_target: "100000000.0000", is_aktif: true },
  { id: 2, company_id: 1, nama: "Target Tim", periode_awal: "2026-10-01T00:00:00.000000Z", periode_akhir: "2026-10-31T00:00:00.000000Z", salesperson_id: null, dasar: "total", nilai_target: "50000000.5000", is_aktif: true },
];
const COMM = Array.from({ length: 60 }, (_, i) => { const id = 60 - i; return { id, sales_invoice_id: 100 + id, salesperson_id: id % 2 ? 7 : 8, tanggal: "2026-11-10", dasar_nominal: "10000000.0000", persen: "2.500000", nominal: "250000.0000", status: id === 59 ? "void" : "terhitung" }; });
const INVS = [1, 2, 3].map(i => ({ id: i, nomor: "INV-00" + i, tanggal: "2026-11-0" + i, status: "posted", contact_id: 9, total: (i * 1110000) + ".0000" }));
const spt = (q, flags) => {
  const masa = q.get("masa"), rinci = q.get("rinci") === "1", lebih = flags.lebih;
  const keluaran = lebih ? "500000.0000" : "5500000.0000", masukan = lebih ? "900000.0000" : "2200000.0000";
  const d = { masa, periode: { dari: masa + "-01", sampai: masa + "-30" }, penjualan: { dpp: "50000000.0000", ppn_keluaran: keluaran }, pembelian: { dpp: "20000000.0000", ppn_masukan: masukan },
    ppnbm_penjualan: "750000.0000", ppn_kurang_lebih_bayar: lebih ? "-400000.0000" : "3300000.0000", keterangan_hasil: lebih ? "Lebih bayar" : "Kurang bayar",
    peringatan: flags.warn ? ["Akun sistem 'ppn_masukan' belum dipetakan di Preferensi; nilainya dianggap 0."] : [], catatan: "Rekap dari jurnal. PPN Masukan yang tidak dikreditkan masuk biaya perolehan dan tidak tampil di sini." };
  if (rinci) d.rincian = { ppn_keluaran: [{ journal_id: 1, nomor: "JU-<i>1</i>", tanggal: masa + "-05", source_type: "sales_invoice", source_id: 11, jumlah: "5500000.0000" }], ppn_masukan: [] };
  return d;
};

const FIT = f => ["view", "create", "update", "delete", "export", "print"].map(a => ({ fitur: f, aksi: a }));
const PERMS = {
  Owner: ["komisi_penjual", "target_penjualan", "spt_ppn_ppnbm", "daftar_laporan", "umur_piutang", "faktur_penjualan", "kontak", "dashboard"].flatMap(FIT),
  Lihat: [{ fitur: "komisi_penjual", aksi: "view" }, { fitur: "target_penjualan", aksi: "view" }, { fitur: "kontak", aksi: "view" }, { fitur: "dashboard", aksi: "view" }],
  Akuntan: ["komisi_penjual", "target_penjualan"].flatMap(f => ["view", "create", "update"].map(a => ({ fitur: f, aksi: a }))).concat([{ fitur: "faktur_penjualan", aksi: "view" }, { fitur: "dashboard", aksi: "view" }]),
  Kasir: [{ fitur: "daftar_laporan", aksi: "view" }, { fitur: "dashboard", aksi: "view" }],
};

/* ---------- validasi tiruan (meniru aturan Laravel di controller) ---------- */
const bad = (field, msg) => ({ __err: { message: msg, errors: { [field]: [msg] } } });
function validate(res, b) {
  const need = (k, label) => (b[k] === undefined || b[k] === null || b[k] === "") ? bad(k, "The " + label + " field is required.") : null;
  const inn = (k, list) => list.includes(b[k]) ? null : bad(k, "The selected " + k + " is invalid.");
  const date = k => b[k] == null || /^\d{4}-\d{2}-\d{2}$/.test(String(b[k])) ? null : bad(k, "The " + k + " field must be a valid date (Y-m-d).");
  const checks = [];
  if (res === "commission-rules") {
    checks.push(need("nama", "nama"), inn("dasar", ["dpp", "subtotal", "total"]), inn("saat", ["posted", "lunas"]), need("persen", "persen"),
      (b.persen !== undefined && !(isFinite(+b.persen) && +b.persen >= 0 && +b.persen <= 100)) ? bad("persen", "The persen field must be between 0 and 100.") : null,
      date("berlaku_dari"), date("berlaku_sampai"), (b.berlaku_dari && b.berlaku_sampai && b.berlaku_sampai < b.berlaku_dari) ? bad("berlaku_sampai", "The berlaku sampai field must be a date after or equal to berlaku dari.") : null);
  } else {
    checks.push(need("nama", "nama"), need("periode_awal", "periode awal"), need("periode_akhir", "periode akhir"), date("periode_awal"), date("periode_akhir"),
      (b.periode_awal && b.periode_akhir && b.periode_akhir < b.periode_awal) ? bad("periode_akhir", "The periode akhir field must be a date after or equal to periode awal.") : null,
      inn("dasar", ["dpp", "subtotal", "total"]), need("nilai_target", "nilai target"),
      (b.nilai_target !== undefined && !/^\d{1,15}(\.\d{1,4})?$/.test(String(b.nilai_target))) ? bad("nilai_target", "The nilai target field format is invalid.") : null);
  }
  return checks.find(Boolean) || null;
}

/* ---------- server tiruan ---------- */
let ROLE = "Owner", LOG = [], BODIES = [], DELAY = {}, FAIL = {}, RULES = mkRules(), TARGETS = mkTargets(), FLAGS = {};
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; BODIES = []; DELAY = {}; FAIL = {}; FLAGS = {}; RULES = mkRules(); TARGETS = mkTargets(); return json({}); }
  if (p === "/__flag") { FLAGS[q.get("k")] = true; return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__bodies") return json(BODIES);
  if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/app") {
    let html = fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1");
    if (!html.includes("screens/b9.js")) html = html.replace(/(<script src="\/kasira\/js\/screens\/cetak\.js\?v=1"><\/script>)/, "$1\n<script src=\"/kasira/js/screens/b9.js?v=1\"></script>");
    res.writeHead(200, { "Content-Type": "text/html" }); return res.end(html);
  }
  if (p.startsWith("/kasira/")) {
    const f = path.join(ROOT, "public", p);
    if (!f.startsWith(path.join(ROOT, "public")) || !fs.existsSync(f)) { res.writeHead(404); return res.end(); }
    res.writeHead(200, { "Content-Type": MIME[path.extname(f)] || "text/plain" }); return res.end(fs.readFileSync(f));
  }
  if (p === "/sanctum/csrf-cookie") { res.writeHead(204); return res.end(); }
  if (!p.startsWith("/api/v1/")) { res.writeHead(404); return res.end(); }
  const a = p.slice(8);
  let raw = ""; req.on("data", c => raw += c); req.on("end", () => {
    const body = raw ? JSON.parse(raw) : undefined;
    if (!a.startsWith("auth/me") && !a.startsWith("session") && !a.startsWith("company") && a !== "dashboard") { LOG.push(req.method + " " + a + "?" + q.toString()); if (body !== undefined) BODIES.push({ m: req.method, a, body }); }
    const done = () => {
      const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code); }
      const rm = a.match(/^(commission-rules|sales-targets)(?:\/(\d+))?$/);
      if (rm) {
        const res = rm[1], list = res === "commission-rules" ? RULES : TARGETS, id = rm[2] ? +rm[2] : null;
        if (req.method === "GET" && !id) return json({ data: list.slice().sort((x, y) => y.id - x.id) });
        if (req.method === "POST" || req.method === "PUT") {
          const err = validate(res, body || {}); if (err) return json(err.__err, 422);
          const cast = o => Object.assign(o, res === "commission-rules" ? { persen: o.persen == null ? o.persen : (+o.persen).toFixed(6), berlaku_dari: o.berlaku_dari ? o.berlaku_dari + "T00:00:00.000000Z" : null, berlaku_sampai: o.berlaku_sampai ? o.berlaku_sampai + "T00:00:00.000000Z" : null }
            : { nilai_target: (+o.nilai_target).toFixed(4), periode_awal: o.periode_awal + "T00:00:00.000000Z", periode_akhir: o.periode_akhir + "T00:00:00.000000Z" });
          if (req.method === "POST") { const o = cast({ id: Math.max(...list.map(x => x.id)) + 1, company_id: 1, salesperson_id: null, is_aktif: true, ...body }); list.push(o); return json({ data: o }, 201); }
          const o = list.find(x => x.id === id); if (!o) return json({ message: "Not found" }, 404);
          Object.assign(o, body); cast(o); return json({ data: o });
        }
      }
      const ach = a.match(/^sales-targets\/(\d+)\/achievement$/);
      if (ach) {
        const t = TARGETS.find(x => x.id === +ach[1]); if (!t) return json({ message: "Not found" }, 404);
        const hit = t.id === 2;
        return json({ data: { target_id: t.id, nama: t.nama, salesperson_id: t.salesperson_id, dasar: t.dasar, periode: { dari: t.periode_awal.slice(0, 10), sampai: t.periode_akhir.slice(0, 10) }, nilai_target: (+t.nilai_target).toFixed(4),
          realisasi: hit ? "60000000.0000" : "75000000.0000", persen: hit ? "120.00" : "75.00", sisa: hit ? "0.0000" : "25000000.0000", status: hit ? "Tercapai" : "Berjalan" } });
      }
      switch (true) {
        case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE === "Kasir" ? "Kasir" : "Owner" }] } });
        case a === "session/company": return json({ data: {} });
        case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
        case a === "company/permissions": return json({ data: PERMS[ROLE] });
        case a === "dashboard": return json({ data: { tanggal: "2026-11-24", widgets: {} } });
        case a === "contacts": return ROLE === "Akuntan" ? json({ message: "Tidak punya hak." }, 403) : json({ data: KONTAK, next_after_id: null });
        case a === "commissions/calculate": return json({ data: { dibuat: 3, menunggu_lunas: 1, tanpa_aturan: 2, di_void: 1 } });
        case a === "commissions": {
          const sp = q.get("salesperson_id"), before = q.get("before_id") ? +q.get("before_id") : null, limit = +(q.get("limit") || 50);
          let rows = COMM.filter(c => (!sp || c.salesperson_id === +sp) && (!before || c.id < before));
          const page = rows.slice(0, limit), more = rows.length > limit;
          const per = [{ salesperson_id: 7, jumlah_faktur: 3, dasar: "30000000.0000", komisi: "750000.0000" }, { salesperson_id: 8, jumlah_faktur: 1, dasar: "10000000.0000", komisi: "250000.0000" }].filter(x => !sp || x.salesperson_id === +sp);
          return json({ data: { ringkasan: { periode: { dari: q.get("dari"), sampai: q.get("sampai") }, per_penjual: per, total_komisi: per.reduce((s, x) => s + +x.komisi, 0).toFixed(4) }, rincian: page, next_before_id: more ? page[page.length - 1].id : null } });
        }
        case a === "sales-invoices": return ROLE === "Lihat" ? json({ message: "Tidak punya hak." }, 403) : json({ data: INVS, next_before_id: null });
        case /^sales-invoices\/\d+\/salesperson$/.test(a): {
          const id = +a.split("/")[1];
          if (id === 3) return json({ message: "Komisi faktur ini sudah dihitung; penjual tidak bisa diubah." }, 422);
          return json({ data: { id, salesperson_id: body.salesperson_id } });
        }
        case a === "reports/spt-ppn": return /^\d{4}-\d{2}$/.test(q.get("masa") || "") ? json({ data: spt(q, FLAGS) }) : json({ message: "The masa field must match the format Y-m.", errors: { masa: ["The masa field must match the format Y-m."] } }, 422);
        case a === "fiscal-years": return json({ data: [] });
        case a === "accounts": return json({ data: [] });
        default: return json({ message: "tidak ada: " + a }, 404);
      }
    };
    const d = DELAY[a]; if (d) { delete DELAY[a]; setTimeout(done, d); } else done();
  });
});

/* ---------- kerangka uji ---------- */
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
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, acceptDownloads: true, timezoneId: "Asia/Jakarta", deviceScaleFactor: 1 });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(hash + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(hash + ": " + m.text()); });
    await pgx.goto(base + "/app#/" + hash);
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (pgx, sel) => pgx.locator(sel).innerText();
  const log = () => get("/__log"), bodies = () => get("/__bodies");
  const lastReq = async prefix => (await log()).filter(x => x.includes(prefix)).pop() || "";
  const lastBody = async (m, prefix) => ((await bodies()).filter(x => x.m === m && x.a.startsWith(prefix)).pop() || {}).body;
  const shot = async (pgx, name) => { if (OUT) await pgx.screenshot({ path: path.join(OUT, name + ".png") }); };
  const openKomisi = async role => { const p = await open(role, "komisi_penjual"); await p.waitForSelector("#b9x h3"); await p.waitForSelector("#b9x .rtb"); return p; };

  console.log("Komisi Penjual: aturan (master)");
  let p = await openKomisi("Owner");
  const tb = await text(p, "table >> nth=0");
  ok(tb.includes("Komisi umum") && tb.includes("Semua penjual") && tb.includes("2,5%".replace(",", ".")) || tb.includes("2.5%"), "tabel aturan: nama, Semua penjual, persen 2.5%");
  ok(tb.includes("Andi <b>Sales</b>") && (await p.locator("table >> nth=0 >> b").count()) === 0 || !(await p.locator("table >> nth=0").innerHTML()).includes("<b>Sales</b>"), "nama penjual dari kontak ditampilkan dan di-escape");
  ok(tb.includes("1 Nov 2026 s.d. 30 Nov 2026"), "tanggal ISO UTC+7 (zona server Jakarta) dibaca sebagai 1 Nov s.d. 30 Nov 2026");
  ok(tb.includes("Mulai 1 Nov 2026") && tb.includes("Selalu"), "berlaku: Mulai / Selalu");
  ok(tb.includes("Saat faktur lunas") && tb.includes("Total faktur"), "label dasar dan saat");
  ok((await p.locator("#b9x").count()) === 1, "panel hitung/riwayat terpasang di bawah tabel");
  await shot(p, "komisi");

  await p.click("tr.row[data-id='1']");
  ok((await p.inputValue("#mf_berlaku_dari")) === "2026-11-01" && (await p.inputValue("#mf_persen")) === "2.5", "form: tanggal jadi YYYY-MM-DD dan persen 2.5 (bukan 2.500000)");
  ok((await p.locator("#b9x h3").count()) === 1, "panel tambahan tetap ada setelah master menggambar ulang");
  ok((await p.locator("#mf_salesperson_id option").allTextContents()).join("|").includes("K-01 - Andi <b>Sales</b>") && !(await p.locator("#mf_salesperson_id option").allTextContents()).join("|").includes("Toko Pelanggan"), "pilihan penjual hanya kontak karyawan");
  await p.fill("#mf_persen", "3");
  await p.click("#sv"); await sleep(300);
  let b = await lastBody("PUT", "commission-rules/1");
  ok(b && b.nama === "Komisi umum" && b.persen === "3" && b.berlaku_dari === "2026-11-01" && b.salesperson_id === null && b.dasar === "dpp" && b.saat === "posted", "PUT aturan mengirim semua isian: tanggal tetap (tidak terhapus), persen 3");
  ok((await text(p, "table >> nth=0")).includes("3%"), "tabel diperbarui: 3%");
  await p.click("tr.row[data-id='2']");
  ok((await p.inputValue("#mf_berlaku_dari")) === "2026-11-01" && (await p.inputValue("#mf_berlaku_sampai")) === "2026-11-30", "tanggal ISO bergeser (17:00Z) tetap terbaca 1 dan 30 Nov");
  await p.click("#nf"); await sleep(300);
  b = await lastBody("PUT", "commission-rules/2");
  ok(b && b.is_aktif === false && b.berlaku_dari === "2026-11-01" && b.berlaku_sampai === "2026-11-30" && b.salesperson_id === 7 && b.persen === "5" && b.nama === "Khusus <i>Andi</i>", "Nonaktifkan: PUT penuh (tanggal, penjual, persen utuh) + is_aktif=false");
  await p.click("#cx");
  await p.click("#ad"); await p.fill("#mf_nama", "Komisi baru"); await p.selectOption("#mf_dasar", "total"); await p.selectOption("#mf_saat", "lunas"); await p.fill("#mf_persen", "1.25"); await p.selectOption("#mf_salesperson_id", "8");
  await p.click("#sv"); await sleep(300);
  b = await lastBody("POST", "commission-rules");
  ok(b && b.nama === "Komisi baru" && b.dasar === "total" && b.saat === "lunas" && b.persen === "1.25" && b.salesperson_id === 8 && b.berlaku_dari === null && b.berlaku_sampai === null, "POST aturan baru: persen \"1.25\" (bukan dibagi 100), penjual 8, tanggal null");
  ok((await text(p, "table >> nth=0")).includes("Komisi baru") && (await text(p, "table >> nth=0")).includes("Budi Penjual"), "aturan baru tampil di tabel dengan nama penjual");
  await p.click("#ad"); await p.fill("#mf_nama", "Salah"); await p.fill("#mf_persen", "150"); await p.click("#sv"); await sleep(300);
  ok((await text(p, "#me")).includes("between 0 and 100") && (await p.getAttribute("#mf_persen", "max")) === "100", "persen > 100: ditolak (atribut max=100 dan pesan server tampil)");
  await p.fill("#mf_persen", "5"); await p.fill("#mf_berlaku_dari", "2026-11-10"); await p.fill("#mf_berlaku_sampai", "2026-11-01"); await p.click("#sv"); await sleep(300);
  ok((await text(p, "#me")).includes("after or equal"), "berlaku sampai < dari: pesan server tampil");
  await p.fill("#mf_nama", ""); await p.click("#sv"); await sleep(100);
  ok((await text(p, "#me")).includes("Nama aturan wajib diisi"), "nama kosong: ditolak di klien");

  console.log("Komisi Penjual: hitung dan riwayat");
  p = await openKomisi("Owner");
  let rq = await lastReq("commissions?");
  ok(/dari=\d{4}-\d\d-01&sampai=\d{4}-\d\d-\d\d&limit=50/.test(rq) && !rq.includes("salesperson_id"), "memuat riwayat bulan berjalan tanpa filter penjual");
  let t = await text(p, "#b9x");
  ok(t.includes("Andi <b>Sales</b>") && t.includes("Budi Penjual") && t.includes("750.000") && t.includes("1.000.000") && t.includes("Total komisi"), "ringkasan per penjual dengan nama, komisi 750.000, total 1.000.000");
  ok((await p.locator("#b9x b b").count()) === 0 && t.includes("Faktur #160") && t.includes("2.5%") && t.includes("Terhitung") && t.includes("Void"), "rincian: faktur, persen, status Terhitung dan Void; nama di-escape");
  ok((await p.locator("#b9x tbody tr").count()) >= 50 && (await p.locator("#km").count()) === 1, "halaman pertama 50 baris dan ada Muat lainnya");
  await p.click("#km"); await sleep(300);
  ok((await lastReq("commissions?")).includes("before_id=11") && (await p.locator("#km").count()) === 0 && t.length > 0 && (await text(p, "#b9x")).includes("60 baris"), "Muat lainnya memakai before_id=11 dan menambah baris (60 baris)");
  await p.selectOption("#ks", "8"); await sleep(300);
  ok((await lastReq("commissions?")).includes("salesperson_id=8") && !(await text(p, "#b9x")).includes("Andi <b>Sales</b> "), "filter penjual dikirim sebagai salesperson_id=8");
  await p.selectOption("#ks", "");
  await p.fill("#kd", "2026-11-20"); await p.fill("#ke", "2026-11-10"); await p.click("#kt"); await sleep(200);
  ok((await text(p, "#b9x")).includes("tidak boleh lebih awal"), "tanggal terbalik ditolak di klien");
  await p.fill("#kd", "2026-11-01"); await p.fill("#ke", "2026-11-30");
  await p.click("#kh"); await sleep(400);
  b = await lastBody("POST", "commissions/calculate");
  ok(b && b.dari === "2026-11-01" && b.sampai === "2026-11-30", "Hitung komisi: POST dengan rentang dari kolom tanggal");
  t = await text(p, "#kc");
  ok(t.includes("3 komisi dibuat") && t.includes("1 menunggu lunas") && t.includes("2 tanpa aturan") && t.includes("1 ikut void"), "hasil hitung: 3 dibuat, 1 menunggu lunas, 2 tanpa aturan, 1 void");
  ok((await lastReq("commissions?")).includes("dari=2026-11-01&sampai=2026-11-30"), "riwayat dimuat ulang setelah hitung");
  await p.click("tr.row[data-id='1']");
  ok((await p.locator("#b9x #kc").count()) === 1 && (await p.inputValue("#kd")) === "2026-11-01", "hasil hitung dan tanggal bertahan setelah memilih aturan (panel digambar ulang)");
  await get("/__fail?p=commissions/calculate&code=422&msg=" + encodeURIComponent("Rentang tidak valid dari server."));
  await p.click("#kh"); await sleep(300);
  ok((await text(p, "#b9x")).includes("Rentang tidak valid dari server."), "galat server saat hitung tampil");

  console.log("Komisi Penjual: tetapkan penjual pada faktur");
  p = await openKomisi("Owner");
  const invOpts = (await p.locator("#fi option").allTextContents()).join("|");
  ok(invOpts.includes("INV-001") && invOpts.includes("INV-003") && (await lastReq("sales-invoices?")).includes("status=posted&limit=100"), "pilihan faktur dari /sales-invoices?status=posted");
  await p.click("#kp"); await sleep(100);
  ok((await text(p, "#b9x")).includes("Pilih faktur terlebih dahulu"), "tanpa faktur: ditolak di klien");
  await p.selectOption("#fi", "1"); await p.selectOption("#fp", "7"); await p.click("#kp"); await sleep(300);
  b = await lastBody("PUT", "sales-invoices/1/salesperson");
  ok(b && b.salesperson_id === 7 && (await text(p, "#b9x")).includes("Penjual faktur disimpan"), "PUT salesperson_id=7 dan pesan sukses");
  await p.selectOption("#fi", "2"); await p.selectOption("#fp", ""); await p.click("#kp"); await sleep(300);
  b = await lastBody("PUT", "sales-invoices/2/salesperson");
  ok(b && "salesperson_id" in b && b.salesperson_id === null, "Tanpa penjual: salesperson_id dikirim null (kunci 'present')");
  await p.selectOption("#fi", "3"); await p.click("#kp"); await sleep(300);
  ok((await text(p, "#b9x")).includes("sudah dihitung"), "faktur yang komisinya sudah dihitung: pesan server tampil");

  console.log("Hak akses Komisi");
  p = await open("Lihat", "komisi_penjual"); await p.waitForSelector("#b9x .rtb");
  ok((await p.locator("#ad").count()) === 0 && (await p.locator("#kh").count()) === 0 && (await p.locator("#kp").count()) === 0, "hanya hak lihat: tanpa + Baru, Hitung, dan Tetapkan penjual");
  ok((await text(p, "#b9x")).includes("Total komisi"), "hanya hak lihat: riwayat tetap tampil");
  p = await open("Akuntan", "komisi_penjual"); await p.waitForSelector("#b9x .rtb");
  ok((await text(p, "table >> nth=0")).includes("#7"), "tanpa hak lihat Kontak: penjual tampil sebagai #id");
  await p.click("tr.row[data-id='2']");
  ok(await p.locator("#mf_salesperson_id").isDisabled(), "tanpa hak lihat Kontak: pilihan penjual terkunci");
  await p.fill("#mf_persen", "6"); await p.click("#sv"); await sleep(300);
  b = await lastBody("PUT", "commission-rules/2");
  ok(b && !("salesperson_id" in b) && b.persen === "6", "pilihan terkunci tidak ikut dikirim (penjual lama tidak terhapus)");
  ok((await p.locator("#fi").getAttribute("type")) === "number" || (await p.locator("#fi").count()) === 1, "daftar faktur ada (hak faktur_penjualan:view)");
  p = await open("Kasir", "komisi_penjual");
  ok((await text(p, "#pg")).includes("Tidak ada akses"), "Kasir: Tidak ada akses");

  console.log("Target Penjualan");
  p = await open("Owner", "target_penjualan"); await p.waitForSelector("tr.row");
  t = await text(p, ".tw >> nth=0");
  ok(t.includes("Target Nov") && t.includes("1 Nov 2026 s.d. 30 Nov 2026") && t.includes("Rp 100.000.000") && t.includes("Andi <b>Sales</b>") && t.includes("Semua penjual"), "tabel target: periode, nilai target, penjual, Semua penjual");
  await shot(p, "target");
  await p.click("tr.row[data-id='1']"); await p.waitForSelector("#b9ach .rtb");
  t = await text(p, "#b9ach");
  ok((await lastReq("sales-targets/1/achievement")) !== "" && t.includes("75.000.000") && t.includes("75,00%") && t.includes("25.000.000") && t.includes("Berjalan"), "pencapaian: realisasi 75 jt, 75,00%, sisa 25 jt, Berjalan");
  ok((await p.inputValue("#mf_nilai_target")) === "100000000" && (await p.inputValue("#mf_periode_awal")) === "2026-11-01" && (await p.inputValue("#mf_periode_akhir")) === "2026-11-30", "form target: nilai tanpa .0000 dan tanggal YYYY-MM-DD");
  await p.click("tr.row[data-id='2']"); await p.waitForSelector("#b9ach .rtb"); await sleep(100);
  ok((await text(p, "#b9ach")).includes("Tercapai") && (await text(p, "#b9ach")).includes("120,00%"), "target 2: Tercapai 120,00%");
  ok((await p.inputValue("#mf_nilai_target")) === "50000000.5", "nilai 50000000.5000 -> 50000000.5");
  await p.fill("#mf_nilai_target", "60000000"); await p.click("#sv"); await sleep(300);
  b = await lastBody("PUT", "sales-targets/2");
  ok(b && b.nilai_target === "60000000" && b.periode_awal === "2026-10-01" && b.periode_akhir === "2026-10-31" && b.dasar === "total" && b.salesperson_id === null && b.nama === "Target Tim", "PUT target: tanggal utuh, nilai 60000000, dasar total");
  await p.waitForSelector("#b9ach .rtb");
  ok((await lastReq("sales-targets/2/achievement")) !== "", "pencapaian dimuat ulang setelah simpan");
  await p.click("#cx"); await p.click("#ad");
  ok((await p.locator("#b9ach").count()) === 0, "target baru: belum ada panel pencapaian");
  await p.fill("#mf_nama", "Target Des"); await p.fill("#mf_periode_awal", "2026-12-01"); await p.fill("#mf_periode_akhir", "2026-12-31"); await p.selectOption("#mf_salesperson_id", "8"); await p.fill("#mf_nilai_target", "75000000"); await p.click("#sv"); await sleep(300);
  b = await lastBody("POST", "sales-targets");
  ok(b && b.nama === "Target Des" && b.periode_awal === "2026-12-01" && b.salesperson_id === 8 && b.nilai_target === "75000000" && b.dasar === "dpp", "POST target baru: dasar bawaan dpp, penjual 8");
  await p.waitForSelector("#b9ach .rtb");
  ok((await text(p, ".tw >> nth=0")).includes("Target Des"), "target baru masuk tabel dan pencapaian dimuat");
  await p.click("#cx"); await p.click("#ad"); await p.fill("#mf_nama", "X"); await p.fill("#mf_periode_awal", "2026-12-10"); await p.fill("#mf_periode_akhir", "2026-12-01"); await p.fill("#mf_nilai_target", "1000"); await p.click("#sv"); await sleep(300);
  ok((await text(p, "#me")).includes("after or equal"), "periode akhir < awal: pesan server tampil");
  await get("/__fail?p=" + encodeURIComponent("sales-targets/1/achievement") + "&code=500&msg=" + encodeURIComponent("Gagal hitung pencapaian."));
  await p.click("#cx"); await p.click("tr.row[data-id='1']"); await sleep(400);
  ok((await text(p, "#b9ach")).includes("Gagal hitung pencapaian."), "galat pencapaian tampil di panel, form tetap bisa dipakai");
  p = await open("Lihat", "target_penjualan"); await p.waitForSelector("tr.row");
  ok((await p.locator("#ad").count()) === 0, "hanya hak lihat: tanpa + Baru");

  console.log("SPT PPN / PPnBM di Daftar Laporan");
  p = await open("Owner", "daftar_laporan"); await p.waitForSelector("#rh");
  let n = await text(p, ".rnav");
  ok(n.includes("SPT PPN / PPnBM") && (await p.locator(".rnav h4").allTextContents()).join("|").includes("Pajak"), "navigasi: SPT PPN / PPnBM di grup Pajak");
  ok(!(await text(p, "#pg")).includes("SPT PPN belum punya layar") && !(await text(p, "#pg")).includes("Arus Kas, Penjualan, Pembelian"), "catatan kaki \"belum punya layar\" hilang");
  ok(n.includes("Umur Piutang") && n.includes("Laporan Penjualan"), "laporan lama tetap ada");
  await p.click("[data-r=spt_ppn]"); await p.waitForSelector(".rtb");
  rq = await lastReq("reports/spt-ppn");
  ok(/masa=\d{4}-\d\d&rinci=0/.test(rq), "meminta spt-ppn bulan berjalan, ringkas (rinci=0)");
  t = await text(p, "#rb");
  ok(t.includes("5.500.000") && t.includes("2.200.000") && t.includes("3.300.000") && t.includes("PPN Kurang bayar") && t.includes("750.000"), "PPN Keluaran 5,5 jt, Masukan 2,2 jt, Kurang bayar 3,3 jt, PPnBM 750 rb");
  ok(t.includes("50.000.000") && t.includes("20.000.000") && t.includes("bukan bentuk SPT final") && t.includes("konsultan pajak"), "DPP penjualan/pembelian dan peringatan bukan SPT final");
  ok(!t.includes("Rincian jurnal"), "ringkas: tanpa rincian jurnal");
  await shot(p, "spt");
  await p.selectOption("#sr", "1"); await p.waitForSelector("#rb h4");
  t = await text(p, "#rb");
  ok((await lastReq("reports/spt-ppn")).includes("rinci=1") && t.includes("Rincian jurnal PPN Keluaran") && t.includes("JU-<i>1</i>") && (await p.locator("#rb i").count()) === 0, "rinci=1: tabel jurnal; nomor jurnal di-escape");
  ok(t.includes("sales_invoice #11") && t.includes("Tidak ada jurnal pada masa ini."), "sumber jurnal tampil; PPN Masukan kosong ada keterangan");
  await p.fill("#sm", "2026-09"); await sleep(300);
  ok((await lastReq("reports/spt-ppn")).includes("masa=2026-09") && (await text(p, "#rb")).includes("Sep 2026"), "ganti masa memuat ulang (Sep 2026)");
  await get("/__flag?k=lebih"); await p.fill("#sm", "2026-08"); await sleep(300);
  t = await text(p, "#rb");
  ok(t.includes("PPN Lebih bayar") && t.includes("(400.000)") && !t.includes("(-"), "Lebih bayar: ringkasan 400.000 (nilai absolut), baris hasil dalam kurung");
  await get("/__flag?k=warn"); await p.fill("#sm", "2026-07"); await sleep(300);
  ok((await text(p, "#rb")).includes("belum dipetakan di Preferensi"), "peringatan dari server (akun sistem belum dipetakan) tampil");
  await get("/__fail?p=reports/spt-ppn&code=500&msg=" + encodeURIComponent("Server sibuk.")); await p.fill("#sm", "2026-06"); await sleep(300);
  ok((await text(p, "#rb")).includes("Server sibuk.") && (await p.locator("#rt").count()) === 1, "galat server tampil dengan Coba lagi");
  await p.click("#rt"); await sleep(300);
  ok(!(await text(p, "#rb")).includes("Server sibuk.") && (await text(p, "#rb")).includes("Jun 2026"), "Coba lagi memuat ulang");
  await p.fill("#sm", ""); await sleep(200);
  ok((await text(p, "#rb")).includes("Pilih masa pajak"), "masa kosong: petunjuk, tanpa permintaan");
  await p.fill("#sm", "2026-11"); await sleep(300);
  const dl = p.waitForEvent("download"); await p.click("[data-x]"); const d1 = await dl;
  const csv = fs.readFileSync(await d1.path(), "utf8");
  ok(d1.suggestedFilename().startsWith("spt_ppn_ppnbm_") && csv.startsWith("\ufeffUraian;DPP;Pajak") && csv.includes("Penjualan (PPN Keluaran);50000000;500000") && csv.includes("JU-<i>1</i>;2026-11-05;5500000") && csv.includes("PPN Lebih bayar;;-400000"), "CSV SPT: kolom, angka rupiah penuh (nilai bertanda dari server)");

  console.log("SPT sebagai layar fitur");
  p = await open("Owner", "spt_ppn_ppnbm"); await p.waitForSelector(".rtb");
  ok((await text(p, "#pg .hd")).includes("SPT PPN / PPnBM") && (await text(p, "#b9r")).includes("5.500.000") && (await p.locator(".rnav").count()) === 0, "layar fitur SPT berdiri sendiri (bukan placeholder \"Belum tersambung\")");
  ok(!(await text(p, "#pg")).includes("Belum tersambung"), "tidak lagi placeholder");
  p = await open("Kasir", "daftar_laporan"); await p.waitForSelector("#pg .hd");
  ok(!(await text(p, "#pg")).includes("SPT PPN / PPnBM"), "Kasir (tanpa hak SPT): SPT tidak muncul");
  p = await open("Kasir", "spt_ppn_ppnbm");
  ok((await text(p, "#pg")).includes("Tidak ada akses"), "Kasir membuka SPT langsung: Tidak ada akses");

  console.log("Responsif dan konsol");
  p = await open("Owner", "komisi_penjual", { width: 390, height: 800 }); await p.waitForSelector("#b9x .rtb");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2), "ponsel: Komisi tidak melebar halaman");
  await shot(p, "komisi_ponsel");
  p = await open("Owner", "spt_ppn_ppnbm", { width: 390, height: 800 }); await p.waitForSelector(".rtb");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2), "ponsel: SPT tidak melebar halaman");
  p = await open("Owner", "komisi_penjual"); await p.waitForSelector("#b9x .rtb");
  await p.evaluate(() => { location.hash = "#/target_penjualan"; }); await p.waitForSelector("tr.row"); await sleep(200);
  ok((await p.locator("#b9x").count()) === 0, "pindah ke Target: panel Komisi tidak ikut terbawa");
  await p.evaluate(() => { location.hash = "#/komisi_penjual"; }); await p.waitForSelector("#b9x .rtb");
  ok((await p.locator("#b9x").count()) === 1, "kembali ke Komisi: panel terpasang lagi (satu kali)");

  await browser.close(); server.close();
  console.log("\nGalat konsol/halaman: " + (errors.length ? "\n" + errors.join("\n") : "tidak ada"));
  ok(errors.length === 0, "tidak ada galat JavaScript");
  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
