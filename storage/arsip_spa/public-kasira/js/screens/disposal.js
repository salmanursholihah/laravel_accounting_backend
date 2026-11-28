/* Langkah 4n: Disposisi Aset Tetap (slug disposisi_aset_tetap). Dimuat setelah assets.js dan payment.js (memakai STATUS, payBadge, invRef, invToday, rp, u4).
   Backend: /asset-disposals (daftar before_id, GET/POST/PUT/DELETE), GET /asset-disposals/preview (angka + jurnal, tanpa menyimpan),
   Posting/Void lewat /documents/asset_disposal/{id}/post|void (bisa menjadi pending_approval). Hanya Draft yang bisa diubah/dihapus.
   Nilai pelepasan 0 = penghapusan (write-off); bila > 0 akun penerimaan wajib. Angka ditulis tanpa pemisah ribuan. Hanya aset berstatus aktif yang bisa dipilih. */
const DSP_TOK = { n: 0 };
const dspNum = s => /^\d{1,15}(\.\d{1,4})?$/.test(String(s).trim());
const dspRp = v => v == null ? "-" : (u4(v) < 0 ? "-" : "") + rp(Math.abs(u4(v)) / 1e4);
const dspBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), asset_id: "", nilai_pelepasan: "0", akun_penerimaan_id: "", alasan: "", memo: "", alasan_void: null });
function dspFromServer(d) {
  const s = v => v == null ? "" : String(v);
  return Object.assign(dspBlank(), { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, asset_id: s(d.asset && d.asset.id), asset: d.asset,
    nilai_pelepasan: f4(u4(d.nilai_pelepasan)) || "0", akun_penerimaan_id: s(d.akun_penerimaan_id), alasan: s(d.alasan), memo: s(d.memo), alasan_void: d.alasan_void,
    snap: { harga_perolehan: d.harga_perolehan, akumulasi: d.akumulasi, nilai_buku: d.nilai_buku, laba_rugi: d.laba_rugi }, journal_id: d.journal_id });
}
function dspPayload(F) {
  const n = F.nilai_pelepasan.trim() || "0", o = { tanggal: F.tanggal, asset_id: payInt(F.asset_id), nilai_pelepasan: n,
    akun_penerimaan_id: F.akun_penerimaan_id ? payInt(F.akun_penerimaan_id) : null, alasan: F.alasan.trim(), memo: F.memo.trim() || null };
  if (F.id) o.version = F.version;
  return o;
}

SCREENS.disposisi_aset_tetap = async function (f, m, j) {
  const tok = ++DSP_TOK.n, alive = () => tok === DSP_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false, pv: null };
  SCREENS.disposisi_aset_tetap.last = S; S.openDoc = openDoc; S.openNew = openNew;  // dipakai pengujian
  const can_ = a => can(f.slug, a), path = "/asset-disposals";
  const errMsg = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");

  async function refs() {
    if (S.R) return S.R;
    const [assets, acc] = await Promise.all([invRef("/fixed-assets?limit=100&status=aktif"), invRef("/accounts?postable=1")]);
    return S.R = { assets, acc };
  }
  const assetLabel = d => d.asset ? (d.asset.kode ? d.asset.kode + " · " : "") + (d.asset.nama || "") : "";

  async function loadList(more) {
    S.loading = true; S.err = null;
    try {
      const qs = new URLSearchParams({ limit: "50" });
      if (S.status) qs.set("status", S.status);
      if (more && S.next) qs.set("before_id", S.next);
      const r = await API.get(path + "?" + qs);
      if (!alive()) return;
      S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
    } catch (e) { if (!alive()) return; S.err = errMsg(e); }
    S.loading = false; drawList();
  }

  function drawList() {
    if (!alive() || S.view !== "list") return;
    pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Disposisi baru</button>` : "") + `<div class="card tw"><div class="fl">
      <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Aset</th><th class="num">Nilai pelepasan</th><th class="num">Laba/rugi</th><th>Status</th></tr></thead><tbody>
      ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(assetLabel(d))}</td><td class="num">${dspRp(d.nilai_pelepasan)}</td><td class="num">${d.laba_rugi == null ? "" : dspRp(d.laba_rugi)}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
      ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada disposisi aset${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
      <div class="ft"><span>${S.rows.length} disposisi</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
    const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
    pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
    $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
    const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
  }

  async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = dspBlank(); S.dirty = false; S.pv = null; drawForm(); }
  async function openDoc(id) {
    try {
      const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
      if (!alive()) return;
      S.view = "form"; S.dirty = false; S.pv = null; S.F = dspFromServer(r.data); drawForm();
    } catch (e) { toast(errMsg(e)); }
  }

  const opt = (list, val, lb) => {
    const l = list.map(x => [x.id, lb(x)]);
    if (val !== "" && val != null && !l.some(([k]) => String(k) === String(val))) l.unshift([val, "(#" + val + ")"]);
    return `<option value="">-</option>` + l.map(([k, n]) => `<option value="${esc(k)}" ${String(k) === String(val) ? "selected" : ""}>${esc(n)}</option>`).join("");
  };

  function pvHtml() {
    const p = S.pv; if (!p) return "";
    if (p.err) return `<div class="warn e">${esc(p.err)}</div>`;
    return `<div class="tw"><table><tbody>
      <tr><td>Harga perolehan</td><td class="num">${dspRp(p.harga_perolehan)}</td></tr><tr><td>Akumulasi penyusutan</td><td class="num">${dspRp(p.akumulasi)}</td></tr>
      <tr><td>Nilai buku</td><td class="num">${dspRp(p.nilai_buku)}</td></tr><tr><td>Nilai pelepasan</td><td class="num">${dspRp(p.nilai_pelepasan)}</td></tr>
      <tr><td><b>${u4(p.laba_rugi) >= 0 ? "Laba" : "Rugi"} pelepasan</b></td><td class="num"><b>${dspRp(String(Math.abs(u4(p.laba_rugi)) / 1e4))}</b></td></tr></tbody></table></div>
      <h4 style="margin:12px 0 6px">Jurnal (pratinjau)</h4><div class="tw"><table><thead><tr><th>Akun</th><th class="num">Debit</th><th class="num">Kredit</th></tr></thead><tbody>
      ${(p.jurnal || []).map(b => `<tr><td>${esc((b.kode ? b.kode + " " : "") + (b.nama || ""))}</td><td class="num">${b.sisi === "D" ? dspRp(b.jumlah) : ""}</td><td class="num">${b.sisi === "K" ? dspRp(b.jumlah) : ""}</td></tr>`).join("")}</tbody></table></div>`;
  }

  function drawForm() {
    if (!alive()) return;
    const F = S.F, R = S.R, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "Draft") : "Baru";
    const sn = F.snap && F.snap.nilai_buku != null ? F.snap : null;
    pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${F.status === "draft" && F.id && can_("post") ? `<button class="btn p" id="po">Posting</button> ` : ""}${!ro && !F.id && can_("post") && can_("create") ? `<button class="btn p" id="po">Simpan &amp; posting</button> ` : ""}${F.status === "posted" && can_("void") ? `<button class="btn d" id="vd">Void</button> ` : ""}${F.status === "draft" && F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus draft</button>` : ""}`) +
      `<div class="card"><h3 style="margin:0 0 10px">Disposisi ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>
      ${F.status === "pending_approval" ? `<div class="warn">Diajukan dan menunggu persetujuan. Dokumen tidak bisa diubah sampai diputuskan.</div>` : ""}
      ${F.status === "void" && F.alasan_void ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_void)}</div>` : ""}
      ${f.j ? `<div class="warn i">Pola jurnal: ${esc(f.j)}</div>` : ""}
      ${[["Aset", R.assets], ["Akun", R.acc]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
      <div class="gh" style="margin-top:10px">
      <label><span>Aset *</span><select data-f="asset_id" ${d || (R.assets.ok ? "" : "disabled")}>${opt(R.assets.list, F.asset_id, a => (a.kode ? a.kode + " · " : "") + a.nama)}</select></label>
      <label><span>Tanggal pelepasan *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
      <label><span>Nilai pelepasan (0 = dihapus)</span><input data-f="nilai_pelepasan" inputmode="decimal" value="${esc(F.nilai_pelepasan)}" ${d}></label>
      <label><span>Akun penerimaan (Kas/Bank/Piutang)</span><select data-f="akun_penerimaan_id" ${d || (R.acc.ok ? "" : "disabled")}>${opt(R.acc.list, F.akun_penerimaan_id, a => (a.kode ? a.kode + " " : "") + a.nama)}</select></label>
      <label style="grid-column:1/-1"><span>Alasan *</span><input data-f="alasan" maxlength="500" value="${esc(F.alasan)}" ${d}></label>
      <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div>
      ${ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="pv">Lihat perhitungan</button></p>`}
      <p style="color:var(--mut);margin:8px 0 0">Nilai ditulis tanpa pemisah ribuan (contoh 1500000). Akun penerimaan wajib bila nilai pelepasan lebih dari 0.</p></div>
      ${sn ? `<div class="card"><h3 style="margin:0 0 8px">Angka saat posting</h3><div class="tw"><table><tbody>
        <tr><td>Harga perolehan</td><td class="num">${dspRp(sn.harga_perolehan)}</td></tr><tr><td>Akumulasi penyusutan</td><td class="num">${dspRp(sn.akumulasi)}</td></tr>
        <tr><td>Nilai buku</td><td class="num">${dspRp(sn.nilai_buku)}</td></tr><tr><td><b>Laba/rugi</b></td><td class="num"><b>${dspRp(sn.laba_rugi)}</b></td></tr></tbody></table></div></div>` : ""}
      <div class="card" id="pvc" ${S.pv ? "" : "hidden"}><h3 style="margin:0 0 8px">Perhitungan</h3>${pvHtml()}</div>`;
    bindForm();
  }

  function bindForm() {
    pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; S.pv = null; const c = $("#pvc"); if (c) c.hidden = true; });
    $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
    const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
    const po = $("#po"); if (po) po.onclick = () => save(true);
    const vd = $("#vd"); if (vd) vd.onclick = askVoid;
    const dl = $("#dl"); if (dl) dl.onclick = askDelete;
    const pv = $("#pv"); if (pv) pv.onclick = preview;
  }

  const showErr = e => { const el = $("#me"); const msg = errMsg(e); el ? el.innerHTML = `<div class="warn e">${esc(msg)}</div>` : toast(msg); };

  function check(forPreview) {
    const F = S.F, n = F.nilai_pelepasan.trim() || "0";
    if (!F.asset_id) return "Aset wajib dipilih.";
    if (!F.tanggal) return "Tanggal pelepasan wajib diisi.";
    if (!dspNum(n)) return "Nilai pelepasan harus angka tanpa pemisah ribuan, contoh 1500000.";
    if (forPreview) return null;
    if (!F.alasan.trim()) return "Alasan wajib diisi.";
    if (parseFloat(n) > 0 && !F.akun_penerimaan_id) return "Akun penerimaan wajib dipilih bila nilai pelepasan lebih dari 0.";
    return null;
  }

  async function preview() {
    const msg = check(true); if (msg) return showErr(new Error(msg));
    const F = S.F, qs = new URLSearchParams({ asset_id: F.asset_id, tanggal: F.tanggal, nilai_pelepasan: F.nilai_pelepasan.trim() || "0" });
    if (F.akun_penerimaan_id) qs.set("akun_penerimaan_id", F.akun_penerimaan_id);
    try { const r = await API.get(path + "/preview?" + qs); if (!alive()) return; S.pv = r.data; }
    catch (e) { if (!alive()) return; S.pv = { err: errMsg(e) }; }
    const c = $("#pvc"); if (c) { c.hidden = false; c.innerHTML = `<h3 style="margin:0 0 8px">Perhitungan</h3>${pvHtml()}`; }
  }

  async function save(thenPost) {
    if (S.busy) return; const F = S.F, msg = check(false);
    if (msg) return showErr(new Error(msg));
    S.busy = true; let saved = false;
    try {
      let id = F.id;
      if (!id || S.dirty) {
        const body = dspPayload(F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
        id = r.data.id; S.dirty = false; S.F = dspFromServer(r.data); saved = true;
      }
      if (thenPost) {
        const r = await API.post("/documents/asset_disposal/" + id + "/post");
        toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || ""));
        S.busy = false; return openDoc(id);
      }
      toast("Draft tersimpan"); S.busy = false; drawForm();
    } catch (e) { S.busy = false; if (saved) drawForm(); showErr(e); }
  }

  function askVoid() {
    const F = S.F;
    dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">Jurnal pembalik dibuat dan aset kembali berstatus aktif. Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok" disabled>Void</button></div>`);
    $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
    $("#ok").onclick = async () => {
      $("#ok").disabled = true;
      try {
        const r = await API.post("/documents/asset_disposal/" + F.id + "/void", { alasan: $("#rs").value.trim() });
        cl(); toast(r.data.status === "pending_approval" ? "Pembatalan diajukan untuk persetujuan" : "Dibatalkan, jurnal pembalik dibuat"); openDoc(F.id);
      } catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; }
    };
  }
  function askDelete() {
    const F = S.F;
    dlg(`<h3>Hapus draft ini?</h3><p style="color:var(--mut);margin:0 0 8px">Draft yang dihapus tidak bisa dikembalikan.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Hapus</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => {
      $("#ok").disabled = true;
      try { await API.del(path + "/" + F.id); cl(); toast("Draft dihapus"); S.view = "list"; S.dirty = false; loadList(false); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; }
    };
  }

  pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  loadList(false);
};
