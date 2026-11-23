/* Uji layar Rekening Koran (langkah 4h) di Chromium sungguhan dengan server tiruan.
   Server tiruan meniru aturan BankStatementService (saldo, tanggal, sisi, tumpang tindih, hapus ditolak bila dipakai rekonsiliasi). PHP/MySQL tidak dipakai.
   Jalankan:  node tests/js/koran.e2e.cjs <folder-proyek-laravel> [folder-keluaran-screenshot]   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

const BANKS = [{ id: 1, nama_bank: "BCA", no_rekening: "123", is_kas: false, is_aktif: true }, { id: 2, nama_bank: "Kas Kecil", no_rekening: null, is_kas: true, is_aktif: true }, { id: 3, nama_bank: "Mandiri Lama", no_rekening: "456", is_kas: false, is_aktif: false }];
const g = (f, a) => ({ fitur: f, aksi: a });
const PERMS = {
  Owner: [g("dashboard", "view"), g("rekening_koran", "view"), g("rekening_koran", "create"), g("rekening_koran", "delete")],
  Admin: [g("dashboard", "view"), g("rekening_koran", "view")],
};
let ST, ROLE = "Owner", LOG = [], POSTS = [], FAIL = {}, DELAY = {};
const fresh = () => ({
  nextId: 3, stmts: [
    { id: 1, bank_account_id: 1, periode_mulai: "2026-09-01", periode_selesai: "2026-09-30", saldo_awal: "500000.0000", saldo_akhir: "1000000.0000", sumber: "impor", rekonsiliasi_id: 5, rekonsiliasi_status: "selesai", baris: [{ id: 1, line_no: 1, tanggal: "2026-09-03", deskripsi: "Setoran <b>x</b>", debit: "0.0000", kredit: "500000.0000", saldo: null, status_cocok: "manual" }] },
    { id: 2, bank_account_id: 1, periode_mulai: "2026-08-01", periode_selesai: "2026-08-31", saldo_awal: "0.0000", saldo_akhir: "500000.0000", sumber: "manual", rekonsiliasi_id: null, rekonsiliasi_status: null, baris: [{ id: 2, line_no: 1, tanggal: "2026-08-04", deskripsi: "Modal", debit: "0.0000", kredit: "500000.0000", saldo: null, status_cocok: "belum" }] },
  ],
});
ST = fresh();
const head = s => ({ id: s.id, bank_account_id: s.bank_account_id, nama_bank: BANKS.find(b => b.id === s.bank_account_id).nama_bank, no_rekening: BANKS.find(b => b.id === s.bank_account_id).no_rekening, periode_mulai: s.periode_mulai, periode_selesai: s.periode_selesai, saldo_awal: s.saldo_awal, saldo_akhir: s.saldo_akhir, sumber: s.sumber, jumlah_baris: s.baris.length, rekonsiliasi_id: s.rekonsiliasi_id, rekonsiliasi_status: s.rekonsiliasi_status });
const cents = v => Math.round(parseFloat(v) * 10000);

const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => { let raw = ""; req.on("data", c => raw += c); req.on("end", () => handle(req, res, raw)); });
function handle(req, res, raw) {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(code === 204 ? "" : JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; POSTS = []; FAIL = {}; DELAY = {}; ST = fresh(); return json({}); }
  if (p === "/__seed") { for (let i = 0; i < +q.get("n"); i++) { const id = ST.nextId++; ST.stmts.push({ id, bank_account_id: 1, periode_mulai: "2025-01-01", periode_selesai: "2025-01-31", saldo_awal: "0.0000", saldo_akhir: "0.0000", sumber: "manual", rekonsiliasi_id: null, rekonsiliasi_status: null, baris: [] }); } return json({}); }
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
    let m;
    switch (true) {
      case a === "auth/me": return json({ data: { id: 1, name: "Budi Santoso", email: "budi@contoh.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
      case a === "session/company": return json({ data: {} });
      case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
      case a === "company/permissions": return json({ data: PERMS[ROLE] });
      case a === "dashboard": return json({ data: { tanggal: "2026-11-19", widgets: {} } });
      case a === "bank-accounts": return json({ data: { as_of: "2026-11-19", rekening: BANKS, total: "0.0000" } });
      case a === "bank-statements" && req.method === "GET": {
        const lim = +(q.get("limit") || 50), before = +(q.get("before_id") || 0);
        const all = ST.stmts.slice().sort((x, y) => y.id - x.id).filter(s => !before || s.id < before), rows = all.slice(0, lim);
        return json({ data: rows.map(head), next_before_id: all.length > lim ? rows[rows.length - 1].id : null });
      }
      case a === "bank-statements" && req.method === "POST": {
        const err = (message, code, st = 422) => json({ message, code }, st);
        const bank = BANKS.find(b => b.id === body.bank_account_id);
        if (!bank) return json({ message: "tidak ada" }, 404);
        if (bank.is_kas) return err("Rekening koran hanya untuk rekening bank, bukan kas.", "statement_cash_account");
        if (!body.baris || !body.baris.length) return json({ message: "The baris field is required.", errors: { baris: ["The baris field is required."] } }, 422);
        let d = 0, k = 0;
        for (const [i, b] of body.baris.entries()) {
          if (b.tanggal < body.periode_mulai || b.tanggal > body.periode_selesai) return err(`Baris ${i + 1}: tanggal ${b.tanggal} di luar periode rekening koran.`, "statement_line_date");
          const dr = cents(b.debit || 0), kr = cents(b.kredit || 0);
          if ((dr > 0) === (kr > 0)) return err(`Baris ${i + 1}: isi tepat satu dari debit atau kredit dengan nilai lebih dari nol.`, "statement_line_amount");
          d += dr; k += kr;
        }
        if (cents(body.saldo_awal) + k - d !== cents(body.saldo_akhir)) return err("Saldo tidak cocok: ...", "statement_unbalanced");
        const clash = ST.stmts.find(s => s.bank_account_id === body.bank_account_id && s.periode_mulai <= body.periode_selesai && s.periode_selesai >= body.periode_mulai);
        if (clash) return err(`Periode tumpang tindih dengan rekening koran #${clash.id} (${clash.periode_mulai} s/d ${clash.periode_selesai}) untuk rekening ini.`, "statement_overlap", 409);
        const s = { id: ST.nextId++, bank_account_id: body.bank_account_id, periode_mulai: body.periode_mulai, periode_selesai: body.periode_selesai, saldo_awal: body.saldo_awal, saldo_akhir: body.saldo_akhir, sumber: body.sumber, rekonsiliasi_id: null, rekonsiliasi_status: null,
          baris: body.baris.map((b, i) => ({ id: 100 + i, line_no: i + 1, tanggal: b.tanggal, deskripsi: b.deskripsi, debit: b.debit || "0.0000", kredit: b.kredit || "0.0000", saldo: null, status_cocok: "belum" })) };
        ST.stmts.push(s); return json({ data: head(s) }, 201);
      }
      case !!(m = a.match(/^bank-statements\/(\d+)$/)): {
        const s = ST.stmts.find(x => x.id === +m[1]); if (!s) return json({ message: "tidak ada" }, 404);
        if (req.method === "DELETE") {
          if (s.rekonsiliasi_id) return json({ message: `Rekening koran ini sudah dipakai sesi rekonsiliasi #${s.rekonsiliasi_id}. Hapus sesinya dulu.`, code: "statement_in_use" }, 409);
          ST.stmts = ST.stmts.filter(x => x.id !== s.id); return json(null, 204);
        }
        return json({ data: { ...head(s), baris: s.baris } });
      }
      default: return json({ message: "tidak ada: " + a }, 404);
    }
  };
  const dl = DELAY[a]; if (dl) { delete DELAY[a]; setTimeout(done, dl); } else done();
}

let pass = 0, fail = 0; const failures = [];
const ok = (cond, name) => { cond ? pass++ : (fail++, failures.push(name)); console.log((cond ? "  ok   " : "  GAGAL ") + name); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

const CSV_A = "Tanggal;Keterangan;Debit;Kredit;Saldo\r\n05/10/2026;Setoran tunai <i>x</i>;;1.500.000,00;\r\n10/10/2026;\"Biaya admin \"\"Q4\"\"; bulanan\";200.000,00;;\r\n20/10/2026;Transfer masuk;;750.250,50;\r\n";
const CSV_B = "\uFEFFdate,description,amount\n2026-10-05,Setoran,\"1,500,000.00\"\n2026-10-10,Admin,\"-200,000.00\"\n";
const CSV_C = "Tanggal;Keterangan;Debit;Kredit\n05/10/2026;Setoran;;100.000,00\n06/10/2026;Admin;10.000,00;\nTotal;;10.000,00;100.000,00\n";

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
    await pgx.goto(base + "/app#/rekening_koran");
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const text = (p, sel) => p.locator(sel).innerText();
  const posts = () => get("/__posts"), log = () => get("/__log");
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const upload = (p, name, content) => p.setInputFiles("#wf", { name, mimeType: "text/csv", buffer: Buffer.from(content, "utf8") });

  /* ===== pembaca CSV dan pengurai (fungsi murni di halaman) ===== */
  console.log("Pengurai");
  let p = await open("Owner");
  const U = await p.evaluate(() => ({
    csv: bkCsv("\uFEFFa;b;c\r\n1;\"x;y\";\"he said \"\"hi\"\"\"\r\n2;\"baris1\nbaris2\";z\r\n\r\n", ";"),
    delim: [bkDelim("a;b;c"), bkDelim("a,b,c"), bkDelim("a\tb\tc"), bkDelim('"a,b";c;d')],
    tgl: [bkTgl("5/10/2026", "d/m/Y"), bkTgl("31/02/2026", "d/m/Y"), bkTgl("2026-10-05", "Y-m-d"), bkTgl("10/05/2026", "m/d/Y"), bkTgl("5/10/26", "d/m/Y"), bkTgl("x", "d/m/Y"), bkTgl("29/02/2028", "d/m/Y"), bkTgl("29/02/2027", "d/m/Y")],
    ang: ["1.234,5", "(1.000,00)", "Rp 2.000", "-5,25", "100-", "abc", "1.2.3", "", "0,00001", "1,234,5", "1.5", "1234567,89"].map(x => { const v = bkAng(x, "id"); return v === null ? null : String(v); }),
    angEn: ["1,234.50", "1.2.3", "1,5"].map(x => { const v = bkAng(x, "en"); return v === null ? null : String(v); }),
    str: [bkStr(-12345000n), bkStr(0n), bkStr(5n)],
    jumlah: String(bkAng("0,10", "id") + bkAng("0,20", "id")),
  }));
  ok(JSON.stringify(U.csv) === JSON.stringify([["a", "b", "c"], ["1", "x;y", 'he said "hi"'], ["2", "baris1\nbaris2", "z"]]), "CSV: BOM, CRLF, tanda kutip, kutip ganda, baris baru dalam kutip, baris kosong");
  ok(JSON.stringify(U.delim) === JSON.stringify([";", ",", "\t", ";"]), "pemisah kolom terdeteksi (titik koma, koma, tab; koma dalam kutip diabaikan)");
  ok(JSON.stringify(U.tgl) === JSON.stringify(["2026-10-05", null, "2026-10-05", "2026-10-05", null, null, "2028-02-29", null]), "tanggal: format, 31 Feb ditolak, kabisat, tahun 2 digit ditolak");
  ok(JSON.stringify(U.ang) === JSON.stringify(["12345000", "-10000000", "20000000", "-52500", "-1000000", null, null, "0", null, null, null, "12345678900"]), "angka format Indonesia: ribuan, desimal, kurung, Rp, minus di belakang; '1.5' dan pengelompokan salah ditolak");
  ok(JSON.stringify(U.angEn) === JSON.stringify(["12345000", null, null]), "angka format Inggris (koma ribuan harus 3 digit)");
  ok(JSON.stringify(U.str) === JSON.stringify(["-1234.5000", "0.0000", "0.0005"]) && U.jumlah === "3000", "BigInt: 0,10 + 0,20 persis 0,30 (tanpa galat float)");
  await p.context().close();

  /* ===== daftar ===== */
  console.log("Daftar");
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr");
  ok((await p.locator("#rb tbody tr").count()) === 2 && (await text(p, "#rb")).includes("Rekonsiliasi selesai") && (await text(p, "#rb")).includes("Belum direkonsiliasi"), "dua rekening koran dengan status rekonsiliasi");
  ok((await p.locator('tr[data-i="0"] a[data-a="d"]').count()) === 1 && (await p.locator('tr[data-i="1"] a[data-a="d"]').count()) === 0, "Hapus hanya untuk yang belum dipakai rekonsiliasi (daftar terbaru dulu)");
  ok(await p.locator("#imp").count() === 1, "tombol Impor tampil untuk pemegang hak create");
  await p.click('tr[data-i="1"] a[data-a="v"]');
  await p.waitForSelector("#vb table");
  ok((await text(p, "#vb")).includes("Setoran <b>x</b>") && (await p.locator("#vb b").count()) === 0, "Lihat: baris tampil dan HTML di-escape");
  await p.click("#x");
  await p.click('tr[data-i="0"] a[data-a="d"]');
  await p.click("#okd"); await p.waitForFunction(() => document.querySelectorAll("#rb tbody tr").length === 1);
  ok((await posts()).some(x => x.startsWith("DELETE bank-statements/2")), "Hapus memanggil DELETE dan baris hilang");
  await p.context().close();

  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr");
  await get("/__seed?n=60");
  await p.reload(); await p.waitForSelector("#more");
  ok((await p.locator("#rb tbody tr").count()) === 50, "halaman pertama 50 baris");
  await p.click("#more"); await p.waitForFunction(() => document.querySelectorAll("#rb tbody tr").length === 62);
  ok((await log()).some(x => x.includes("before_id=")) && (await p.locator("#more").count()) === 0, "Muat lainnya memakai before_id sampai habis");
  await p.context().close();

  /* ===== wizard: berkas A (debit/kredit, titik koma, format Indonesia) ===== */
  console.log("Wizard impor");
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr"); await p.click("#imp");
  ok((await text(p, ".steps")).replace(/\s+/g, " ").includes("1. Pilih berkas 2. Petakan kolom 3. Tinjau 4. Simpan"), "empat langkah mengikuti prototipe");
  ok((await p.locator("#wb option").allInnerTexts()).filter(t => /BCA|Kas|Mandiri/.test(t)).join("|").trim() === "BCA 123", "pilihan rekening hanya bank aktif (kas dan rekening tidak aktif disembunyikan)");
  ok(await p.locator("#nx").isDisabled(), "Lanjut nonaktif sebelum rekening dan berkas dipilih");
  await p.selectOption("#wb", "1"); await upload(p, "okt.csv", CSV_A);
  await p.waitForSelector("#fp table");
  ok((await text(p, "#fp")).includes("okt.csv") && (await text(p, "#fp")).includes("4 baris"), "info berkas: nama, jumlah baris (judul + 3 mutasi)");
  ok(await p.locator("#nx").isEnabled(), "Lanjut aktif setelah rekening dan berkas ada");
  await shot(p, "koran_berkas");
  await p.click("#nx"); await p.waitForSelector("#pv table");
  const sel = await p.evaluate(() => ["c_tgl", "c_desk", "c_deb", "c_kre"].map(i => document.getElementById(i).value));
  ok(JSON.stringify(sel) === JSON.stringify(["0", "1", "2", "3"]) && (await p.inputValue("#ct")) === "1", "pemetaan kolom ditebak dari judul (tanggal, keterangan, debit, kredit; lewati 1 baris judul)");
  ok((await text(p, "#pv")).includes("3 baris terbaca") && (await text(p, "#pv")).includes('Biaya admin "Q4"; bulanan') && (await text(p, "#pv")).includes("750.250,50") , "pratinjau: 3 baris, kutip dan titik koma dalam deskripsi terbaca");
  ok((await p.locator("#pv i").count()) === 0 && (await text(p, "#pv")).includes("<i>x</i>"), "HTML dalam deskripsi di-escape");
  await shot(p, "koran_petakan");
  await p.click("#nx"); await p.waitForSelector("#t_m");
  ok((await p.inputValue("#t_m")) === "2026-10-01" && (await p.inputValue("#t_s")) === "2026-10-31", "periode disarankan = awal dan akhir bulan");
  ok(await p.locator("#nx").isDisabled(), "Lanjut nonaktif sebelum saldo diisi");
  await p.fill("#t_a", "1.000.000"); await p.fill("#t_k", "3.000.000");
  ok((await text(p, "#bal")).includes("Selisih terhadap saldo akhir") && await p.locator("#nx").isDisabled(), "saldo tidak cocok: selisih tampil dan Lanjut nonaktif");
  ok((await text(p, "#bal")).includes("Rp 1.000.000 + Rp 2.250.250,50 − Rp 200.000 = Rp 3.050.250,50"), "rumus saldo ditampilkan");
  await p.fill("#t_k", "3.050.250,50");
  ok((await text(p, "#bal")).includes("cocok dengan saldo akhir") && await p.locator("#nx").isEnabled(), "saldo cocok (3.050.250,50): Lanjut aktif");
  await shot(p, "koran_tinjau");
  await p.fill("#t_s", "2026-10-15");
  ok((await p.locator("#wluar").count()) === 1 && await p.locator("#nx").isDisabled() && (await p.locator("#pv tr.bad").count()) === 1, "baris di luar periode ditandai dan memblokir");
  await p.fill("#t_s", "2026-10-31");
  await p.click("#nx"); await p.waitForSelector("#pv h3");
  ok((await text(p, "#pv")).includes("BCA") && (await text(p, "#pv")).includes("3 baris"), "ringkasan sebelum simpan");
  await p.dblclick("#nx");
  await p.waitForFunction(() => !document.querySelector(".steps"));
  const po = (await posts()).filter(x => x.startsWith("POST bank-statements"));
  ok(po.length === 1, "dua klik cepat hanya mengirim satu permintaan simpan");
  const b = JSON.parse(po[0].replace("POST bank-statements ", ""));
  ok(b.bank_account_id === 1 && b.sumber === "impor" && b.periode_mulai === "2026-10-01" && b.periode_selesai === "2026-10-31" && b.saldo_awal === "1000000.0000" && b.saldo_akhir === "3050250.5000", "payload: rekening, sumber impor, periode, saldo sebagai string desimal");
  ok(b.baris.length === 3 && b.baris[0].kredit === "1500000.0000" && b.baris[0].debit === "0.0000" && b.baris[1].debit === "200000.0000" && b.baris[1].deskripsi === 'Biaya admin "Q4"; bulanan' && b.baris[2].kredit === "750250.5000", "payload baris: debit/kredit benar, deskripsi utuh");
  await p.waitForSelector("#rb tbody tr");
  ok((await p.locator("#rb tbody tr").count()) === 3 && (await text(p, "#rb")).includes("Okt 2026"), "kembali ke daftar dengan rekening koran baru");
  await shot(p, "koran_daftar");
  await p.context().close();

  /* ===== berkas B: satu kolom jumlah, koma, format Inggris, BOM ===== */
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr"); await p.click("#imp");
  await p.selectOption("#wb", "1"); await upload(p, "b.csv", CSV_B); await p.waitForSelector("#fp table"); await p.click("#nx"); await p.waitForSelector("#pv");
  ok((await p.inputValue("#c_mode")) === "jml" && (await p.inputValue("#c_tgl")) === "0" && (await p.inputValue("#c_jml")) === "2", "mode satu kolom jumlah ditebak; BOM tidak merusak judul");
  await p.selectOption("#c_ft", "Y-m-d"); await p.selectOption("#c_fa", "en");
  await p.waitForSelector("#pv table");
  ok((await text(p, "#pv")).includes("2 baris terbaca"), "format tanggal ISO dan angka Inggris terbaca");
  let t = await p.locator("#pv tbody tr").allInnerTexts();
  ok(/Setoran/.test(t[0]) && /1\.500\.000/.test(t[0]) && /Admin/.test(t[1]), "jumlah positif jadi uang masuk, negatif jadi uang keluar");
  await p.check("#c_flip");
  const cells = await p.locator("#pv tbody tr").first().locator("td").allInnerTexts();
  ok(cells[2].includes("1.500.000") && cells[3].trim() === "-", "Balik tanda: positif menjadi uang keluar");
  await p.context().close();

  /* ===== jumlah nol dan debit+kredit bersamaan ditolak ===== */
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr"); await p.click("#imp");
  await p.selectOption("#wb", "1"); await upload(p, "nol.csv", "date,description,amount\n2026-10-05,Setoran,100.00\n2026-10-06,Nol,0.00\n"); await p.waitForSelector("#fp table"); await p.click("#nx"); await p.waitForSelector("#pv");
  await p.selectOption("#c_ft", "Y-m-d"); await p.selectOption("#c_fa", "en");
  await p.waitForSelector("#perr");
  ok((await text(p, "#perr")).includes("Baris 3: jumlah nol") && await p.locator("#nx").isDisabled(), "mode satu kolom: jumlah nol dilaporkan dan memblokir");
  await p.selectOption("#c_mode", "dk"); await p.selectOption("#c_deb", "2"); await p.selectOption("#c_kre", "2");
  await p.waitForSelector("#perr");
  ok((await text(p, "#perr")).includes("debit dan kredit terisi bersamaan"), "kolom debit dan kredit yang sama: terisi bersamaan dilaporkan");
  await p.context().close();

  /* ===== berkas C: baris bermasalah ===== */
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr"); await p.click("#imp");
  await p.selectOption("#wb", "1"); await upload(p, "c.csv", CSV_C); await p.waitForSelector("#fp table"); await p.click("#nx"); await p.waitForSelector("#perr");
  ok((await text(p, "#perr")).includes("1 baris bermasalah") && (await text(p, "#perr")).includes("Baris 4") && (await text(p, "#perr")).includes("tanggal") && await p.locator("#nx").isDisabled(), "baris penutup 'Total' dilaporkan dengan nomor baris dan memblokir Lanjut");
  await p.fill("#cb", "1");
  await p.waitForFunction(() => !document.querySelector("#perr"));
  ok((await text(p, "#pv")).includes("2 baris terbaca") && await p.locator("#nx").isEnabled(), "Lewati baris akhir menyelesaikan masalah");
  await p.selectOption("#c_ft", "Y-m-d");
  await p.waitForSelector("#perr");
  ok((await text(p, "#perr")).includes("2 baris bermasalah") && (await text(p, "#perr")).includes("yyyy-mm-dd"), "format tanggal salah: semua baris dilaporkan dengan format yang diharapkan");
  await p.context().close();

  /* ===== penolakan server ===== */
  console.log("Penolakan server");
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr"); await p.click("#imp");
  await p.selectOption("#wb", "1");
  await upload(p, "ags.csv", "Tanggal;Keterangan;Debit;Kredit\n05/08/2026;Setoran;;100,00\n");
  await p.waitForSelector("#fp table"); await p.click("#nx"); await p.waitForSelector("#pv table"); await p.click("#nx"); await p.waitForSelector("#t_m");
  ok((await p.inputValue("#t_m")) === "2026-08-01", "periode Agustus disarankan");
  await p.fill("#t_a", "0"); await p.fill("#t_k", "100"); await p.click("#nx"); await p.waitForSelector("#pv h3");
  await p.click("#nx");
  await p.waitForSelector("#svm");
  ok((await text(p, "#svm")).includes("tumpang tindih dengan rekening koran #2") && (await p.locator(".steps .on").innerText()).includes("Simpan"), "409 tumpang tindih: pesan server tampil dan tetap di langkah Simpan");
  ok(await p.locator("#nx").isEnabled(), "tombol Simpan aktif lagi setelah galat");
  await get("/__fail?p=" + encodeURIComponent("bank-statements") + "&code=500&msg=" + encodeURIComponent("Server sibuk"));
  await p.click("#nx"); await p.waitForSelector("#svm");
  ok((await text(p, "#svm")).includes("Server sibuk"), "galat 500 tampil");
  await p.context().close();

  /* ===== berkas terlalu besar ===== */
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr"); await p.click("#imp"); await p.selectOption("#wb", "1");
  await upload(p, "besar.csv", "Tanggal;Keterangan;Debit;Kredit\n" + "05/10/2026;x;;1,00\n".repeat(2001));
  await p.waitForSelector("#wm .warn");
  ok((await text(p, "#wm")).includes("batas 2000 baris") && await p.locator("#nx").isDisabled(), "lebih dari 2.000 baris ditolak dengan petunjuk");
  await p.context().close();

  /* ===== hak akses ===== */
  console.log("Hak akses");
  p = await open("Admin");
  await p.waitForSelector("#rb tbody tr");
  ok((await p.locator("#imp").count()) === 0 && (await p.locator("a[data-a='d']").count()) === 0 && (await p.locator("a[data-a='v']").count()) === 2, "hak lihat saja: tanpa Impor dan Hapus, tetap bisa Lihat");
  await p.context().close();

  /* ===== layar sempit ===== */
  p = await open("Owner", { width: 390, height: 800 });
  await p.waitForSelector("#rb tbody tr");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "daftar tidak bergulir ke samping di layar sempit");
  await p.click("#imp"); await p.selectOption("#wb", "1"); await upload(p, "okt.csv", CSV_A); await p.waitForSelector("#fp table");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "wizard tidak bergulir ke samping di layar sempit");
  await shot(p, "koran_mobile");
  await p.context().close();

  /* ===== balasan lambat ===== */
  p = await open("Owner");
  await p.waitForSelector("#rb tbody tr");
  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
