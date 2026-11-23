/* Uji Proses Akhir Bulan (langkah 4g) di Chromium sungguhan dengan server tiruan yang meniru aturan checklist backend:
   urutan periode, draf (peringatan), penyusutan tertunda (gagal), konfirmasi (409), blokir (422), tutup tahun, buka kembali.
   Jalankan:  node tests/js/closing.e2e.cjs <folder-proyek-laravel> [folder-screenshot] */
const http = require("http"), fs = require("fs"), path = require("path");
const { chromium } = require("playwright");
const ROOT = path.resolve(process.argv[2] || "."), OUT = process.argv[3] ? path.resolve(process.argv[3]) : null;
if (OUT) fs.mkdirSync(OUT, { recursive: true });

/* ---------- keadaan server tiruan ---------- */
let ST, ROLE = "Owner", LOG = [], DELAY = {}, ONESHOT = {};
const fresh = (closedUpTo = 9, years = true) => ({
  years, yearStatus: "open", draft: 3, dep: true,
  periods: Array.from({ length: 12 }, (_, i) => ({ id: i + 1, bulan: i + 1, status: i + 1 <= closedUpTo ? "closed" : "open" })),
  logs: [],
});
const pad = n => String(n).padStart(2, "0");
const per = p => ({ id: p.id, bulan: p.bulan, mulai: `2026-${pad(p.bulan)}-01`, selesai: `2026-${pad(p.bulan)}-28`, status: p.status });
const item = (kode, label, status, pesan, detail) => ({ kode, label, status, pesan, ...(detail ? { detail } : {}) });
function check(p) {
  const earlier = ST.periods.filter(x => x.bulan < p.bulan && x.status === "open");
  const items = [
    earlier.length ? item("urutan", "Periode sebelumnya sudah ditutup", "failed", "Tutup berurutan: masih ada periode sebelumnya yang terbuka.", { periode_terbuka: earlier.map(x => pad(x.bulan) + "/2026") })
      : item("urutan", "Periode sebelumnya sudah ditutup", "ok", "Semua periode sebelumnya sudah dikunci."),
    p.bulan === 10 && ST.draft > 0 ? item("draft", "Dokumen Draft", "warning", `Ada ${ST.draft} dokumen belum diposting di periode ini.`, { total: ST.draft, per_jenis: [{ doc_type: "sales_invoice", label: "Faktur Penjualan", jumlah: ST.draft }] })
      : item("draft", "Dokumen Draft", "ok", "Tidak ada dokumen Draft."),
    p.bulan === 10 && ST.dep ? item("penyusutan_aset", "Penyusutan aset tetap", "failed", "2 aset belum disusutkan untuk periode ini.", { jumlah: 2 }) : item("penyusutan_aset", "Penyusutan aset tetap", "ok", "Penyusutan sudah dijalankan."),
    item("transaksi_berulang", "Transaksi berulang", "na", "Modul transaksi berulang belum tersedia."),
  ];
  const s = items.map(x => x.status), overall = s.includes("failed") ? "failed" : s.includes("warning") ? "warning" : "passed";
  return { periode: per(p), status: overall, items, bisa_ditutup: overall !== "failed", butuh_konfirmasi: overall === "warning" };
}
const PERMS = {
  Owner: [["proses_akhir_bulan", "view"], ["proses_akhir_bulan", "create"], ["khusus", "tutup_periode"], ["khusus", "buka_kunci_periode"], ["aset_tetap", "view"], ["dashboard", "view"]],
  Viewer: [["proses_akhir_bulan", "view"], ["dashboard", "view"]],                                         // hanya lihat
  Akuntan: [["proses_akhir_bulan", "view"], ["khusus", "tutup_periode"], ["dashboard", "view"]],           // tanpa hak aset_tetap, tanpa buka kunci
};
const MIME = { ".js": "text/javascript", ".css": "text/css" };
const server = http.createServer((req, res) => {
  const u = new URL(req.url, "http://x"), p = u.pathname, q = u.searchParams;
  const json = (o, code = 200) => { res.writeHead(code, { "Content-Type": "application/json" }); res.end(JSON.stringify(o)); };
  if (p === "/__setup") { ROLE = q.get("r"); ST = fresh(+(q.get("upto") || 9), q.get("years") !== "0"); LOG = []; DELAY = {}; ONESHOT = {}; return json({}); }
  if (p === "/__log") return json(LOG);
  if (p === "/__delay") { DELAY[q.get("p")] = +q.get("ms"); return json({}); }
  if (p === "/__oneshot409") { ONESHOT.c409 = true; return json({}); }
  if (p === "/app") { res.writeHead(200, { "Content-Type": "text/html" }); return res.end(fs.readFileSync(path.join(ROOT, "resources/views/kasira/app.blade.php"), "utf8").replace(/\{\{ asset\('([^']+)'\) \}\}\?v=\{\{[^}]*\}\}/g, "/$1?v=1")); }
  if (p.startsWith("/kasira/")) { const f = path.join(ROOT, "public", p); if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); } res.writeHead(200, { "Content-Type": MIME[path.extname(f)] || "text/plain" }); return res.end(fs.readFileSync(f)); }
  if (p === "/sanctum/csrf-cookie") { res.writeHead(204); return res.end(); }
  if (!p.startsWith("/api/v1/")) { res.writeHead(404); return res.end(); }
  const a = p.slice(8); let raw = "";
  req.on("data", c => raw += c); req.on("end", () => {
    const body = raw ? JSON.parse(raw) : {};
    if (!/^(auth|session|company|dashboard)/.test(a)) LOG.push(req.method + " " + a + (req.method === "POST" ? " " + JSON.stringify(body) : ""));
    const done = () => {
      let m;
      if (a === "auth/me") return json({ data: { id: 1, name: "Budi Santoso", email: "b@x.id", companies: [{ public_id: "co1", nama: "PT Contoh Abadi", role: ROLE }] } });
      if (a === "session/company") return json({ data: {} });
      if (a === "company") return json({ data: { nama: "PT Contoh Abadi" } });
      if (a === "company/permissions") return json({ data: PERMS[ROLE].map(([fitur, aksi]) => ({ fitur, aksi })) });
      if (a === "dashboard") return json({ data: { tanggal: "2026-11-19", widgets: {} } });
      if (a === "fiscal-years" && req.method === "GET") return json({ data: ST.years ? [{ id: 1, tahun: 2026, mulai: "2026-01-01", selesai: "2026-12-31", status: ST.yearStatus, periode: ST.periods.map(per) }] : [] });
      if (a === "fiscal-years" && req.method === "POST") { if (ST.years) return json({ message: "Tahun buku sudah ada.", code: "fiscal_year_invalid" }, 422); ST.years = true; return json({ data: { id: 1, tahun: body.tahun } }, 201); }
      if ((m = a.match(/^periods\/(\d+)\/close-check$/))) return json({ data: check(ST.periods[m[1] - 1]) });
      if ((m = a.match(/^periods\/(\d+)\/close-logs$/))) return json({ data: ST.logs.filter(l => l.pid === +m[1]).map(l => ({ id: 1, status: l.status, dijalankan_oleh: "Budi Santoso", waktu: "2026-11-19 10:00:00", hasil: {} })) });
      if ((m = a.match(/^periods\/(\d+)\/depreciation-preview$/))) return ROLE === "Akuntan" ? json({ message: "Tidak punya hak." }, 403) : json({ data: { period_id: +m[1], jumlah_aset: ST.dep ? 2 : 0, total: ST.dep ? "1500000.0000" : "0", rincian: [] } });
      if ((m = a.match(/^periods\/(\d+)\/depreciation$/))) { ST.dep = false; return json({ data: { jumlah_aset: 2 } }, 201); }
      if ((m = a.match(/^periods\/(\d+)\/close$/))) {
        const pr = ST.periods[m[1] - 1], hasil = check(pr);
        if (!hasil.bisa_ditutup) { ST.logs.push({ pid: pr.id, status: "failed" }); return json({ message: "Penutupan ditolak: ada pemeriksaan yang gagal. Perbaiki lalu coba lagi.", code: "close_blocked", hasil }, 422); }
        if ((hasil.butuh_konfirmasi && !body.konfirmasi) || ONESHOT.c409) { delete ONESHOT.c409; ST.logs.push({ pid: pr.id, status: "warning" }); return json({ message: "Ada peringatan pada checklist. Kirim konfirmasi = true bila tetap ingin menutup.", code: "confirm_required", hasil: { ...hasil, status: "warning", butuh_konfirmasi: true } }, 409); }
        pr.status = "closed"; ST.logs.push({ pid: pr.id, status: "closed" }); return json({ data: { id: pr.id, status: "closed", hasil } });
      }
      if ((m = a.match(/^periods\/(\d+)\/reopen$/))) { ST.periods[m[1] - 1].status = "open"; return json({ data: { id: +m[1], status: "open" } }); }
      if (a === "fiscal-years/1/close-preview") { const c = check(ST.periods[11]); return json({ data: { ...c, tahun: 2026, status_tahun: ST.yearStatus, penutup: { jumlah_akun: 5, laba_bersih: "-250000.0000", jumlah_baris_jurnal: 6 } } }); }
      if (a === "fiscal-years/1/close") { ST.yearStatus = "closed"; ST.periods.forEach(x => x.status = "closed"); return json({ data: { tahun: 2026, jurnal_penutup: { id: 9 }, hasil: {}, tahun_berikutnya_dibuat: true } }); }
      if (a === "fiscal-years/1/reopen") { ST.yearStatus = "open"; ST.periods[11].status = "open"; return json({ data: { tahun: 2026, jurnal_dibalik: 1 } }); }
      return json({ message: "tidak ada: " + a }, 404);
    };
    const d = DELAY[a]; if (d) { delete DELAY[a]; setTimeout(done, d); } else done();
  });
});

let pass = 0, fail = 0; const failures = [];
const ok = (c, n) => { c ? pass++ : (fail++, failures.push(n)); console.log((c ? "  ok   " : "  GAGAL ") + n); };
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  await new Promise(r => server.listen(0, "127.0.0.1", r));
  const base = "http://127.0.0.1:" + server.address().port, get = async u => (await fetch(base + u)).json();
  const browser = await chromium.launch(), errors = [];
  async function open(role, opt = "") {
    await get("/__setup?r=" + role + opt);
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await ctx.route(u => !u.href.startsWith(base), r => r.abort());
    const p = await ctx.newPage();
    p.on("pageerror", e => errors.push(e.message));
    p.on("console", m => { if (m.type() === "error" && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(m.text()); });
    await p.goto(base + "/app#/proses_akhir_bulan"); await p.waitForSelector("#pg .hd", { timeout: 5000 });
    return p;
  }
  const log = () => get("/__log"), has = async s => (await log()).some(x => x.includes(s));
  const txt = (p, s) => p.locator(s).innerText();
  const next = async p => { await p.click("#cnx"); };
  const shot = async (p, n) => { if (OUT) await p.screenshot({ path: path.join(OUT, n + ".png") }); };
  const confirmDlg = async (p, label) => { await p.waitForSelector("#ov.on #ok"); await p.click("#ov.on #ok"); await p.waitForSelector("#ov:not(.on)", { state: "attached" }); };

  /* ===== Owner: alur Oktober 2026 ===== */
  console.log("Langkah 1 Periksa");
  let p = await open("Owner"); await p.waitForSelector("#cw .chk");
  ok((await p.inputValue("#cp")) === "10", "periode default = periode terbuka paling awal (Okt 2026)");
  ok((await p.locator("#cp option").count()) === 12 && (await p.locator("#cp option").nth(0).innerText()).includes("dikunci"), "12 periode, status dikunci/terbuka tampil");
  ok((await log()).includes("GET periods/10/close-check") && (await p.locator("#cw .chk").count()) === 4, "meminta close-check periode 10, 4 item");
  const t0 = await txt(p, "#cw");
  ok(t0.includes("Gagal, tidak bisa ditutup") && t0.includes("Faktur Penjualan: 3") && t0.includes("Modul transaksi berulang belum tersedia"), "status keseluruhan gagal, rincian draf, item tak tersedia");
  ok((await p.locator("#cw .chk b.er").count()) === 1 && (await p.locator("#cw .chk b.wn").count()) === 1 && (await p.locator("#cw .chk b.ok").count()) === 1 && (await p.locator("#cw .chk b.gr").count()) === 1, "ikon item: gagal, peringatan, ok, tak tersedia");
  ok(await p.locator("#cbk").isDisabled(), "Kembali nonaktif di langkah pertama");
  await shot(p, "periksa");

  console.log("Langkah 2 Proses otomatis");
  await next(p); await p.waitForSelector("#cdep");
  ok((await txt(p, "#cw")).includes("2 aset") && (await txt(p, "#cw")).includes("1.500.000"), "pratinjau penyusutan: 2 aset, Rp 1.500.000");
  await p.click("#cdep"); await confirmDlg(p);
  await p.waitForSelector("#cw .chk b.ok");
  ok(await has("POST periods/10/depreciation"), "menjalankan penyusutan lewat POST");
  ok((await txt(p, "#cw")).includes("Tidak ada penyusutan"), "setelah dijalankan: tidak ada penyusutan tersisa");

  console.log("Langkah 3 Tinjau");
  await next(p); await p.waitForFunction(() => document.querySelector("#cw")?.innerText.includes("Ada peringatan"));
  const t2 = await txt(p, "#cw");
  ok(t2.includes("Ada peringatan") && t2.includes("Riwayat penutupan") && t2.includes("Belum ada riwayat"), "checklist diperbarui dari server: hanya peringatan; riwayat kosong");
  ok((await p.locator("#cw .chk b.er").count()) === 0, "item penyusutan tidak lagi gagal");

  console.log("Langkah 4 Kunci periode");
  await next(p); await p.waitForSelector("#clk");
  ok(await p.locator("#clk").isDisabled() && (await p.locator("#cnx").isHidden()), "tombol kunci nonaktif sampai peringatan dikonfirmasi; Lanjut tersembunyi");
  ok((await txt(p, "#cw")).includes("final"), "peringatan langkah final");
  await p.check("#ck"); ok(!(await p.locator("#clk").isDisabled()), "centang konfirmasi mengaktifkan tombol");
  await shot(p, "kunci");
  await p.click("#clk"); await confirmDlg(p);
  await p.waitForSelector("#cro");
  ok((await log()).some(x => x === 'POST periods/10/close {"konfirmasi":true}'), "POST close dengan konfirmasi true");
  ok((await txt(p, "#cw")).includes("sudah dikunci") && (await p.locator("#cp option:checked").innerText()).includes("dikunci"), "periode tampil dikunci, tombol buka kembali ada");

  console.log("Buka kembali");
  await p.click("#cro"); await p.waitForSelector("#cr");
  ok(await p.locator("#ov #ok").isDisabled(), "alasan wajib: tombol nonaktif saat kosong");
  await p.fill("#cr", "Salah input faktur"); await p.click("#ov #ok"); await p.waitForSelector("#ov:not(.on)", { state: "attached" });
  ok((await log()).some(x => x === 'POST periods/10/reopen {"alasan":"Salah input faktur"}'), "POST reopen membawa alasan");
  await p.waitForFunction(() => document.querySelector("#cw")?.innerText.includes("Terbuka") && document.querySelector("#cw .chk"));
  ok((await p.locator("#cw .bd").first().innerText()) === "Terbuka" && (await p.locator("#cbk").isDisabled()), "periode kembali terbuka dan layar kembali ke langkah Periksa");
  await next(p); await next(p); await next(p); await p.waitForSelector("#clk");

  console.log("Konfirmasi 409 dari server");
  await get("/__oneshot409"); await p.check("#ck"); await p.click("#clk"); await p.waitForSelector("#ov.on #ok"); await p.click("#ov.on #ok");
  await p.waitForSelector("#ov .warn.e");
  ok((await txt(p, "#ov")).includes("Kirim konfirmasi"), "galat 409 ditampilkan di dialog");
  await p.click("#ov #x");
  ok((await txt(p, "#cw")).includes("Kirim konfirmasi") && !(await p.locator("#ck").isChecked()), "layar menampilkan pesan server dan mereset centang");
  await p.context().close();

  /* ===== Diblokir: periode 11 saat 10 masih terbuka ===== */
  console.log("Blokir urutan");
  p = await open("Owner"); await p.waitForSelector("#cw .chk");
  await p.selectOption("#cp", "11"); await p.waitForFunction(() => document.querySelector("#cw")?.innerText.includes("Periode terbuka: 10/2026"));
  await next(p); await next(p); await next(p); await p.waitForSelector("#clk");
  ok(await p.locator("#clk").isDisabled() && (await txt(p, "#cw")).includes("diblokir server"), "periode 11: tombol nonaktif dan pesan blokir");
  ok(!(await p.locator("#ck").count()), "tidak ada kotak konfirmasi saat diblokir");
  await p.context().close();

  /* ===== Tutup Tahun Buku (periode 12) ===== */
  console.log("Tutup Tahun Buku");
  p = await open("Owner", "&upto=11"); await p.waitForSelector("#cw .chk");
  ok((await p.inputValue("#cp")) === "12" && (await log()).includes("GET fiscal-years/1/close-preview"), "periode 12 memakai close-preview tahun buku");
  await next(p); await next(p); await p.waitForSelector("#cw .rsum");
  ok(/Rugi bersih tahun 2026/.test(await txt(p, "#cw")) && (await txt(p, "#cw")).includes("250.000"), "ringkasan penutup: rugi bersih Rp 250.000");
  await next(p); await p.waitForSelector("#clk");
  ok((await p.locator("#clk").innerText()) === "Tutup Tahun Buku 2026" && !(await p.locator("#clk").isDisabled()), "tombol Tutup Tahun Buku aktif (tanpa peringatan)");
  await p.click("#clk"); await confirmDlg(p); await p.waitForSelector("#cro");
  ok((await log()).some(x => x === 'POST fiscal-years/1/close {"konfirmasi":false}'), "POST close tahun buku");
  await p.click("#cro"); await p.fill("#cr", "Koreksi"); await p.click("#ov #ok"); await p.waitForSelector("#ov:not(.on)", { state: "attached" }); await p.waitForFunction(() => document.querySelector("#cw .bd")?.innerText === "Terbuka");
  ok((await log()).some(x => x === 'POST fiscal-years/1/reopen {"alasan":"Koreksi"}'), "buka kembali tahun buku lewat endpoint tahun");
  await p.context().close();

  /* ===== Peran tanpa hak tutup / buka / aset ===== */
  console.log("Peran Viewer");
  p = await open("Viewer", "&upto=9"); await p.waitForSelector("#cw .chk");
  ok(!(await p.locator("#cb").count()), "tanpa hak create: tidak ada form Buat tahun buku");
  await next(p); await p.waitForFunction(() => document.querySelector("#cw .chk, #cw .warn"));
  ok((await p.locator("#cdep").isDisabled()) && (await txt(p, "#cw")).includes("Perlu hak Tutup Periode"), "penyusutan nonaktif tanpa hak tutup periode");
  await next(p); await next(p); await p.waitForSelector("#clk");
  ok(await p.locator("#clk").isDisabled() && (await txt(p, "#cw")).includes("Perlu hak Tutup Periode"), "kunci nonaktif tanpa hak tutup periode");
  await p.context().close();

  console.log("Peran Akuntan (tanpa Aset Tetap, tanpa buka kunci)");
  p = await open("Akuntan", "&upto=9"); await p.waitForSelector("#cw .chk");
  await next(p); await p.waitForFunction(() => document.querySelector("#cw .warn"));
  ok((await txt(p, "#cw")).includes("tidak bisa dimuat"), "pratinjau penyusutan 403 ditampilkan sebagai pesan, bukan galat");
  await p.selectOption("#cp", "9"); await p.waitForFunction(() => document.querySelector("#cw")?.innerText.includes("Dikunci"));
  await next(p); await next(p); await next(p); await p.waitForSelector("#cw .chk b.ok");
  ok(!(await p.locator("#cro").count()) && (await txt(p, "#cw")).includes("Buka Kunci Periode"), "periode dikunci tanpa hak buka kunci: tombol diganti keterangan");
  await p.context().close();

  /* ===== Belum ada tahun buku ===== */
  console.log("Tanpa tahun buku");
  p = await open("Owner", "&years=0"); await p.waitForSelector("#cy");
  ok((await txt(p, "#pg")).includes("Belum ada tahun buku") && (await p.locator("#cp").isDisabled()), "keadaan kosong dengan form buat tahun buku");
  await p.fill("#cy", "abc").catch(() => {}); await p.fill("#cy", "2026"); await p.click("#cb"); await p.waitForSelector("#cw .chk");
  ok((await log()).some(x => x === 'POST fiscal-years {"tahun":2026}') && (await p.locator("#cp option").count()) === 12, "buat tahun buku lalu 12 periode muncul");
  await p.context().close();

  /* ===== Respons lama diabaikan ===== */
  console.log("Balapan");
  p = await open("Owner"); await p.waitForSelector("#cw .chk");
  await get("/__delay?p=periods/11/close-check&ms=600");
  await p.selectOption("#cp", "11"); await sleep(50); await p.selectOption("#cp", "10"); await sleep(1000);
  ok((await p.inputValue("#cp")) === "10" && !(await txt(p, "#cw")).includes("Periode terbuka: 10/2026"), "respons lambat periode 11 tidak menimpa periode 10");
  await shot(p, "balapan");
  await p.context().close();

  ok(errors.length === 0, "tanpa galat JS/konsol" + (errors.length ? ": " + errors.slice(0, 3).join(" | ") : ""));
  await browser.close(); server.close();
  console.log(`\n${pass} lulus, ${fail} gagal`);
  if (fail) { console.log("Gagal:\n- " + failures.join("\n- ")); process.exit(1); }
})().catch(e => { console.error(e); process.exit(1); });
