/* Uji layar Rekonsiliasi Bank (langkah 4i) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru BankReconciliationService: rumus selisih, ALG-09 (skor, toleransi), arah/nominal pencocokan manual, transaksi baru dari baris koran,
   selesai hanya bila selisih nol, sesi selesai terkunci, buka kembali butuh alasan. PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/rekonsiliasi.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const BANKS = [{ id: 1, nama_bank: "BCA", no_rekening: "123", is_kas: false, is_aktif: true }, { id: 2, nama_bank: "Kas Kecil", no_rekening: null, is_kas: true, is_aktif: true }];
const ACCS = [{ id: 51, kode: "6-1500", nama: "Beban Admin Bank" }, { id: 52, kode: "7-1000", nama: "Pendapatan Bunga" }];
const g = (f, a) => ({ fitur: f, aksi: a });
const ALL = ["view", "create", "update", "delete"].map(a => g("rekonsiliasi_bank", a));
const PERMS = {
  Owner: [g("dashboard", "view"), ...ALL, g("rekening_koran", "view")],
  Admin: [g("dashboard", "view"), g("rekonsiliasi_bank", "view")],
  Akuntan: [g("dashboard", "view"), g("rekonsiliasi_bank", "view"), g("rekonsiliasi_bank", "update")],
};
const C = v => Math.round(parseFloat(v) * 10000), S4 = n => (n < 0 ? "-" : "") + String(Math.floor(Math.abs(n) / 10000)) + "." + String(Math.abs(n) % 10000).padStart(4, "0");
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, DELAY = {};
const fresh = () => ({
  nextRec: 8, nextBook: 10, nextDoc: 1,
  stmts: [
    { id: 1, bank_account_id: 1, periode_mulai: "2026-10-01", periode_selesai: "2026-10-31", saldo_awal: "100000000.0000", saldo_akhir: "92993000.0000", sumber: "impor", rekonsiliasi_id: null, rekonsiliasi_status: null },
    { id: 2, bank_account_id: 1, periode_mulai: "2026-09-01", periode_selesai: "2026-09-30", saldo_awal: "0.0000", saldo_akhir: "100000000.0000", sumber: "impor", rekonsiliasi_id: 7, rekonsiliasi_status: "selesai" },
  ],
  lines: [
    { id: 1, stmt: 1, line_no: 1, tanggal: "2026-10-05", deskripsi: "Transfer CV Sinar Jaya <b>x</b>", debit: 0, kredit: 50000000000 },
    { id: 2, stmt: 1, line_no: 2, tanggal: "2026-10-10", deskripsi: "Kliring FP-0901", debit: 120000000000, kredit: 0 },
    { id: 3, stmt: 1, line_no: 3, tanggal: "2026-10-20", deskripsi: "Biaya admin bank", debit: 150000000, kredit: 0 },
    { id: 4, stmt: 1, line_no: 4, tanggal: "2026-10-25", deskripsi: "Bunga tabungan", debit: 0, kredit: 80000000 },
  ],
  book: [
    { id: 1, tanggal: "2026-10-05", nomor: "INV/00031", memo: "Transfer CV Sinar Jaya", debit: 50000000000, kredit: 0 },
    { id: 2, tanggal: "2026-10-13", nomor: "FP-0901", memo: "Kliring FP-0901", debit: 0, kredit: 120000000000 },
    { id: 3, tanggal: "2026-10-30", nomor: "PG/00005", memo: "Pembayaran gaji Okt", debit: 0, kredit: 300000000000 },
    { id: 4, tanggal: "2026-10-14", nomor: "KM/00009", memo: "Setoran lain", debit: 120000000000, kredit: 0 },   // jumlah sama dengan FP-0901 tetapi arah berlawanan
  ],
  opening: 1000000000000,
  recs: [{ id: 7, bank_account_id: 1, stmt: 2, periode_mulai: "2026-09-01", periode_selesai: "2026-09-30", status: "selesai", items: [], koran: 1000000000000 }],
});
ST = fresh();
const arahL = l => l.kredit > 0 ? "masuk" : "keluar", nomL = l => l.kredit > 0 ? l.kredit : l.debit;
const arahB = b => b.debit > 0 ? "masuk" : "keluar", nomB = b => b.debit > 0 ? b.debit : b.kredit;
const unL = r => ST.lines.filter(l => l.stmt === r.stmt && !r.items.some(i => i.l === l.id));
const unB = r => ST.book.filter(b => !r.items.some(i => i.b === b.id) && !ST.recs.some(x => x.id !== r.id && x.items.some(i => i.b === b.id)));
const figs = r => {
  const buku = ST.opening + ST.book.reduce((s, b) => s + b.debit - b.kredit, 0), ob = unB(r), ber = ob.reduce((s, b) => s + b.debit - b.kredit, 0), dis = buku - ber, koran = r.koran, sel = koran - dis, un = unL(r).length;
  return { id: r.id, bank_account_id: r.bank_account_id, status: r.status, periode_mulai: r.periode_mulai, periode_selesai: r.periode_selesai, saldo_koran: S4(koran), saldo_buku: S4(buku), transaksi_beredar: S4(ber), saldo_buku_disesuaikan: S4(dis), selisih: S4(sel),
    baris_koran_belum_cocok: un, baris_buku_belum_cocok: ob.length, item_cocok: r.items.length, bisa_selesai: r.status !== "selesai" && un === 0 && sel === 0 };
};
const tok = t => [...new Set((String(t || "").toLowerCase().split(/[^a-z0-9]+/)).filter(x => x.length >= 2))];
const plan = (r, tol) => {
  const pairs = [];
  for (const l of unL(r)) for (const b of unB(r)) {
    if (arahL(l) !== arahB(b) || nomL(l) !== nomB(b)) continue;
    const d = Math.abs(Math.round((Date.parse(l.tanggal) - Date.parse(b.tanggal)) / 864e5)); if (d > tol) continue;
    const ref = tok(b.nomor + " " + b.memo), hit = ref.filter(t => tok(l.deskripsi).includes(t)).length, ov = ref.length ? hit / ref.length : 0;
    pairs.push({ stmt_id: l.id, journal_line_id: b.id, hari: d, skor: Math.round((0.5 + 0.3 * (tol > 0 ? 1 - d / tol : 1) + 0.2 * ov) * 1e4) / 1e4 });
  }
  pairs.sort((x, y) => y.skor - x.skor || x.hari - y.hari); const uS = new Set(), uB = new Set(), auto = [], saran = [];
  for (const p of pairs) { if (uS.has(p.stmt_id) || uB.has(p.journal_line_id) || p.skor < 0.5 - 1e-9) continue; uS.add(p.stmt_id); uB.add(p.journal_line_id); (p.skor >= 0.8 - 1e-9 ? auto : saran).push(p); }
  return { auto, saran };
};
const work = r => ({
  koran: unL(r).map(l => ({ id: l.id, line_no: l.line_no, tanggal: l.tanggal, deskripsi: l.deskripsi, arah: arahL(l), nominal: S4(nomL(l)) })),
  buku: unB(r).map(b => ({ journal_line_id: b.id, tanggal: b.tanggal, nomor_jurnal: b.nomor, memo: b.memo, arah: arahB(b), nominal: S4(nomB(b)) })),
  item: r.items.map(i => { const l = ST.lines.find(x => x.id === i.l), b = ST.book.find(x => x.id === i.b);
    return { id: i.id, bank_statement_line_id: i.l, journal_line_id: i.b, tipe_cocok: i.tipe, skor: i.skor === null ? null : i.skor.toFixed(4),
      koran: l ? { line_no: l.line_no, tanggal: l.tanggal, deskripsi: l.deskripsi, arah: arahL(l), nominal: S4(nomL(l)) } : null, buku: b ? { tanggal: b.tanggal, nomor_jurnal: b.nomor, memo: b.memo, arah: arahB(b), nominal: S4(nomB(b)) } : null }; }),
});
const stHead = s => { const b = BANKS.find(x => x.id === s.bank_account_id), r = ST.recs.find(x => x.stmt === s.id); return { id: s.id, bank_account_id: s.bank_account_id, nama_bank: b.nama_bank, no_rekening: b.no_rekening, periode_mulai: s.periode_mulai, periode_selesai: s.periode_selesai, saldo_awal: s.saldo_awal, saldo_akhir: s.saldo_akhir, sumber: s.sumber, jumlah_baris: 4, rekonsiliasi_id: r ? r.id : null, rekonsiliasi_status: r ? r.status : null }; };

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; DELAY = {}; ST = fresh(); return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__posts") return json(POSTS);
  if (p === "/__fail") { FAIL[q.get("p")] = { code: +q.get("code"), msg: q.get("msg") }; return json({}); }
  if (p === "/__delay") { DELAY[q.get("p")] = +q.get("ms"); return json({}); }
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
  const done = () => {
    const fl = FAIL[a]; if (fl) { delete FAIL[a]; return json({ message: fl.msg }, fl.code); }
    const err = (message, code, st = 422) => json({ message, code }, st);
    let m;
    switch (true) {
      case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
      case a === "session/company": return json({ data: {} });
      case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
      case a === "company/permissions": return json({ data: PERMS[ROLE] });
      case a === "dashboard": return json({ data: { tanggal: "2026-11-19", widgets: {} } });
      case a === "bank-accounts": return json({ data: { as_of: "2026-11-19", rekening: BANKS, total: "0.0000" } });
      case a === "accounts": return json({ data: ACCS });
      case a === "bank-statements": return json({ data: ST.stmts.slice().sort((x, y) => y.id - x.id).map(stHead), next_before_id: null });
      case a === "bank-reconciliations" && req.method === "GET": return json({ data: ST.recs.slice().sort((x, y) => y.id - x.id).map(figs), next_before_id: null });
      case a === "bank-reconciliations" && req.method === "POST": {
        const s = ST.stmts.find(x => x.id === body.bank_statement_id); if (!s) return json({ message: "tidak ada" }, 404);
        const ada = ST.recs.find(r => r.stmt === s.id); if (ada) return err(`Rekonsiliasi untuk rekening dan periode ini sudah ada (#${ada.id}, status ${ada.status}).`, "reconciliation_exists", 409);
        const r = { id: ST.nextRec++, bank_account_id: s.bank_account_id, stmt: s.id, periode_mulai: s.periode_mulai, periode_selesai: s.periode_selesai, status: "berjalan", items: [], koran: C(s.saldo_akhir) };
        ST.recs.push(r); return json({ data: figs(r) }, 201);
      }
      case !!(m = a.match(/^bank-reconciliations\/(\d+)(?:\/([a-z-]+)(?:\/(\d+))?)?$/)): {
        const r = ST.recs.find(x => x.id === +m[1]); if (!r) return json({ message: "tidak ada" }, 404);
        const sub = m[2], mut = ["auto-match", "matches", "transactions", "complete"].includes(sub) || (req.method === "DELETE");
        if (r.status === "selesai" && mut && !(req.method === "DELETE" && !sub && false)) return err("Rekonsiliasi sudah selesai dan terkunci. Buka kembali dulu untuk mengubahnya.", "reconciliation_locked", 409);
        if (!sub && req.method === "GET") return json({ data: { ...figs(r), ...work(r) } });
        if (!sub && req.method === "DELETE") { ST.recs = ST.recs.filter(x => x.id !== r.id); return json(null, 204); }
        if (sub === "suggestions") return json({ data: plan(r, +(q.get("toleransi_hari") || 3)) });
        if (sub === "auto-match") {
          const tol = body.toleransi_hari === undefined ? 3 : body.toleransi_hari, pl = plan(r, tol);
          pl.auto.forEach(x => r.items.push({ id: ST.nextDoc++ + 100, l: x.stmt_id, b: x.journal_line_id, tipe: "otomatis", skor: x.skor }));
          return json({ data: { dicocokkan: pl.auto.length, saran: pl.saran, detail: figs(r) } });
        }
        if (sub === "matches" && req.method === "POST") {
          const l = ST.lines.find(x => x.id === body.bank_statement_line_id && x.stmt === r.stmt), b = unB(r).find(x => x.id === body.journal_line_id);
          if (!l) return err("Baris rekening koran tidak ada di rekening koran sesi ini.", "line_not_found", 404);
          if (r.items.some(i => i.l === l.id)) return err("Baris rekening koran ini sudah dicocokkan.", "already_matched", 409);
          if (!b) return err("Baris jurnal bukan kandidat.", "journal_line_not_candidate", 404);
          if (arahL(l) !== arahB(b) || nomL(l) !== nomB(b)) return err("Arah dan nominal harus sama. Kredit koran = debit buku (uang masuk); debit koran = kredit buku (uang keluar).", "amount_or_direction_mismatch");
          r.items.push({ id: ST.nextDoc++ + 100, l: l.id, b: b.id, tipe: "manual", skor: null }); return json({ data: figs(r) }, 201);
        }
        if (sub === "matches" && req.method === "DELETE") { const i = r.items.findIndex(x => x.id === +m[3]); if (i < 0) return err("Pasangan tidak ditemukan di sesi ini.", "item_not_found", 404); r.items.splice(i, 1); return json({ data: figs(r) }); }
        if (sub === "transactions") {
          const l = ST.lines.find(x => x.id === body.bank_statement_line_id && x.stmt === r.stmt); if (!l) return err("Baris rekening koran tidak ada di rekening koran sesi ini.", "line_not_found", 404);
          if (r.items.some(i => i.l === l.id)) return err("Baris rekening koran ini sudah dicocokkan.", "already_matched", 409);
          const masuk = arahL(l) === "masuk", nomor = (masuk ? "KM/2026/10/" : "KK/2026/10/") + String(ST.nextDoc++).padStart(5, "0"), bid = ST.nextBook++;
          ST.book.push({ id: bid, tanggal: l.tanggal, nomor, memo: body.memo || l.deskripsi, debit: masuk ? nomL(l) : 0, kredit: masuk ? 0 : nomL(l) });
          r.items.push({ id: ST.nextDoc++ + 100, l: l.id, b: bid, tipe: "transaksi_baru", skor: null });
          return json({ data: { doc_type: masuk ? "cash_receipt" : "cash_payment", doc_id: bid, nomor, detail: figs(r) } }, 201);
        }
        if (sub === "complete") {
          const f = figs(r);
          if (f.baris_koran_belum_cocok > 0) return err(`Masih ada ${f.baris_koran_belum_cocok} baris rekening koran yang belum dicocokkan. Cocokkan atau buat transaksi baru dulu.`, "unmatched_statement_lines");
          if (f.selisih !== S4(0)) return err(`Selisih belum nol (${f.selisih}).`, "difference_not_zero");
          r.status = "selesai"; return json({ data: figs(r) });
        }
        if (sub === "reopen") {
          if (!body.alasan) return json({ message: "The alasan field is required.", errors: { alasan: ["The alasan field is required."] } }, 422);
          if (r.status !== "selesai") return err("Hanya rekonsiliasi berstatus selesai yang bisa dibuka kembali.", "not_completed");
          r.status = "dibuka_kembali"; return json({ data: figs(r) });
        }
        return json({ message: "tidak ada: " + a }, 404);
      }
      default: return json({ message: "tidak ada: " + a }, 404);
    }
  };
  const dl = DELAY[a]; if (dl) { delete DELAY[a]; setTimeout(done, dl); } else done();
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
  async function open(role, vp) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, deviceScaleFactor: 1 });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(role + ": " + e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(role + ": " + m.text()); });
    await pgx.goto(base + "/app#/rekonsiliasi_bank");
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const cnt = (p, sel) => p.locator(sel).count();

  /* ===== daftar dan memulai sesi ===== */
  console.log("Daftar dan mulai sesi");
  let p = await open("Owner");
  await p.waitForSelector("#rb tbody tr");
  ok((await cnt(p, "#rb tbody tr")) === 1 && (await text(p, "#rb")).includes("Selesai") && (await text(p, "#rb")).includes("BCA 123"), "daftar: satu sesi selesai dengan nama rekening");
  await p.click("#rs"); await p.waitForSelector("#ss");
  ok((await cnt(p, "#ss option")) === 2, "pemilih hanya memuat rekening koran yang belum direkonsiliasi");
  ok(await p.locator("#okc").isDisabled(), "Mulai nonaktif sebelum memilih");
  await p.selectOption("#ss", "1"); await p.click("#okc");
  await p.waitForSelector("#tk");
  ok((await posts()).some(x => x.startsWith("POST bank-reconciliations ") && x.includes('"bank_statement_id":1')), "Mulai memanggil POST bank-reconciliations dengan bank_statement_id");
  ok((await cnt(p, "#tk tbody tr")) === 4 && (await cnt(p, "#tb tbody tr")) === 4 && (await cnt(p, "#ti tbody tr")) === 0, "daftar kerja: 4 baris koran, 4 baris buku, 0 pasangan");
  ok((await text(p, "#sel")).includes("-7.007.000") && (await text(p, "#sm")).includes("100.000.000") && (await text(p, "#sm")).includes("92.993.000"), "ringkasan memakai angka server (selisih Rp -7.007.000)");
  ok(await p.locator("#po").isDisabled(), "Selesaikan nonaktif selama masih ada selisih");
  ok((await text(p, "#tk")).includes("<b>x</b>") && (await cnt(p, "#tk b")) === 0, "HTML pada keterangan koran di-escape");
  await shot(p, "rekon_awal");
  await p.click('#tk tr[data-k="2"] a[data-a="m"]'); await p.waitForSelector('input[name="cj"]');
  ok((await cnt(p, 'input[name="cj"]')) === 1 && (await text(p, "#dlg")).includes("FP-0901") && !(await text(p, "#dlg")).includes("KM/00009"), "kandidat Cocokkan mengecualikan baris buku berarah berlawanan walau jumlahnya sama");
  await p.click("#x");

  /* ===== saran, cocok otomatis ===== */
  console.log("Pencocokan");
  await p.click("#rg"); await p.waitForSelector("#pl");
  ok((await log()).some(x => x.includes("suggestions?toleransi_hari=3")), "Lihat saran memanggil suggestions dengan toleransi 3");
  ok((await cnt(p, "#pl tbody tr")) === 2 && (await text(p, "#pl")).includes("0,93") === false && (await text(p, "#pl")).includes("✓"), "pratinjau memuat satu pasangan otomatis (✓) dan satu saran");
  ok((await posts()).length === 1, "pratinjau tidak menulis apa pun");
  await p.fill("#tl", "4"); await p.click("#au"); await p.waitForSelector("#rinfo");
  ok((await posts()).some(x => x.startsWith("POST bank-reconciliations/8/auto-match") && x.includes('"toleransi_hari":4')), "Cocokkan otomatis mengirim toleransi yang diubah");
  ok((await text(p, "#rinfo")).includes("1 pasangan") && (await cnt(p, "#ti tbody tr")) === 1 && (await cnt(p, "#tk tbody tr")) === 3, "hasil: 1 pasangan otomatis, koran tersisa 3");
  ok((await text(p, "#ti")).includes("Otomatis") && (await text(p, "#ti")).includes("INV/00031"), "pasangan menampilkan kedua sisi dan jenisnya");
  ok((await cnt(p, "#pl tbody tr")) === 1 && (await cnt(p, '#pl a[data-a="a"]')) === 1, "saran skor rendah tetap tampil dengan tombol Terima");
  await p.click('#pl a[data-a="a"]'); await p.waitForFunction(() => document.querySelectorAll("#ti tbody tr").length === 2);
  ok((await posts()).some(x => x.startsWith("POST bank-reconciliations/8/matches") && x.includes('"bank_statement_line_id":2') && x.includes('"journal_line_id":2')), "Terima saran memanggil POST matches");
  ok((await cnt(p, "#pl")) === 0, "kartu saran hilang setelah semua diterima");

  /* batal pasangan lalu cocokkan manual */
  await p.click('#ti tr[data-i] a[data-a="u"] >> nth=0'); await p.waitForFunction(() => document.querySelectorAll("#ti tbody tr").length === 1);
  ok((await posts()).some(x => /^DELETE bank-reconciliations\/8\/matches\/\d+/.test(x)), "Batalkan pasangan memanggil DELETE matches/{id}");
  const before = await cnt(p, "#tk tbody tr");
  await p.click('#tk tbody tr >> nth=0 >> a[data-a="m"]'); await p.waitForSelector('input[name="cj"]');
  ok((await cnt(p, 'input[name="cj"]')) === 1 && await p.locator("#okm").isDisabled(), "dialog Cocokkan hanya memuat kandidat dengan arah dan jumlah sama; tombol nonaktif sebelum memilih");
  await p.check('input[name="cj"]'); await p.click("#okm"); await p.waitForFunction(n => document.querySelectorAll("#tk tbody tr").length === n - 1, before);
  ok((await posts()).filter(x => x.startsWith("POST bank-reconciliations/8/matches")).length === 2, "Cocokkan manual memanggil POST matches");

  /* ===== buat transaksi ===== */
  console.log("Buat transaksi");
  const nKor = await cnt(p, "#tk tbody tr");
  ok(nKor === 2 && (await text(p, "#tk")).includes("Biaya admin") && (await text(p, "#tk")).includes("Bunga"), "tersisa biaya admin dan bunga");
  await p.click('#tk tr[data-k="3"] a[data-a="t"]'); await p.waitForSelector("#ta");
  ok(await p.locator("#okt").isDisabled() && (await text(p, "#cd, #dlg")).includes("Pembayaran Kas"), "dialog transaksi: keluar menjadi Pembayaran; tombol nonaktif sebelum memilih akun");
  await get("/__fail?p=bank-reconciliations/8/transactions&code=422&msg=" + encodeURIComponent("Dokumen ini memerlukan persetujuan."));
  await p.selectOption("#ta", "51"); await p.click("#okt"); await p.waitForSelector("#te .warn.e");
  ok((await text(p, "#te")).includes("memerlukan persetujuan") && (await cnt(p, "#tk tbody tr")) === 2, "galat server (persetujuan) tampil di dialog, tidak ada perubahan");
  await p.click("#okt"); await p.waitForFunction(() => document.querySelectorAll("#tk tbody tr").length === 1);
  ok((await posts()).some(x => x.startsWith("POST bank-reconciliations/8/transactions") && x.includes('"account_id":51') && x.includes('"bank_statement_line_id":3')), "POST transactions membawa baris koran dan akun");
  ok((await text(p, "#rinfo")).includes("KK/2026/10/") && (await text(p, "#ti")).includes("Transaksi baru"), "nomor dokumen baru tampil dan pasangan bertanda Transaksi baru");
  ok(await p.locator("#po").isDisabled(), "belum bisa selesai: satu baris koran tersisa");
  await p.click('#tk tr[data-k="4"] a[data-a="t"]'); await p.waitForSelector("#ta");
  ok((await text(p, "#dlg")).includes("Penerimaan Kas"), "baris masuk menjadi Penerimaan");
  await p.selectOption("#ta", "52"); await p.click("#okt"); await p.waitForFunction(() => document.querySelectorAll("#tk tbody tr").length === 0);
  ok((await text(p, "#sel")).includes("Rp 0") && !(await p.locator("#po").isDisabled()), "selisih nol dan Selesaikan aktif");
  ok((await text(p, "#pg")).includes("Semua baris koran sudah cocok") && (await cnt(p, "#tb tbody tr")) === 2, "tersisa dua transaksi buku beredar (gaji dan setoran lain)");
  await shot(p, "rekon_siap_selesai");

  /* ===== selesai, kunci, buka kembali ===== */
  console.log("Selesai dan buka kembali");
  await p.click("#po"); await p.waitForSelector("#ro");
  ok((await posts()).some(x => x.startsWith("POST bank-reconciliations/8/complete")), "Selesaikan memanggil POST complete");
  ok((await cnt(p, "#au")) === 0 && (await cnt(p, "#dl")) === 0 && (await cnt(p, 'a[data-a="u"]')) === 0 && (await cnt(p, 'a[data-a="t"]')) === 0 && (await text(p, "body")).includes("terkunci"), "sesi selesai: aksi ubah/hapus hilang, ada catatan terkunci");
  await p.click("#ro"); ok(await p.locator("#okr").isDisabled(), "Buka kembali nonaktif tanpa alasan");
  await p.fill("#ra", "Salah saldo koran");
  await get("/__fail?p=bank-reconciliations/8/reopen&code=422&msg=" + encodeURIComponent("Ada periode akuntansi Closed yang beririsan dengan rekonsiliasi ini."));
  await p.click("#okr"); await p.waitForSelector("#re .warn.e");
  ok((await text(p, "#re")).includes("Closed"), "penolakan server (periode Closed) tampil apa adanya");
  await p.click("#okr"); await p.waitForSelector("#au");
  ok((await posts()).some(x => x.startsWith("POST bank-reconciliations/8/reopen") && x.includes("Salah saldo koran")), "Buka kembali mengirim alasan");
  ok((await text(p, "#rinfo")).includes("dibuka kembali") && (await cnt(p, "#ro")) === 0, "sesi bisa diubah lagi");

  /* ===== hapus sesi ===== */
  await p.click("#dl"); await p.click("#okd"); await p.waitForSelector("#rs");
  ok((await posts()).some(x => x === "DELETE bank-reconciliations/8 "), "Hapus sesi memanggil DELETE dan kembali ke daftar");
  await p.waitForFunction(() => document.querySelectorAll("#rb tbody tr").length === 1);
  await p.context().close();

  /* ===== penjaga ===== */
  console.log("Penjaga");
  p = await open("Owner"); await p.waitForSelector("#rb tbody tr");
  await p.click("#rs"); await p.waitForSelector("#ss"); await p.selectOption("#ss", "1"); await p.click("#okc"); await p.waitForSelector("#tk");
  await get("/__delay?p=bank-reconciliations/8/auto-match&ms=600");
  await p.click("#au"); await p.waitForFunction(() => document.querySelector("#au") && document.querySelector("#au").disabled);
  ok(await p.locator("#au").isDisabled() && await p.locator("#rg").isDisabled(), "tombol aksi nonaktif selama permintaan berjalan");
  await p.evaluate(() => { const b = document.querySelector("#au"); b.disabled = false; b.click(); });
  await p.waitForFunction(() => document.querySelector("#rinfo"));
  ok((await posts()).filter(x => x.includes("auto-match")).length === 1, "klik ganda hanya mengirim satu permintaan");

  /* balasan lambat tidak menimpa layar setelah kembali ke daftar */
  await p.click("#rk"); await p.waitForSelector("#rb tbody tr");
  await get("/__delay?p=bank-reconciliations/8&ms=500");
  await p.click('#rb tbody tr[data-i="0"] a[data-a="o"]'); await p.click("#rk").catch(() => {});
  await p.waitForSelector("#rs"); await sleep(900);
  ok((await cnt(p, "#tk")) === 0 && (await cnt(p, "#rs")) === 1, "balasan sesi yang terlambat tidak membuka sesi setelah pengguna kembali ke daftar");

  /* galat muat sesi */
  await get("/__fail?p=bank-reconciliations/8&code=500&msg=" + encodeURIComponent("Server sedang bermasalah"));
  await p.click('#rb tbody tr[data-i="0"] a[data-a="o"]'); await p.waitForSelector("#rt");
  ok((await text(p, "#pg")).includes("Server sedang bermasalah"), "galat memuat sesi tampil dengan Coba lagi");
  await p.click("#rt"); await p.waitForSelector("#tk");
  ok(true, "Coba lagi memuat sesi");

  /* pencocokan manual salah arah ditolak server dan ditampilkan */
  await p.click('#tk tr[data-k="3"] a[data-a="m"]'); await p.waitForSelector("#dlg .warn.i");
  ok((await text(p, "#dlg")).includes("Tidak ada transaksi buku"), "tanpa kandidat: dialog menjelaskan dan menyarankan Buat transaksi");
  await p.click("#x");
  await get("/__fail?p=bank-reconciliations/8/complete&code=422&msg=" + encodeURIComponent("Selisih belum nol."));
  await p.context().close();

  /* ===== hak akses ===== */
  console.log("Hak akses");
  p = await open("Admin"); await p.waitForSelector("#rb tbody tr");
  ok((await cnt(p, "#rs")) === 0, "hak lihat saja: tanpa Mulai rekonsiliasi");
  await p.click('a[data-a="o"]'); await p.waitForSelector("#ti");
  ok((await cnt(p, "#au")) === 0 && (await cnt(p, "#po")) === 0 && (await cnt(p, "#ro")) === 0 && (await cnt(p, "#dl")) === 0 && (await cnt(p, "#tk a")) === 0, "hak lihat saja: tanpa tombol ubah apa pun");
  ok((await cnt(p, "#rg")) === 1, "Lihat saran tetap ada (hanya baca)");
  await p.context().close();
  p = await open("Owner"); await p.waitForSelector("#rb tbody tr");
  await p.click("#rs"); await p.waitForSelector("#ss"); await p.selectOption("#ss", "1"); await p.click("#okc"); await p.waitForSelector("#tk");
  await get("/__role?r=Akuntan"); await p.reload(); await p.waitForSelector("#rb tbody tr");
  ok((await cnt(p, "#rs")) === 0, "tanpa hak create: tanpa Mulai rekonsiliasi");
  await p.click('#rb tbody tr[data-i="0"] a[data-a="o"]'); await p.waitForSelector("#tk");
  ok((await cnt(p, "#au")) === 1 && (await cnt(p, "#po")) === 1 && (await cnt(p, "#dl")) === 0 && (await cnt(p, '#tk a[data-a="m"]')) === 4 && (await cnt(p, '#tk a[data-a="t"]')) === 0, "hak update tanpa create/delete: bisa cocokkan dan selesaikan, tanpa Buat transaksi dan Hapus sesi");
  await p.context().close();

  /* ===== layar sempit ===== */
  p = await open("Owner", { width: 390, height: 800 }); await p.waitForSelector("#rb tbody tr");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "daftar tidak bergulir ke samping di layar sempit");
  await p.click("#rs"); await p.waitForSelector("#ss"); await p.selectOption("#ss", "1"); await p.click("#okc"); await p.waitForSelector("#tk");
  await p.click("#au"); await p.waitForSelector("#rinfo");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "ruang kerja tidak bergulir ke samping di layar sempit");
  await shot(p, "rekon_mobile");
  await p.context().close();

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
