/* Uji laporan baru Tahap 10 (Arus Kas, Laporan Penjualan, Laporan Pembelian) di Chromium sungguhan dengan server tiruan.
   Bentuk respons mengikuti CashFlowService dan SalesPurchaseReportService (angka kedua service itu diuji terpisah terhadap SQL sungguhan).
   Jalankan:  node tests/js/report2.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");

const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

/* ---------- fixture ---------- */
const PERIODS = Array.from({ length: 12 }, (_, i) => { const m = i + 1, z = String(m).padStart(2, "0"); return { id: m, bulan: m, mulai: `2026-${z}-01`, selesai: `2026-${z}-${new Date(2026, m, 0).getDate()}`, status: m < 10 ? "closed" : "open" }; });
const cell = (j, p) => p === undefined ? { jumlah: j } : { jumlah: j, pembanding: p, selisih: (+j - +p).toFixed(4), persen: +p === 0 ? null : ((+j - +p) / Math.abs(+p) * 100).toFixed(2) };
const rowsOf = (list, cmp) => list.map(([id, kode, nama, j, p]) => ({ account_id: id, kode, nama, ...cell(j, cmp ? p : undefined) }));
const sec = (list, cmp) => { const rows = rowsOf(list, cmp); const t = (k) => list.reduce((a, r) => a + +r[k], 0).toFixed(4); return { rows, total: cmp ? cell(t(3), t(4)) : cell(t(3)) }; };
const balanceSheet = (q) => {
  const cmp = !!q.get("bandingkan");
  const aset = sec([[101, "1-1100", "Kas", "5000000.0000", "4000000.0000"], [102, "1-1200", "Piutang Usaha", "7000000.5000", "6000000.0000"]], cmp);
  const kew = sec([[201, "2-1100", "Utang Usaha", "3000000.0000", "2500000.0000"]], cmp);
  const eks = sec([[301, "3-1100", "Modal", "8000000.0000", "8000000.0000"], [null, null, "Laba Berjalan (belum ditutup)", "1000000.5000", "-500000.0000"]], cmp);
  const bad = q.get("period_id") === "9";
  return { periode: { id: +q.get("period_id"), mulai: "2026-11-01", selesai: "2026-11-30" }, per_tanggal: "2026-11-30", mode: q.get("mode"), pembanding: cmp ? { per_tanggal: "2026-10-31", periode_id: 10 } : null, catatan: null, aset, kewajiban: kew, ekuitas: eks, seimbang: !bad, selisih: bad ? "1500.0000" : "0.0000" };
};
const incomeStatement = (q) => {
  const cmp = !!q.get("bandingkan");
  return { periode: { dari: "2026-01-01", sampai: "2026-11-30" }, mode: q.get("mode"), pembanding: cmp ? { dari: "2025-01-01", sampai: "2025-11-30" } : null, catatan: null,
    pendapatan: sec([[401, "4-1100", "Penjualan", "120000000.0000", "100000000.0000"]], cmp), hpp: sec([[501, "5-1100", "HPP", "70000000.0000", "60000000.0000"]], cmp),
    laba_kotor: cmp ? cell("50000000.0000", "40000000.0000") : cell("50000000.0000"), beban_operasional: sec([[601, "6-1100", "Beban Gaji", "60000000.0000", "35000000.0000"]], cmp),
    laba_usaha: cmp ? cell("-10000000.0000", "5000000.0000") : cell("-10000000.0000"), pendapatan_lain: sec([], cmp), beban_lain: sec([], cmp), laba_bersih: cmp ? cell("-10000000.0000", "5000000.0000") : cell("-10000000.0000") };
};
const trialBalance = (q) => ({ periode: { id: +q.get("period_id"), mulai: "2026-11-01", selesai: "2026-11-30" }, sebelum_penutup: !q.get("termasuk_penutup"),
  rows: [{ account_id: 101, kode: "1-1100", nama: "Kas", tipe: "asset", awal_debit: "1000.0000", awal_kredit: "0.0000", mutasi_debit: "500.0000", mutasi_kredit: "200.0000", akhir_debit: "1300.0000", akhir_kredit: "0.0000" },
    { account_id: 301, kode: "3-1100", nama: "Modal", tipe: "equity", awal_debit: "0.0000", awal_kredit: "1000.0000", mutasi_debit: "0.0000", mutasi_kredit: "300.0000", akhir_debit: "0.0000", akhir_kredit: "1300.0000" }],
  total: { awal_debit: "1000.0000", awal_kredit: "1000.0000", mutasi_debit: "500.0000", mutasi_kredit: "500.0000", akhir_debit: "1300.0000", akhir_kredit: "1300.0000" }, seimbang: true, selisih: "0.0000" });
const glRow = (i) => ({ account_id: 100 + i, kode: "1-" + (1000 + i), nama: "Akun " + i, tipe: "asset", saldo_normal: "debit", saldo_awal: "0.0000", debit: i + ".0000", kredit: "0.0000", saldo_akhir: i + ".0000" });
const generalLedger = (q) => { const first = !q.get("cursor"); return { periode: { dari: q.get("dari"), sampai: q.get("sampai") }, sebelum_penutup: true, rows: first ? [1, 2, 3].map(glRow) : [4, 5].map(glRow), next_cursor: first ? "1-1003" : null }; };
const history = (q) => {
  const first = !q.get("cursor"), mk = (n, tgl, d, k, s) => ({ line_id: n, journal_id: n, nomor: "JU-" + n, tanggal: tgl, tipe: n === 2 ? "auto" : "general", memo: n === 1 ? "=HYPERLINK(\"x\")" : "baris " + n, debit: d, kredit: k, saldo: s });
  return { account: { id: +q.get("account_id"), kode: "1-1100", nama: "Kas", saldo_normal: "debit" }, dari: q.get("dari"), sampai: q.get("sampai"), saldo_awal: "1000.0000", total_debit: "900.0000", total_kredit: "400.0000", saldo_akhir: "1500.0000",
    rows: first ? [mk(1, "2026-11-02", "500.0000", "0.0000", "1500.0000"), mk(2, "2026-11-03", "0.0000", "400.0000", "1100.0000")] : [mk(3, "2026-11-04", "400.0000", "0.0000", "1500.0000")], next_cursor: first ? "2026-11-03|2" : null };
};
const aging = (sisi, q) => {
  const rinci = q.get("mode") === "rinci", B = (a, b, c, d, e) => ({ belum_jatuh_tempo: a, d1_30: b, d31_60: c, d61_90: d, d_lebih_90: e });
  const k1 = { kode: "C-001", nama: "Toko Maju", buckets: B("1000000.0000", "500000.0000", "0.0000", "0.0000", "0.0000"), total: "1500000.0000", jumlah_faktur: 2,
    faktur: rinci ? [{ nomor: "INV-1", tanggal: "2026-10-01", jatuh_tempo: "2026-11-30", hari_lewat_jatuh_tempo: 0, bucket: "belum_jatuh_tempo", total: "1000000.0000", sisa: "1000000.0000" }, { nomor: "INV-2", tanggal: "2026-09-01", jatuh_tempo: "2026-11-01", hari_lewat_jatuh_tempo: 18, bucket: "d1_30", total: "500000.0000", sisa: "500000.0000" }] : [] };
  const k2 = { kode: "C-002", nama: "<b>Warung</b> Sejahtera", buckets: B("0.0000", "0.0000", "0.0000", "0.0000", "250000.0000"), total: "250000.0000", jumlah_faktur: 1,
    faktur: rinci ? [{ nomor: "INV-3", tanggal: "2026-05-01", jatuh_tempo: "2026-06-01", hari_lewat_jatuh_tempo: 171, bucket: "d_lebih_90", total: "250000.0000", sisa: "250000.0000" }] : [] };
  return { sisi, per_tanggal: q.get("per_tanggal"), mode: q.get("mode"), bucket_keys: ["belum_jatuh_tempo", "d1_30", "d31_60", "d61_90", "d_lebih_90"], kontak: [k1, k2],
    total: { buckets: B("1000000.0000", "500000.0000", "0.0000", "0.0000", "250000.0000"), total: "1750000.0000", jumlah_faktur: 3 } };
};
const cashFlow = (q) => {
  const rinci = q.get("mode") === "rinci", A = (m, k, b, rr) => ({ masuk: m, keluar: k, bersih: b, rincian: rinci ? rr : [] });
  return { periode: { dari: q.get("dari"), sampai: q.get("sampai") }, mode: q.get("mode"), saldo_awal: "100000000.0000",
    aktivitas: { operasi: A("5000000.0000", "1000000.0000", "4000000.0000", [{ account_id: 401, kode: "4-1000", nama: "Penjualan <i>Tunai</i>", efek_kas: "5000000.0000" }, { account_id: 601, kode: "6-1000", nama: "Beban Sewa", efek_kas: "-1000000.0000" }]),
      investasi: A("0.0000", "20000000.0000", "-20000000.0000", [{ account_id: 121, kode: "1-2100", nama: "Peralatan", efek_kas: "-20000000.0000" }]), pendanaan: A("30000000.0000", "0.0000", "30000000.0000", [{ account_id: 221, kode: "2-3000", nama: "Pinjaman Bank", efek_kas: "30000000.0000" }]) },
    kenaikan_bersih: "14000000.0000", saldo_akhir: "114000000.0000", selisih_cek: BEDA ? "250000.0000" : "0.0000" };
};
const F = (n, j, dpp, pj, tot, rt, nt, rr) => ({ jumlah_faktur: n, jumlah_retur: rr, subtotal: dpp, diskon: "0.0000", dpp, pajak: pj, total: tot, retur_dpp: "0.0000", retur_pajak: "0.0000", retur_total: rt, neto_dpp: dpp, neto_pajak: pj, neto_total: nt });
const spReport = (sisi, q) => {
  const k = q.get("kelompok") || "kontak", P = sisi === "penjualan" ? "C" : "S", tot = F(2, 0, "11458334.0000", "1375000.0000", "13875000.0000", "1110000.0000", "12765000.0000", 1);
  const rows = k === "kontak" ? [{ contact_id: 1, kode: P + "-01", nama: "Toko <b>Sinar</b>", ...F(1, 0, "9166667.0000", "1100000.0000", "11100000.0000", "1110000.0000", "9990000.0000", 1) }, { contact_id: 2, kode: P + "-02", nama: "Makmur", ...F(1, 0, "2291667.0000", "275000.0000", "2775000.0000", "0.0000", "2775000.0000", 0) }]
    : k === "bulan" ? [{ bulan: "2026-10", ...F(1, 0, "1000000.0000", "110000.0000", "1110000.0000", "0.0000", "1110000.0000", 0) }, { bulan: "2026-11", ...tot }]
    : [{ item_id: 1, kode: "B-1", nama: "Beras 5kg", qty: "10.0000", jumlah: "10000000.0000", retur_qty: "1.0000", retur_jumlah: "1000000.0000", neto_qty: "9.0000", neto_jumlah: "9000000.0000" },
       { item_id: null, kode: null, nama: "Tanpa barang (jasa / akun)", qty: "1.0000", jumlah: "500000.0000", retur_qty: "0.0000", retur_jumlah: "0.0000", neto_qty: "1.0000", neto_jumlah: "500000.0000" }];
  return { sisi, periode: { dari: q.get("dari"), sampai: q.get("sampai") }, kelompok: k, total: tot, rows };
};
const ACCOUNTS = [{ id: 100, kode: "1-0000", nama: "Aset", is_header: true, is_aktif: true }, { id: 101, kode: "1-1100", nama: "Kas", is_header: false, is_aktif: true }, { id: 102, kode: "1-1200", nama: "Piutang Usaha", is_header: false, is_aktif: true }];

const ALL = ["laporan_keuangan", "histori_akun", "umur_piutang", "umur_utang", "daftar_laporan", "akun_perkiraan", "proses_akhir_bulan", "dashboard"];
const PERMS = {
  Owner: ALL.flatMap(f => ["view", "export", "print"].map(a => ({ fitur: f, aksi: a }))),
  Kasir: [{ fitur: "daftar_laporan", aksi: "view" }, { fitur: "umur_piutang", aksi: "view" }, { fitur: "dashboard", aksi: "view" }],
  Purchasing: [{ fitur: "daftar_laporan", aksi: "view" }, { fitur: "umur_utang", aksi: "view" }, { fitur: "dashboard", aksi: "view" }],
  /* Admin tanpa hak lihat Akun Perkiraan: histori hanya bisa dibuka lewat penelusuran */
  TanpaAkun: ALL.filter(f => f !== "akun_perkiraan").flatMap(f => ["view"].map(a => ({ fitur: f, aksi: a }))),
};

/* ---------- server tiruan ---------- */
let ROLE = "Owner", LOG = [], DELAY = {}, FAIL = {}, BEDA = false;
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; DELAY = {}; FAIL = {}; BEDA = false; return json({}); }
  if (p === "/__beda") { BEDA = true; return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__delay") { DELAY[q.get("p")] = +q.get("ms"); return json({}); }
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
  const a = p.slice(8);
  if (!a.startsWith("auth/me") && !a.startsWith("session") && !a.startsWith("company") && a !== "dashboard") LOG.push(a + "?" + q.toString());
  const done = () => {
    const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code); }
    switch (true) {
      case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ["Kasir", "Purchasing"].includes(ROLE) ? ROLE : "Owner" }] } });
      case a === "session/company": return json({ data: {} });
      case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
      case a === "company/permissions": return json({ data: PERMS[ROLE] });
      case a === "dashboard": return json({ data: { tanggal: "2026-11-19", widgets: {} } });
      case a === "fiscal-years": return json({ data: [{ id: 1, tahun: 2026, mulai: "2026-01-01", selesai: "2026-12-31", status: "open", periode: PERIODS }] });
      case a === "accounts": return ROLE === "TanpaAkun" ? json({ message: "Tidak punya hak." }, 403) : json({ data: ACCOUNTS });
      case a === "reports/ar-aging": return json({ data: aging("piutang", q) });
      case a === "reports/ap-aging": return json({ data: aging("utang", q) });
      case a === "reports/balance-sheet": return json({ data: balanceSheet(q) });
      case a === "reports/income-statement": return json({ data: incomeStatement(q) });
      case a === "reports/trial-balance": return json({ data: trialBalance(q) });
      case a === "reports/general-ledger": return json({ data: generalLedger(q) });
      case a === "reports/account-history": return json({ data: history(q) });
      case a === "reports/cash-flow": return json({ data: cashFlow(q) });
      case a === "reports/sales": return json({ data: spReport("penjualan", q) });
      case a === "reports/purchases": return json({ data: spReport("pembelian", q) });
      default: return json({ message: "tidak ada: " + a }, 404);
    }
  };
  const d = DELAY[a]; if (d) { delete DELAY[a]; setTimeout(done, d); } else done();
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
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, acceptDownloads: true, deviceScaleFactor: 1 });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(hash + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(hash + ": " + m.text()); });
    await pgx.goto(base + "/app#/" + hash);
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  async function openRep(role, key) { const pgx = await open(role, "daftar_laporan"); await pgx.waitForSelector("#rh"); if (key) await pgx.click(`[data-r=${key}]`); return pgx; }
  const text = (pgx, sel) => pgx.locator(sel).innerText();
  const log = () => get("/__log");
  const lastReq = async prefix => (await log()).filter(x => x.startsWith(prefix)).pop() || "";
  const shot = async (pgx, name) => { if (OUT) await pgx.screenshot({ path: path.join(OUT, name + ".png") }); };
  const nav = pgx => pgx.locator(".rnav").innerText();

  console.log("Pemasangan di Daftar Laporan");
  let p = await openRep("Owner");
  let n = await nav(p);
  ok(n.includes("Arus Kas") && n.includes("Laporan Penjualan") && n.includes("Laporan Pembelian"), "Owner melihat Arus Kas, Laporan Penjualan, Laporan Pembelian");
  ok(n.includes("Neraca Saldo") && n.includes("Umur Piutang"), "laporan lama tetap ada");
  const pgt = await text(p, "#pg");   // b9.js (Batch E) memasang SPT ke RREPORTS: catatan "SPT PPN belum punya layar" lalu dihapus oleh pembungkus report2.js; tanpa b9.js catatan itu tetap ada
  ok(!pgt.includes("Arus Kas, Penjualan, Pembelian") && (pgt.includes("SPT PPN belum punya layar") || !pgt.includes("belum punya layar")), "catatan kaki lama diperbarui: hanya SPT PPN yang belum ada (atau hilang bila SPT sudah dipasang)");
  const grups = (await p.locator(".rnav h4").allTextContents()).join("|");
  ok(grups.includes("Penjualan") && grups.includes("Pembelian"), "grup Penjualan dan Pembelian di navigasi");

  console.log("Arus Kas");
  await p.click("[data-r=arus_kas]"); await p.waitForSelector(".rtb");
  const rq = await lastReq("reports/cash-flow");
  ok(/dari=\d{4}-\d\d-01&sampai=\d{4}-\d\d-\d\d&mode=ringkas/.test(rq), "meminta cash-flow bulan berjalan, ringkas");
  const t = await text(p, "#rb");
  ok(t.includes("Saldo kas dan bank awal") && t.includes("100.000.000") && t.includes("114.000.000") && t.includes("14.000.000"), "saldo awal 100 jt, kenaikan 14 jt, saldo akhir 114 jt");
  ok(t.includes("Aktivitas operasi") && t.includes("Aktivitas investasi") && t.includes("Aktivitas pendanaan"), "tiga aktivitas tampil");
  ok(t.includes("(1.000.000)") && t.includes("(20.000.000)") && t.includes("(20.000.000)".replace("(", "(")), "kas keluar tampil sebagai angka negatif dalam kurung");
  ok(!t.includes("4-1000") && !t.includes("Pemeriksaan tidak cocok"), "ringkas: tanpa rincian akun dan tanpa peringatan selisih");
  await shot(p, "arus_kas");
  await p.selectOption("#fm", "rinci"); await p.waitForSelector("tr.row");
  ok((await lastReq("reports/cash-flow")).includes("mode=rinci"), "mode rinci diminta ke server");
  const t2 = await text(p, "#rb");
  ok(t2.includes("4-1000 Penjualan <i>Tunai</i>") && (await p.locator("#rb i").count()) === 0, "rincian per akun lawan tampil dan nama di-escape");
  await p.locator("tr.row").first().click(); await p.waitForFunction(() => location.hash === "#/histori_akun"); await sleep(500);
  ok((await text(p, "#pg .hd")).includes("Histori Akun") && (await lastReq("reports/account-history")).includes("account_id=401"), "klik baris menelusuri ke Histori Akun akun lawan");
  p = await openRep("Owner", "arus_kas"); await p.waitForSelector(".rtb");
  await p.fill("#fd", "2026-11-20"); await p.fill("#fe", "2026-11-10"); await sleep(300);
  ok((await text(p, "#rb")).includes("tidak boleh lebih awal") && (await lastReq("reports/cash-flow")).includes("dari=") , "tanggal terbalik ditolak di klien");
  await p.fill("#fd", "2026-11-01"); await p.fill("#fe", "2026-11-30"); await sleep(300);
  ok((await lastReq("reports/cash-flow")).startsWith("reports/cash-flow?dari=2026-11-01&sampai=2026-11-30"), "ganti tanggal memuat ulang");
  await get("/__beda"); await p.fill("#fe", "2026-11-29"); await sleep(300);
  ok((await text(p, "#rb")).includes("Pemeriksaan tidak cocok") && (await text(p, "#rb")).includes("250.000"), "selisih pemeriksaan server ditampilkan sebagai peringatan");
  await get("/__fail?p=reports/cash-flow&code=422&msg=" + encodeURIComponent("Rentang terlalu panjang.")); await p.fill("#fe", "2026-11-28"); await sleep(300);
  ok((await text(p, "#rb")).includes("Rentang terlalu panjang.") && (await p.locator("#rt").count()) === 1, "galat server tampil dengan Coba lagi");
  await p.click("#rt"); await sleep(300);
  ok(!(await text(p, "#rb")).includes("Rentang terlalu panjang.") && (await text(p, "#rb")).includes("114.000.000"), "Coba lagi memuat ulang");
  const dl = p.waitForEvent("download"); await p.click("[data-x]"); const d1 = await dl;
  const csv1 = fs.readFileSync(await d1.path(), "utf8");
  ok(d1.suggestedFilename().startsWith("arus_kas_") && csv1.startsWith("\ufeffKeterangan;Jumlah") && csv1.includes("Saldo kas dan bank akhir;114000000"), "ekspor CSV Arus Kas (titik koma, BOM, angka rupiah penuh)");

  console.log("Laporan Penjualan");
  p = await openRep("Owner", "laporan_penjualan"); await p.waitForSelector(".rtb");
  ok(/reports\/sales\?dari=\d{4}-\d\d-01&sampai=\d{4}-\d\d-\d\d&kelompok=kontak/.test(await lastReq("reports/sales")) && !(await lastReq("reports/purchases")), "memanggil reports/sales per pelanggan");
  const s1 = await text(p, "#rb");
  ok(s1.includes("Laporan Penjualan") && s1.includes("Pelanggan") && s1.includes("C-01") && s1.includes("Toko <b>Sinar</b>") && (await p.locator("#rb b b").count()) === 0, "kolom Pelanggan; nama di-escape");
  ok(s1.includes("13.875.000") && s1.includes("1.110.000") && s1.includes("12.765.000"), "ringkasan: total 13.875.000, retur 1.110.000, neto 12.765.000");
  ok(s1.includes("1 faktur, 1 retur") && s1.includes("9.990.000"), "baris pelanggan: jumlah faktur/retur dan neto");
  await shot(p, "laporan_penjualan");
  await p.selectOption("#fk", "bulan"); await sleep(300);
  ok((await lastReq("reports/sales")).includes("kelompok=bulan") && (await text(p, "#rb")).includes("Okt 2026") && (await text(p, "#rb")).includes("Nov 2026"), "kelompok bulan: label Okt 2026 dan Nov 2026");
  await p.selectOption("#fk", "barang"); await sleep(300);
  const s3 = await text(p, "#rb");
  ok((await lastReq("reports/sales")).includes("kelompok=barang") && s3.includes("Neto qty") && s3.includes("Beras 5kg") && s3.includes("Tanpa barang (jasa / akun)") && s3.includes("9.000.000"), "kelompok barang: qty, retur, neto, dan baris tanpa barang");
  ok(s3.includes("setelah diskon baris"), "catatan basis perhitungan per barang");
  await p.selectOption("#fk", "kontak"); await sleep(300);
  const dl2 = p.waitForEvent("download"); await p.click("[data-x]"); const d2 = await dl2;
  const csv2 = fs.readFileSync(await d2.path(), "utf8");
  ok(d2.suggestedFilename().startsWith("laporan_penjualan_") && csv2.includes("Kode;Pelanggan;Jumlah faktur;Jumlah retur;DPP;Pajak;Total;Retur;Neto") && csv2.includes(";Total;2;1;11458334;1375000;13875000;1110000;12765000"), "CSV Laporan Penjualan: kolom dan baris total");
  await p.fill("#fd", "2026-11-30"); await p.fill("#fe", "2026-11-01"); await sleep(300);
  ok((await text(p, "#rb")).includes("tidak boleh lebih awal"), "tanggal terbalik ditolak");

  console.log("Laporan Pembelian");
  p = await openRep("Owner", "laporan_pembelian"); await p.waitForSelector(".rtb");
  const b1 = await text(p, "#rb");
  ok(/reports\/purchases\?dari=/.test(await lastReq("reports/purchases")) && b1.includes("Laporan Pembelian") && b1.includes("Pemasok") && b1.includes("S-01") && b1.includes("Total faktur pembelian"), "memanggil reports/purchases; istilah Pemasok dan faktur pembelian");
  await p.selectOption("#fk", "bulan"); await sleep(300);
  const dl3 = p.waitForEvent("download"); await p.click("[data-x]"); const d3 = await dl3;
  ok(d3.suggestedFilename().startsWith("laporan_pembelian_") && fs.readFileSync(await d3.path(), "utf8").includes("Bulan;Jumlah faktur;Jumlah retur;DPP;Pajak;Total;Retur;Neto"), "CSV per bulan: kolom Bulan");

  console.log("Hak akses");
  p = await openRep("Kasir");
  n = await nav(p);
  ok(n.includes("Laporan Penjualan") && !n.includes("Laporan Pembelian") && !n.includes("Arus Kas"), "Kasir: hanya Laporan Penjualan (bukan Pembelian atau Arus Kas)");
  await p.click("[data-r=laporan_penjualan]"); await p.waitForSelector(".rtb");
  ok((await p.locator("[data-x]").count()) === 0 && (await p.locator("[data-p]").count()) === 0, "Kasir tanpa hak ekspor/cetak: tombolnya tidak ada");
  p = await openRep("Purchasing");
  n = await nav(p);
  ok(n.includes("Laporan Pembelian") && !n.includes("Laporan Penjualan") && !n.includes("Arus Kas"), "Purchasing: hanya Laporan Pembelian");

  console.log("Responsif dan konsol");
  p = await open("Owner", "daftar_laporan", { width: 390, height: 800 }); await p.waitForSelector("#rh");
  await p.click("[data-r=laporan_penjualan]"); await p.waitForSelector(".rtb");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2), "ponsel: halaman tidak melebar (tabel bergulir di dalam kartu)");
  await shot(p, "laporan_penjualan_ponsel");

  await browser.close(); server.close();
  console.log("\nGalat konsol/halaman: " + (errors.length ? "\n" + errors.join("\n") : "tidak ada"));
  ok(errors.length === 0, "tidak ada galat JavaScript");
  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
