/* Uji layar Histori Bank (Batch A) di Chromium sungguhan dengan server tiruan.
   Bentuk respons mengikuti BankAccountController::index (data.rekening) dan BankHistoryService::history (AccountHistoryService + jenis_dokumen).
   Jalankan:  node tests/js/bankhist.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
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
const BANKS = [{ id: 1, account_id: 101, kode_akun: "1-1200", nama_akun: "Bank BCA", nama_bank: "BCA <b>Operasional</b>", no_rekening: "123456", atas_nama: "PT Contoh", is_kas: false, is_aktif: true, saldo: "120350000.0000" },
  { id: 2, account_id: 102, kode_akun: "1-1100", nama_akun: "Kas Kecil", nama_bank: "Kas Kecil", no_rekening: null, atas_nama: null, is_kas: true, is_aktif: true, saldo: "5000000.0000" }];
const hrow = (n, tgl, jenis, memo, d, k, s) => ({ line_id: n, journal_id: n, nomor: "DOK-" + n, tanggal: tgl, tipe: "auto", source_type: "x", source_id: n, memo, contact_id: null, debit: d, kredit: k, saldo: s, jenis_dokumen: jenis });
const bankHistory = (id, q) => {
  const bank = BANKS.find(b => b.id === id), first = !q.get("cursor");
  const empty = id === 2;
  return { bank_account: { id: bank.id, account_id: bank.account_id, kode_akun: bank.kode_akun, nama_akun: bank.nama_akun, nama_bank: bank.nama_bank, no_rekening: bank.no_rekening, atas_nama: bank.atas_nama, is_kas: bank.is_kas, is_aktif: true },
    account: { id: bank.account_id, kode: bank.kode_akun, nama: bank.nama_akun, saldo_normal: "debit" }, dari: q.get("dari"), sampai: q.get("sampai"),
    saldo_awal: empty ? "0.0000" : "100000000.0000", total_debit: empty ? "0.0000" : "25000000.0000", total_kredit: empty ? "0.0000" : "4650000.0000", saldo_akhir: empty ? "0.0000" : "120350000.0000",
    rows: empty ? [] : first ? [hrow(1, "2026-11-02", "Penerimaan Penjualan", "=HYPERLINK(\"x\")", "5000000.0000", "0.0000", "105000000.0000"), hrow(2, "2026-11-05", "Pembayaran Pembelian", "bayar pemasok", "0.0000", "2000000.0000", "103000000.0000")] : [hrow(3, "2026-11-09", "Jurnal Umum", "biaya admin <i>bank</i>", "0.0000", "150000.0000", "102850000.0000")],
    next_cursor: empty ? null : first ? "2026-11-05|2" : null };
};
const ACCOUNTS = [{ id: 100, kode: "1-0000", nama: "Aset", is_header: true, is_aktif: true }, { id: 101, kode: "1-1100", nama: "Kas", is_header: false, is_aktif: true }, { id: 102, kode: "1-1200", nama: "Piutang Usaha", is_header: false, is_aktif: true }];

const ALL = ["laporan_keuangan", "histori_akun", "umur_piutang", "umur_utang", "daftar_laporan", "akun_perkiraan", "proses_akhir_bulan", "dashboard"];
const grant = (f, as) => as.map(a => ({ fitur: f, aksi: a }));
const PERMS = {
  Owner: [...grant("histori_bank", ["view", "export", "print"]), ...grant("histori_akun", ["view"]), ...grant("akun_perkiraan", ["view"]), ...grant("dashboard", ["view"])],
  Viewer: [...grant("histori_bank", ["view"]), ...grant("dashboard", ["view"])],
  Kasir: [...grant("penerimaan", ["view"]), ...grant("dashboard", ["view"])],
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
      case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE === "Kasir" ? "Kasir" : "Owner" }] } });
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
      case a === "bank-accounts": return json({ data: { as_of: "2026-11-24", rekening: BANKS, total: "125350000.0000" } });
      case /^reports\/bank-history\/\d+$/.test(a): { const id = +a.split("/")[2]; return BANKS.some(b => b.id === id) ? json({ data: bankHistory(id, q) }) : json({ message: "Rekening kas/bank tidak ditemukan." }, 404); }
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
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(role + ": " + m.text()); });
    await pgx.goto(base + "/app#/" + (hash || "histori_bank"));
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (pgx, sel) => pgx.locator(sel).innerText();
  const log = () => get("/__log");
  const lastReq = async prefix => (await log()).filter(x => x.startsWith(prefix)).pop() || "";
  const shot = async (pgx, name) => { if (OUT) await pgx.screenshot({ path: path.join(OUT, name + ".png") }); };

  console.log("Pembukaan layar");
  let p = await open("Owner"); await p.waitForSelector("#fb");
  ok((await text(p, "#pg .hd")).includes("Histori Bank"), "layar Histori Bank terbuka (#/histori_bank)");
  ok((await log()).some(x => x.startsWith("bank-accounts")) && !(await log()).some(x => x.startsWith("reports/bank-history")), "memuat daftar rekening dan belum memanggil histori sebelum memilih");
  const opts = await p.locator("#fb option").allInnerTexts();
  ok(opts.length === 3 && opts[1].includes("BCA <b>Operasional</b> · 123456") && opts[1].includes("120.350.000") && opts[2].includes("Kas Kecil"), "pilihan rekening: nama bank, nomor, dan saldo; nama di-escape");
  ok((await text(p, "#rb")).includes("Pilih rekening dan rentang tanggal"), "ajakan memilih rekening");

  console.log("Histori satu rekening");
  await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  ok(/reports\/bank-history\/1\?dari=\d{4}-\d\d-01&sampai=\d{4}-\d\d-\d\d&limit=100$/.test(await lastReq("reports/bank-history")), "memanggil reports/bank-history/1 dengan dari, sampai, limit=100");
  const t = await text(p, "#rb");
  ok(t.includes("100.000.000") && t.includes("25.000.000") && t.includes("4.650.000") && t.includes("120.350.000"), "ringkasan: saldo awal, total masuk, total keluar, saldo akhir dari server");
  ok(t.includes("Penerimaan Penjualan") && t.includes("Pembayaran Pembelian") && t.includes("Jenis dokumen"), "kolom Jenis dokumen terisi");
  ok(t.includes("Masuk") && t.includes("Keluar") && (await p.locator("#rb h3").innerText()).includes("BCA <b>Operasional</b>") && (await p.locator("#rb h3 b").count()) === 0, "istilah Masuk/Keluar; judul memuat nama rekening di-escape");
  ok(t.includes("2 baris mutasi") && !t.includes("(semua)") && (await p.locator("#more").count()) === 1, "dua baris dan tombol Muat lainnya (ada halaman berikutnya)");
  await shot(p, "histori_bank");
  await p.click("#more"); await sleep(300);
  ok((await lastReq("reports/bank-history")).includes("cursor=2026-11-05%7C2") && (await text(p, "#rb")).includes("3 baris mutasi (semua)") && (await text(p, "#rb")).includes("biaya admin <i>bank</i>") && (await p.locator("#rb i").count()) === 0, "Muat lainnya memakai cursor, menambah baris; memo di-escape");
  ok((await p.locator("#more").count()) === 0, "setelah halaman terakhir tombol hilang");

  console.log("Ganti rentang dan rekening");
  await p.fill("#fd", "2026-10-01"); await p.fill("#fs", "2026-10-31"); await sleep(300);
  ok((await lastReq("reports/bank-history")).includes("dari=2026-10-01&sampai=2026-10-31") && !(await lastReq("reports/bank-history")).includes("cursor"), "ganti tanggal memuat ulang dari awal (tanpa cursor lama)");
  await p.fill("#fd", "2026-11-20"); await p.fill("#fs", "2026-11-10"); await sleep(300);
  ok((await text(p, "#rb")).includes("tidak boleh lebih awal"), "tanggal terbalik ditolak di klien");
  await p.fill("#fd", "2026-11-01"); await p.fill("#fs", "2026-11-30"); await p.selectOption("#fb", "2"); await sleep(300);
  ok((await text(p, "#rb")).includes("Tidak ada mutasi pada rentang ini.") && (await text(p, "#rb")).includes("Kas Kecil"), "rekening tanpa mutasi: pesan kosong");
  await get("/__fail?p=reports/bank-history/1&code=404&msg=" + encodeURIComponent("x")); await p.selectOption("#fb", "1"); await sleep(300);
  ok((await text(p, "#rb")).includes("Rekening tidak ditemukan di perusahaan ini.") && (await p.locator("#rt").count()) === 1, "404 dari server: pesan jelas dengan Coba lagi");
  await p.click("#rt"); await sleep(300);
  ok((await text(p, "#rb")).includes("120.350.000"), "Coba lagi memuat ulang");

  console.log("Ekspor dan penelusuran");
  const dl = p.waitForEvent("download"); await p.click("[data-x]"); const d1 = await dl;
  const csv = fs.readFileSync(await d1.path(), "utf8");
  ok(d1.suggestedFilename().startsWith("histori_bank_") && csv.startsWith("\ufeffTanggal;Nomor;Jenis dokumen;Memo;Masuk;Keluar;Saldo") && csv.includes(";Saldo awal;;;100000000") && csv.includes("'=HYPERLINK") && csv.includes("Total mutasi;25000000;4650000;120350000".replace("Total mutasi;", "Total mutasi;")), "CSV: kolom, saldo awal, total; rumus di memo diamankan");
  await p.click("#ha"); await p.waitForFunction(() => location.hash === "#/histori_akun"); await sleep(500);
  ok((await lastReq("reports/account-history")).includes("account_id=101"), "tautan membuka Histori Akun akun buku rekening (account_id=101)");

  console.log("Hak akses dan galat");
  p = await open("Viewer"); await p.waitForSelector("#fb"); await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  ok((await p.locator("[data-x]").count()) === 0 && (await p.locator("[data-p]").count()) === 0 && (await p.locator("#ha").count()) === 0, "tanpa hak ekspor/cetak/Histori Akun: tombol dan tautan tidak ada");
  p = await open("Kasir"); await sleep(300);
  ok((await text(p, "#pg")).includes("Tidak ada akses") && !(await log()).some(x => x.startsWith("reports/bank-history")), "tanpa izin histori_bank: halaman Tidak ada akses, server tidak dipanggil");
  await get("/__role?r=Owner"); await get("/__reset"); await get("/__fail?p=bank-accounts&code=403&msg=" + encodeURIComponent("Anda tidak punya akses ke fitur ini."));
  const ctx2 = await browser.newContext({ viewport: { width: 1280, height: 900 } }); await ctx2.route(u => !u.href.startsWith(base), r => r.abort());
  const p2 = await ctx2.newPage(); p2.on("pageerror", e => errors.push(e.message)); await p2.goto(base + "/app#/histori_bank"); await p2.waitForSelector("#fb");
  ok((await text(p2, "#pg")).includes("Daftar rekening tidak bisa dimuat") && (await p2.locator("#fb").isEnabled()), "daftar rekening gagal dimuat: peringatan ditampilkan, layar tidak rusak");
  await ctx2.close();

  console.log("Responsif");
  p = await open("Owner", "histori_bank", { width: 390, height: 800 }); await p.waitForSelector("#fb"); await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2), "ponsel: halaman tidak melebar");
  await shot(p, "histori_bank_ponsel");

  await browser.close(); server.close();
  console.log("\nGalat konsol/halaman: " + (errors.length ? "\n" + errors.join("\n") : "tidak ada"));
  ok(errors.length === 0, "tidak ada galat JavaScript");
  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
