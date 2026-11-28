/* Langkah 7a: layar Pesanan Pembelian (PO).
   - pesanan_pembelian -> /purchase-orders  (Draft -> Open -> Partial -> Closed / Canceled; tanpa jurnal, tanpa stok)
   Aturan backend yang diikuti UI:
   * Nomor PO keluar saat dokumen di-Open (bukan saat Draft). Hanya Draft yang boleh diubah atau dihapus.
   * Open/Partial: boleh Tutup manual (sisa tidak akan diterima) atau Batalkan (alasan wajib; ditolak bila ada Penerimaan/Uang Muka aktif).
   * Qty, harga, diskon dikirim sebagai string maksimal 4 desimal; qty_diterima dan qty_sisa hanya tampil setelah Open.
   7b menambah penerimaan_barang -> /goods-receipts (Draft -> Posted -> Void; Posting/Void: /documents/goods_receipt/{id}/post|void).
   7c menambah uang_muka_pembelian -> /purchase-down-payments (Posting/Void: /documents/purchase_down_payment/{id}/post|void) dan
   perintah_pembayaran -> /payment-orders (Draft -> Open -> Eksekusi / Batal; tanpa jurnal).
   Dimuat setelah persediaan.js (memakai psgOpt, psgMsg, psgShowErr, psgAskDelete, invRef, invKn, invToday, u4, f4, payInt, STATUS). */

const PBO_TOK = { n: 0 }, PBR_PRESET = { po: null };
const PBO_ST = { draft: ["Draft", "gr"], open: ["Open", "wn"], partial: ["Sebagian", "wn"], closed: ["Selesai", "ok"], canceled: ["Dibatalkan", "er"] };
const pboBadge = d => { const s = PBO_ST[d.status] || [d.status, "gr"]; return `<span class="bd ${s[1]}">${esc(s[0])}</span>`; };
const pboLine = () => ({ item_id: "", account_id: "", deskripsi: "", qty: "", harga: "", diskon_persen: "", tax_code_id: "", warehouse_id: "", qty_diterima: null, qty_sisa: null });
const pboBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), contact_id: "", tanggal_diharapkan: "", payment_term_id: "", diskon: "", memo: "", lines: [pboLine()], tot: null, alasan_batal: null });
function pboFromServer(d) {
  const s = v => v == null ? "" : String(v), n4 = v => v == null || v === "" ? "" : f4(u4(v)), F = pboBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, contact_id: s(d.contact_id), tanggal_diharapkan: s(d.tanggal_diharapkan),
    payment_term_id: s(d.payment_term_id), diskon: u4(d.diskon) ? n4(d.diskon) : "", memo: s(d.memo), alasan_batal: d.alasan_batal || null,
    tot: { subtotal: d.subtotal, diskon: d.diskon, dpp: d.dpp, pajak: d.total_pajak, total: d.total } });
  F.lines = (d.lines || []).map(l => ({ item_id: s(l.item_id), account_id: s(l.account_id), deskripsi: s(l.deskripsi), qty: n4(l.qty), harga: n4(l.harga),
    diskon_persen: u4(l.diskon_persen) ? n4(l.diskon_persen) : "", tax_code_id: s(l.tax_code_id), warehouse_id: s(l.warehouse_id), qty_diterima: l.qty_diterima, qty_sisa: l.qty_sisa }));
  if (!F.lines.length) F.lines = [pboLine()];
  return F;
}
function pboPayload(F) {
  const o = { tanggal: F.tanggal, contact_id: payInt(F.contact_id), tanggal_diharapkan: F.tanggal_diharapkan || null, payment_term_id: payInt(F.payment_term_id),
    memo: F.memo.trim() || null,
    lines: F.lines.map(l => ({ item_id: payInt(l.item_id), account_id: payInt(l.account_id), deskripsi: l.deskripsi.trim() || null, qty: f4(u4(l.qty)),
      harga: l.harga === "" ? null : f4(u4(l.harga)), diskon_persen: l.diskon_persen === "" ? null : f4(u4(l.diskon_persen)),
      tax_code_id: payInt(l.tax_code_id), warehouse_id: payInt(l.warehouse_id) })) };
  if (F.diskon !== "") o.diskon = f4(u4(F.diskon));
  if (F.id) o.version = F.version;
  return o;
}
const pboEst = l => (u4(l.qty) / 1e4) * (u4(l.harga) / 1e4) * (1 - (u4(l.diskon_persen) / 1e4) / 100);

function pboAskCancel(F, reopen) {
  dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">PO dibatalkan tidak bisa dibuka lagi. Ditolak bila sudah ada Penerimaan Barang atau Uang Muka aktif. Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Kembali</button> <button class="btn p" id="ok" disabled>Batalkan PO</button></div>`);
  $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
  $("#ok").onclick = async () => {
    $("#ok").disabled = true;
    try { await API.post("/purchase-orders/" + F.id + "/cancel", { alasan: $("#rs").value.trim() }); cl(); toast("PO dibatalkan"); reopen(F.id); }
    catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
  };
}

function pboScreen() {
  return async function (f, m, j) {
    const tok = ++PBO_TOK.n, alive = () => tok === PBO_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    pboScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/purchase-orders";
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, items, units, wh, tax, terms] = await Promise.all([invRef("/suppliers?limit=100"), invRef("/items?limit=100&is_aktif=1"), invRef("/units?limit=100"),
        invRef("/warehouses?limit=100"), invRef("/tax-codes?aktif=1"), invRef("/payment-terms?aktif=1")]);
      return { party, items, units, wh, tax, terms };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };
    const unitOf = id => { const it = ((S.R && S.R.items.list) || []).find(x => String(x.id) === String(id)); if (!it) return ""; const u = S.R.units.list.find(x => x.id === it.unit_id); return u ? (u.kode || u.nama) : ""; };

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ PO baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(PBO_ST).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(PBO_ST[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pemasok</th><th>Diharapkan</th><th class="num">Total</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td>${esc(d.tanggal_diharapkan || "-")}</td><td class="num">${rp(u4(d.total) / 1e4)}</td><td>${pboBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada pesanan pembelian${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} PO</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = pboBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = pboFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const live = F.id && !draft, act = live && (F.status === "open" || F.status === "partial") && can_("update");
      const lock = x => d || (x.ok ? "" : "disabled"), title = F.id ? (F.nomor || "Draft") : "Baru";
      const est = F.lines.reduce((a, l) => a + pboEst(l), 0);
      const btns = `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${draft && F.id && can_("update") ? `<button class="btn p" id="op">Buka PO (Open)</button> ` : ""}${act ? `${can("penerimaan_barang", "create") ? `<button class="btn p" id="gr">Buat Penerimaan Barang</button> ` : ""}<button class="btn" id="cs">Tutup PO</button> <button class="btn" id="cn">Batalkan</button> ` : ""}${draft && F.id && can_("delete") ? `<button class="btn" id="dl">Hapus draft</button>` : ""}`;
      pg.innerHTML = head(f, m, btns) +
        `<div class="card"><h3 style="margin:0 0 10px">PO ${esc(title)} ${F.id ? pboBadge(F) : ""}</h3>
        ${F.status === "canceled" && F.alasan_batal ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_batal)}</div>` : ""}
        ${live && F.status !== "canceled" ? `<div class="warn i">PO sudah dibuka dan tidak bisa diubah. Penerimaan Barang dan Faktur Pembelian dibuat dari PO ini.</div>` : ""}
        ${[["Pemasok", R.party], ["Barang", R.items]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Pemasok *</span><select data-f="contact_id" ${lock(R.party)}>${psgOpt(R.party.list.map(x => ({ id: x.contact_id, kode: x.kode, nama: x.nama })), F.contact_id, invKn)}</select></label>
        <label><span>Tanggal PO *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Tanggal diharapkan</span><input type="date" data-f="tanggal_diharapkan" value="${esc(F.tanggal_diharapkan)}" ${d}></label>
        <label><span>Syarat pembayaran</span><select data-f="payment_term_id" ${lock(R.terms)}>${psgOpt(R.terms.list, F.payment_term_id, x => x.nama)}</select></label>
        <label><span>Diskon dokumen (Rp)</span><input type="number" min="0" step="any" data-f="diskon" value="${esc(F.diskon)}" ${d}></label>
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Rincian</h3><div class="tw"><table class="ln"><thead><tr><th>Barang *</th><th>Deskripsi</th><th class="num">Qty *</th><th>Sat</th><th class="num">Harga</th><th class="num">Disk %</th><th>Pajak</th><th>Gudang</th><th class="num">Perkiraan</th>${live ? `<th class="num">Diterima</th><th class="num">Sisa</th>` : ""}<th></th></tr></thead><tbody>
        ${F.lines.map((l, i) => `<tr>
          <td><select data-l="${i}:item_id" ${lock(R.items)}>${psgOpt(R.items.list, l.item_id, invKn)}</select></td>
          <td><input data-l="${i}:deskripsi" value="${esc(l.deskripsi)}" ${d}></td>
          <td><input data-l="${i}:qty" type="number" min="0" step="any" value="${esc(l.qty)}" style="width:90px;text-align:right" ${d}></td>
          <td id="un${i}">${esc(unitOf(l.item_id))}</td>
          <td><input data-l="${i}:harga" type="number" min="0" step="any" value="${esc(l.harga)}" style="width:120px;text-align:right" ${d}></td>
          <td><input data-l="${i}:diskon_persen" type="number" min="0" max="100" step="any" value="${esc(l.diskon_persen)}" style="width:70px;text-align:right" ${d}></td>
          <td><select data-l="${i}:tax_code_id" ${lock(R.tax)}>${psgOpt(R.tax.list, l.tax_code_id, x => x.kode || x.nama)}</select></td>
          <td><select data-l="${i}:warehouse_id" ${lock(R.wh)}>${psgOpt(R.wh.list, l.warehouse_id, invKn)}</select></td>
          <td class="num" id="es${i}">${rp(pboEst(l))}</td>
          ${live ? `<td class="num">${l.qty_diterima == null ? "" : esc(f4(u4(l.qty_diterima)))}</td><td class="num">${l.qty_sisa == null ? "" : esc(f4(u4(l.qty_sisa)))}</td>` : ""}
          <td>${ro || F.lines.length < 2 ? "" : `<button class="btn" data-rm="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`).join("")}</tbody></table></div>
        ${ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="al">+ Tambah baris</button></p>`}
        <p style="text-align:right;margin:10px 0 0">${F.tot && F.id && !S.dirty ? `Subtotal <b>${rp(u4(F.tot.subtotal) / 1e4)}</b> · DPP <b>${rp(u4(F.tot.dpp) / 1e4)}</b> · Pajak <b>${rp(u4(F.tot.pajak) / 1e4)}</b> · Total <b>${rp(u4(F.tot.total) / 1e4)}</b>` : `Perkiraan sebelum diskon dokumen dan pajak: <b id="est">${rp(est)}</b>`}</p>
        <div class="warn i">Tanpa jurnal dan tanpa mutasi stok. Total, DPP, dan pajak dihitung server saat disimpan.</div></div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
        const [i, k] = el.dataset.l.split(":"), l = S.F.lines[+i]; l[k] = el.value; S.dirty = true;
        if (k === "item_id") { const u = $("#un" + i); if (u) u.textContent = unitOf(l.item_id); }
        const es = $("#es" + i); if (es) es.textContent = rp(pboEst(l));
        const t = $("#est"); if (t) t.textContent = rp(S.F.lines.reduce((a, x) => a + pboEst(x), 0));
      });
      pg.querySelectorAll("[data-rm]").forEach(b => b.onclick = () => { S.F.lines.splice(+b.dataset.rm, 1); S.dirty = true; drawForm(); });
      const al = $("#al"); if (al) al.onclick = () => { S.F.lines.push(pboLine()); S.dirty = true; drawForm(); };
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const op = $("#op"); if (op) op.onclick = () => save(true);
      const cn = $("#cn"); if (cn) cn.onclick = () => pboAskCancel(S.F, openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
      const gr = $("#gr"); if (gr) gr.onclick = () => { PBR_PRESET.po = S.F.id; const r = findFeature("penerimaan_barang"); if (r) show(r[0], r[1]); };
      const cs = $("#cs"); if (cs) cs.onclick = async () => {
        try { await API.post(path + "/" + S.F.id + "/close"); toast("PO ditutup"); openDoc(S.F.id); } catch (e) { psgShowErr(e); }
      };
    }
    function check() {
      const F = S.F;
      if (!F.contact_id) return "Pemasok wajib dipilih.";
      if (!F.tanggal) return "Tanggal PO wajib diisi.";
      if (F.tanggal_diharapkan && F.tanggal_diharapkan < F.tanggal) return "Tanggal diharapkan tidak boleh lebih awal dari tanggal PO.";
      for (const [i, l] of F.lines.entries()) {
        if (!l.item_id && !l.account_id) return "Baris " + (i + 1) + ": barang wajib dipilih.";
        if (!(u4(l.qty) > 0)) return "Baris " + (i + 1) + ": qty harus lebih dari 0.";
      }
      return null;
    }
    async function save(thenOpen) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = pboPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = pboFromServer(r.data); saved = true;
        }
        if (thenOpen) {
          const r = await API.post(path + "/" + id + "/open");
          toast("PO dibuka sebagai " + (r.data.nomor || "")); S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}
SCREENS["pesanan_pembelian"] = pboScreen();

/* ====================================================================== Langkah 7b: Penerimaan Barang
   Aturan backend yang diikuti UI: hanya dari PO Open/Partial; klien mengirim po_line_no + qty (satuan baris PO); harga, pajak, dan biaya
   perolehan diambil dari PO. Qty tidak boleh melebihi sisa PO; baris PO tidak boleh dobel; gudang: baris > gudang dokumen > gudang di PO.
   Baris dengan qty kosong tidak dikirim (barang itu belum diterima). Jurnal saat posting: Dr Persediaan, Cr Barang Diterima Belum Ditagih. */
const PBR_TOK = { n: 0 };
const pbrLine = () => ({ po_line_no: null, item_id: "", kode: "", deskripsi: "", qty: "", warehouse_id: "", qty_po: null, qty_sisa: null });
const pbrBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), purchase_order_id: "", gudang_id: "", no_surat_jalan_pemasok: "", memo: "", lines: [], alasan_void: null, contact_id: null });
function pbrFromServer(d) {
  const s = v => v == null ? "" : String(v), F = pbrBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, purchase_order_id: s(d.purchase_order_id), gudang_id: s(d.gudang_id),
    no_surat_jalan_pemasok: s(d.no_surat_jalan_pemasok), memo: s(d.memo), alasan_void: d.alasan_void || null, contact_id: d.contact_id });
  F.lines = (d.lines || []).map(l => Object.assign(pbrLine(), { po_line_no: l.po_line_no, item_id: s(l.item_id), deskripsi: s(l.deskripsi), qty: f4(u4(l.qty)), warehouse_id: s(l.warehouse_id) }));
  return F;
}
/* Gabungkan baris penerimaan dengan sisa PO. Baru: semua baris PO yang masih sisa, qty = sisa. Draft lama: baris PO lain ditambah dengan qty kosong. */
function pbrMerge(F, rc, fresh) {
  const have = new Map(F.lines.map(l => [l.po_line_no, l]));
  const out = [];
  for (const r of rc.lines) {
    const l = have.get(r.po_line_no) || Object.assign(pbrLine(), { po_line_no: r.po_line_no, item_id: String(r.item_id), deskripsi: r.deskripsi || "", warehouse_id: r.warehouse_id ? String(r.warehouse_id) : "", qty: fresh ? f4(u4(r.qty_sisa)) : "" });
    Object.assign(l, { kode: r.kode || "", qty_po: r.qty_po, qty_sisa: r.qty_sisa });
    out.push(l);
  }
  for (const l of F.lines) if (!out.includes(l)) out.push(l); // baris yang sisanya sudah habis tetap terlihat (server yang menolak)
  F.lines = out;
}
function pbrPayload(F) {
  const o = { tanggal: F.tanggal, purchase_order_id: payInt(F.purchase_order_id), gudang_id: payInt(F.gudang_id), no_surat_jalan_pemasok: F.no_surat_jalan_pemasok.trim() || null, memo: F.memo.trim() || null,
    lines: F.lines.filter(l => u4(l.qty) > 0).map(l => ({ po_line_no: l.po_line_no, qty: f4(u4(l.qty)), warehouse_id: payInt(l.warehouse_id), deskripsi: l.deskripsi.trim() || null })) };
  if (F.id) o.version = F.version;
  return o;
}

function pbrScreen() {
  return async function (f, m, j) {
    const tok = ++PBR_TOK.n, alive = () => tok === PBR_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    pbrScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/goods-receipts";
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, items, wh, po] = await Promise.all([invRef("/suppliers?limit=100"), invRef("/items?limit=100&is_aktif=1"), invRef("/warehouses?limit=100"), invRef("/purchase-orders?limit=100")]);
      return { party, items, wh, po };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };
    const poNo = id => { const p = ((S.R && S.R.po.list) || []).find(x => x.id === id); return p ? (p.nomor || "(Draft)") : "#" + id; };
    const itemName = l => { const it = ((S.R && S.R.items.list) || []).find(x => String(x.id) === String(l.item_id)); return it ? invKn(it) : (l.kode || "#" + l.item_id); };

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Penerimaan baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pemasok</th><th>PO</th><th>Surat jalan</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td>${esc(poNo(d.purchase_order_id))}</td><td>${esc(d.no_surat_jalan_pemasok || "-")}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada penerimaan barang${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} penerimaan</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function pickPo(poId) {
      S.F.purchase_order_id = poId ? String(poId) : ""; S.F.lines = []; S.dirty = true;
      if (poId) {
        try { const r = await API.get(path + "/receivable/" + poId); if (!alive()) return; pbrMerge(S.F, r.data, true); const p = S.R.po.list.find(x => x.id === +poId); if (p) S.F.contact_id = p.contact_id; }
        catch (e) { psgShowErr(e); }
      }
      drawForm();
    }
    async function openNew(poId) { await refs(); if (!alive()) return; S.view = "form"; S.F = pbrBlank(); S.dirty = false; if (poId) return pickPo(poId); drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        const F = pbrFromServer(r.data);
        if (F.status === "draft") { try { pbrMerge(F, (await API.get(path + "/receivable/" + F.purchase_order_id)).data, false); } catch (e) { /* PO sudah tidak bisa diterima: tampilkan baris apa adanya */ } }
        S.view = "form"; S.dirty = false; S.F = F; drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const title = F.id ? (F.nomor || "Draft") : "Baru", openPo = R.po.list.filter(x => x.status === "open" || x.status === "partial" || String(x.id) === String(F.purchase_order_id));
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Penerimaan ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${[["Pemasok", R.party], ["Barang", R.items], ["Gudang", R.wh], ["PO", R.po]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Nomor PO *</span><select id="pq" ${d || F.id || !R.po.ok ? "disabled" : ""}>${psgOpt(openPo, F.purchase_order_id, x => (x.nomor || "(Draft)") + " - " + partyName(x.contact_id))}</select></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Gudang (semua baris)</span><select data-f="gudang_id" ${d || (R.wh.ok ? "" : "disabled")}>${psgOpt(R.wh.list, F.gudang_id, invKn)}</select></label>
        <label><span>No surat jalan pemasok</span><input data-f="no_surat_jalan_pemasok" maxlength="80" value="${esc(F.no_surat_jalan_pemasok)}" ${d}></label>
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Barang diterima</h3>${F.lines.length ? "" : `<div class="empty">${F.purchase_order_id ? "PO ini tidak punya sisa yang bisa diterima." : "Pilih nomor PO untuk memuat barang yang belum diterima."}</div>`}
        ${F.lines.length ? `<div class="tw"><table class="ln"><thead><tr><th>Barang</th><th>Deskripsi</th>${draft ? `<th class="num">Qty PO</th><th class="num">Sisa PO</th>` : ""}<th class="num">Qty diterima</th><th>Gudang baris</th></tr></thead><tbody>
        ${F.lines.map((l, i) => `<tr><td>${esc(itemName(l))}</td><td><input data-l="${i}:deskripsi" value="${esc(l.deskripsi)}" ${d}></td>
          ${draft ? `<td class="num">${l.qty_po == null ? "" : esc(f4(u4(l.qty_po)))}</td><td class="num">${l.qty_sisa == null ? "" : esc(f4(u4(l.qty_sisa)))}</td>` : ""}
          <td><input data-l="${i}:qty" type="number" min="0" step="any" value="${esc(l.qty)}" style="width:110px;text-align:right" ${d}></td>
          <td><select data-l="${i}:warehouse_id" ${d || (R.wh.ok ? "" : "disabled")}>${psgOpt(R.wh.list, l.warehouse_id, invKn)}</select></td></tr>`).join("")}</tbody></table></div>` : ""}
        ${draft ? `<div class="warn i">Kosongkan qty untuk barang yang belum diterima. Harga dan nilai persediaan mengikuti PO; nilai dihitung server saat posting.</div>` : ""}</div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { const [i, k] = el.dataset.l.split(":"); S.F.lines[+i][k] = el.value; S.dirty = true; });
      const pq = $("#pq"); if (pq) pq.onchange = () => pickPo(pq.value);
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "goods_receipt", "Jurnal pembalik dibuat dan stok kembali; qty PO yang diterima dikurangi. Ditolak bila sudah ada Faktur Pembelian aktif dari penerimaan ini.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
    }
    function check() {
      const F = S.F;
      if (!F.purchase_order_id) return "Nomor PO wajib dipilih.";
      if (!F.tanggal) return "Tanggal wajib diisi.";
      const ls = F.lines.filter(l => u4(l.qty) > 0);
      if (!ls.length) return "Isi qty diterima minimal satu baris.";
      for (const l of ls) if (l.qty_sisa != null && u4(l.qty) > u4(l.qty_sisa)) return itemName(l) + ": qty " + l.qty + " melebihi sisa PO " + f4(u4(l.qty_sisa)) + ".";
      if (!F.gudang_id && ls.some(l => !l.warehouse_id)) return "Pilih gudang dokumen atau gudang tiap baris.";
      return null;
    }
    async function save(thenPost) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const keep = S.F.lines, body = pbrPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = pbrFromServer(r.data); saved = true;
          try { pbrMerge(S.F, (await API.get(path + "/receivable/" + S.F.purchase_order_id)).data, false); } catch (e) { /* abaikan */ }
        }
        if (thenPost) {
          const r = await API.post("/documents/goods_receipt/" + id + "/post");
          toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || ""));
          S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    if (PBR_PRESET.po) { const id = PBR_PRESET.po; PBR_PRESET.po = null; return openNew(id); }
    loadList(false);
  };
}
SCREENS["penerimaan_barang"] = pbrScreen();

/* ====================================================================== Langkah 7c: Uang Muka Pembelian
   Posting: Dr Uang Muka Pembelian (subledger pemasok) / Cr Kas/Bank. PO opsional: harus Open/Partial, pemasok sama, dan total uang muka aktif
   tidak boleh melebihi total PO (dicek server). Setelah posting, sisa_belum_dipakai berkurang saat dipotong di Pembayaran Pembelian. */
const PUM_TOK = { n: 0 };
const pumBank = b => (b.kode_akun ? b.kode_akun + " - " : "") + (b.nama_akun || b.nama_bank || "Rekening") + (b.is_aktif === false ? " (nonaktif)" : "");
const pumBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), contact_id: "", rekening_pembayaran_id: "", purchase_order_id: "", nominal: "", memo: "", sisa: null, alasan_void: null });
function pumFromServer(d) {
  const s = v => v == null ? "" : String(v), F = pumBlank();
  return Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, contact_id: s(d.contact_id), rekening_pembayaran_id: s(d.rekening_pembayaran_id),
    purchase_order_id: s(d.purchase_order_id), nominal: f4(u4(d.nominal)), memo: s(d.memo), sisa: d.sisa_belum_dipakai, alasan_void: d.alasan_void || null });
}
function pumPayload(F) {
  const o = { tanggal: F.tanggal, contact_id: payInt(F.contact_id), rekening_pembayaran_id: payInt(F.rekening_pembayaran_id), purchase_order_id: payInt(F.purchase_order_id),
    nominal: f4(u4(F.nominal)), memo: F.memo.trim() || null };
  if (F.id) o.version = F.version;
  return o;
}
function pumScreen() {
  return async function (f, m, j) {
    const tok = ++PUM_TOK.n, alive = () => tok === PUM_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    pumScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/purchase-down-payments";
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, po] = await Promise.all([invRef("/suppliers?limit=100"), invRef("/purchase-orders?limit=100")]);
      let banks = { ok: false, list: [] };
      try { const r = await API.get("/bank-accounts", { silent: true }); banks = { ok: true, list: (r.data && r.data.rekening) || [] }; } catch (e) { /* tanpa hak: pilihan rekening dikunci */ }
      return { party, po, banks };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Uang muka baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pemasok</th><th class="num">Nominal</th><th class="num">Sisa belum dipakai</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td class="num">${rp(u4(d.nominal) / 1e4)}</td><td class="num">${d.status === "posted" ? rp(u4(d.sisa_belum_dipakai) / 1e4) : "-"}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada uang muka pembelian${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} uang muka</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = pumBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = pumFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "Draft") : "Baru";
      const pos = R.po.list.filter(x => (x.status === "open" || x.status === "partial") && String(x.contact_id) === String(F.contact_id) || String(x.id) === String(F.purchase_order_id));
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Uang muka ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${[["Pemasok", R.party], ["Rekening", R.banks], ["PO", R.po]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Pemasok *</span><select data-f="contact_id" ${d || (R.party.ok ? "" : "disabled")}>${psgOpt(R.party.list.map(x => ({ id: x.contact_id, kode: x.kode, nama: x.nama })), F.contact_id, invKn)}</select></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Rekening pembayaran *</span><select data-f="rekening_pembayaran_id" ${d || (R.banks.ok ? "" : "disabled")}>${psgOpt(R.banks.list, F.rekening_pembayaran_id, pumBank)}</select></label>
        <label><span>Nominal *</span><input type="number" min="0" step="any" data-f="nominal" value="${esc(F.nominal)}" style="text-align:right" ${d}></label>
        <label><span>Pesanan pembelian (opsional)</span><select data-f="purchase_order_id" ${d || (R.po.ok ? "" : "disabled")}>${psgOpt(pos, F.purchase_order_id, x => (x.nomor || "(Draft)") + " - " + rp(u4(x.total) / 1e4))}</select></label>
        ${F.status === "posted" ? `<label><span>Sisa belum dipakai</span><input value="${esc(rp(u4(F.sisa) / 1e4))}" disabled></label>` : ""}
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
        S.F[el.dataset.f] = el.value; S.dirty = true;
        if (el.dataset.f === "contact_id") { S.F.purchase_order_id = ""; drawForm(); }
      });
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "purchase_down_payment", "Jurnal pembalik dibuat. Ditolak bila uang muka sudah dipotong di Pembayaran Pembelian.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
    }
    function check() {
      const F = S.F;
      if (!F.contact_id) return "Pemasok wajib dipilih.";
      if (!F.rekening_pembayaran_id) return "Rekening pembayaran wajib dipilih.";
      if (!(u4(F.nominal) > 0)) return "Nominal harus lebih dari 0.";
      return null;
    }
    async function save(thenPost) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = pumPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = pumFromServer(r.data); saved = true;
        }
        if (thenPost) {
          const r = await API.post("/documents/purchase_down_payment/" + id + "/post");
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
SCREENS["uang_muka_pembelian"] = pumScreen();

/* ====================================================================== Langkah 7c: Perintah Pembayaran
   Daftar faktur pembelian yang dijadwalkan dibayar; tanpa jurnal. Alur: Draft -> Open -> Eksekusi. Eksekusi membuat satu DRAFT Pembayaran Pembelian
   per pemasok (alokasi manual per faktur); posting tetap lewat menu Pembayaran Pembelian. Eksekusi butuh rekening dan hak perintah_pembayaran + pembayaran_pembelian.
   Perintah yang sudah dieksekusi tidak bisa dibatalkan (hapus atau void pembayarannya manual). */
const PPO_TOK = { n: 0 };
const PPO_ST = { draft: ["Draft", "gr"], open: ["Open", "wn"], canceled: ["Dibatalkan", "er"], executed: ["Dieksekusi", "ok"], dieksekusi: ["Dieksekusi", "ok"], closed: ["Dieksekusi", "ok"] };
const ppoBadge = d => { const s = PPO_ST[d.status] || [d.status, "gr"]; return `<span class="bd ${s[1]}">${esc(s[0])}</span>`; };
const ppoLine = () => ({ purchase_invoice_id: "", nominal: "", contact_id: null, purchase_payment_id: null });
const ppoBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal_rencana: invToday(), rekening_id: "", memo: "", lines: [ppoLine()], alasan_batal: null, dieksekusi_pada: null });
function ppoFromServer(d) {
  const s = v => v == null ? "" : String(v), F = ppoBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal_rencana: d.tanggal_rencana, rekening_id: s(d.rekening_id), memo: s(d.memo), alasan_batal: d.alasan_batal || null, dieksekusi_pada: d.dieksekusi_pada || null });
  F.lines = (d.lines || []).map(l => ({ purchase_invoice_id: s(l.purchase_invoice_id), nominal: f4(u4(l.nominal)), contact_id: l.contact_id, purchase_payment_id: l.purchase_payment_id }));
  if (!F.lines.length) F.lines = [ppoLine()];
  return F;
}
function ppoPayload(F) {
  const o = { tanggal_rencana: F.tanggal_rencana, rekening_id: payInt(F.rekening_id), memo: F.memo.trim() || null,
    lines: F.lines.map(l => ({ purchase_invoice_id: payInt(l.purchase_invoice_id), nominal: f4(u4(l.nominal)) })) };
  if (F.id) o.version = F.version;
  return o;
}
function ppoAskCancel(F, reopen) {
  dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">Perintah yang dibatalkan tidak bisa dibuka lagi. Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Kembali</button> <button class="btn p" id="ok" disabled>Batalkan</button></div>`);
  $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
  $("#ok").onclick = async () => {
    $("#ok").disabled = true;
    try { await API.post("/payment-orders/" + F.id + "/cancel", { alasan: $("#rs").value.trim() }); cl(); toast("Perintah pembayaran dibatalkan"); reopen(F.id); }
    catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
  };
}
function ppoScreen() {
  return async function (f, m, j) {
    const tok = ++PPO_TOK.n, alive = () => tok === PPO_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    ppoScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/payment-orders";
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, inv] = await Promise.all([invRef("/suppliers?limit=100"), invRef("/purchase-invoices?status=posted&limit=100")]);
      let banks = { ok: false, list: [] };
      try { const r = await API.get("/bank-accounts", { silent: true }); banks = { ok: true, list: (r.data && r.data.rekening) || [] }; } catch (e) { /* tanpa hak: pilihan rekening dikunci */ }
      return { party, inv, banks };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };
    const invOf = id => ((S.R && S.R.inv.list) || []).find(x => String(x.id) === String(id));
    const invLabel = x => (x.nomor || "#" + x.id) + " - " + partyName(x.contact_id) + (x.sisa_tagihan != null ? " - sisa " + rp(u4(x.sisa_tagihan) / 1e4) : "");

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Perintah pembayaran baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${["draft", "open", "executed", "canceled"].map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(PPO_ST[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal rencana</th><th>Catatan</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal_rencana)}</td><td>${esc(d.memo || "")}</td><td>${ppoBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada perintah pembayaran${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} perintah</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = ppoBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = ppoFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "Draft") : "Baru";
      const isOpen = F.status === "open", canExec = isOpen && can_("update") && can("pembayaran_pembelian", "create"), done = F.lines.some(l => l.purchase_payment_id);
      const total = F.lines.reduce((a, l) => a + u4(l.nominal), 0);
      const btns = `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${draft && F.id && can_("update") ? `<button class="btn p" id="op">Buka (Open)</button> ` : ""}${canExec ? `<button class="btn p" id="ex">Eksekusi</button> ` : ""}${isOpen && can_("update") ? `<button class="btn" id="cn">Batalkan</button> ` : ""}${draft && F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus draft</button>` : ""}`;
      pg.innerHTML = head(f, m, btns) +
        `<div class="card"><h3 style="margin:0 0 10px">Perintah pembayaran ${esc(title)} ${F.id ? ppoBadge(F) : ""}</h3>
        ${F.status === "canceled" && F.alasan_batal ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_batal)}</div>` : ""}
        ${done ? `<div class="warn i">Sudah dieksekusi: Draft Pembayaran Pembelian dibuat per pemasok. Posting lewat menu Pembayaran Pembelian. Perintah ini tidak bisa dibatalkan; hapus atau void pembayarannya secara manual.</div>` : ""}
        ${isOpen && !F.rekening_id ? `<div class="warn">Rekening pembayaran belum diisi; eksekusi butuh rekening. Kembalikan ke draft tidak tersedia, jadi isi rekening sebelum Open.</div>` : ""}
        ${[["Faktur pembelian", R.inv], ["Rekening", R.banks]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Tanggal rencana bayar *</span><input type="date" data-f="tanggal_rencana" value="${esc(F.tanggal_rencana)}" ${d}></label>
        <label><span>Rekening pembayaran</span><select data-f="rekening_id" ${d || (R.banks.ok ? "" : "disabled")}>${psgOpt(R.banks.list, F.rekening_id, pumBank)}</select></label>
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Faktur yang dijadwalkan</h3><div class="tw"><table class="ln"><thead><tr><th>Faktur pembelian *</th><th>Pemasok</th><th class="num">Nominal *</th>${done ? `<th>Pembayaran</th>` : ""}<th></th></tr></thead><tbody>
        ${F.lines.map((l, i) => { const iv = invOf(l.purchase_invoice_id), cid = l.contact_id || (iv && iv.contact_id); return `<tr>
          <td><select data-l="${i}:purchase_invoice_id" ${d || (R.inv.ok ? "" : "disabled")}>${psgOpt(R.inv.list.filter(x => x.sisa_tagihan == null || u4(x.sisa_tagihan) > 0 || String(x.id) === String(l.purchase_invoice_id)), l.purchase_invoice_id, invLabel)}</select></td>
          <td id="sp${i}">${cid ? esc(partyName(cid)) : ""}</td>
          <td><input data-l="${i}:nominal" type="number" min="0" step="any" value="${esc(l.nominal)}" style="width:140px;text-align:right" ${d}></td>
          ${done ? `<td>${l.purchase_payment_id ? "Draft pembayaran #" + esc(l.purchase_payment_id) : ""}</td>` : ""}
          <td>${ro || F.lines.length < 2 ? "" : `<button class="btn" data-rm="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`; }).join("")}
        <tr><td colspan="2"><b>Total dijadwalkan</b></td><td class="num"><b id="tt">${rp(total / 1e4)}</b></td><td></td>${done ? `<td></td>` : ""}</tr></tbody></table></div>
        ${ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="al">+ Tambah faktur</button></p>`}
        ${draft ? `<div class="warn i">Tanpa jurnal. Nominal diisi otomatis sebesar sisa tagihan saat faktur dipilih; boleh dikurangi untuk bayar sebagian. Faktur tidak boleh dobel.</div>` : ""}</div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
        const [i, k] = el.dataset.l.split(":"), l = S.F.lines[+i]; l[k] = el.value; S.dirty = true;
        if (k === "purchase_invoice_id") { const iv = invOf(l.purchase_invoice_id); l.contact_id = iv ? iv.contact_id : null; if (iv && iv.sisa_tagihan != null) l.nominal = f4(u4(iv.sisa_tagihan)); drawForm(); return; }
        const tt = $("#tt"); if (tt) tt.textContent = rp(S.F.lines.reduce((a, x) => a + u4(x.nominal), 0) / 1e4);
      });
      pg.querySelectorAll("[data-rm]").forEach(b => b.onclick = () => { S.F.lines.splice(+b.dataset.rm, 1); S.dirty = true; drawForm(); });
      const al = $("#al"); if (al) al.onclick = () => { S.F.lines.push(ppoLine()); S.dirty = true; drawForm(); };
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const op = $("#op"); if (op) op.onclick = () => save(true);
      const cn = $("#cn"); if (cn) cn.onclick = () => ppoAskCancel(S.F, openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
      const ex = $("#ex"); if (ex) ex.onclick = () => {
        dlg(`<h3>Eksekusi ${esc(S.F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">Sistem membuat satu draft Pembayaran Pembelian per pemasok. Semua atau tidak sama sekali. Perintah ini tidak bisa dibatalkan setelahnya.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn p" id="ok">Eksekusi</button></div>`);
        $("#x").onclick = cl;
        $("#ok").onclick = async () => {
          $("#ok").disabled = true;
          try { await API.post(path + "/" + S.F.id + "/execute"); cl(); toast("Draft Pembayaran Pembelian dibuat"); openDoc(S.F.id); }
          catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
        };
      };
    }
    function check() {
      const F = S.F;
      if (!F.tanggal_rencana) return "Tanggal rencana wajib diisi.";
      const seen = new Set();
      for (const [i, l] of F.lines.entries()) {
        if (!l.purchase_invoice_id) return "Baris " + (i + 1) + ": faktur wajib dipilih.";
        if (seen.has(l.purchase_invoice_id)) return "Baris " + (i + 1) + ": faktur dobel.";
        seen.add(l.purchase_invoice_id);
        if (!(u4(l.nominal) > 0)) return "Baris " + (i + 1) + ": nominal harus lebih dari 0.";
        const iv = invOf(l.purchase_invoice_id);
        if (iv && iv.sisa_tagihan != null && u4(l.nominal) > u4(iv.sisa_tagihan)) return "Baris " + (i + 1) + ": nominal melebihi sisa tagihan.";
      }
      return null;
    }
    async function save(thenOpen) {
      if (S.busy) return; const msg = check();
      if (msg) return psgShowErr(new Error(msg));
      if (thenOpen && !S.F.rekening_id) return psgShowErr(new Error("Isi rekening pembayaran sebelum membuka perintah (dibutuhkan saat eksekusi)."));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = ppoPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = ppoFromServer(r.data); saved = true;
        }
        if (thenOpen) { const r = await API.post(path + "/" + id + "/open"); toast("Dibuka sebagai " + (r.data.nomor || "")); S.busy = false; return openDoc(id); }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}
SCREENS["perintah_pembayaran"] = ppoScreen();
