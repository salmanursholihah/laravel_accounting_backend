/* Langkah 4i: Rekonsiliasi Bank (pola W: Pilih rekening, Cocokkan, Buat transaksi, Selesai).
   Endpoint (semua { data }): GET /bank-reconciliations (daftar, ?before_id=&limit=), POST /bank-reconciliations { bank_statement_id },
   GET /bank-reconciliations/{id} (angka sesi + daftar kerja: koran, buku, item), DELETE /bank-reconciliations/{id},
   GET .../suggestions?toleransi_hari= (pratinjau, tidak menulis), POST .../auto-match, POST .../matches { bank_statement_line_id, journal_line_id },
   DELETE .../matches/{itemId}, POST .../transactions { bank_statement_line_id, account_id, memo }, POST .../complete, POST .../reopen { alasan }.
   Pendukung: GET /bank-statements (memilih rekening koran yang belum direkonsiliasi), GET /bank-accounts (nama rekening), GET /accounts?postable=1 (lawan akun).
   Konvensi arah (sudut pandang bank): kredit koran = uang masuk = debit buku; debit koran = uang keluar = kredit buku. Server menghitung semua angka sesi.
   Hak: rekonsiliasi_bank view / create (mulai, buat transaksi) / update (cocokkan, selesai, buka kembali) / delete (hapus sesi).
   Setelah tiap perubahan layar memuat ulang sesi dari server; angka tidak pernah dihitung ulang di peramban.
   Dimuat setelah bank.js (memakai RTOK, rErr, rTgl, bkAng, bkSv, invRef). */

const RC_STAT = { berjalan: ["wn", "Berjalan"], dibuka_kembali: ["wn", "Dibuka kembali"], selesai: ["ok", "Selesai"] };
const RC_TIPE = { otomatis: "Otomatis", manual: "Manual", transaksi_baru: "Transaksi baru" };
const RC_CAP = 500;   // server membatasi tiap daftar kerja 500 baris

/* nominal string desimal server -> BigInt skala 4 desimal (sama seperti bank.js) */
const rcBig = v => bkAng(String(v == null ? "0" : v), "en") || 0n;
const rcDays = (a, b) => Math.abs(Math.round((Date.parse(a + "T00:00:00Z") - Date.parse(b + "T00:00:00Z")) / 86400000));
const rcMsg = e => (e && e.first ? e.first() : (e && e.message) || "Terjadi galat.");

SCREENS["rekonsiliasi_bank"] = function (f, m, j) {
  const tok = ++RTOK.n, alive = () => tok === RTOK.n && cur && cur[0] === m && cur[1] === j;
  const STEPS = (f.j || "Pilih rekening/Cocokkan/Buat transaksi/Selesai").split("/");
  const S = {
    rows: [], next: null, loading: false, err: null, seq: 0,
    banks: { ok: false, list: [] }, acc: null,
    ws: null, wsId: null, wsSeq: 0, wsLoading: false, wsErr: null,
    tol: 3, plan: null, saran: [], busy: false, msg: null, info: null,
  };
  SCREENS.rekonsiliasi_bank.last = S;   // dipakai pengujian
  const canC = () => can("rekonsiliasi_bank", "create"), canU = () => can("rekonsiliasi_bank", "update"), canD = () => can("rekonsiliasi_bank", "delete");
  const bankName = id => { const b = S.banks.list.find(x => x.id === id); return b ? (b.nama_bank || b.nama_akun || "Rekening") + (b.no_rekening ? " " + b.no_rekening : "") : "Rekening #" + id; };

  async function loadBanks() {
    try { const r = await API.get("/bank-accounts", { silent: true }); if (!alive()) return; S.banks = { ok: true, list: (r.data && r.data.rekening) || [] }; draw(); }
    catch (e) { /* tanpa hak: nama rekening diganti nomor */ }
  }

  /* ---------- daftar sesi ---------- */
  async function load(more) {
    const seq = ++S.seq; S.loading = true; S.err = null; draw();
    try {
      const r = await API.get(`/bank-reconciliations?limit=50${more && S.next ? "&before_id=" + S.next : ""}`);
      if (!alive() || seq !== S.seq) return;
      S.rows = more ? S.rows.concat(r.data || []) : (r.data || []); S.next = r.next_before_id || null;
    } catch (e) { if (!alive() || seq !== S.seq) return; S.err = rcMsg(e); }
    S.loading = false; draw();
  }

  /* ---------- satu sesi ---------- */
  async function openWs(id, keep) {
    const seq = ++S.wsSeq; S.wsId = id; S.wsLoading = true; S.wsErr = null;
    if (!keep) { S.ws = null; S.plan = null; S.saran = []; S.msg = null; S.info = null; }
    draw();
    try {
      const r = await API.get(`/bank-reconciliations/${id}`);
      if (!alive() || seq !== S.wsSeq || S.wsId !== id) return;
      S.ws = r.data;
    } catch (e) { if (!alive() || seq !== S.wsSeq || S.wsId !== id) return; S.wsErr = rcMsg(e); }
    S.wsLoading = false; draw();
  }
  function closeWs() { S.wsSeq++; S.wsId = null; S.ws = null; S.plan = null; S.saran = []; S.msg = null; S.info = null; draw(); load(); }

  /* satu pintu untuk semua perubahan: tolak klik ganda, tampilkan galat server apa adanya, lalu muat ulang sesi dari server */
  async function act(fn, okMsg) {
    if (S.busy) return false;
    const id = S.wsId; S.busy = true; S.msg = null; S.info = null; draw();
    let ok = false, res;
    try { res = await fn(); ok = true; } catch (e) { if (!alive() || S.wsId !== id) { S.busy = false; return false; } S.msg = rcMsg(e); }
    if (!alive() || S.wsId !== id) { S.busy = false; return ok; }
    S.busy = false;
    if (ok) { if (okMsg) S.info = typeof okMsg === "function" ? okMsg(res) : okMsg; await openWs(id, true); } else draw();
    return ok;
  }
  const tolQ = () => `toleransi_hari=${Math.min(30, Math.max(0, Math.round(S.tol) || 0))}`;

  const doAuto = () => act(async () => { const r = await API.post(`/bank-reconciliations/${S.wsId}/auto-match`, { toleransi_hari: Math.min(30, Math.max(0, Math.round(S.tol) || 0)) }); S.saran = (r.data && r.data.saran) || []; S.plan = null; return r.data; },
    r => `${r.dicocokkan} pasangan dicocokkan otomatis${(r.saran || []).length ? `, ${r.saran.length} saran perlu Anda periksa` : ""}.`);
  const doSuggest = async () => {
    if (S.busy) return; const id = S.wsId; S.busy = true; S.msg = null; draw();
    try { const r = await API.get(`/bank-reconciliations/${id}/suggestions?${tolQ()}`); if (!alive() || S.wsId !== id) return; S.plan = r.data || { auto: [], saran: [] }; }
    catch (e) { if (!alive() || S.wsId !== id) return; S.msg = rcMsg(e); }
    S.busy = false; draw();
  };
  const doMatch = (lineId, jlId) => act(() => API.post(`/bank-reconciliations/${S.wsId}/matches`, { bank_statement_line_id: lineId, journal_line_id: jlId }), "Pasangan dicocokkan.");
  const doUnmatch = itemId => act(() => API.del(`/bank-reconciliations/${S.wsId}/matches/${itemId}`), "Pasangan dibatalkan.");
  const doComplete = () => act(() => API.post(`/bank-reconciliations/${S.wsId}/complete`, {}), "Rekonsiliasi diselesaikan dan dikunci.");

  /* ---------- gambar ---------- */
  function draw() {
    if (!alive()) return;
    if (S.wsId) return drawWs();
    pg.innerHTML = head(f, m, canC() ? `<button class="btn p" id="rs">Mulai rekonsiliasi</button>` : "") + `<div id="rb"></div>`;
    const b = $("#rs"); if (b) b.onclick = startDlg;
    const el = $("#rb");
    if (S.loading && !S.rows.length) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
    if (S.err) { el.innerHTML = rErr(S, "rt"); $("#rt").onclick = () => load(); return; }
    el.innerHTML = `<div class="card"><div class="tw"><table class="rtb"><thead><tr><th>Rekening</th><th>Periode</th><th class="num">Saldo koran</th><th class="num">Selisih</th><th class="num">Koran belum cocok</th><th>Status</th><th class="noprint"></th></tr></thead><tbody>
      ${S.rows.map((r, i) => { const st = RC_STAT[r.status] || ["gr", r.status], nol = rcBig(r.selisih) === 0n;
        return `<tr data-i="${i}"><td><b>${esc(bankName(r.bank_account_id))}</b></td><td>${esc(rTgl(r.periode_mulai))} s/d ${esc(rTgl(r.periode_selesai))}</td><td class="num">${bkSv(r.saldo_koran)}</td><td class="num">${nol ? "0" : `<b style="color:var(--bad)">${bkSv(r.selisih)}</b>`}</td><td class="num">${esc(r.baris_koran_belum_cocok)}</td><td><span class="bd ${st[0]}">${esc(st[1])}</span></td><td class="noprint"><a class="lk" data-a="o">Buka</a></td></tr>`; }).join("")}</tbody></table></div>
      ${!S.rows.length ? `<div class="empty">Belum ada rekonsiliasi.${canC() ? " Klik Mulai rekonsiliasi, lalu pilih rekening koran yang sudah diimpor." : ""}</div>` : ""}
      <div class="ft"><span>${S.rows.length} sesi${S.next ? "" : " (semua)"}</span>${S.next ? `<a class="lk noprint" id="more">${S.loading ? "Memuat…" : "Muat lainnya"}</a>` : "<span></span>"}</div></div>`;
    const mo = $("#more"); if (mo) mo.onclick = () => { if (!S.loading) load(true); };
    el.querySelectorAll("a[data-a]").forEach(a => { a.onclick = () => openWs(S.rows[+a.closest("tr").dataset.i].id); });
  }

  /* kartu ringkasan: semua angka dari server */
  function summary(w) {
    const nol = rcBig(w.selisih) === 0n;
    return `<div class="card"><h3>Ringkasan</h3><div class="sum" id="sm">
      <div><span>Saldo buku (akun bank)</span><span class="num">${bkSv(w.saldo_buku)}</span></div>
      <div><span>− Belum masuk bank (beredar)</span><span class="num">${bkSv(w.transaksi_beredar)}</span></div>
      <div><span><b>Saldo buku disesuaikan</b></span><b class="num">${bkSv(w.saldo_buku_disesuaikan)}</b></div>
      <hr style="border:0;border-top:1px solid var(--ln)">
      <div><span><b>Saldo rekening koran</b></span><b class="num">${bkSv(w.saldo_koran)}</b></div>
      <div style="margin-top:8px">${nol ? `<span class="bd Posted" id="sel">Selisih Rp 0</span>` : `<span class="bd Void" id="sel">Selisih Rp ${bkSv(w.selisih)}</span>`}</div>
      <div class="mut" style="margin-top:6px">${esc(w.item_cocok)} pasangan · ${esc(w.baris_koran_belum_cocok)} baris koran dan ${esc(w.baris_buku_belum_cocok)} baris buku belum cocok</div></div>
      <div class="warn i">ⓘ Arah: kredit koran = uang masuk = debit buku. Biaya admin atau bunga yang hanya ada di koran dibuat lewat <b>Buat transaksi</b> (menjadi Pembayaran atau Penerimaan Kas &amp; Bank).</div></div>`;
  }

  function drawWs() {
    const w = S.ws, p = w ? (w.status === "selesai" || w.bisa_selesai ? 3 : 1) : 0;
    const bar = `<div class="steps">${STEPS.map((x, i) => `<div class="${i === p ? "on" : ""}">${i + 1}. ${esc(x)}</div>`).join("")}</div>`;
    const lock = w && w.status === "selesai", dis = S.busy ? "disabled" : "";
    const btns = `<button class="btn" id="rk">Daftar</button>` + (w ? ` <button class="btn" id="rg" ${dis}>Lihat saran</button>` +
      (canU() && !lock ? ` <button class="btn" id="au" ${dis}>Cocokkan otomatis</button> <button class="btn p" id="po" ${S.busy || !w.bisa_selesai ? "disabled" : ""}>Selesaikan rekonsiliasi</button>` : "") +
      (canU() && lock ? ` <button class="btn" id="ro" ${dis}>Buka kembali</button>` : "") +
      (canD() && !lock ? ` <button class="btn d" id="dl" ${dis}>Hapus sesi</button>` : "") : "");
    let body = "";
    if (S.wsLoading && !w) body = `<div class="card"><div class="empty">Memuat…</div></div>`;
    else if (S.wsErr && !w) body = `<div class="card"><div class="warn e">${esc(S.wsErr)} <a class="lk" id="rt">Coba lagi</a></div></div>`;
    else if (w) {
      const gh = `<div class="card"><div class="gh"><label><span>Rekening</span><b>${esc(bankName(w.bank_account_id))}</b></label><label><span>Periode</span><b>${esc(rTgl(w.periode_mulai))} s/d ${esc(rTgl(w.periode_selesai))}</b></label>
        <label><span>Status</span><span class="bd ${(RC_STAT[w.status] || ["gr"])[0]}">${esc((RC_STAT[w.status] || [0, w.status])[1])}</span></label>
        <label><span>Toleransi tanggal (hari)</span><input id="tl" type="number" min="0" max="30" value="${esc(S.tol)}" style="width:80px" ${lock ? "disabled" : ""}></label></div>
        ${lock ? `<div class="warn i">ⓘ Sesi ini sudah selesai dan terkunci. ${canU() ? "Klik Buka kembali untuk mengubahnya." : ""}</div>` : ""}
        ${S.info ? `<div class="warn o" id="rinfo">${esc(S.info)}</div>` : ""}${S.msg ? `<div class="warn e" id="rmsg">${esc(S.msg)}</div>` : ""}
        ${!lock && !w.bisa_selesai && w.baris_koran_belum_cocok === 0 && rcBig(w.selisih) !== 0n ? `<div class="warn w" id="rsl">! Semua baris koran sudah cocok, tetapi selisih belum nol. Periksa saldo akhir rekening koran dan transaksi buku yang belum masuk bank.</div>` : ""}</div>`;
      body = bar + gh + `<div class="cols"><div>${korBlock(w, lock)}${planBlock(w, lock)}${bukBlock(w)}${itemBlock(w, lock)}</div>${summary(w)}</div>`;
    }
    pg.innerHTML = head(f, m, btns) + body;
    wireWs();
  }

  const capNote = n => n >= RC_CAP ? `<div class="warn i">ⓘ Hanya ${RC_CAP} baris pertama yang ditampilkan. Selesaikan sebagian dulu, sisanya akan muncul.</div>` : "";
  const arah = a => a === "masuk" ? "Masuk" : "Keluar";

  function korBlock(w, lock) {
    return `<div class="card"><h3>Mutasi rekening koran belum cocok (${w.koran.length})</h3><div class="tw"><table class="rtb" id="tk"><thead><tr><th>Tgl</th><th>Keterangan</th><th>Arah</th><th class="num">Jumlah</th><th class="noprint"></th></tr></thead><tbody>
      ${w.koran.map(k => `<tr data-k="${k.id}"><td>${esc(rTgl(k.tanggal))}</td><td>${esc(k.deskripsi || "")}</td><td>${arah(k.arah)}</td><td class="num">${bkSv(k.nominal)}</td>
        <td class="noprint">${lock ? "" : `${canU() ? `<a class="lk" data-a="m">Cocokkan</a>` : ""}${canU() && canC() ? " · " : ""}${canC() ? `<a class="lk" data-a="t">Buat transaksi</a>` : ""}`}</td></tr>`).join("")}</tbody></table></div>
      ${!w.koran.length ? `<div class="empty">Semua baris koran sudah cocok.</div>` : ""}${capNote(w.koran.length)}</div>`;
  }

  function bukBlock(w) {
    return `<div class="card" style="margin-top:14px"><h3>Transaksi Kasira belum masuk bank (${w.buku.length})</h3><div class="tw"><table class="rtb" id="tb"><thead><tr><th>Tgl</th><th>Jurnal</th><th>Memo</th><th>Arah</th><th class="num">Jumlah</th></tr></thead><tbody>
      ${w.buku.map(b => `<tr data-j="${b.journal_line_id}"><td>${esc(rTgl(b.tanggal))}</td><td>${esc(b.nomor_jurnal || "-")}</td><td>${esc(b.memo || "")}</td><td>${arah(b.arah)}</td><td class="num">${bkSv(b.nominal)}</td></tr>`).join("")}</tbody></table></div>
      ${!w.buku.length ? `<div class="empty">Semua transaksi buku sudah cocok.</div>` : ""}${capNote(w.buku.length)}</div>`;
  }

  function itemBlock(w, lock) {
    return `<div class="card" style="margin-top:14px"><h3>Pasangan yang sudah cocok (${w.item.length})</h3><div class="tw"><table class="rtb" id="ti"><thead><tr><th>Koran</th><th>Buku</th><th class="num">Jumlah</th><th>Jenis</th><th class="noprint"></th></tr></thead><tbody>
      ${w.item.map(i => { const k = i.koran, b = i.buku;
        return `<tr data-i="${i.id}"><td>${k ? `${esc(rTgl(k.tanggal))} · ${esc(k.deskripsi || "")}` : "-"}</td><td>${b ? `${esc(rTgl(b.tanggal))} · ${esc(b.nomor_jurnal || "-")}${b.memo ? " · " + esc(b.memo) : ""}` : "-"}</td><td class="num">${k ? bkSv(k.nominal) : b ? bkSv(b.nominal) : "-"}</td>
        <td>${esc(RC_TIPE[i.tipe_cocok] || i.tipe_cocok)}${i.skor !== null && i.skor !== undefined ? ` <small class="mut">skor ${esc(parseFloat(i.skor).toFixed(2))}</small>` : ""}</td><td class="noprint">${!lock && canU() ? `<a class="lk" data-a="u">Batalkan</a>` : ""}</td></tr>`; }).join("")}</tbody></table></div>
      ${!w.item.length ? `<div class="empty">Belum ada pasangan.</div>` : ""}${capNote(w.item.length)}</div>`;
  }

  /* saran: dari pratinjau server atau hasil Cocokkan otomatis; hanya baris yang masih belum cocok yang ditampilkan */
  function planBlock(w, lock) {
    const kM = new Map(w.koran.map(k => [k.id, k])), bM = new Map(w.buku.map(b => [b.journal_line_id, b]));
    const list = S.plan ? [...(S.plan.auto || []).map(p => ({ ...p, a: 1 })), ...(S.plan.saran || [])] : S.saran;
    const rows = list.filter(p => kM.has(p.stmt_id) && bM.has(p.journal_line_id));
    if (!S.plan && !rows.length) return "";
    return `<div class="card" style="margin-top:14px" id="pl"><h3>${S.plan ? "Pratinjau pencocokan" : "Saran pencocokan"} (${rows.length})</h3>
      <p class="mut" style="margin:0 0 8px">${S.plan ? "Skor 0,8 ke atas dicocokkan otomatis oleh Cocokkan otomatis; di bawahnya hanya saran." : "Skor di bawah 0,8: periksa dulu, lalu terima satu per satu."}</p>
      ${rows.length ? `<div class="tw"><table class="rtb"><thead><tr><th>Koran</th><th>Buku</th><th class="num">Jumlah</th><th class="num">Skor</th><th class="noprint"></th></tr></thead><tbody>
      ${rows.map(p => { const k = kM.get(p.stmt_id), b = bM.get(p.journal_line_id);
        return `<tr data-s="${p.stmt_id}" data-jl="${p.journal_line_id}"><td>${esc(rTgl(k.tanggal))} · ${esc(k.deskripsi || "")}</td><td>${esc(rTgl(b.tanggal))} · ${esc(b.nomor_jurnal || "-")}</td><td class="num">${bkSv(k.nominal)}</td><td class="num">${esc(Number(p.skor).toFixed(2))}${p.a ? " ✓" : ""}</td>
        <td class="noprint">${!lock && canU() ? `<a class="lk" data-a="a">Terima</a>` : ""}</td></tr>`; }).join("")}</tbody></table></div>` : `<div class="empty">Tidak ada pasangan yang bisa disarankan.</div>`}</div>`;
  }

  function wireWs() {
    const on = (id, fn) => { const e = $(id); if (e) e.onclick = fn; };
    on("#rk", closeWs); on("#rt", () => openWs(S.wsId));
    on("#rg", doSuggest); on("#au", doAuto); on("#po", () => { if (!S.busy) doComplete(); });
    on("#ro", reopenDlg); on("#dl", delDlg);
    const tl = $("#tl"); if (tl) tl.oninput = e => { const v = parseInt(e.target.value, 10); S.tol = isNaN(v) ? 0 : Math.min(30, Math.max(0, v)); };
    const w = S.ws; if (!w) return;
    pg.querySelectorAll("#tk a[data-a]").forEach(a => a.onclick = () => { const k = w.koran.find(x => x.id === +a.closest("tr").dataset.k); if (!k) return; a.dataset.a === "m" ? matchDlg(k) : txDlg(k); });
    pg.querySelectorAll("#ti a[data-a]").forEach(a => a.onclick = () => doUnmatch(+a.closest("tr").dataset.i));
    pg.querySelectorAll("#pl a[data-a]").forEach(a => a.onclick = () => { const tr = a.closest("tr"); doMatch(+tr.dataset.s, +tr.dataset.jl); });
  }

  /* ---------- dialog ---------- */
  async function startDlg() {
    dlg(`<h3>Mulai rekonsiliasi</h3><div id="sd"><div class="empty">Memuat rekening koran…</div></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn p" id="okc" disabled>Mulai</button></div>`);
    $("#x").onclick = cl;
    let list = [], more = false;
    try { const r = await API.get("/bank-statements?limit=100"); list = (r.data || []).filter(s => !s.rekonsiliasi_id); more = !!r.next_before_id; }
    catch (e) { if ($("#sd")) $("#sd").innerHTML = `<div class="warn e">${esc(rcMsg(e))}</div>`; return; }
    if (!alive() || !$("#sd")) return;
    if (!list.length) { $("#sd").innerHTML = `<div class="warn i">ⓘ Tidak ada rekening koran yang belum direkonsiliasi. Impor dulu lewat menu Rekening Koran.</div>`; return; }
    $("#sd").innerHTML = `<label style="display:block"><span>Rekening koran</span><select id="ss"><option value="" disabled selected>Pilih…</option>${list.map(s => `<option value="${s.id}">${esc(s.nama_bank || "-")} · ${esc(rTgl(s.periode_mulai))} s/d ${esc(rTgl(s.periode_selesai))} · saldo akhir ${esc(bkSv(s.saldo_akhir))}</option>`).join("")}</select></label>${more ? `<div class="warn i">ⓘ Hanya 100 rekening koran terbaru yang ditampilkan.</div>` : ""}<div id="se"></div>`;
    $("#ss").onchange = () => { $("#okc").disabled = !$("#ss").value; };
    $("#okc").onclick = async () => {
      const b = $("#okc"); if (b.disabled) return; b.disabled = true;
      try { const r = await API.post("/bank-reconciliations", { bank_statement_id: +$("#ss").value }); cl(); toast("Sesi rekonsiliasi dibuat"); if (alive()) openWs(r.data.id); }
      catch (e) { $("#se").innerHTML = `<div class="warn e">${esc(rcMsg(e))}</div>`; b.disabled = false; }
    };
  }

  function matchDlg(k) {
    const w = S.ws, kn = rcBig(k.nominal);
    const cand = w.buku.filter(b => b.arah === k.arah && rcBig(b.nominal) === kn).sort((a, b) => rcDays(a.tanggal, k.tanggal) - rcDays(b.tanggal, k.tanggal) || a.journal_line_id - b.journal_line_id);
    dlg(`<h3>Cocokkan baris koran</h3><p style="margin:0 0 8px"><b>${esc(rTgl(k.tanggal))}</b> · ${esc(k.deskripsi || "")} · ${arah(k.arah)} Rp ${bkSv(k.nominal)}</p>
      ${cand.length ? `<div id="cd">${cand.map(b => `<label class="chk" style="cursor:pointer"><input type="radio" name="cj" value="${b.journal_line_id}"><span>${esc(rTgl(b.tanggal))} · ${esc(b.nomor_jurnal || "-")}${b.memo ? " · " + esc(b.memo) : ""}<br><small class="mut">selisih ${rcDays(b.tanggal, k.tanggal)} hari</small></span><b class="num">${bkSv(b.nominal)}</b></label>`).join("")}</div>`
        : `<div class="warn i">ⓘ Tidak ada transaksi buku dengan arah dan jumlah yang sama. Pakai Buat transaksi bila ini biaya atau bunga bank.</div>`}
      <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn p" id="okm" disabled>Cocokkan</button></div>`);
    $("#x").onclick = cl;
    const ok = $("#okm");
    document.querySelectorAll('input[name="cj"]').forEach(r => r.onchange = () => { ok.disabled = false; });
    ok.onclick = () => { const v = document.querySelector('input[name="cj"]:checked'); if (!v || ok.disabled) return; ok.disabled = true; cl(); doMatch(k.id, +v.value); };
  }

  async function txDlg(k) {
    dlg(`<h3>Buat transaksi dari baris koran</h3><p style="margin:0 0 8px"><b>${esc(rTgl(k.tanggal))}</b> · ${esc(k.deskripsi || "")} · ${arah(k.arah)} Rp ${bkSv(k.nominal)}</p>
      <p class="mut" style="margin:0 0 8px">${k.arah === "masuk" ? "Dibuat sebagai Penerimaan Kas &amp; Bank" : "Dibuat sebagai Pembayaran Kas &amp; Bank"} bertanggal sama dengan baris koran, langsung diposting dan dipasangkan.</p>
      <div id="td"><div class="empty">Memuat akun…</div></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn p" id="okt" disabled>Buat dan cocokkan</button></div>`);
    $("#x").onclick = cl;
    if (!S.acc) S.acc = await invRef("/accounts?postable=1");
    if (!alive() || !$("#td")) return;
    if (!S.acc.ok) { $("#td").innerHTML = `<div class="warn w">! Daftar akun tidak bisa dimuat (butuh hak lihat Akun Perkiraan).</div>`; return; }
    $("#td").innerHTML = `<label style="display:block"><span>Lawan akun (mis. Beban Admin Bank)</span><select id="ta"><option value="" disabled selected>Pilih akun…</option>${S.acc.list.map(a => `<option value="${a.id}">${esc((a.kode ? a.kode + " - " : "") + a.nama)}</option>`).join("")}</select></label>
      <label style="display:block;margin-top:8px"><span>Memo (opsional)</span><input id="tm" maxlength="500" value="${esc(k.deskripsi || "")}" style="width:100%"></label><div id="te"></div>`;
    const ok = $("#okt"); $("#ta").onchange = () => { ok.disabled = !$("#ta").value; };
    ok.onclick = async () => {
      if (ok.disabled || S.busy) return; ok.disabled = true;
      const acc = +$("#ta").value, memo = $("#tm").value.trim();
      const id = S.wsId; S.busy = true; S.msg = null;
      try {
        const r = await API.post(`/bank-reconciliations/${id}/transactions`, { bank_statement_line_id: k.id, account_id: acc, memo: memo || null });
        S.busy = false; cl(); toast("Transaksi dibuat: " + (r.data && r.data.nomor || ""));
        if (alive() && S.wsId === id) { S.info = `Transaksi ${(r.data && r.data.nomor) || ""} dibuat dan dipasangkan.`; openWs(id, true); }
      } catch (e) { S.busy = false; if ($("#te")) $("#te").innerHTML = `<div class="warn e">${esc(rcMsg(e))}</div>`; ok.disabled = false; }
    };
  }

  function reopenDlg() {
    dlg(`<h3>Buka kembali rekonsiliasi?</h3><p class="mut" style="margin:0 0 8px">Sesi menjadi bisa diubah lagi. Ditolak bila ada periode akuntansi Closed yang beririsan.</p><label style="display:block"><span>Alasan (wajib)</span><input id="ra" maxlength="500" style="width:100%"></label><div id="re"></div>
      <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn p" id="okr" disabled>Buka kembali</button></div>`);
    $("#x").onclick = cl; const ok = $("#okr");
    $("#ra").oninput = () => { ok.disabled = !$("#ra").value.trim(); };
    ok.onclick = async () => {
      if (ok.disabled) return; ok.disabled = true; const id = S.wsId, alasan = $("#ra").value.trim();
      try { await API.post(`/bank-reconciliations/${id}/reopen`, { alasan }); cl(); toast("Rekonsiliasi dibuka kembali"); if (alive() && S.wsId === id) { S.info = "Rekonsiliasi dibuka kembali."; openWs(id, true); } }
      catch (e) { $("#re").innerHTML = `<div class="warn e">${esc(rcMsg(e))}</div>`; ok.disabled = false; }
    };
  }

  function delDlg() {
    const w = S.ws;
    dlg(`<h3>Hapus sesi rekonsiliasi?</h3><p class="mut" style="margin:0 0 8px">${esc(bankName(w.bank_account_id))}, ${esc(rTgl(w.periode_mulai))} s/d ${esc(rTgl(w.periode_selesai))}. Semua pasangan dibatalkan; transaksi yang sudah dibuat dari koran tetap ada di Kas &amp; Bank. Rekening koran tidak ikut terhapus.</p><div id="de"></div>
      <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="okd">Hapus sesi</button></div>`);
    $("#x").onclick = cl;
    $("#okd").onclick = async () => {
      const b = $("#okd"); if (b.disabled) return; b.disabled = true; const id = S.wsId;
      try { await API.del(`/bank-reconciliations/${id}`); cl(); toast("Sesi dihapus"); if (alive() && S.wsId === id) closeWs(); }
      catch (e) { $("#de").innerHTML = `<div class="warn e">${esc(rcMsg(e))}</div>`; b.disabled = false; }
    };
  }

  /* ---------- masuk ---------- */
  draw(); loadBanks(); load();
};
