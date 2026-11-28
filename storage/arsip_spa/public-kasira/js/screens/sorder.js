/* Batch B: Penawaran Penjualan dan Pesanan Penjualan (SalesB6, UC-29 dan UC-30).
   - penawaran_penjualan -> /sales-quotations (Draft -> Open -> Closed / Canceled; tanpa jurnal, tanpa stok)
   - pesanan_penjualan   -> /sales-orders     (Draft -> Open -> Partial -> Closed / Canceled; tanpa jurnal, stok tidak bergerak)
   Aturan backend yang diikuti UI (AbstractSalesOrderService, SalesQuotationService, SalesOrderService):
   * Nomor keluar saat dokumen di-Open. Hanya Draft yang boleh diubah atau dihapus. Open/Cancel/Close memakai izin "update".
   * Open/Partial: boleh Tutup manual atau Batalkan (alasan wajib; ditolak bila ada dokumen turunan aktif).
   * Qty, harga, diskon dikirim sebagai string maksimal 4 desimal. qty_dikirim, qty_ditagih, qty_sisa hanya ada pada baris Pesanan.
   * Penawaran Open -> "Jadikan Pesanan" (POST /sales-quotations/{id}/to-order, izin pesanan_penjualan:create) membuat Pesanan draft;
     Penawaran otomatis Closed saat Pesanan itu di-Open, dan kembali Open bila Pesanan itu dibatalkan.
   * Pesanan: payment_term_id kosong -> server memakai termin pelanggan; salesperson_id dipertahankan apa adanya saat ubah draft.
   Dimuat setelah pembelian.js (memakai psgOpt, psgMsg, psgShowErr, psgAskDelete, invRef, invKn, invToday, u4, f4, payInt). */

const SOR_TOK = { n: 0 }, SOR_PRESET = { order: null };
const SOR_ST = { draft: ["Draft", "gr"], open: ["Open", "wn"], partial: ["Sebagian", "wn"], closed: ["Selesai", "ok"], canceled: ["Dibatalkan", "er"] };
const sorBadge = (d, cfg) => { const s = SOR_ST[d.status] || [d.status, "gr"], t = d.status === "closed" && !cfg.order ? "Ditutup" : s[0]; return `<span class="bd ${s[1]}">${esc(t)}</span>`; };
const sorLine = () => ({ item_id: "", account_id: "", deskripsi: "", qty: "", unit_id: "", harga: "", diskon_persen: "", tax_code_id: "", warehouse_id: "", qty_dikirim: null, qty_ditagih: null, qty_sisa: null });
const sorBlank = cfg => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), contact_id: "", tgl2: "", payment_term_id: "", salesperson_id: "", diskon: "", memo: "",
  lines: [sorLine()], tot: null, alasan_batal: null, source_type: null, source_id: null });
function sorFromServer(d, cfg) {
  const s = v => v == null ? "" : String(v), n4 = v => v == null || v === "" ? "" : f4(u4(v)), F = sorBlank(cfg);
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, contact_id: s(d.contact_id), tgl2: s(d[cfg.dateKey]),
    payment_term_id: s(d.payment_term_id), salesperson_id: s(d.salesperson_id), diskon: u4(d.diskon) ? n4(d.diskon) : "", memo: s(d.memo), alasan_batal: d.alasan_batal || null,
    source_type: d.source_type || null, source_id: d.source_id || null,
    tot: { subtotal: d.subtotal, diskon: d.diskon, dpp: d.dpp, pajak: d.total_pajak, total: d.total } });
  F.lines = (d.lines || []).map(l => ({ item_id: s(l.item_id), account_id: s(l.account_id), deskripsi: s(l.deskripsi), qty: n4(l.qty), unit_id: s(l.unit_id), harga: n4(l.harga),
    diskon_persen: u4(l.diskon_persen) ? n4(l.diskon_persen) : "", tax_code_id: s(l.tax_code_id), warehouse_id: s(l.warehouse_id),
    qty_dikirim: l.qty_dikirim, qty_ditagih: l.qty_ditagih, qty_sisa: l.qty_sisa }));
  if (!F.lines.length) F.lines = [sorLine()];
  return F;
}
function sorPayload(F, cfg) {
  const o = { tanggal: F.tanggal, contact_id: payInt(F.contact_id), [cfg.dateKey]: F.tgl2 || null, memo: F.memo.trim() || null,
    lines: F.lines.map(l => ({ item_id: payInt(l.item_id), account_id: payInt(l.account_id), deskripsi: l.deskripsi.trim() || null, qty: f4(u4(l.qty)), unit_id: payInt(l.unit_id),
      harga: l.harga === "" ? null : f4(u4(l.harga)), diskon_persen: l.diskon_persen === "" ? null : f4(u4(l.diskon_persen)),
      tax_code_id: payInt(l.tax_code_id), warehouse_id: payInt(l.warehouse_id) })) };
  if (cfg.order) { o.payment_term_id = payInt(F.payment_term_id); if (F.salesperson_id !== "") o.salesperson_id = payInt(F.salesperson_id); }
  if (F.diskon !== "") o.diskon = f4(u4(F.diskon));
  if (F.id) o.version = F.version;
  return o;
}
const sorEst = l => (u4(l.qty) / 1e4) * (u4(l.harga) / 1e4) * (1 - (u4(l.diskon_persen) / 1e4) / 100);

function sorAskCancel(F, cfg, reopen) {
  dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">${esc(cfg.noun)} dibatalkan tidak bisa dibuka lagi. ${esc(cfg.cancelHint)} Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Kembali</button> <button class="btn p" id="ok" disabled>Batalkan ${esc(cfg.noun)}</button></div>`);
  $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
  $("#ok").onclick = async () => {
    $("#ok").disabled = true;
    try { await API.post(cfg.path + "/" + F.id + "/cancel", { alasan: $("#rs").value.trim() }); cl(); toast(cfg.noun + " dibatalkan"); reopen(F.id); }
    catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
  };
}

function sorScreen(cfg) {
  return async function (f, m, j) {
    const tok = ++SOR_TOK.n, alive = () => tok === SOR_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false, src: null };
    sorScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = cfg.path;
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, items, units, wh, tax, terms] = await Promise.all([invRef("/customers?limit=100"), invRef("/items?limit=100&is_aktif=1"), invRef("/units?limit=100"),
        invRef("/warehouses?limit=100"), invRef("/tax-codes?aktif=1"), cfg.order ? invRef("/payment-terms?aktif=1") : Promise.resolve({ ok: true, list: [] })]);
      return { party, items, units, wh, tax, terms };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };
    const itemOf = id => ((S.R && S.R.items.list) || []).find(x => String(x.id) === String(id));
    const unitOf = id => { const it = itemOf(id); if (!it) return ""; const u = S.R.units.list.find(x => x.id === it.unit_id); return u ? (u.kode || u.nama) : ""; };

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
      const sts = Object.keys(SOR_ST).filter(k => cfg.order || k !== "partial");
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ ${esc(cfg.noun)} baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${sts.map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(k === "closed" && !cfg.order ? "Ditutup" : SOR_ST[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pelanggan</th><th>${esc(cfg.dateLabel)}</th><th class="num">Total</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td>${esc(d[cfg.dateKey] || "-")}</td><td class="num">${rp(u4(d.total) / 1e4)}</td><td>${sorBadge(d, cfg)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada ${esc(cfg.noun.toLowerCase())}${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} ${esc(cfg.noun.toLowerCase())}</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = sorBlank(cfg); S.src = null; S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = sorFromServer(r.data, cfg); S.src = null; drawForm();
        if (cfg.order && S.F.source_type === "sales_quotation" && S.F.source_id && can("penawaran_penjualan", "view")) {   // nomor penawaran asal, hanya tampilan
          try { const q = await API.get("/sales-quotations/" + S.F.source_id, { silent: true }); if (alive() && S.F && S.F.id === id) { S.src = q.data.nomor || null; const b = $("#sq"); if (b) b.textContent = S.src || "#" + S.F.source_id; } } catch (e) { /* tanpa nomor: tetap tampil #id */ }
        }
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const live = F.id && !draft, act = live && (F.status === "open" || F.status === "partial") && can_("update");
      const expired = !cfg.order && F.status === "open" && F.tgl2 && F.tgl2 < invToday();
      const toOrder = !cfg.order && F.status === "open" && !expired && can("pesanan_penjualan", "create");
      const lock = x => d || (x.ok ? "" : "disabled"), title = F.id ? (F.nomor || "Draft") : "Baru";
      const est = F.lines.reduce((a, l) => a + sorEst(l), 0), track = cfg.order && live;
      const btns = `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${draft && F.id && can_("update") ? `<button class="btn p" id="op">Buka ${esc(cfg.noun)} (Open)</button> ` : ""}${toOrder ? `<button class="btn p" id="to">Jadikan Pesanan</button> ` : ""}${act ? `<button class="btn" id="cs">Tutup ${esc(cfg.noun)}</button> <button class="btn" id="cn">Batalkan</button> ` : ""}${draft && F.id && can_("delete") ? `<button class="btn" id="dl">Hapus draft</button>` : ""}`;
      pg.innerHTML = head(f, m, btns) +
        `<div class="card"><h3 style="margin:0 0 10px">${esc(cfg.noun)} ${esc(title)} ${F.id ? sorBadge(F, cfg) : ""}</h3>
        ${F.status === "canceled" && F.alasan_batal ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_batal)}</div>` : ""}
        ${cfg.order && F.source_type === "sales_quotation" && F.source_id ? `<div class="warn i">Disalin dari Penawaran <b id="sq">${esc(S.src || "#" + F.source_id)}</b>. Penawaran itu otomatis ditutup saat pesanan ini dibuka.</div>` : ""}
        ${expired ? `<div class="warn">Penawaran sudah melewati batas berlaku (${esc(F.tgl2)}); tidak bisa dijadikan pesanan.</div>` : ""}
        ${live && F.status !== "canceled" ? `<div class="warn i">${esc(cfg.noun)} sudah dibuka dan tidak bisa diubah. ${esc(cfg.liveHint)}</div>` : ""}
        ${[["Pelanggan", R.party], ["Barang", R.items]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Pelanggan *</span><select data-f="contact_id" ${lock(R.party)}>${psgOpt(R.party.list.map(x => ({ id: x.contact_id, kode: x.kode, nama: x.nama })), F.contact_id, invKn)}</select></label>
        <label><span>${esc(cfg.dateMain)} *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>${esc(cfg.dateLabel)}</span><input type="date" data-f="tgl2" value="${esc(F.tgl2)}" ${d}></label>
        ${cfg.order ? `<label><span>Syarat pembayaran</span><select data-f="payment_term_id" ${lock(R.terms)}>${psgOpt(R.terms.list, F.payment_term_id, x => x.nama)}</select></label>` : ""}
        <label><span>Diskon dokumen (Rp)</span><input type="number" min="0" step="any" data-f="diskon" value="${esc(F.diskon)}" ${d}></label>
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Rincian</h3><div class="tw"><table class="ln"><thead><tr><th>Barang/jasa *</th><th>Deskripsi</th><th class="num">Qty *</th><th>Sat</th><th class="num">Harga</th><th class="num">Disk %</th><th>Pajak</th><th>Gudang</th><th class="num">Perkiraan</th>${track ? `<th class="num">Dikirim</th><th class="num">Ditagih</th><th class="num">Sisa</th>` : ""}<th></th></tr></thead><tbody>
        ${F.lines.map((l, i) => `<tr>
          <td><select data-l="${i}:item_id" ${lock(R.items)}>${psgOpt(R.items.list, l.item_id, invKn)}</select></td>
          <td><input data-l="${i}:deskripsi" value="${esc(l.deskripsi)}" ${d}></td>
          <td><input data-l="${i}:qty" type="number" min="0" step="any" value="${esc(l.qty)}" style="width:90px;text-align:right" ${d}></td>
          <td id="un${i}">${esc(unitOf(l.item_id))}</td>
          <td><input data-l="${i}:harga" type="number" min="0" step="any" value="${esc(l.harga)}" style="width:120px;text-align:right" ${d}></td>
          <td><input data-l="${i}:diskon_persen" type="number" min="0" max="100" step="any" value="${esc(l.diskon_persen)}" style="width:70px;text-align:right" ${d}></td>
          <td><select data-l="${i}:tax_code_id" ${lock(R.tax)}>${psgOpt(R.tax.list, l.tax_code_id, x => x.kode || x.nama)}</select></td>
          <td><select data-l="${i}:warehouse_id" ${lock(R.wh)}>${psgOpt(R.wh.list, l.warehouse_id, invKn)}</select></td>
          <td class="num" id="es${i}">${rp(sorEst(l))}</td>
          ${track ? ["qty_dikirim", "qty_ditagih", "qty_sisa"].map(k => `<td class="num">${l[k] == null ? "" : esc(f4(u4(l[k])))}</td>`).join("") : ""}
          <td>${ro || F.lines.length < 2 ? "" : `<button class="btn" data-rm="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`).join("")}</tbody></table></div>
        ${ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="al">+ Tambah baris</button></p>`}
        <p style="text-align:right;margin:10px 0 0">${F.tot && F.id && !S.dirty ? `Subtotal <b>${rp(u4(F.tot.subtotal) / 1e4)}</b> · DPP <b>${rp(u4(F.tot.dpp) / 1e4)}</b> · Pajak <b>${rp(u4(F.tot.pajak) / 1e4)}</b> · Total <b>${rp(u4(F.tot.total) / 1e4)}</b>` : `Perkiraan sebelum diskon dokumen dan pajak: <b id="est">${rp(est)}</b>`}</p>
        <div class="warn i">Tanpa jurnal dan tanpa mutasi stok. Harga dianggap belum termasuk pajak. Kosongkan harga untuk memakai harga jual barang. Total, DPP, dan pajak dihitung server saat disimpan.</div></div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
        const [i, k] = el.dataset.l.split(":"), l = S.F.lines[+i]; l[k] = el.value; S.dirty = true;
        if (k === "item_id") {
          const u = $("#un" + i); if (u) u.textContent = unitOf(l.item_id);
          l.unit_id = "";                                   // satuan baris mengikuti satuan dasar barang yang dipilih; server yang memvalidasi
          const it = itemOf(l.item_id), hj = it && it.harga_jual != null && it.harga_jual !== "" ? f4(u4(it.harga_jual)) : "";
          if (hj && l.harga === "") { l.harga = hj; const h = pg.querySelector(`[data-l="${i}:harga"]`); if (h) h.value = hj; }
        }
        const es = $("#es" + i); if (es) es.textContent = rp(sorEst(l));
        const t = $("#est"); if (t) t.textContent = rp(S.F.lines.reduce((a, x) => a + sorEst(x), 0));
      });
      pg.querySelectorAll("[data-rm]").forEach(b => b.onclick = () => { S.F.lines.splice(+b.dataset.rm, 1); S.dirty = true; drawForm(); });
      const al = $("#al"); if (al) al.onclick = () => { S.F.lines.push(sorLine()); S.dirty = true; drawForm(); };
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const op = $("#op"); if (op) op.onclick = () => save(true);
      const cn = $("#cn"); if (cn) cn.onclick = () => sorAskCancel(S.F, cfg, openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
      const cs = $("#cs"); if (cs) cs.onclick = async () => {
        try { await API.post(path + "/" + S.F.id + "/close"); toast(cfg.noun + " ditutup"); openDoc(S.F.id); } catch (e) { psgShowErr(e); }
      };
      const to = $("#to"); if (to) to.onclick = async () => {
        if (S.busy) return; S.busy = true;
        try {
          const r = await API.post(path + "/" + S.F.id + "/to-order");
          S.busy = false; toast("Pesanan draft dibuat dari penawaran");
          SOR_PRESET.order = r.data.sales_order_id; const t = findFeature("pesanan_penjualan"); if (t) show(t[0], t[1]);
        } catch (e) { S.busy = false; psgShowErr(e); }
      };
    }
    function check() {
      const F = S.F;
      if (!F.contact_id) return "Pelanggan wajib dipilih.";
      if (!F.tanggal) return cfg.dateMain + " wajib diisi.";
      if (F.tgl2 && F.tgl2 < F.tanggal) return cfg.dateLabel + " tidak boleh lebih awal dari " + cfg.dateMain.toLowerCase() + ".";
      for (const [i, l] of F.lines.entries()) {
        if (!l.item_id && !l.account_id) return "Baris " + (i + 1) + ": barang atau jasa wajib dipilih.";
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
          const body = sorPayload(S.F, cfg), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = sorFromServer(r.data, cfg); saved = true;
        }
        if (thenOpen) {
          const r = await API.post(path + "/" + id + "/open");
          toast(cfg.noun + " dibuka sebagai " + (r.data.nomor || "")); S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    if (cfg.order && SOR_PRESET.order) { const id = SOR_PRESET.order; SOR_PRESET.order = null; await refs(); if (alive()) return openDoc(id); return; }
    loadList(false);
  };
}
SCREENS["penawaran_penjualan"] = sorScreen({ order: false, path: "/sales-quotations", noun: "Penawaran", dateMain: "Tanggal penawaran", dateLabel: "Berlaku sampai", dateKey: "berlaku_sampai",
  cancelHint: "Ditolak bila ada pesanan turunan yang masih aktif.", liveHint: "Gunakan Jadikan Pesanan untuk menyalinnya menjadi Pesanan Penjualan." });
SCREENS["pesanan_penjualan"] = sorScreen({ order: true, path: "/sales-orders", noun: "Pesanan", dateMain: "Tanggal pesanan", dateLabel: "Tanggal kirim diminta", dateKey: "tanggal_kirim_diminta",
  cancelHint: "Ditolak bila sudah ada Pengiriman atau Uang Muka aktif.", liveHint: "Pengiriman, Uang Muka, dan Faktur Penjualan dibuat dari pesanan ini; qty dikirim dan sisa ikut berubah." });
