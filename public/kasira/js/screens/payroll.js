/* Langkah 8b: Pencatatan Gaji (slug pencatatan_gaji). Backend: app/Modules/Hr/Payroll. Satu dokumen = satu periode gaji (YYYY-MM), satu baris per karyawan, komponen per baris
   (tunjangan menambah, selain itu mengurangi). Draf: GET/POST/PUT/DELETE /payroll-runs (daftar before_id; semua balasan { data }). Posting/Void: /documents/payroll_run/{id}/post|void.
   dari_karyawan=true (hanya saat membuat) membuat server mengisi baris dari semua karyawan aktif beserta komponen tetapnya. Saat mengubah draf, baris dikirim lengkap dengan components
   (components kosong = tanpa komponen; bila dihilangkan server mengisi komponen tetap). Satu karyawan hanya sekali per periode (server menolak, pesannya tampil). Nominal tanpa pemisah ribuan.
   Dimuat setelah invoice.js (STATUS, invBadge, invRef, payInt, invToday, rp, u4, f4, esc, dlg, cl, toast, can, head). */
const GJ_TOK = { n: 0 };
const gjNum = s => /^\d{1,15}(\.\d{1,4})?$/.test(String(s).trim());
const gjS = v => v == null ? "" : String(v);
const gjMoney = v => rp(u4(v) / 1e4);
const gjBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), periode: invToday().slice(0, 7), tanggal_bayar: "", rek: "", memo: "", auto: true, lines: [] });
function gjFromServer(d) {
  return { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, periode: d.periode_gaji, tanggal_bayar: gjS(d.tanggal_bayar), rek: gjS(d.rekening_pembayaran_id), memo: gjS(d.memo), auto: false,
    tot: { bruto: d.total_bruto, pot: d.total_potongan, bersih: d.total_bersih }, journal_id: d.journal_id,
    lines: (d.lines || []).map(l => ({ employee_id: gjS(l.employee_id), nama: l.nama, gaji_pokok: f4(u4(l.gaji_pokok)) || "0", comps: (l.components || []).map(c => ({ component_id: gjS(c.component_id), nominal: f4(u4(c.nominal)) || "" })) })) };
}
function gjLineNet(l, R) {
  let t = 0, p = 0;
  l.comps.forEach(c => { const k = R.comps.list.find(x => String(x.id) === String(c.component_id)); if (!gjNum(c.nominal) || !k) return; if (k.tipe === "tunjangan") t += u4(c.nominal); else p += u4(c.nominal); });
  const pokok = gjNum(l.gaji_pokok) ? u4(l.gaji_pokok) : 0;
  return { tunj: t, pot: p, bersih: pokok + t - p, pokok };
}

SCREENS.pencatatan_gaji = async function (f, m, j) {
  const tok = ++GJ_TOK.n, alive = () => tok === GJ_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { view: "list", rows: [], next: null, status: "", periode: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
  SCREENS.pencatatan_gaji.last = S; S.openDoc = openDoc; S.openNew = openNew;  // dipakai pengujian
  const can_ = a => can(f.slug, a), path = "/payroll-runs", errMsg = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");

  async function refs() {
    if (S.R) return S.R;
    const [emps, comps] = await Promise.all([invRef("/employees?limit=100&status=aktif"), invRef("/salary-components?aktif=1")]);
    let banks = { ok: false, list: [] };
    try { const r = await API.get("/bank-accounts", { silent: true }); banks = { ok: true, list: (r.data && r.data.rekening) || [] }; } catch (e) { /* tanpa hak: isian dikunci */ }
    return S.R = { emps, comps, banks };
  }

  async function loadList(more) {
    S.loading = true; S.err = null;
    try {
      const qs = new URLSearchParams({ limit: "50" });
      if (S.status) qs.set("status", S.status); if (/^\d{4}-\d{2}$/.test(S.periode)) qs.set("periode_gaji", S.periode); if (more && S.next) qs.set("before_id", S.next);
      const r = await API.get(path + "?" + qs); if (!alive()) return;
      S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
    } catch (e) { if (!alive()) return; S.err = errMsg(e); }
    S.loading = false; drawList();
  }
  function drawList() {
    if (!alive() || S.view !== "list") return;
    pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Gaji baru</button>` : "") + `<div class="card tw"><div class="fl">
      <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select>
      <input id="fp" type="month" value="${esc(S.periode)}" aria-label="Periode gaji"></div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Nomor</th><th>Periode</th><th>Tanggal</th><th class="num">Bruto</th><th class="num">Potongan</th><th class="num">Bersih</th><th>Status</th></tr></thead><tbody>
      ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.periode_gaji)}</td><td>${esc(d.tanggal)}</td><td class="num">${gjMoney(d.total_bruto)}</td><td class="num">${gjMoney(d.total_potongan)}</td><td class="num">${gjMoney(d.total_bersih)}</td><td>${invBadge(d)}</td></tr>`).join("")}</tbody></table>
      ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada pencatatan gaji.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
      <div class="ft"><span>${S.rows.length} dokumen</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
    const ad = $("#ad"); if (ad) ad.onclick = openNew;
    pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
    $("#fs").onchange = e => { S.status = e.target.value; loadList(false); }; $("#fp").onchange = e => { S.periode = e.target.value; loadList(false); };
    const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
  }

  async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = gjBlank(); S.dirty = false; drawForm(); }
  async function openDoc(id) {
    try { const [r] = await Promise.all([API.get(path + "/" + id), refs()]); if (!alive()) return; S.view = "form"; S.dirty = false; S.F = gjFromServer(r.data); drawForm(); }
    catch (e) { toast(errMsg(e)); }
  }
  const opt = (list, val, lb) => {
    const l = list.map(x => [x.id, lb(x)]);
    if (val !== "" && val != null && !l.some(([k]) => String(k) === String(val))) l.unshift([val, "(#" + val + ")"]);
    return `<option value="">-</option>` + l.map(([k, n]) => `<option value="${esc(k)}" ${String(k) === String(val) ? "selected" : ""}>${esc(n)}</option>`).join("");
  };
  const compLb = c => (c.kode ? c.kode + " · " : "") + c.nama + (c.tipe === "tunjangan" ? " (+)" : " (−)");

  function linesHtml(d, R) {
    if (S.F.auto) return `<div class="warn i">Baris dibuat server dari semua karyawan aktif beserta komponen tetapnya saat Anda menyimpan. Setelah itu Anda masih bisa mengubah tiap baris selama masih draf.</div>`;
    return S.F.lines.map((l, i) => { const n = gjLineNet(l, R); return `<div class="card" style="margin:8px 0"><div class="gh">
      <label><span>Karyawan *</span><select data-l="${i}:employee_id" ${d || (R.emps.ok ? "" : "disabled")}>${opt(R.emps.list, l.employee_id, e => (e.kode ? e.kode + " · " : "") + e.nama)}</select></label>
      <label><span>Gaji pokok (Rp)</span><input data-l="${i}:gaji_pokok" inputmode="decimal" value="${esc(l.gaji_pokok)}" ${d}></label></div>
      <div class="tw"><table class="ln"><thead><tr><th>Komponen</th><th class="num">Nominal</th><th></th></tr></thead><tbody>
      ${l.comps.map((c, k) => `<tr><td><select data-c="${i}:${k}:component_id" ${d || (R.comps.ok ? "" : "disabled")}>${opt(R.comps.list, c.component_id, compLb)}</select></td>
        <td><input data-c="${i}:${k}:nominal" inputmode="decimal" value="${esc(c.nominal)}" style="width:140px;text-align:right" ${d}></td>
        <td>${d ? "" : `<button class="btn" data-rc="${i}:${k}" aria-label="Hapus komponen">✕</button>`}</td></tr>`).join("")}</tbody></table></div>
      <p style="margin:6px 0 0">${d ? "" : `<button class="btn" data-ac="${i}">+ Komponen</button> <button class="btn" data-rl="${i}">Hapus karyawan</button> `}<span id="ln${i}" style="float:right"><b>Bersih ${rp(n.bersih / 1e4)}</b> · tunjangan ${rp(n.tunj / 1e4)} · potongan ${rp(n.pot / 1e4)}</span></p></div>`; }).join("")
      + (S.F.lines.length ? "" : `<div class="empty">Belum ada karyawan.</div>`) + (d ? "" : `<p style="margin:8px 0 0"><button class="btn" id="al">+ Tambah karyawan</button></p>`);
  }

  function drawForm() {
    if (!alive()) return;
    const F = S.F, R = S.R, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "(belum bernomor)") : "Baru";
    pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${F.status === "draft" && F.id && can_("post") ? `<button class="btn p" id="po">Posting</button> ` : ""}${!ro && !F.id && can_("post") && can_("create") ? `<button class="btn p" id="po">Simpan &amp; posting</button> ` : ""}${F.status === "posted" && can_("void") ? `<button class="btn d" id="vd">Void</button> ` : ""}${F.status === "draft" && F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus draft</button>` : ""}`) +
      `<div class="card"><h3 style="margin:0 0 10px">Pencatatan gaji ${esc(title)} ${F.id ? invBadge(F) : ""}</h3>
      ${F.status === "pending_approval" ? `<div class="warn">Diajukan dan menunggu persetujuan. Dokumen tidak bisa diubah sampai diputuskan.</div>` : ""}
      ${f.j ? `<div class="warn i">Pola jurnal: ${esc(f.j)}</div>` : ""}<div id="me"></div>
      <div class="gh" style="margin-top:10px">
      <label><span>Periode gaji *</span><input type="month" data-f="periode" value="${esc(F.periode)}" ${d}></label>
      <label><span>Tanggal pencatatan *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
      <label><span>Tanggal bayar</span><input type="date" data-f="tanggal_bayar" value="${esc(F.tanggal_bayar)}" ${d}></label>
      <label><span>Rekening pembayaran</span><select data-f="rek" ${d || (R.banks.ok ? "" : "disabled")}>${opt(R.banks.list, F.rek, b => b.nama || b.nama_rekening || ("Rekening #" + b.id))}</select></label>
      <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div>
      ${!F.id && !ro ? `<p style="margin:10px 0 0"><label><input type="checkbox" id="au" ${F.auto ? "checked" : ""}> Isi otomatis dari semua karyawan aktif beserta komponen tetap</label></p>` : ""}</div>
      <div class="card"><h3 style="margin:0 0 8px">Rincian per karyawan</h3>${linesHtml(d, R)}</div>
      ${F.tot ? `<div class="card"><div class="tw"><table><tbody><tr><td>Total bruto</td><td class="num">${gjMoney(F.tot.bruto)}</td></tr><tr><td>Total potongan</td><td class="num">${gjMoney(F.tot.pot)}</td></tr><tr><td><b>Total bersih</b></td><td class="num"><b>${gjMoney(F.tot.bersih)}</b></td></tr></tbody></table></div></div>` : ""}`;
    bindForm();
  }

  function bindForm() {
    const F = S.F;
    pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { F[el.dataset.f] = el.value; S.dirty = true; });
    pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
      const [i, k] = el.dataset.l.split(":"), l = F.lines[+i]; l[k] = el.value; S.dirty = true;
      if (k === "employee_id") { const e = S.R.emps.list.find(x => String(x.id) === el.value); if (e) { l.nama = e.nama; l.gaji_pokok = f4(u4(e.gaji_pokok)) || "0"; drawForm(); return; } }
      refreshNet(+i);
    });
    pg.querySelectorAll("[data-c]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { const [i, k, key] = el.dataset.c.split(":"); F.lines[+i].comps[+k][key] = el.value; S.dirty = true; refreshNet(+i); });
    pg.querySelectorAll("[data-ac]").forEach(b => b.onclick = () => { F.lines[+b.dataset.ac].comps.push({ component_id: "", nominal: "" }); S.dirty = true; drawForm(); });
    pg.querySelectorAll("[data-rc]").forEach(b => b.onclick = () => { const [i, k] = b.dataset.rc.split(":"); F.lines[+i].comps.splice(+k, 1); S.dirty = true; drawForm(); });
    pg.querySelectorAll("[data-rl]").forEach(b => b.onclick = () => { F.lines.splice(+b.dataset.rl, 1); S.dirty = true; drawForm(); });
    const al = $("#al"); if (al) al.onclick = () => { F.lines.push({ employee_id: "", nama: "", gaji_pokok: "0", comps: [] }); S.dirty = true; drawForm(); };
    const au = $("#au"); if (au) au.onchange = () => { F.auto = au.checked; S.dirty = true; drawForm(); };
    $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
    const sv = $("#sv"); if (sv) sv.onclick = () => save(false); const po = $("#po"); if (po) po.onclick = () => save(true);
    const vd = $("#vd"); if (vd) vd.onclick = askVoid; const dl = $("#dl"); if (dl) dl.onclick = askDelete;
  }
  function refreshNet(i) { const n = gjLineNet(S.F.lines[i], S.R), el = $("#ln" + i); if (el) el.innerHTML = `<b>Bersih ${rp(n.bersih / 1e4)}</b> · tunjangan ${rp(n.tunj / 1e4)} · potongan ${rp(n.pot / 1e4)}`; }
  const showErr = e => { const el = $("#me"); const msg = errMsg(e); el ? el.innerHTML = `<div class="warn e">${esc(msg)}</div>` : toast(msg); };

  function check() {
    const F = S.F;
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(F.periode)) return "Periode gaji wajib diisi (bulan dan tahun).";
    if (!F.tanggal) return "Tanggal pencatatan wajib diisi.";
    if (F.auto && !F.id) return null;
    if (!F.lines.length) return "Tambahkan minimal satu karyawan, atau pilih isi otomatis.";
    const seen = {};
    for (let i = 0; i < F.lines.length; i++) {
      const l = F.lines[i], n = "Baris " + (i + 1) + ": ";
      if (!l.employee_id) return n + "karyawan wajib dipilih."; if (seen[l.employee_id]) return n + "karyawan dobel dalam satu dokumen."; seen[l.employee_id] = true;
      if (!gjNum(l.gaji_pokok)) return n + "gaji pokok harus angka tanpa pemisah ribuan, contoh 5000000.";
      const cs = {};
      for (const c of l.comps) {
        if (!c.component_id) return n + "komponen wajib dipilih."; if (cs[c.component_id]) return n + "komponen dobel."; cs[c.component_id] = true;
        if (!gjNum(c.nominal) || u4(c.nominal) <= 0) return n + "nominal komponen harus lebih dari 0, tanpa pemisah ribuan.";
      }
      if (gjLineNet(l, S.R).bersih < 0) return n + "potongan melebihi penghasilan.";
    }
    return null;
  }
  function payload() {
    const F = S.F, o = { tanggal: F.tanggal, periode_gaji: F.periode, tanggal_bayar: F.tanggal_bayar || null, rekening_pembayaran_id: F.rek ? payInt(F.rek) : null, memo: F.memo.trim() || null };
    if (F.id) o.version = F.version;
    if (F.auto && !F.id) o.dari_karyawan = true;
    else o.lines = F.lines.map(l => ({ employee_id: payInt(l.employee_id), gaji_pokok: l.gaji_pokok.trim(), components: l.comps.map(c => ({ component_id: payInt(c.component_id), nominal: c.nominal.trim() })) }));
    return o;
  }

  async function save(thenPost) {
    if (S.busy) return; const msg = check(); if (msg) return showErr(new Error(msg));
    S.busy = true; let saved = false;
    try {
      let id = S.F.id;
      if (!id || S.dirty) { const body = payload(), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body); id = r.data.id; S.dirty = false; S.F = gjFromServer(r.data); saved = true; }
      if (thenPost) { const r = await API.post("/documents/payroll_run/" + id + "/post"); toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || "")); S.busy = false; return openDoc(id); }
      toast("Draft tersimpan"); S.busy = false; drawForm();
    } catch (e) { S.busy = false; if (saved) drawForm(); showErr(e); }
  }
  function askVoid() {
    const F = S.F;
    dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">Jurnal pembalik dibuat. Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok" disabled>Void</button></div>`);
    $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
    $("#ok").onclick = async () => { $("#ok").disabled = true;
      try { const r = await API.post("/documents/payroll_run/" + F.id + "/void", { alasan: $("#rs").value.trim() }); cl(); toast(r.data.status === "pending_approval" ? "Pembatalan diajukan" : "Dibatalkan, jurnal pembalik dibuat"); openDoc(F.id); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; } };
  }
  function askDelete() {
    const F = S.F;
    dlg(`<h3>Hapus draft ini?</h3><p style="color:var(--mut);margin:0 0 8px">Draft yang dihapus tidak bisa dikembalikan.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Hapus</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => { $("#ok").disabled = true;
      try { await API.del(path + "/" + F.id); cl(); toast("Draft dihapus"); S.view = "list"; S.dirty = false; loadList(false); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; } };
  }

  pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  loadList(false);
};
