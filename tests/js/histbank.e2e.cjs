/* Uji Batch A: Histori Bank (histbank.js) di Chromium dengan server tiruan. Bentuk respons mengikuti tes PHP CashBankTest
   (GET /reports/bank-history/{id}?dari=&sampai= -> data.saldo_awal, saldo_akhir, rows[].jenis_dokumen/saldo; GET /bank-accounts -> data.rekening, data.total).
   Jalankan:  node tests/js/histbank.e2e.cjs <folder-proyek-laravel>   (opsional CHROMIUM_PATH) */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || ".");

const REKENING = [
  { id: 1, nama_bank: "BCA", no_rekening: "1234567", is_kas: false, is_aktif: true, saldo: "3993500.0000" },
  { id: 2, nama_bank: "Kas Kecil", no_rekening: null, is_kas: true, is_aktif: true, saldo: "1000000.0000" },
  { id: 3, nama_bank: "Bank Lama", no_rekening: "999", is_kas: false, is_aktif: false, saldo: "0.0000" },
];
const HIST = {
  1: { saldo_awal: "0.0000", saldo_akhir: "1993500.0000", rows: [
    { tanggal: "2026-11-15", nomor: "KM/2026/11/00001", jenis_dokumen: "Penerimaan Kas/Bank", memo: "Setoran", masuk: "5000000.0000", keluar: "0.0000", saldo: "5000000.0000" },
    { tanggal: "2026-11-16", nomor: "KK/2026/11/00001", jenis_dokumen: "Pembayaran Kas/Bank", memo: "Sewa", masuk: "0.0000", keluar: "2000000.0000", saldo: "3000000.0000" },
    { tanggal: "2026-11-17", nomor: "TB/2026/11/00001", jenis_dokumen: "Transfer Bank", memo: "<b>ke kas</b>", masuk: "0.0000", keluar: "1006500.0000", saldo: "1993500.0000" } ] },
  /* bentuk alternatif: satu angka bertanda + keterangan */
  2: { saldo_awal: "250000.0000", saldo_akhir: "1250000.0000", rows: [{ tanggal: "2026-11-17", nomor: "TB/2026/11/00001", jenis_dokumen: "Transfer Bank", keterangan: "dari BCA", nominal: "1000000.0000", saldo: "1250000.0000" }, { tanggal: "2026-11-18", nomor: "KK/2026/11/00002", jenis_dokumen: "Pembayaran Kas/Bank", keterangan: "Parkir", nominal: "-50000.0000", saldo: "1200000.0000" }] },
};
const PERMS = {
  Owner: ["histori_bank", "daftar_laporan", "dashboard"].flatMap(f => ["view", "export", "print"].map(a => ({ fitur: f, aksi: a }))),
  Kasir: [{ fitur: "dashboard", aksi: "view" }],
  TanpaRek: [{ fitur: "histori_bank", aksi: "view" }, { fitur: "dashboard", aksi: "view" }],
};

let ROLE = "Owner", LOG = [], DELAY = {}, FAIL = {};
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(JSON.stringify(o)); };
  if (p === "/__role") { ROLE = q.get("r"); return json({}); }
  if (p === "/__reset") { LOG = []; DELAY = {}; FAIL = {}; return json({}); }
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
    let m;
    switch (true) {
      case a === "auth/me": return json({ data: { id: 1, name: "Budi", email: "b@x.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE === "Kasir" ? "Kasir" : "Owner" }] } });
      case a === "session/company": return json({ data: {} });
      case a === "company": return json({ data: { nama: "PT Contoh Abadi" } });
      case a === "company/permissions": return json({ data: PERMS[ROLE] });
      case a === "dashboard": return json({ data: { tanggal: "2026-11-24", widgets: {} } });
      case a === "bank-accounts": return ROLE === "TanpaRek" ? json({ message: "Tidak punya hak." }, 403) : json({ data: { rekening: REKENING, total: "4993500.0000" } });
      case (m = a.match(/^reports\/bank-history\/(\d+)$/)) !== null: return HIST[m[1]] ? json({ data: HIST[m[1]] }) : (m[1] === "5" ? json({ data: { saldo_awal: "0.0000", saldo_akhir: "0.0000", rows: [] } }) : json({ message: "Rekening tidak ditemukan." }, 404));
      default: return json({ message: "tidak ada: " + a }, 404);
    }
  };
  const d = DELAY[a]; if (d) { delete DELAY[a]; setTimeout(done, d); } else done();
});

let pass = 0, fail = 0; const failures = [];
const ok = (c, n) => { c ? pass++ : (fail++, failures.push(n)); console.log((c ? "  ok   " : "  GAGAL ") + n); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r));
  const base = "http://127.0.0.1:" + server.address().port;
  const get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const errors = [];
  async function open(role, vp) {
    await get("/__role?r=" + role); await get("/__reset");
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 }, acceptDownloads: true });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const pgx = await ctx.newPage();
    pgx.on("pageerror", e => errors.push(e.message));
    pgx.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(m.text()); });
    await pgx.goto(base + "/app#/histori_bank");
    await pgx.waitForSelector("#pg .hd", { timeout: 5000 });
    return pgx;
  }
  const hist = async () => (await get("/__log")).filter(x => x.startsWith("reports/bank-history"));
  let p = await open("Owner");

  console.log("Tampilan awal");
  await p.waitForSelector("#fb");
  const opts = await p.$$eval("#fb option", o => o.map(x => x.textContent));
  ok(opts.length === 3 && /BCA/.test(opts[1]) && /Kas Kecil/.test(opts[2]), "pilihan rekening: BCA dan Kas Kecil (rekening nonaktif tidak tampil)");
  ok(/1234567/.test(opts[1]) && /Kas/.test(opts[2]), "no rekening dan penanda Kas tampil");
  ok(/4\.993\.500/.test(await p.locator(".warn.i").innerText()), "saldo semua rekening dari server tampil");
  ok(/Pilih rekening dan rentang/.test(await p.locator("#rb").innerText()), "belum memilih rekening: ada petunjuk");
  ok((await hist()).length === 0, "belum ada permintaan histori sebelum rekening dipilih");

  console.log("Histori BCA");
  await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  const h1 = await hist(), today = await p.evaluate(() => invToday());
  ok(h1.length === 1 && h1[0] === `reports/bank-history/1?dari=${today.slice(0, 8)}01&sampai=${today}`, "memanggil /reports/bank-history/1 dengan dari awal bulan dan sampai hari ini");
  const rows = await p.$$eval(".rtb tbody tr", t => t.map(r => [...r.children].map(c => c.textContent.trim())));
  ok(rows.length === 5, "saldo awal + 3 mutasi + saldo akhir");
  ok(rows[1][1] === "KM/2026/11/00001" && rows[1][2] === "Penerimaan Kas/Bank" && rows[1][4] === "5.000.000" && rows[1][5] === "-" && rows[1][6] === "5.000.000", "baris penerimaan: masuk 5.000.000, keluar -, saldo berjalan");
  ok(rows[3][2] === "Transfer Bank" && rows[3][4] === "-" && rows[3][5] === "1.006.500" && rows[3][6] === "1.993.500", "baris transfer: keluar 1.006.500 (termasuk biaya admin), saldo 1.993.500");
  ok(rows[0][1] === "0" && rows[4][1] === "1.993.500", "saldo awal 0 dan saldo akhir 1.993.500 dari server");
  ok((await p.locator(".rtb").innerHTML()).includes("&lt;b&gt;ke kas&lt;/b&gt;"), "memo di-escape (tidak dirender sebagai HTML)");
  ok(/3 mutasi/.test(await p.locator(".ft").innerText()), "ringkasan jumlah mutasi");

  console.log("Bentuk baris alternatif (satu angka bertanda, kolom keterangan)");
  await p.selectOption("#fb", "2"); await p.waitForFunction(() => /Kas Kecil/.test(document.querySelector("#rb").innerText) && document.querySelectorAll(".rtb tbody tr").length === 4);
  const r2 = await p.$$eval(".rtb tbody tr", t => t.map(r => [...r.children].map(c => c.textContent.trim())));
  ok(r2[1][3] === "dari BCA" && r2[1][4] === "1.000.000" && r2[1][5] === "-", "nominal positif tampil sebagai masuk, keterangan terbaca");
  ok(r2[2][4] === "-" && r2[2][5] === "50.000" && r2[2][6] === "1.200.000", "nominal negatif tampil sebagai keluar");

  console.log("Filter tanggal");
  await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  await get("/__reset");
  await p.fill("#fd", "2026-11-01"); await p.dispatchEvent("#fd", "change"); await p.waitForSelector(".rtb");
  ok((await hist()).some(x => x.includes("dari=2026-11-01")), "ubah tanggal memuat ulang dengan rentang baru");
  await get("/__reset");
  await p.fill("#fs", "2026-10-01"); await p.dispatchEvent("#fs", "change"); await p.waitForSelector(".warn.e");
  ok(/tidak boleh lebih awal/.test(await p.locator(".warn.e").innerText()) && (await hist()).length === 0, "tanggal akhir sebelum awal ditolak di layar tanpa memanggil server");
  await p.fill("#fs", today); await p.dispatchEvent("#fs", "change"); await p.waitForSelector(".rtb");

  console.log("Galat dan balapan");
  await get("/__fail?p=" + encodeURIComponent("reports/bank-history/1") + "&code=403&msg=x");
  await p.selectOption("#fb", ""); await p.selectOption("#fb", "1"); await p.waitForSelector(".warn.e");
  ok(/tidak punya hak/.test(await p.locator(".warn.e").innerText()), "403 menampilkan pesan hak akses");
  await p.click("#rt"); await p.waitForSelector(".rtb");
  ok(true, "Coba lagi memuat ulang dan berhasil");
  await get("/__reset");
  await get("/__delay?p=" + encodeURIComponent("reports/bank-history/1") + "&ms=600");
  await p.selectOption("#fb", "2");   // jawaban lambat rekening 1 sudah tidak relevan
  await p.waitForFunction(() => /Kas Kecil/.test(document.querySelector("#rb").innerText));
  await sleep(800);
  ok(/Kas Kecil/.test(await p.locator("#rb").innerText()), "jawaban lambat dari pilihan lama tidak menimpa pilihan baru");
  await p.evaluate(() => { const s = SCREENS.histori_bank.last; s.B.list.push({ id: 5, nama_bank: "Kosong", is_aktif: true }); });
  await p.evaluate(() => { document.querySelector("#fb").insertAdjacentHTML("beforeend", '<option value="5">Kosong</option>'); });
  await p.selectOption("#fb", "5"); await p.waitForFunction(() => /Tidak ada mutasi/.test(document.querySelector("#rb").innerText));
  ok(true, "tanpa mutasi: pesan kosong");
  await p.evaluate(() => { document.querySelector("#fb").insertAdjacentHTML("beforeend", '<option value="77">Tak ada</option>'); });
  await p.selectOption("#fb", "77"); await p.waitForSelector(".warn.e");
  ok(/tidak ditemukan/.test(await p.locator(".warn.e").innerText()), "404 menampilkan rekening tidak ditemukan");

  console.log("Ekspor CSV");
  await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  const [dl] = await Promise.all([p.waitForEvent("download"), p.click("[data-x]")]);
  const csv = fs.readFileSync(await dl.path(), "utf8");
  ok(/Saldo awal/.test(csv) && /KM\/2026\/11\/00001/.test(csv) && /1993500/.test(csv), "CSV memuat saldo awal, nomor dokumen, dan saldo akhir");
  ok(await p.locator("[data-p]").count() === 1, "tombol Cetak ada untuk yang berhak");

  console.log("Hak akses");
  p = await open("Kasir"); await sleep(300);
  ok(await p.locator("#fb").count() === 0 && (await hist()).length === 0, "Kasir: layar ditolak, tidak ada permintaan data");
  p = await open("TanpaRek"); await p.waitForSelector("#fb");
  ok(await p.locator("#fb").isDisabled() && /tidak bisa dimuat/.test(await p.locator(".warn").first().innerText()), "tanpa hak rekening: pilihan dinonaktifkan dengan penjelasan");

  console.log("Responsif");
  p = await open("Owner", { width: 390, height: 800 }); await p.waitForSelector("#fb"); await p.selectOption("#fb", "1"); await p.waitForSelector(".rtb");
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2), "ponsel: halaman tidak melebar");

  await browser.close(); server.close();
  console.log("\nGalat konsol/halaman: " + (errors.length ? "\n" + errors.join("\n") : "tidak ada"));
  ok(errors.length === 0, "tidak ada galat JavaScript");
  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); if (fail) { console.log("Gagal:\n - " + failures.join("\n - ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
