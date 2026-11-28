/* Langkah 4h: Rekening Koran (pola W, wizard Pilih berkas / Petakan kolom / Tinjau / Simpan) dan daftar rekening koran.
   Endpoint (semua { data }): GET /bank-accounts (daftar rekening), GET /bank-statements (daftar, ?before_id=&limit=), GET /bank-statements/{id},
   POST /bank-statements (simpan), DELETE /bank-statements/{id}.
   Berkas CSV dibaca dan dipetakan di peramban; server hanya menerima baris terstruktur (tanggal Y-m-d, debit, kredit). OFX dan MT940 belum didukung.
   Konvensi baris: kredit = uang masuk, debit = uang keluar (sudut pandang bank). Syarat simpan (juga dicek server): saldo awal + kredit - debit = saldo akhir.
   Angka dihitung dengan BigInt berskala 4 desimal (bukan float) agar penjumlahan persis. Hak: rekening_koran view / create / delete.
   Dimuat setelah closing.js (memakai RTOK, rErr, rAmt, rNum, rTgl, invToday). */

/* ---------- pembaca CSV dan pengurai nilai (murni, dipakai juga oleh pengujian) ---------- */
const BKS = 10000n;   // skala 4 desimal
const BK_FTGL = [["d/m/Y", "dd/mm/yyyy"], ["Y-m-d", "yyyy-mm-dd"], ["d-m-Y", "dd-mm-yyyy"], ["m/d/Y", "mm/dd/yyyy"], ["d.m.Y", "dd.mm.yyyy"]];
const BK_FANG = [["id", "1.234.567,89"], ["en", "1,234,567.89"]];

function bkDelim(text) {
  const line = (text.split(/\r?\n/).find(l => l.trim()) || "");
  let best = ",", n = -1;
  for (const d of [";", ",", "\t", "|"]) {
    let q = false, c = 0;
    for (const ch of line) { if (ch === '"') q = !q; else if (ch === d && !q) c++; }
    if (c > n) { n = c; best = d; }
  }
  return best;
}
function bkCsv(text, delim) {
  text = text.replace(/^\uFEFF/, "");
  const out = []; let row = [], f = "", q = false;
  for (let i = 0; i < text.length; i++) {
    const ch = text[i];
    if (q) {
      if (ch === '"') { if (text[i + 1] === '"') { f += '"'; i++; } else q = false; } else f += ch;
    } else if (ch === '"') q = true;
    else if (ch === delim) { row.push(f); f = ""; }
    else if (ch === "\n" || ch === "\r") { if (ch === "\r" && text[i + 1] === "\n") i++; row.push(f); out.push(row); row = []; f = ""; }
    else f += ch;
  }
  if (f !== "" || row.length) { row.push(f); out.push(row); }
  return out.filter(r => r.some(c => c.trim() !== ""));
}
/* tanggal -> "YYYY-MM-DD" atau null. Tahun wajib 4 digit; tanggal harus nyata (31 Feb ditolak). */
function bkTgl(s, fmt) {
  s = String(s || "").trim();
  const sep = fmt.replace(/[dmY]/g, "")[0], parts = s.split(sep), order = fmt.split(sep);
  if (parts.length !== 3 || !parts.every(p => /^\d+$/.test(p))) return null;
  const v = {}; order.forEach((k, i) => { v[k] = +parts[i]; });
  if (String(parts[order.indexOf("Y")]).length !== 4) return null;
  const dt = new Date(Date.UTC(v.Y, v.m - 1, v.d));
  if (dt.getUTCFullYear() !== v.Y || dt.getUTCMonth() !== v.m - 1 || dt.getUTCDate() !== v.d) return null;
  return `${String(v.Y).padStart(4, "0")}-${String(v.m).padStart(2, "0")}-${String(v.d).padStart(2, "0")}`;
}
/* angka -> BigInt berskala 4 desimal; kosong = 0n; tidak valid = null. Mendukung minus, (kurung), minus di belakang, awalan Rp. */
function bkAng(s, fmt) {
  s = String(s == null ? "" : s).replace(/[\s\u00a0]/g, "").replace(/^rp\.?/i, "");
  if (s === "") return 0n;
  let neg = false;
  if (/^\(.*\)$/.test(s)) { neg = true; s = s.slice(1, -1); }
  if (s.startsWith("-")) { neg = !neg; s = s.slice(1); } else if (s.endsWith("-")) { neg = !neg; s = s.slice(0, -1); }
  /* Pengelompokan ribuan harus tepat 3 digit: "1.5" pada format Indonesia ditolak (bukan dibaca 15), supaya salah pilih format ketahuan. */
  const [th, dc] = fmt === "id" ? [".", ","] : [",", "."], esc_ = c => "\\" + c;
  const re = new RegExp(`^(\\d+|\\d{1,3}(?:${esc_(th)}\\d{3})+)(?:${esc_(dc)}(\\d{1,4}))?$`), m = s.match(re);
  if (!m) return null;
  const v = BigInt(m[1].split(th).join("")) * BKS + BigInt((m[2] || "").padEnd(4, "0") || "0");
  return neg ? -v : v;
}
const bkStr = b => { const n = b < 0n ? -b : b, s = String(n / BKS) + "." + String(n % BKS).padStart(4, "0"); return (b < 0n ? "-" : "") + s; };
/* tampil dengan sen bila ada (jangan dibulatkan: selisih 50 sen harus kelihatan) */
const bkRp = b => { const n = Number(b) / 10000, cents = b % BKS !== 0n; return Math.abs(n).toLocaleString("id-ID", { minimumFractionDigits: cents ? 2 : 0, maximumFractionDigits: 2 }).replace(/^/, n < 0 ? "-" : ""); };
const bkSv = v => bkRp(bkAng(String(v), "en") || 0n);   // dari string desimal server ("1234.5600")
/* tebak pemetaan kolom dari baris judul */
function bkGuess(head) {
  const find = re => head.findIndex(h => re.test(String(h).toLowerCase()));
  const dk = { tgl: find(/tanggal|tgl|date/), desk: find(/deskripsi|keterangan|uraian|description|remark|narasi/), deb: find(/debit|keluar|withdraw|db\b/), kre: find(/kredit|masuk|credit|deposit|cr\b/), jml: find(/jumlah|amount|mutasi|nominal/) };
  return dk;
}
/* baris CSV -> baris koran terstruktur + galat per baris */
function bkBuild(rows, c) {
  const src = rows.slice(c.skipTop, Math.max(c.skipTop, rows.length - c.skipBottom)), lines = [], errors = [];
  src.forEach((r, i) => {
    const no = c.skipTop + i + 1, cell = k => (k >= 0 ? (r[k] || "") : "");
    if (r.every(x => String(x).trim() === "")) return;
    const tgl = bkTgl(cell(c.cTgl), c.fTgl);
    if (!tgl) return errors.push({ row: no, msg: `tanggal "${cell(c.cTgl)}" tidak sesuai format ${(BK_FTGL.find(x => x[0] === c.fTgl) || [, c.fTgl])[1]}` });
    let debit = 0n, kredit = 0n;
    if (c.mode === "jml") {
      const v = bkAng(cell(c.cJml), c.fAng);
      if (v === null) return errors.push({ row: no, msg: `jumlah "${cell(c.cJml)}" bukan angka` });
      if (v === 0n) return errors.push({ row: no, msg: "jumlah nol" });
      const masuk = c.flip ? v < 0n : v > 0n;
      if (masuk) kredit = v < 0n ? -v : v; else debit = v < 0n ? -v : v;
    } else {
      const d = bkAng(cell(c.cDebit), c.fAng), k = bkAng(cell(c.cKredit), c.fAng);
      if (d === null || k === null) return errors.push({ row: no, msg: `angka debit/kredit tidak valid ("${cell(c.cDebit)}" / "${cell(c.cKredit)}")` });
      if ((d > 0n) === (k > 0n)) return errors.push({ row: no, msg: d > 0n ? "debit dan kredit terisi bersamaan" : "debit dan kredit sama-sama kosong" });
      if (d < 0n || k < 0n) return errors.push({ row: no, msg: "debit/kredit tidak boleh negatif; pakai mode satu kolom jumlah" });
      debit = d; kredit = k;
    }
    lines.push({ no, tanggal: tgl, deskripsi: cell(c.cDesk).trim().slice(0, 500), debit, kredit });
  });
  return { lines, errors };
}

const BK_STAT = { berjalan: ["wn", "Rekonsiliasi berjalan"], dibuka_kembali: ["wn", "Rekonsiliasi dibuka kembali"], selesai: ["ok", "Rekonsiliasi selesai"] };

SCREENS["rekening_koran"] = function (f, m, j) {
  const tok = ++RTOK.n, alive = () => tok === RTOK.n && cur && cur[0] === m && cur[1] === j;
  const STEPS = (f.j || "Pilih berkas/Petakan kolom/Tinjau/Simpan").split("/");
  const S = { rows: [], next: null, loading: false, err: null, banks: { ok: false, list: [] }, busy: false, seq: 0, wiz: null };
  SCREENS.rekening_koran.last = S;   // dipakai pengujian
  const canC = () => can("rekening_koran", "create"), canD = () => can("rekening_koran", "delete");

  /* ---------- daftar ---------- */
  async function load(more) {
    const seq = ++S.seq; S.loading = true; S.err = null; drawList();
    try {
      const r = await API.get(`/bank-statements?limit=50${more && S.next ? "&before_id=" + S.next : ""}`);
      if (!alive() || seq !== S.seq) return;
      S.rows = more ? S.rows.concat(r.data || []) : (r.data || []); S.next = r.next_before_id || null;
    } catch (e) { if (!alive() || seq !== S.seq) return; S.err = e.first ? e.first() : e.message; }
    S.loading = false; drawList();
  }
  async function loadBanks() {
    try { const r = await API.get("/bank-accounts", { silent: true }); if (!alive()) return; S.banks = { ok: true, list: ((r.data && r.data.rekening) || []).filter(b => !b.is_kas && b.is_aktif) }; }
    catch (e) { /* tanpa hak: wizard tidak bisa memilih rekening */ }
  }

  function shell(inner) {
    pg.innerHTML = head(f, m, canC() && !S.wiz ? `<button class="btn p" id="imp">Impor rekening koran</button>` : "") + `<div id="rb">${inner || ""}</div>`;
    const b = $("#imp"); if (b) b.onclick = startWiz;
  }

  function drawList() {
    if (!alive()) return;
    if (S.wiz) return;
    if (!$("#rb")) shell();
    const el = $("#rb");
    if (S.loading && !S.rows.length) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
    if (S.err) { el.innerHTML = rErr(S, "rt"); $("#rt").onclick = () => load(); return; }
    el.innerHTML = `<div class="card"><div class="tw"><table class="rtb"><thead><tr><th>Rekening</th><th>Periode</th><th class="num">Saldo awal</th><th class="num">Saldo akhir</th><th class="num">Baris</th><th>Status</th><th class="noprint"></th></tr></thead><tbody>
      ${S.rows.map((r, i) => { const st = BK_STAT[r.rekonsiliasi_status];
        return `<tr data-i="${i}"><td><b>${esc(r.nama_bank || "-")}</b> <small class="mut">${esc(r.no_rekening || "")}</small></td><td>${esc(rTgl(r.periode_mulai))} s/d ${esc(rTgl(r.periode_selesai))}</td><td class="num">${bkSv(r.saldo_awal)}</td><td class="num">${bkSv(r.saldo_akhir)}</td><td class="num">${esc(r.jumlah_baris)}</td>
        <td>${st ? `<span class="bd ${st[0]}">${st[1]}</span>` : `<span class="bd gr">Belum direkonsiliasi</span>`} <small class="mut">${r.sumber === "impor" ? "impor" : "manual"}</small></td>
        <td class="noprint"><a class="lk" data-a="v">Lihat</a>${canD() && !r.rekonsiliasi_id ? ` · <a class="lk" data-a="d">Hapus</a>` : ""}</td></tr>`; }).join("")}</tbody></table></div>
      ${!S.rows.length ? `<div class="empty">Belum ada rekening koran.${canC() ? " Klik Impor rekening koran untuk memulai." : ""}</div>` : ""}
      <div class="ft"><span>${S.rows.length} rekening koran${S.next ? "" : " (semua)"}</span>${S.next ? `<a class="lk noprint" id="more">${S.loading ? "Memuat…" : "Muat lainnya"}</a>` : "<span></span>"}</div></div>`;
    const mo = $("#more"); if (mo) mo.onclick = () => { if (!S.loading) load(true); };
    el.querySelectorAll("a[data-a]").forEach(a => { a.onclick = () => { const r = S.rows[+a.closest("tr").dataset.i]; a.dataset.a === "v" ? view(r) : del(r); }; });
  }

  async function view(r) {
    dlg(`<h3>${esc(r.nama_bank)}: ${esc(rTgl(r.periode_mulai))} s/d ${esc(rTgl(r.periode_selesai))}</h3><div id="vb"><div class="empty">Memuat…</div></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Tutup</button></div>`);
    $("#x").onclick = cl;
    try {
      const d = (await API.get(`/bank-statements/${r.id}`)).data;
      if (!$("#vb")) return;
      $("#vb").innerHTML = `<p class="mut" style="margin:0 0 8px">Saldo awal Rp ${bkSv(d.saldo_awal)} · saldo akhir Rp ${bkSv(d.saldo_akhir)} · ${esc(d.baris.length)} baris</p><div class="tw" style="max-height:50vh;overflow:auto"><table class="rtb"><thead><tr><th>Tgl</th><th>Deskripsi</th><th class="num">Debit</th><th class="num">Kredit</th><th>Cocok</th></tr></thead><tbody>${d.baris.map(b =>
        `<tr><td>${esc(rTgl(b.tanggal))}</td><td>${esc(b.deskripsi || "")}</td><td class="num">${rNum(b.debit) ? bkSv(b.debit) : "-"}</td><td class="num">${rNum(b.kredit) ? bkSv(b.kredit) : "-"}</td><td>${esc({ belum: "Belum", otomatis: "Otomatis", manual: "Manual", dikecualikan: "Dikecualikan" }[b.status_cocok] || b.status_cocok)}</td></tr>`).join("")}</tbody></table></div>`;
    } catch (e) { if ($("#vb")) $("#vb").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : e.message)}</div>`; }
  }

  function del(r) {
    dlg(`<h3>Hapus rekening koran?</h3><p style="color:var(--mut);margin:0 0 8px">${esc(r.nama_bank)}, ${esc(rTgl(r.periode_mulai))} s/d ${esc(rTgl(r.periode_selesai))}, ${esc(r.jumlah_baris)} baris. Tindakan ini tidak bisa dibatalkan.</p><div id="de"></div>
      <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="okd">Hapus</button></div>`);
    $("#x").onclick = cl;
    $("#okd").onclick = async () => {
      const b = $("#okd"); if (b.disabled) return; b.disabled = true;
      try { await API.del(`/bank-statements/${r.id}`); cl(); toast("Rekening koran dihapus"); if (alive()) load(); }
      catch (e) { $("#de").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : e.message)}</div>`; b.disabled = false; }
    };
  }

  /* ---------- wizard impor ---------- */
  function startWiz() {
    S.wiz = { step: 0, bank: "", fname: "", rows: [], delim: ",", cfg: { skipTop: 1, skipBottom: 0, cTgl: -1, cDesk: -1, mode: "dk", cDebit: -1, cKredit: -1, cJml: -1, flip: false, fTgl: "d/m/Y", fAng: "id" },
      mulai: "", selesai: "", awal: "", akhir: "", msg: null };
    drawWiz();
  }
  const W = () => S.wiz;
  const colName = (k, i) => `${i + 1}. ${(W().rows[0] && W().cfg.skipTop >= 1 && String(W().rows[0][i] || "").trim()) || "Kolom " + (i + 1)}`;
  const nCols = () => W().rows.reduce((n, r) => Math.max(n, r.length), 0);
  const colSel = (id, val, optional) => `<select id="${id}">${optional ? `<option value="-1" ${val < 0 ? "selected" : ""}>(tidak ada)</option>` : `<option value="-1" ${val < 0 ? "selected" : ""} disabled>Pilih kolom…</option>`}${Array.from({ length: nCols() }, (_, i) => `<option value="${i}" ${val === i ? "selected" : ""}>${esc(colName(null, i))}</option>`).join("")}</select>`;

  const built = () => bkBuild(W().rows, W().cfg);
  function review() {
    const w = W(), b = built(), awal = bkAng(w.awal, w.cfg.fAng), akhir = bkAng(w.akhir, w.cfg.fAng);
    let d = 0n, k = 0n; b.lines.forEach(l => { d += l.debit; k += l.kredit; });
    const hitung = awal !== null && w.awal.trim() !== "" ? awal + k - d : null;
    const luar = b.lines.filter(l => (w.mulai && l.tanggal < w.mulai) || (w.selesai && l.tanggal > w.selesai)).length;
    const okPeriode = /^\d{4}-\d{2}-\d{2}$/.test(w.mulai) && /^\d{4}-\d{2}-\d{2}$/.test(w.selesai) && w.mulai <= w.selesai;
    const selisih = hitung !== null && akhir !== null && w.akhir.trim() !== "" ? akhir - hitung : null;
    return { ...b, d, k, awal, akhir, hitung, selisih, luar, okPeriode, ok3: b.lines.length > 0 && b.errors.length === 0 && okPeriode && luar === 0 && selisih === 0n };
  }
  function suggestPeriod() {
    const w = W(), b = built(); if (!b.lines.length) return;
    const ds = b.lines.map(l => l.tanggal).sort(), lo = ds[0], hi = ds[ds.length - 1];
    const last = (y, mo) => new Date(Date.UTC(y, mo, 0)).getUTCDate();
    if (lo.slice(0, 7) === hi.slice(0, 7)) { w.mulai = lo.slice(0, 8) + "01"; w.selesai = lo.slice(0, 8) + String(last(+lo.slice(0, 4), +lo.slice(5, 7))).padStart(2, "0"); }
    else { w.mulai = lo; w.selesai = hi; }
  }

  function drawWiz() {
    if (!alive()) return;
    const w = W(), p = w.step;
    const bar = `<div class="steps">${STEPS.map((x, i) => `<div class="${i === p ? "on" : ""}">${i + 1}. ${esc(x)}</div>`).join("")}</div>`;
    let body = "";
    if (p === 0) {
      body = `<div class="card"><div class="fl rf"><label style="min-width:260px"><span>Rekening bank</span><select id="wb"><option value="" disabled ${w.bank ? "" : "selected"}>Pilih rekening…</option>${S.banks.list.map(b => `<option value="${b.id}" ${String(b.id) === String(w.bank) ? "selected" : ""}>${esc(b.nama_bank)} ${esc(b.no_rekening || "")}</option>`).join("")}</select></label>
        <label><span>Format berkas</span><select disabled><option>CSV</option></select></label>
        <label><span>Berkas</span><input type="file" id="wf" accept=".csv,.txt,text/csv,text/plain"></label></div>
        ${S.banks.ok ? "" : `<div class="warn i">ⓘ Daftar rekening tidak bisa dimuat (butuh akses ke fitur Kas &amp; Bank).</div>`}
        ${S.banks.ok && !S.banks.list.length ? `<div class="warn i">ⓘ Belum ada rekening bank aktif (rekening kas tidak punya rekening koran). Tambahkan rekening di Akun Perkiraan.</div>` : ""}
        <div class="warn i">ⓘ Hanya CSV (UTF-8) yang didukung; OFX dan MT940 belum tersedia. Maksimal 2.000 baris dan 2 MB.</div>
        <div id="wm">${w.msg ? `<div class="warn e">${esc(w.msg)}</div>` : ""}</div>
        <div id="fp">${w.rows.length ? fileInfo() : ""}</div></div>`;
    } else if (p === 1) {
      body = `<div class="card"><div class="fl rf">
        <label><span>Lewati baris awal</span><input id="ct" type="number" min="0" value="${w.cfg.skipTop}" style="width:90px"></label>
        <label><span>Lewati baris akhir</span><input id="cb" type="number" min="0" value="${w.cfg.skipBottom}" style="width:90px"></label>
        <label><span>Kolom Tanggal</span>${colSel("c_tgl", w.cfg.cTgl)}</label>
        <label><span>Format tanggal</span><select id="c_ft">${BK_FTGL.map(x => `<option value="${x[0]}" ${w.cfg.fTgl === x[0] ? "selected" : ""}>${x[1]}</option>`).join("")}</select></label>
        <label><span>Kolom Deskripsi</span>${colSel("c_desk", w.cfg.cDesk, true)}</label></div>
        <div class="fl rf"><label><span>Cara nilai ditulis</span><select id="c_mode"><option value="dk" ${w.cfg.mode === "dk" ? "selected" : ""}>Kolom debit dan kredit terpisah</option><option value="jml" ${w.cfg.mode === "jml" ? "selected" : ""}>Satu kolom jumlah (negatif = uang keluar)</option></select></label>
        ${w.cfg.mode === "dk" ? `<label><span>Kolom Debit (uang keluar)</span>${colSel("c_deb", w.cfg.cDebit)}</label><label><span>Kolom Kredit (uang masuk)</span>${colSel("c_kre", w.cfg.cKredit)}</label>`
          : `<label><span>Kolom Jumlah</span>${colSel("c_jml", w.cfg.cJml)}</label><label class="ck" style="align-self:end"><input type="checkbox" id="c_flip" ${w.cfg.flip ? "checked" : ""}> Balik tanda (positif = uang keluar)</label>`}
        <label><span>Format angka</span><select id="c_fa">${BK_FANG.map(x => `<option value="${x[0]}" ${w.cfg.fAng === x[0] ? "selected" : ""}>${x[1]}</option>`).join("")}</select></label></div>
        <div id="pv"></div></div>`;
    } else if (p === 2) {
      body = `<div class="card"><div class="fl rf"><label><span>Periode mulai</span><input type="date" id="t_m" value="${esc(w.mulai)}"></label><label><span>Periode selesai</span><input type="date" id="t_s" value="${esc(w.selesai)}"></label>
        <label><span>Saldo awal</span><input id="t_a" inputmode="decimal" value="${esc(w.awal)}" placeholder="0" style="width:150px"></label><label><span>Saldo akhir</span><input id="t_k" inputmode="decimal" value="${esc(w.akhir)}" placeholder="0" style="width:150px"></label></div>
        <div id="pv"></div></div>`;
    } else {
      body = `<div class="card" id="pv"></div>`;
    }
    pg.innerHTML = head(f, m, "") + bar + `<div id="rb">${body}</div><p class="noprint"><button class="btn" id="cn">Batal</button> <button class="btn" id="bk" ${p ? "" : "disabled"}>Kembali</button> <button class="btn p" id="nx"></button></p>`;
    $("#cn").onclick = () => { S.wiz = null; shell(); drawList(); };
    $("#bk").onclick = () => { if (!w.busy) { w.step--; drawWiz(); } };
    $("#nx").onclick = next;
    wire(); upd();
  }

  const fileInfo = () => { const w = W(); return `<p style="margin:10px 0 4px"><b>${esc(w.fname)}</b>: ${esc(w.rows.length)} baris, pemisah kolom ${w.delim === "\t" ? "tab" : "<code>" + esc(w.delim) + "</code>"}.</p><div class="tw" style="overflow:auto"><table class="rtb"><tbody>${w.rows.slice(0, 5).map(r => `<tr>${r.map(c => `<td>${esc(c)}</td>`).join("")}</tr>`).join("")}</tbody></table></div>`; };

  function wire() {
    const w = W(), c = w.cfg, on = (id, ev, fn) => { const e = $(id); if (e) e[ev] = fn; };
    on("#wb", "onchange", e => { w.bank = e.target.value; upd(); });
    on("#wf", "onchange", async e => {
      const file = e.target.files[0]; if (!file) return;
      w.msg = null;
      if (file.size > 2 * 1024 * 1024) { w.msg = "Berkas lebih dari 2 MB."; w.rows = []; $("#wm").innerHTML = `<div class="warn e">${esc(w.msg)}</div>`; $("#fp").innerHTML = ""; return upd(); }
      const text = await file.text(); if (!alive() || S.wiz !== w) return;
      const delim = bkDelim(text), rows = bkCsv(text, delim);
      w.fname = file.name; w.delim = delim; w.rows = rows;
      if (rows.length > BK_MAXROWS + 1) w.msg = `Berkas memuat ${rows.length} baris; batas ${BK_MAXROWS} baris per rekening koran. Pisahkan per periode.`;
      else if (!rows.length) w.msg = "Berkas kosong atau bukan CSV.";
      const g = bkGuess(rows[0] || []); c.skipTop = g.tgl >= 0 ? 1 : 0;
      c.cTgl = g.tgl; c.cDesk = g.desk; c.cDebit = g.deb; c.cKredit = g.kre; c.cJml = g.jml;
      c.mode = (g.deb >= 0 && g.kre >= 0) || g.jml < 0 ? "dk" : "jml";
      $("#wm").innerHTML = w.msg ? `<div class="warn e">${esc(w.msg)}</div>` : ""; $("#fp").innerHTML = rows.length ? fileInfo() : ""; upd();
    });
    on("#ct", "oninput", e => { c.skipTop = Math.max(0, parseInt(e.target.value, 10) || 0); upd(); });
    on("#cb", "oninput", e => { c.skipBottom = Math.max(0, parseInt(e.target.value, 10) || 0); upd(); });
    const col = (id, key) => on(id, "onchange", e => { c[key] = +e.target.value; upd(); });
    col("#c_tgl", "cTgl"); col("#c_desk", "cDesk"); col("#c_deb", "cDebit"); col("#c_kre", "cKredit"); col("#c_jml", "cJml");
    on("#c_ft", "onchange", e => { c.fTgl = e.target.value; upd(); });
    on("#c_fa", "onchange", e => { c.fAng = e.target.value; upd(); });
    on("#c_mode", "onchange", e => { c.mode = e.target.value; drawWiz(); });
    on("#c_flip", "onchange", e => { c.flip = e.target.checked; upd(); });
    on("#t_m", "oninput", e => { w.mulai = e.target.value; upd(); });
    on("#t_s", "oninput", e => { w.selesai = e.target.value; upd(); });
    on("#t_a", "oninput", e => { w.awal = e.target.value; upd(); });
    on("#t_k", "oninput", e => { w.akhir = e.target.value; upd(); });
  }

  const BK_MAXROWS = 2000;
  /* perbarui hanya bagian pratinjau dan tombol Lanjut agar fokus input tidak hilang */
  function upd() {
    if (!alive() || !S.wiz) return;
    const w = W(), p = w.step, nx = $("#nx"), pv = $("#pv"); if (!nx) return;
    const b = built();
    let can_ = false, label = "Lanjut";
    if (p === 0) can_ = !!w.bank && w.rows.length > 0 && w.rows.length <= BK_MAXROWS + 1 && !w.msg;
    else if (p === 1) {
      const c = w.cfg, ok = c.cTgl >= 0 && (c.mode === "dk" ? c.cDebit >= 0 && c.cKredit >= 0 : c.cJml >= 0);
      can_ = ok && b.lines.length > 0 && b.errors.length === 0 && b.lines.length <= BK_MAXROWS;
      pv.innerHTML = !ok ? `<div class="empty">Pilih kolom Tanggal dan kolom nilai untuk melihat pratinjau.</div>` : `${b.errors.length ? `<div class="warn e" id="perr"><b>${esc(b.errors.length)} baris bermasalah.</b> Perbaiki pemetaan, atau lewati baris judul/penutup:<br>${b.errors.slice(0, 8).map(e => `Baris ${esc(e.row)}: ${esc(e.msg)}`).join("<br>")}${b.errors.length > 8 ? `<br>… dan ${b.errors.length - 8} lainnya` : ""}</div>` : ""}
        <p style="margin:10px 0 4px">${esc(b.lines.length)} baris terbaca. Pratinjau 5 baris pertama:</p>${linesTable(b.lines.slice(0, 5))}`;
    } else if (p === 2) {
      const r = review(); can_ = r.ok3;
      pv.innerHTML = `${r.errors.length ? `<div class="warn e">${esc(r.errors.length)} baris bermasalah; kembali ke langkah Petakan kolom.</div>` : ""}
        ${!r.okPeriode ? `<div class="warn w" id="wper">! Isi periode dengan benar (mulai tidak boleh setelah selesai).</div>` : ""}
        ${r.luar ? `<div class="warn e" id="wluar">${esc(r.luar)} baris bertanggal di luar periode.</div>` : ""}
        <div class="chk"><b class="${r.selisih === 0n ? "ok" : r.selisih === null ? "gr" : "ng"}">${r.selisih === 0n ? "✓" : r.selisih === null ? "–" : "✕"}</b><span id="bal"><strong>Saldo awal + kredit − debit = saldo akhir</strong><br>${r.hitung === null ? "Isi saldo awal dan saldo akhir." : `Rp ${bkRp(r.awal)} + Rp ${bkRp(r.k)} − Rp ${bkRp(r.d)} = Rp ${bkRp(r.hitung)}${r.akhir === null || w.akhir.trim() === "" ? "" : r.selisih === 0n ? ": cocok dengan saldo akhir." : `. Selisih terhadap saldo akhir: Rp ${bkRp(r.selisih)}.`}`}</span></div>
        <p style="margin:10px 0 4px">${esc(r.lines.length)} baris${r.lines.length > 100 ? " (100 pertama ditampilkan)" : ""}:</p>${linesTable(r.lines.slice(0, 100), w.mulai, w.selesai)}`;
    } else {
      const r = review(), bk = S.banks.list.find(x => String(x.id) === String(w.bank));
      can_ = r.ok3 && !w.busy; label = w.busy ? "Menyimpan…" : "Simpan rekening koran";
      pv.innerHTML = `<h3>Ringkasan</h3><p style="margin:6px 0">Rekening <b>${esc(bk ? bk.nama_bank : "-")}</b>, periode <b>${esc(rTgl(w.mulai))}</b> s/d <b>${esc(rTgl(w.selesai))}</b>, ${esc(r.lines.length)} baris.</p>
        <p style="margin:6px 0">Uang masuk Rp ${bkRp(r.k)} · uang keluar Rp ${bkRp(r.d)} · saldo awal Rp ${bkRp(r.awal || 0n)} · saldo akhir Rp ${bkRp(r.akhir || 0n)}.</p>
        <div class="warn i">ⓘ Setelah disimpan, rekening koran tidak bisa diubah; kalau ada yang salah, hapus lalu impor ulang (selama belum dipakai rekonsiliasi).</div><div id="sv">${w.msg ? `<div class="warn e" id="svm">${esc(w.msg)}</div>` : ""}</div>`;
    }
    nx.disabled = !can_; nx.textContent = label;
  }

  const linesTable = (ls, mulai, selesai) => `<div class="tw" style="overflow:auto"><table class="rtb"><thead><tr><th>Tgl</th><th>Deskripsi</th><th class="num">Debit (keluar)</th><th class="num">Kredit (masuk)</th></tr></thead><tbody>${ls.map(l =>
    `<tr${(mulai && l.tanggal < mulai) || (selesai && l.tanggal > selesai) ? ` class="bad"` : ""}><td>${esc(rTgl(l.tanggal))}</td><td>${esc(l.deskripsi)}</td><td class="num">${l.debit ? bkRp(l.debit) : "-"}</td><td class="num">${l.kredit ? bkRp(l.kredit) : "-"}</td></tr>`).join("")}</tbody></table></div>`;

  async function next() {
    const w = W(); if (w.busy) return;
    if (w.step === 1) { suggestPeriod(); }
    if (w.step < 3) { w.step++; w.msg = null; drawWiz(); return; }
    /* simpan */
    const r = review(); if (!r.ok3) return;
    w.busy = true; w.msg = null; upd();
    try {
      await API.post("/bank-statements", { bank_account_id: +w.bank, periode_mulai: w.mulai, periode_selesai: w.selesai, saldo_awal: bkStr(r.awal), saldo_akhir: bkStr(r.akhir), sumber: "impor",
        baris: r.lines.map(l => ({ tanggal: l.tanggal, deskripsi: l.deskripsi, debit: bkStr(l.debit), kredit: bkStr(l.kredit) })) });
      if (!alive()) return;
      S.wiz = null; toast("Rekening koran tersimpan"); shell(); load();
    } catch (e) {
      if (!alive() || S.wiz !== w) return;
      w.busy = false; w.msg = e.first ? e.first() : e.message; upd();
    }
  }

  /* ---------- masuk ---------- */
  shell(`<div class="card"><div class="empty">Memuat…</div></div>`);
  loadBanks(); load();
};
