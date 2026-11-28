/* Batch D: Permintaan Barang, Pekerjaan Pesanan (+ Penyelesaian), Penambahan Bahan Baku (StockB8, UC-48 dan UC-52).
   - permintaan_barang     -> /item-requests          (Draft -> Open -> Closed/Canceled; tanpa jurnal dan tanpa mutasi stok;
                                                       aksi /open, /close, /cancel {alasan}; izin aksi = update)
   - pekerjaan_pesanan     -> /work-orders            (Draft -> Posted -> Void; Posting/Void: /documents/work_order/{id}/post|void;
                                                       Dr Barang Dalam Proses, Cr Persediaan; ringkasan biaya: /work-orders/{id}/cost)
                              /work-order-completions (Penyelesaian, slug izin sama: pekerjaan_pesanan; /documents/work_order_completion/{id}/post|void)
   - penambahan_bahan_baku -> /work-order-additions   (Draft -> Posted -> Void; /documents/work_order_addition/{id}/post|void)
   Aturan backend yang diikuti UI (ItemRequestService, WorkOrderService, WorkOrderAdditionService, WorkOrderCompletionService, handler posting):
   * Barang harus bertipe barang dan aktif, gudang aktif, qty > 0 (maks 4 desimal), maksimal 200 baris. Kunci versi (version) pada simpan.
   * Permintaan Barang: nomor baru diberikan saat dibuka; kebutuhan_tanggal >= tanggal; batal/tutup hanya dari Open; batal wajib alasan.
   * Pekerjaan Pesanan tanpa BOM: bahan baku diinput manual. Void ditolak selama ada Penambahan atau Penyelesaian aktif (pesan dari server).
   * Penambahan: hanya untuk Pekerjaan Pesanan Posted dan belum selesai, tanggal >= tanggal Pekerjaan Pesanan.
   * Penyelesaian: satu penyelesaian aktif per pekerjaan; posting menandai pekerjaan selesai dan memasukkan barang jadi dengan harga = total bahan / qty hasil
     (dihitung server). Tidak ada fitur katalog terpisah, jadi penyelesaian dikelola di dalam layar Pekerjaan Pesanan.
   Daftar dokumen tidak punya filter per pekerjaan: Penambahan dan Penyelesaian milik sebuah pekerjaan dicari di sisi klien (maks 5 halaman x 100 baris).
   Dimuat setelah persediaan.js, invoice.js, payment.js (memakai psgOpt, psgRefs, psgUnit, psgMsg, psgShowErr, psgAskDelete, psgAskVoid, psgDocBtns,
   psgDocBanners, payBadge, STATUS, invRef, invKn, invToday, u4, f4, payInt, findFeature, show). Tidak bergantung pada sorder.js/sdeliv.js. */

const SB8_TOK = { n: 0 }, SB8_PRESET = { wo: null, doc: null };
const SB8_IR = { draft: ["Draft", "gr"], open: ["Open", "wn"], closed: ["Ditutup", "ok"], canceled: ["Dibatalkan", "er"] };
const sb8IrBadge = d => { const s = SB8_IR[d.status] || [d.status, "gr"]; return `<span class="bd ${s[1]}">${esc(s[0])}</span>`; };
const sb8Money = v => rp(u4(v) / 1e4);
const sb8Line = () => ({ item_id: "", warehouse_id: "", deskripsi: "", qty: "" });
const sb8S = v => v == null ? "" : String(v);

/* Ambil semua halaman daftar (maks `max` x 100 baris). more=true bila masih terpotong. */
async function sb8All(path, max = 5) {
  let out = [], before = null;
  try {
    for (let i = 0; i < max; i++) {
      const r = await API.get(path + (path.includes("?") ? "&" : "?") + "limit=100" + (before ? "&before_id=" + before : ""), { silent: true });
      out = out.concat(r.data || []); before = r.next_before_id || null;
      if (!before) break;
    }
    return { ok: true, list: out, more: !!before };
  } catch (e) { return { ok: false, list: [], more: false }; }
}
const sb8Refs = async () => { const r = await psgRefs(); r.items = r.items || { ok: false, list: [] }; return r; };

/* Baris rincian bersama (Permintaan: tanpa gudang baris; Pekerjaan dan Penambahan: dengan gudang baris dan kolom nilai setelah posting). */
function sb8LinesCard(F, R, o) {
  const d = o.ro ? "disabled" : "", ig = d || (R.items.ok ? "" : "disabled"), wg = d || (R.wh.ok ? "" : "disabled");
  return `<div class="card"><h3 style="margin:0 0 8px">${esc(o.title)}</h3><div class="tw"><table class="ln"><thead><tr><th>Barang *</th>${o.wh ? `<th>Gudang *</th>` : ""}<th>Deskripsi</th><th class="num">Qty *</th><th>Satuan</th>${o.dipenuhi ? `<th class="num">Qty dipenuhi</th>` : ""}${o.nilai ? `<th class="num">Nilai</th>` : ""}<th></th></tr></thead><tbody>
    ${F.lines.map((l, i) => `<tr>
      <td><select data-l="${i}:item_id" ${ig}>${psgOpt(R.items.list, l.item_id, invKn)}</select></td>
      ${o.wh ? `<td><select data-l="${i}:warehouse_id" ${wg}>${psgOpt(R.wh.list, l.warehouse_id, invKn)}</select></td>` : ""}
      <td><input data-l="${i}:deskripsi" maxlength="500" value="${esc(l.deskripsi)}" ${d}></td>
      <td><input data-l="${i}:qty" type="number" min="0" step="any" value="${esc(l.qty)}" style="width:110px;text-align:right" ${d}></td>
      <td id="un${i}">${esc(psgUnit(R, l.item_id))}</td>
      ${o.dipenuhi ? `<td class="num">${l.qty_dipenuhi == null ? "" : esc(f4(u4(l.qty_dipenuhi)))}</td>` : ""}
      ${o.nilai ? `<td class="num">${l.nilai == null ? "" : sb8Money(l.nilai)}</td>` : ""}
      <td>${o.ro || F.lines.length < 2 ? "" : `<button class="btn" data-rm="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`).join("")}
    ${o.nilai ? `<tr><td colspan="${3 + (o.wh ? 1 : 0) + (o.dipenuhi ? 1 : 0) + 1}"><b>Total nilai bahan</b></td><td class="num"><b>${rp(F.lines.reduce((a, l) => a + u4(l.nilai), 0) / 1e4)}</b></td><td></td></tr>` : ""}</tbody></table></div>
    ${o.ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="al">+ Tambah baris</button></p>`}${o.note ? `<div class="warn i">${esc(o.note)}</div>` : ""}</div>`;
}
function sb8BindCommon(S, drawForm, back) {
  pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
  pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
    const [i, k] = el.dataset.l.split(":"), l = S.F.lines[+i]; l[k] = el.value; S.dirty = true;
    if (k === "item_id") { const u = $("#un" + i); if (u) u.textContent = psgUnit(S.R, l.item_id); }
  });
  pg.querySelectorAll("[data-rm]").forEach(b => b.onclick = () => { S.F.lines.splice(+b.dataset.rm, 1); S.dirty = true; drawForm(); });
  const al = $("#al"); if (al) al.onclick = () => { S.F.lines.push(sb8Line()); S.dirty = true; drawForm(); };
  $("#bk").onclick = back;
}
function sb8CheckLines(F, wh) {
  if (!F.lines.length) return "Minimal satu baris.";
  for (let i = 0; i < F.lines.length; i++) {
    const l = F.lines[i];
    if (!l.item_id) return "Baris " + (i + 1) + ": barang wajib dipilih.";
    if (wh && !l.warehouse_id) return "Baris " + (i + 1) + ": gudang wajib dipilih.";
    if (!(u4(l.qty) > 0)) return "Baris " + (i + 1) + ": qty harus lebih dari 0.";
  }
  return null;
}
const sb8LinesOut = (F, wh) => F.lines.map(l => { const o = { item_id: payInt(l.item_id), deskripsi: l.deskripsi.trim() || null, qty: f4(u4(l.qty)) }; if (wh) o.warehouse_id = payInt(l.warehouse_id); return o; });
const sb8LinesIn = (arr, wh) => { const out = (arr || []).map(l => Object.assign(sb8Line(), { item_id: sb8S(l.item_id), warehouse_id: wh ? sb8S(l.warehouse_id) : "", deskripsi: sb8S(l.deskripsi), qty: f4(u4(l.qty)), nilai: l.nilai, qty_dipenuhi: l.qty_dipenuhi })); return out.length ? out : [sb8Line()]; };

/* ====================================================================== Permintaan Barang */
const irBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), kebutuhan_tanggal: "", warehouse_id: "", keterangan: "", pemohon_id: null, alasan_batal: null, lines: [sb8Line()] });
function irFromServer(d) {
  const F = irBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, kebutuhan_tanggal: sb8S(d.kebutuhan_tanggal), warehouse_id: sb8S(d.warehouse_id), keterangan: sb8S(d.keterangan), pemohon_id: d.pemohon_id, alasan_batal: d.alasan_batal || null });
  F.lines = sb8LinesIn(d.lines, false); return F;
}
function irPayload(F) {
  const o = { tanggal: F.tanggal, kebutuhan_tanggal: F.kebutuhan_tanggal || null, warehouse_id: payInt(F.warehouse_id), keterangan: F.keterangan.trim() || null, lines: sb8LinesOut(F, false) };
  if (F.id) o.version = F.version;
  return o;
}
function irAskCancel(F, reopen) {
  dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">Permintaan barang yang dibatalkan tidak bisa dibuka lagi. Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" maxlength="500" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok" disabled>Batalkan</button></div>`);
  $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
  $("#ok").onclick = async () => {
    $("#ok").disabled = true;
    try { await API.post("/item-requests/" + F.id + "/cancel", { alasan: $("#rs").value.trim() }); cl(); toast("Permintaan barang dibatalkan"); reopen(F.id); }
    catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
  };
}
function irScreen() {
  return async function (f, m, j) {
    const tok = ++SB8_TOK.n, alive = () => tok === SB8_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    irScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/item-requests";
    const refs = async () => S.R || (S.R = await sb8Refs());

    async function loadList(more) {
      S.loading = true; S.err = null;
      try {
        const qs = new URLSearchParams(); qs.set("limit", "50");
        if (S.status) qs.set("status", S.status);
        if (more && S.next) qs.set("before_id", S.next);
        const [r] = await Promise.all([API.get(path + "?" + qs), refs()]);
        if (!alive()) return;
        S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
      } catch (e) { if (!alive()) return; S.err = e.message || "Gagal memuat data."; }
      S.loading = false; drawList();
    }
    function drawList() {
      if (!alive() || S.view !== "list") return;
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Permintaan baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(SB8_IR).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(SB8_IR[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Dibutuhkan</th><th>Gudang</th><th>Keterangan</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(d.kebutuhan_tanggal || "-")}</td><td>${d.warehouse_id ? esc(psgWh(S.R, d.warehouse_id)) : "-"}</td><td>${esc(d.keterangan || "-")}</td><td>${sb8IrBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada permintaan barang${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} permintaan</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }
    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = irBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = irFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const live = F.id && F.status === "open", title = F.id ? (F.nomor || "Draft") : "Baru";
      const btns = `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${draft && F.id && can_("update") ? `<button class="btn p" id="op">Buka (Open)</button> ` : ""}${live && can_("update") ? `<button class="btn" id="cs">Tutup permintaan</button> <button class="btn" id="cn">Batalkan</button> ` : ""}${draft && F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus draft</button>` : ""}`;
      pg.innerHTML = head(f, m, btns) +
        `<div class="card"><h3 style="margin:0 0 10px">Permintaan ${esc(title)} ${F.id ? sb8IrBadge(F) : ""}</h3>
        ${F.status === "canceled" && F.alasan_batal ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_batal)}</div>` : ""}
        ${F.status === "open" ? `<div class="warn i">Permintaan sudah dibuka dan tidak bisa diubah. Tutup bila sudah terpenuhi, atau batalkan dengan alasan.</div>` : ""}
        ${F.status === "closed" ? `<div class="warn i">Permintaan sudah ditutup.</div>` : ""}
        ${f.j ? `<div class="warn i">Pola jurnal: ${esc(f.j)}</div>` : ""}
        ${[["Barang", R.items], ["Gudang", R.wh]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Tanggal dibutuhkan</span><input type="date" data-f="kebutuhan_tanggal" value="${esc(F.kebutuhan_tanggal)}" ${d}></label>
        <label><span>Gudang</span><select data-f="warehouse_id" ${d || (R.wh.ok ? "" : "disabled")}>${psgOpt(R.wh.list, F.warehouse_id, invKn)}</select></label>
        ${F.pemohon_id ? `<label><span>Pemohon (ID pengguna)</span><input value="#${esc(F.pemohon_id)}" disabled></label>` : ""}
        <label style="grid-column:1/-1"><span>Keterangan</span><input data-f="keterangan" maxlength="500" value="${esc(F.keterangan)}" ${d}></label></div></div>
        ${sb8LinesCard(F, R, { title: "Barang diminta", ro, wh: false, dipenuhi: !!F.id && !draft, note: draft ? "Tanpa jurnal dan tanpa mutasi stok. Nomor diberikan saat permintaan dibuka." : "" })}`;
      bind();
    }
    function bind() {
      sb8BindCommon(S, drawForm, () => { S.view = "list"; S.dirty = false; loadList(false); });
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const op = $("#op"); if (op) op.onclick = () => save(true);
      const cn = $("#cn"); if (cn) cn.onclick = () => irAskCancel(S.F, openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; S.dirty = false; loadList(false); });
      const cs = $("#cs"); if (cs) cs.onclick = async () => {
        try { await API.post(path + "/" + S.F.id + "/close"); toast("Permintaan ditutup"); openDoc(S.F.id); } catch (e) { psgShowErr(e); }
      };
    }
    function check() {
      const F = S.F;
      if (!F.tanggal) return "Tanggal wajib diisi.";
      if (F.kebutuhan_tanggal && F.kebutuhan_tanggal < F.tanggal) return "Tanggal dibutuhkan tidak boleh lebih awal dari tanggal permintaan.";
      return sb8CheckLines(F, false);
    }
    async function save(thenOpen) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = irPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = irFromServer(r.data); saved = true;
        }
        if (thenOpen) {
          const r = await API.post(path + "/" + id + "/open");
          toast("Permintaan dibuka sebagai " + (r.data.nomor || "")); S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}
SCREENS["permintaan_barang"] = irScreen();

/* ====================================================================== Pekerjaan Pesanan (+ Penyelesaian) */
const woBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), item_hasil_id: "", warehouse_hasil_id: "", qty_rencana: "", memo: "", is_selesai: false, tanggal_selesai: null, alasan_void: null, lines: [sb8Line()] });
function woFromServer(d) {
  const F = woBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, item_hasil_id: sb8S(d.item_hasil_id), warehouse_hasil_id: sb8S(d.warehouse_hasil_id), qty_rencana: f4(u4(d.qty_rencana)), memo: sb8S(d.memo), is_selesai: !!d.is_selesai, tanggal_selesai: d.tanggal_selesai || null, alasan_void: d.alasan_void || null });
  F.lines = sb8LinesIn(d.materials, true); return F;
}
function woPayload(F) {
  const o = { tanggal: F.tanggal, item_hasil_id: payInt(F.item_hasil_id), warehouse_hasil_id: payInt(F.warehouse_hasil_id), qty_rencana: f4(u4(F.qty_rencana)), memo: F.memo.trim() || null, materials: sb8LinesOut(F, true) };
  if (F.id) o.version = F.version;
  return o;
}
const woState = d => d.status !== "posted" ? payBadge(d) : (d.is_selesai ? `<span class="bd ok">Selesai</span>` : `<span class="bd wn">Berjalan</span>`);
const WOC_PATH = "/work-order-completions";

/* Dialog Penyelesaian: buat atau ubah draft. wo = Pekerjaan Pesanan (form), c = penyelesaian draft atau null. */
function woCompDlg(S, wo, c, can_, done) {
  const R = S.R, whs = R.wh.list, v = c || { tanggal: invToday() > wo.tanggal ? invToday() : wo.tanggal, warehouse_id: wo.warehouse_hasil_id, qty_hasil: wo.qty_rencana, memo: "" };
  dlg(`<h3>${c ? "Ubah" : "Buat"} penyelesaian ${esc(wo.nomor || "")}</h3><p style="color:var(--mut);margin:0 0 8px">Barang jadi masuk stok dengan harga = total bahan (awal + tambahan) dibagi qty hasil; dihitung server saat posting.</p>
    <div id="de"></div><div class="gh">
    <label><span>Tanggal *</span><input type="date" id="cpt" value="${esc(v.tanggal)}"></label>
    <label><span>Gudang hasil</span><select id="cpw" ${R.wh.ok ? "" : "disabled"}>${psgOpt(whs, sb8S(v.warehouse_id), invKn)}</select></label>
    <label><span>Qty hasil *</span><input type="number" min="0" step="any" id="cpq" value="${esc(sb8S(v.qty_hasil))}" style="text-align:right"></label>
    <label style="grid-column:1/-1"><span>Memo</span><input id="cpm" maxlength="500" value="${esc(sb8S(v.memo))}"></label></div>
    <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn" id="cps">Simpan draft</button> ${can_("post") ? `<button class="btn p" id="cpp">${c ? "Posting" : "Simpan &amp; posting"}</button>` : ""}</div>`);
  $("#x").onclick = cl;
  let busy = false;
  const go = async thenPost => {
    if (busy) return;
    const t = $("#cpt").value, q = $("#cpq").value;
    if (!t) return $("#de").innerHTML = `<div class="warn e">Tanggal wajib diisi.</div>`;
    if (t < wo.tanggal) return $("#de").innerHTML = `<div class="warn e">Tanggal penyelesaian tidak boleh sebelum tanggal Pekerjaan Pesanan (${esc(wo.tanggal)}).</div>`;
    if (!(u4(q) > 0)) return $("#de").innerHTML = `<div class="warn e">Qty hasil harus lebih dari 0.</div>`;
    busy = true; let id = c && c.id, saved = false;
    try {
      const body = { work_order_id: wo.id, tanggal: t, warehouse_id: payInt($("#cpw").value), qty_hasil: f4(u4(q)), memo: $("#cpm").value.trim() || null };
      if (c) body.version = c.version;
      const r = c ? await API.put(WOC_PATH + "/" + c.id, body) : await API.post(WOC_PATH, body);
      id = r.data.id; saved = true;
      if (thenPost) { const p = await API.post("/documents/work_order_completion/" + id + "/post"); toast(p.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (p.data.nomor || "")); }
      else toast("Draft penyelesaian tersimpan");
      cl(); done();
    } catch (e) { busy = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; if (saved) { c = { id, version: (c ? c.version : 0) + 1 }; done(true); } }
  };
  $("#cps").onclick = () => go(false);
  const cp = $("#cpp"); if (cp) cp.onclick = () => go(true);
}
function woScreen() {
  return async function (f, m, j) {
    const tok = ++SB8_TOK.n, alive = () => tok === SB8_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, X: null, busy: false, dirty: false };
    woScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/work-orders";
    const refs = async () => S.R || (S.R = await sb8Refs());
    const itemName = id => { const it = ((S.R && S.R.items.list) || []).find(x => String(x.id) === String(id)); return it ? invKn(it) : "#" + id; };

    async function loadList(more) {
      S.loading = true; S.err = null;
      try {
        const qs = new URLSearchParams(); qs.set("limit", "50");
        if (S.status) qs.set("status", S.status);
        if (more && S.next) qs.set("before_id", S.next);
        const [r] = await Promise.all([API.get(path + "?" + qs), refs()]);
        if (!alive()) return;
        S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
      } catch (e) { if (!alive()) return; S.err = e.message || "Gagal memuat data."; }
      S.loading = false; drawList();
    }
    function drawList() {
      if (!alive() || S.view !== "list") return;
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Pekerjaan baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Barang hasil</th><th>Gudang hasil</th><th class="num">Qty rencana</th><th>Selesai</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(itemName(d.item_hasil_id))}</td><td>${esc(psgWh(S.R, d.warehouse_hasil_id))}</td><td class="num">${esc(f4(u4(d.qty_rencana)))}</td><td>${esc(d.tanggal_selesai || "-")}</td><td>${woState(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada pekerjaan pesanan${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} pekerjaan</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }
    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = woBlank(); S.X = null; S.dirty = false; drawForm(); }
    async function loadExtras(F) {   // biaya bahan, penambahan, dan penyelesaian milik pekerjaan ini (hanya untuk dokumen Posted)
      const X = { cost: null, adds: { ok: false, list: [], more: false }, comps: { ok: false, list: [], more: false } };
      const t = [];
      t.push(API.get(path + "/" + F.id + "/cost", { silent: true }).then(r => { X.cost = r.data; }).catch(() => { }));
      t.push(sb8All("/work-order-additions").then(r => { X.adds = r; }));
      t.push(sb8All(WOC_PATH).then(r => { X.comps = r; }));
      await Promise.all(t); return X;
    }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        const F = woFromServer(r.data);
        S.X = F.status === "posted" ? await loadExtras(F) : null;
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = F; drawForm();
      } catch (e) { toast(e.message); }
    }
    const myAdds = () => S.X.adds.list.filter(a => a.work_order_id === S.F.id);
    const myComp = () => S.X.comps.list.filter(c => c.work_order_id === S.F.id && c.status !== "void").sort((a, b) => b.id - a.id)[0] || null;

    function extrasHtml(F) {
      const X = S.X; if (!X) return "";
      const adds = myAdds(), c = myComp(), running = !F.is_selesai;
      const canAdd = running && can("penambahan_bahan_baku", "create"), canComp = running && !c && can_("create");
      const compBtns = c ? `${c.status === "draft" && can_("update") ? `<button class="btn" id="ce">Ubah</button> ` : ""}${c.status === "draft" && can_("post") ? `<button class="btn p" id="cp">Posting</button> ` : ""}${c.status === "draft" && can_("delete") ? `<button class="btn d" id="cd">Hapus draft</button>` : ""}${c.status === "posted" && can_("void") ? `<button class="btn d" id="cv">Void penyelesaian</button>` : ""}` : "";
      return `<div class="card"><h3 style="margin:0 0 8px">Biaya bahan (Barang Dalam Proses)</h3>
        ${X.cost ? `<div class="gh"><label><span>Bahan awal</span><input value="${esc(sb8Money(X.cost.bahan_awal))}" disabled></label><label><span>Penambahan bahan (Posted)</span><input value="${esc(sb8Money(X.cost.bahan_tambahan))}" disabled></label><label><span>Total BDP</span><input value="${esc(sb8Money(X.cost.total_bdp))}" disabled></label></div>` : `<div class="warn">Ringkasan biaya tidak bisa dimuat.</div>`}</div>
        <div class="card"><h3 style="margin:0 0 8px">Penambahan bahan baku ${canAdd ? `<button class="btn" id="na" style="float:right">+ Penambahan</button>` : ""}</h3>
        ${!X.adds.ok ? `<div class="warn">Daftar penambahan tidak bisa dimuat (tanpa hak lihat).</div>` : adds.length ? `<div class="tw"><table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Memo</th><th>Status</th></tr></thead><tbody>${adds.map(a => `<tr class="arow" data-id="${a.id}" tabindex="0"><td><b>${esc(a.nomor || "(Draft)")}</b></td><td>${esc(a.tanggal)}</td><td>${esc(a.memo || "-")}</td><td>${payBadge(a)}</td></tr>`).join("")}</tbody></table></div>` : `<div class="empty">Belum ada penambahan bahan.</div>`}
        ${X.adds.more ? `<div class="warn i">Pencarian penambahan dibatasi 500 dokumen terbaru; yang lebih lama bisa tidak tampil di sini.</div>` : ""}</div>
        <div class="card"><h3 style="margin:0 0 8px">Penyelesaian ${canComp ? `<button class="btn p" id="nc" style="float:right">Buat penyelesaian</button>` : ""}</h3>
        ${!X.comps.ok ? `<div class="warn">Daftar penyelesaian tidak bisa dimuat.</div>` : c ? `<div class="tw"><table><thead><tr><th>Nomor</th><th>Tanggal</th><th class="num">Qty hasil</th><th class="num">Harga satuan</th><th class="num">Nilai</th><th>Status</th></tr></thead><tbody><tr><td><b>${esc(c.nomor || "(Draft)")}</b></td><td>${esc(c.tanggal)}</td><td class="num">${esc(f4(u4(c.qty_hasil)))}</td><td class="num">${c.status === "posted" ? sb8Money(c.harga_satuan) : "-"}</td><td class="num">${c.status === "posted" ? sb8Money(c.nilai) : "-"}</td><td>${payBadge(c)}</td></tr></tbody></table></div><p style="margin:10px 0 0">${compBtns}</p>` : `<div class="empty">${F.is_selesai ? "Pekerjaan sudah selesai." : "Belum ada penyelesaian."}</div>`}
        ${X.comps.more ? `<div class="warn i">Pencarian penyelesaian dibatasi 500 dokumen terbaru; yang lebih lama bisa tidak tampil di sini.</div>` : ""}<div id="ce2"></div></div>`;
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "Draft") : "Baru";
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Pekerjaan ${esc(title)} ${F.id ? woState(F) : ""}</h3>${psgDocBanners(F, f)}
        ${F.status === "posted" && F.is_selesai ? `<div class="warn i">Pekerjaan selesai pada ${esc(F.tanggal_selesai || "-")}. Penambahan bahan tidak bisa dibuat lagi.</div>` : ""}
        ${F.status === "posted" ? `<div class="warn i">Bahan sudah keluar dari persediaan ke Barang Dalam Proses. Void ditolak server selama ada Penambahan atau Penyelesaian aktif.</div>` : ""}
        ${[["Barang", R.items], ["Gudang", R.wh]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Tanggal mulai *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Barang hasil *</span><select data-f="item_hasil_id" ${d || (R.items.ok ? "" : "disabled")}>${psgOpt(R.items.list, F.item_hasil_id, invKn)}</select></label>
        <label><span>Gudang hasil *</span><select data-f="warehouse_hasil_id" ${d || (R.wh.ok ? "" : "disabled")}>${psgOpt(R.wh.list, F.warehouse_hasil_id, invKn)}</select></label>
        <label><span>Qty rencana *</span><input type="number" min="0" step="any" data-f="qty_rencana" value="${esc(F.qty_rencana)}" style="text-align:right" ${d}></label>
        <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        ${sb8LinesCard(F, R, { title: "Bahan baku (input manual, tanpa BOM)", ro, wh: true, nilai: F.status === "posted" && F.lines.every(l => l.nilai != null), note: draft ? "Posting mengeluarkan bahan dari gudang pada HPP rata-rata: Dr Barang Dalam Proses, Cr Persediaan. Nilai dihitung server." : "" })}
        ${extrasHtml(F)}`;
      bind();
    }
    function bind() {
      const F = S.F;
      sb8BindCommon(S, drawForm, () => { S.view = "list"; S.dirty = false; loadList(false); });
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(F, "work_order", "Jurnal pembalik dibuat dan bahan kembali ke persediaan. Ditolak bila masih ada Penambahan atau Penyelesaian aktif.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, F, () => { S.view = "list"; S.dirty = false; loadList(false); });
      if (!S.X) return;
      const reload = () => openDoc(F.id);
      const na = $("#na"); if (na) na.onclick = () => { SB8_PRESET.wo = F.id; const t = findFeature("penambahan_bahan_baku"); if (t) show(t[0], t[1]); };
      pg.querySelectorAll(".arow").forEach(r => { const o = () => { if (!can("penambahan_bahan_baku", "view")) return; SB8_PRESET.doc = +r.dataset.id; const t = findFeature("penambahan_bahan_baku"); if (t) show(t[0], t[1]); }; r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      const c = myComp();
      const nc = $("#nc"); if (nc) nc.onclick = () => woCompDlg(S, F, null, can_, ok => reload());
      const ce = $("#ce"); if (ce) ce.onclick = () => woCompDlg(S, F, c, can_, ok => reload());
      const cdl = $("#cd"); if (cdl) cdl.onclick = () => psgAskDelete(WOC_PATH, c, reload);
      const cv = $("#cv"); if (cv) cv.onclick = () => psgAskVoid(c, "work_order_completion", "Jurnal pembalik dibuat, barang jadi keluar dari stok, dan pekerjaan kembali berjalan.", reload);
      const cp = $("#cp"); if (cp) cp.onclick = async () => {
        if (S.busy) return; S.busy = true;
        try { const r = await API.post("/documents/work_order_completion/" + c.id + "/post"); toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || "")); S.busy = false; reload(); }
        catch (e) { S.busy = false; const el = $("#ce2"); if (el) el.innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; else psgShowErr(e); }
      };
    }
    function check() {
      const F = S.F;
      if (!F.tanggal) return "Tanggal mulai wajib diisi.";
      if (!F.item_hasil_id) return "Barang hasil wajib dipilih.";
      if (!F.warehouse_hasil_id) return "Gudang hasil wajib dipilih.";
      if (!(u4(F.qty_rencana) > 0)) return "Qty rencana harus lebih dari 0.";
      return sb8CheckLines(F, true);
    }
    async function save(thenPost) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = woPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = woFromServer(r.data); saved = true;
        }
        if (thenPost) {
          const r = await API.post("/documents/work_order/" + id + "/post");
          toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || ""));
          S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}
SCREENS["pekerjaan_pesanan"] = woScreen();

/* ====================================================================== Penambahan Bahan Baku */
const adBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), work_order_id: "", memo: "", alasan_void: null, lines: [sb8Line()] });
function adFromServer(d) {
  const F = adBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, work_order_id: sb8S(d.work_order_id), memo: sb8S(d.memo), alasan_void: d.alasan_void || null });
  F.lines = sb8LinesIn(d.lines, true); return F;
}
function adPayload(F) {
  const o = { work_order_id: payInt(F.work_order_id), tanggal: F.tanggal, memo: F.memo.trim() || null, lines: sb8LinesOut(F, true) };
  if (F.id) o.version = F.version;
  return o;
}
function adScreen() {
  return async function (f, m, j) {
    const tok = ++SB8_TOK.n, alive = () => tok === SB8_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    adScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/work-order-additions";
    const refs = async () => S.R || (S.R = await (async () => {
      const [base, wo] = await Promise.all([sb8Refs(), sb8All("/work-orders?status=posted")]);
      return Object.assign(base, { wo });
    })());
    const woNo = id => { const w = ((S.R && S.R.wo.list) || []).find(x => x.id === id); return w ? (w.nomor || "(Draft)") : "#" + id; };
    const woLb = w => (w.nomor || "(Draft)") + " - " + ((((S.R.items.list) || []).find(x => String(x.id) === String(w.item_hasil_id)) || {}).nama || "#" + w.item_hasil_id);

    async function loadList(more) {
      S.loading = true; S.err = null;
      try {
        const qs = new URLSearchParams(); qs.set("limit", "50");
        if (S.status) qs.set("status", S.status);
        if (more && S.next) qs.set("before_id", S.next);
        const [r] = await Promise.all([API.get(path + "?" + qs), refs()]);
        if (!alive()) return;
        S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
      } catch (e) { if (!alive()) return; S.err = e.message || "Gagal memuat data."; }
      S.loading = false; drawList();
    }
    function drawList() {
      if (!alive() || S.view !== "list") return;
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Penambahan baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pekerjaan pesanan</th><th>Memo</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(woNo(d.work_order_id))}</td><td>${esc(d.memo || "-")}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada penambahan bahan baku${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} penambahan</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }
    async function openNew(woId) {
      await refs(); if (!alive()) return;
      S.view = "form"; S.F = adBlank(); S.dirty = false;
      if (woId) { S.F.work_order_id = String(woId); const w = S.R.wo.list.find(x => x.id === woId); if (w && w.tanggal > S.F.tanggal) S.F.tanggal = w.tanggal; S.dirty = true; }
      drawForm();
    }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = adFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "Draft") : "Baru";
      const run = R.wo.list.filter(w => !w.is_selesai || String(w.id) === String(F.work_order_id));
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Penambahan ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${[["Barang", R.items], ["Gudang", R.wh], ["Pekerjaan pesanan", R.wo]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}
        ${R.wo.more ? `<div class="warn i">Pemilih pekerjaan dibatasi 500 pekerjaan Posted terbaru.</div>` : ""}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Pekerjaan pesanan *</span><select data-f="work_order_id" ${d || (R.wo.ok ? "" : "disabled")}>${psgOpt(run, F.work_order_id, woLb)}</select></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        ${sb8LinesCard(F, R, { title: "Bahan tambahan", ro, wh: true, nilai: F.status === "posted" && F.lines.every(l => l.nilai != null), note: draft ? "Hanya untuk pekerjaan Posted yang belum selesai. Jurnal sama dengan bahan awal: Dr Barang Dalam Proses, Cr Persediaan; nilai dihitung server saat posting." : "" })}`;
      bind();
    }
    function bind() {
      sb8BindCommon(S, drawForm, () => { S.view = "list"; S.dirty = false; loadList(false); });
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "work_order_addition", "Jurnal pembalik dibuat dan bahan kembali ke persediaan. Ditolak bila pekerjaan sudah diselesaikan.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; S.dirty = false; loadList(false); });
    }
    function check() {
      const F = S.F;
      if (!F.work_order_id) return "Pekerjaan pesanan wajib dipilih.";
      if (!F.tanggal) return "Tanggal wajib diisi.";
      const w = S.R.wo.list.find(x => String(x.id) === String(F.work_order_id));
      if (w && F.tanggal < w.tanggal) return "Tanggal penambahan tidak boleh sebelum tanggal Pekerjaan Pesanan (" + w.tanggal + ").";
      return sb8CheckLines(F, true);
    }
    async function save(thenPost) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = adPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = adFromServer(r.data); saved = true;
        }
        if (thenPost) {
          const r = await API.post("/documents/work_order_addition/" + id + "/post");
          toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || ""));
          S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    if (SB8_PRESET.doc) { const id = SB8_PRESET.doc; SB8_PRESET.doc = null; await refs(); if (alive()) return openDoc(id); return; }
    if (SB8_PRESET.wo) { const id = SB8_PRESET.wo; SB8_PRESET.wo = null; await refs(); if (alive()) return openNew(id); return; }
    loadList(false);
  };
}
SCREENS["penambahan_bahan_baku"] = adScreen();
