/* Batch C: Pengiriman Pesanan dan Uang Muka Penjualan (SalesB6, UC-31 dan UC-32).
   - pengiriman_pesanan   -> /sales-deliveries     (Draft -> Posted -> Void; Posting/Void: /documents/sales_delivery/{id}/post|void)
   - uang_muka_penjualan  -> /sales-down-payments  (Draft -> Posted -> Void; Posting/Void: /documents/sales_down_payment/{id}/post|void)
   Aturan backend yang diikuti UI (SalesDeliveryService, SalesDeliveryPostingHandler, SalesDownPaymentService):
   Pengiriman
   * Hanya dari Pesanan Open/Partial; Pesanan tidak bisa diganti pada draft. Klien mengirim so_line_no + qty (satuan baris Pesanan);
     harga, diskon, pajak, satuan diambil dari Pesanan. Qty tidak boleh melebihi sisa Pesanan; baris Pesanan tidak boleh dobel.
   * Tanggal tidak boleh lebih awal dari tanggal Pesanan. Gudang: baris > gudang asal dokumen > gudang di baris Pesanan.
   * Stok keluar pada HPP rata-rata dan jurnal (Dr Barang Terkirim Belum Ditagih, Cr Persediaan) terjadi saat Posting; void mengembalikan qty Pesanan.
   * Draft dari server hanya memuat so_line_id (bukan so_line_no). Setelah simpan di sesi ini, pemetaan dipastikan dari payload yang dikirim.
     Untuk draft lama, layar mencocokkan lewat /sales-deliveries/deliverable/{soId} hanya bila barangnya tunggal di Pesanan (ditandai di layar);
     bila ambigu baris dibiarkan tanpa nomor dan simpan ditolak di klien, bukan ditebak. Usulan perbaikan backend ada di CATATAN-PASANG-C.
   * shipping_method_id: backend yang dilampirkan tidak punya endpoint daftar metode pengiriman, jadi layar tidak menyediakan pilihan;
     nilai yang sudah tersimpan di draft dipertahankan saat draft diubah.
   Uang Muka
   * Dr Kas/Bank rekening, Cr Uang Muka Penjualan (subledger pelanggan). Pesanan opsional: harus Open/Partial, pelanggan sama, dan total uang muka
     aktif tidak boleh melebihi total Pesanan (dicek server). Belum ada PPN atas uang muka.
   Dimuat setelah pembelian.js (memakai psgOpt, psgMsg, psgShowErr, psgAskDelete, psgAskVoid, psgDocBtns, psgDocBanners, payBadge, STATUS,
   invRef, invKn, invToday, u4, f4, payInt). Tidak bergantung pada sorder.js. */

/* ====================================================================== Pengiriman Pesanan */
const SDV_TOK = { n: 0 }, SDV_MAP = {};   // SDV_MAP[id] = so_line_no per baris, dari payload yang baru dikirim sesi ini (pasti, bukan tebakan)
const SDV_FAKTUR = { belum: "Belum ditagih", sebagian: "Sebagian ditagih", selesai: "Sudah ditagih", lunas: "Sudah ditagih" };
const sdvLine = () => ({ so_line_no: null, item_id: "", kode: "", deskripsi: "", qty: "", warehouse_id: "", qty_pesanan: null, qty_sisa: null, jumlah: null });
const sdvBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), sales_order_id: "", gudang_asal_id: "", shipping_method_id: "", no_resi: "", memo: "",
  lines: [], alasan_void: null, contact_id: null, status_faktur: null });
function sdvKnown(F) {   // terapkan pemetaan pasti dari sesi ini bila jumlah baris dan barangnya masih sama
  const k = SDV_MAP[F.id]; if (!k || k.length !== F.lines.length || !k.every((x, i) => String(x.item_id) === String(F.lines[i].item_id))) return;
  F.lines.forEach((l, i) => { if (l.so_line_no == null) l.so_line_no = k[i].so_line_no; });
}
function sdvFromServer(d) {
  const s = v => v == null ? "" : String(v), F = sdvBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, sales_order_id: s(d.sales_order_id), gudang_asal_id: s(d.gudang_asal_id),
    shipping_method_id: s(d.shipping_method_id), no_resi: s(d.no_resi), memo: s(d.memo), alasan_void: d.alasan_void || null, contact_id: d.contact_id, status_faktur: d.status_faktur || null });
  F.lines = (d.lines || []).map(l => Object.assign(sdvLine(), { so_line_no: l.so_line_no == null ? null : +l.so_line_no, so_line_id: l.so_line_id, item_id: s(l.item_id),
    deskripsi: s(l.deskripsi), qty: f4(u4(l.qty)), warehouse_id: s(l.warehouse_id), jumlah: l.jumlah }));
  return F;
}
/* Gabungkan baris pengiriman dengan sisa Pesanan (rc = data /deliverable). Baru: semua baris yang masih sisa, qty = sisa.
   Draft lama: baris Pesanan lain ditambah dengan qty kosong. Draft dari server hanya punya so_line_id, jadi so_line_no dicari lewat barang:
   dipetakan HANYA bila tepat satu baris Pesanan (belum terpakai) memuat barang itu; bila lebih dari satu, so_line_no dibiarkan null
   (tidak ditebak) dan simpan ditolak di klien. Baris hasil pemetaan ditandai l.guess agar bisa diperiksa pengguna. */
function sdvMerge(F, rc, fresh) {
  const used = new Set(F.lines.filter(l => l.so_line_no != null).map(l => l.so_line_no));
  for (const l of F.lines) {
    if (l.so_line_no != null) continue;
    const c = rc.lines.filter(x => !used.has(x.so_line_no) && String(x.item_id) === String(l.item_id));
    if (c.length === 1) { l.so_line_no = c[0].so_line_no; l.guess = true; used.add(l.so_line_no); }
  }
  const have = new Map(F.lines.filter(l => l.so_line_no != null).map(l => [l.so_line_no, l])), out = [];
  for (const r of rc.lines) {
    const l = have.get(r.so_line_no) || Object.assign(sdvLine(), { so_line_no: r.so_line_no, item_id: String(r.item_id), deskripsi: r.deskripsi || "", warehouse_id: r.warehouse_id ? String(r.warehouse_id) : "", qty: fresh ? f4(u4(r.qty_sisa)) : "" });
    Object.assign(l, { kode: r.kode || "", qty_pesanan: r.qty_pesanan, qty_sisa: r.qty_sisa });
    if (!l.warehouse_id && r.warehouse_id) l.warehouse_id = String(r.warehouse_id);
    out.push(l);
  }
  for (const l of F.lines) if (!out.includes(l)) out.push(l);   // sisa sudah habis / tidak terpetakan: tetap terlihat, server yang menolak
  F.lines = out;
}
function sdvPayload(F) {
  const o = { tanggal: F.tanggal, sales_order_id: payInt(F.sales_order_id), gudang_asal_id: payInt(F.gudang_asal_id), no_resi: F.no_resi.trim() || null, memo: F.memo.trim() || null,
    lines: F.lines.filter(l => u4(l.qty) > 0).map(l => ({ so_line_no: l.so_line_no, qty: f4(u4(l.qty)), warehouse_id: payInt(l.warehouse_id), deskripsi: l.deskripsi.trim() || null })) };
  if (F.shipping_method_id !== "") o.shipping_method_id = payInt(F.shipping_method_id);   // dipertahankan apa adanya (tidak ada pilihan di layar)
  if (F.id) o.version = F.version;
  return o;
}

function sdvScreen() {
  return async function (f, m, j) {
    const tok = ++SDV_TOK.n, alive = () => tok === SDV_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    sdvScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/sales-deliveries";
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, items, wh, so] = await Promise.all([invRef("/customers?limit=100"), invRef("/items?limit=100&is_aktif=1"), invRef("/warehouses?limit=100"), invRef("/sales-orders?limit=100")]);
      return { party, items, wh, so };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };
    const soNo = id => { const p = ((S.R && S.R.so.list) || []).find(x => x.id === id); return p ? (p.nomor || "(Draft)") : "#" + id; };
    const itemName = l => { const it = ((S.R && S.R.items.list) || []).find(x => String(x.id) === String(l.item_id)); return it ? invKn(it) : (l.kode || "#" + l.item_id); };
    const fakturLb = d => d.status === "posted" ? esc(SDV_FAKTUR[d.status_faktur] || d.status_faktur || "-") : "-";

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Pengiriman baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pelanggan</th><th>Pesanan</th><th>No resi</th><th>Penagihan</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td>${esc(soNo(d.sales_order_id))}</td><td>${esc(d.no_resi || "-")}</td><td>${fakturLb(d)}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada pengiriman pesanan${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} pengiriman</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function pickSo(soId) {
      S.F.sales_order_id = soId ? String(soId) : ""; S.F.lines = []; S.dirty = true;
      if (soId) {
        try { const r = await API.get(path + "/deliverable/" + soId); if (!alive()) return; sdvMerge(S.F, r.data, true); S.F.contact_id = r.data.contact_id; }
        catch (e) { psgShowErr(e); }
      }
      drawForm();
    }
    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = sdvBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        const F = sdvFromServer(r.data); sdvKnown(F);
        if (F.status === "draft" && can_("view")) { try { sdvMerge(F, (await API.get(path + "/deliverable/" + F.sales_order_id)).data, false); } catch (e) { /* Pesanan sudah tidak bisa dikirim: tampilkan baris apa adanya */ } }
        S.view = "form"; S.dirty = false; S.F = F; drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, draft = F.status === "draft", ro = !draft || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const title = F.id ? (F.nomor || "Draft") : "Baru", openSo = R.so.list.filter(x => x.status === "open" || x.status === "partial" || String(x.id) === String(F.sales_order_id));
      const lost = draft ? F.lines.filter(l => l.so_line_no == null && u4(l.qty) > 0) : [];
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Pengiriman ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${F.status === "posted" ? `<div class="warn i">Penagihan: ${fakturLb(F)}. Stok sudah keluar pada HPP rata-rata; pesanan ikut berkurang sisanya.</div>` : ""}
        ${lost.length ? `<div class="warn">${lost.length} baris draft tidak bisa dicocokkan dengan satu baris pesanan (barang sama ada di beberapa baris pesanan, atau sisanya sudah habis). Draft ini tetap bisa diposting atau dihapus, tetapi tidak bisa diubah di layar; hapus lalu buat ulang bila perlu.</div>` : ""}
        ${draft && F.lines.some(l => l.guess) ? `<div class="warn i">Server tidak mengirim nomor baris pesanan untuk draft yang sudah tersimpan, jadi kolom # Pesanan dicocokkan dari barangnya. Periksa kolom itu sebelum menyimpan.</div>` : ""}
        ${[["Pelanggan", R.party], ["Barang", R.items], ["Gudang", R.wh], ["Pesanan", R.so]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Nomor pesanan *</span><select id="pq" ${d || F.id || !R.so.ok ? "disabled" : ""}>${psgOpt(openSo, F.sales_order_id, x => (x.nomor || "(Draft)") + " - " + partyName(x.contact_id))}</select></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Gudang asal (semua baris)</span><select data-f="gudang_asal_id" ${d || (R.wh.ok ? "" : "disabled")}>${psgOpt(R.wh.list, F.gudang_asal_id, invKn)}</select></label>
        <label><span>No resi</span><input data-f="no_resi" maxlength="80" value="${esc(F.no_resi)}" ${d}></label>
        ${F.shipping_method_id !== "" ? `<label><span>Metode pengiriman</span><input value="#${esc(F.shipping_method_id)} (tersimpan, tidak bisa diubah di layar ini)" disabled></label>` : ""}
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Barang dikirim</h3>${F.lines.length ? "" : `<div class="empty">${F.sales_order_id ? "Pesanan ini tidak punya sisa yang bisa dikirim." : "Pilih nomor pesanan untuk memuat barang yang belum dikirim."}</div>`}
        ${F.lines.length ? `<div class="tw"><table class="ln"><thead><tr>${draft ? `<th class="num">#</th>` : ""}<th>Barang</th><th>Deskripsi</th>${draft ? `<th class="num">Qty pesanan</th><th class="num">Sisa pesanan</th>` : ""}<th class="num">Qty dikirim</th><th>Gudang baris</th>${F.id ? `<th class="num">Nilai jual</th>` : ""}</tr></thead><tbody>
        ${F.lines.map((l, i) => `<tr>${draft ? `<td class="num">${l.so_line_no == null ? "?" : l.so_line_no}</td>` : ""}<td>${esc(itemName(l))}</td><td><input data-l="${i}:deskripsi" value="${esc(l.deskripsi)}" ${d}></td>
          ${draft ? `<td class="num">${l.qty_pesanan == null ? "" : esc(f4(u4(l.qty_pesanan)))}</td><td class="num">${l.qty_sisa == null ? "" : esc(f4(u4(l.qty_sisa)))}</td>` : ""}
          <td><input data-l="${i}:qty" type="number" min="0" step="any" value="${esc(l.qty)}" style="width:110px;text-align:right" ${d}></td>
          <td><select data-l="${i}:warehouse_id" ${d || (R.wh.ok ? "" : "disabled")}>${psgOpt(R.wh.list, l.warehouse_id, invKn)}</select></td>
          ${F.id ? `<td class="num">${l.jumlah == null ? "" : rp(u4(l.jumlah) / 1e4)}</td>` : ""}</tr>`).join("")}</tbody></table></div>` : ""}
        ${draft ? `<div class="warn i">Kosongkan qty untuk barang yang belum dikirim. Harga, pajak, dan satuan mengikuti pesanan. Nilai persediaan keluar (HPP rata-rata) dihitung server saat posting; nilai jual hanya informasi.</div>` : ""}</div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { const [i, k] = el.dataset.l.split(":"); S.F.lines[+i][k] = el.value; S.dirty = true; });
      const pq = $("#pq"); if (pq) pq.onchange = () => pickSo(pq.value);
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "sales_delivery", "Jurnal pembalik dibuat dan stok kembali; qty dikirim pada pesanan dikurangi. Ditolak bila sudah ada Faktur Penjualan aktif dari pengiriman ini.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
    }
    function check(forSave) {
      const F = S.F;
      if (!F.sales_order_id) return "Nomor pesanan wajib dipilih.";
      if (!F.tanggal) return "Tanggal wajib diisi.";
      const so = S.R.so.list.find(x => String(x.id) === String(F.sales_order_id));
      if (so && so.tanggal && F.tanggal < so.tanggal) return "Tanggal pengiriman tidak boleh lebih awal dari tanggal pesanan (" + so.tanggal + ").";
      const ls = F.lines.filter(l => u4(l.qty) > 0);
      if (!ls.length) return "Isi qty dikirim minimal satu baris.";
      for (const l of ls) {
        if (forSave && l.so_line_no == null) return itemName(l) + ": baris tidak cocok dengan satu baris pesanan, jadi tidak bisa disimpan. Hapus draft lalu buat ulang.";
        if (l.qty_sisa != null && u4(l.qty) > u4(l.qty_sisa)) return itemName(l) + ": qty " + l.qty + " melebihi sisa pesanan " + f4(u4(l.qty_sisa)) + ".";
      }
      if (!F.gudang_asal_id && ls.some(l => !l.warehouse_id)) return "Pilih gudang asal dokumen atau gudang tiap baris.";
      return null;
    }
    async function save(thenPost) {
      if (S.busy) return; const msg = check(!S.F.id || S.dirty);
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = S.F.id;
        if (!id || S.dirty) {
          const body = sdvPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = sdvFromServer(r.data); saved = true;
          SDV_MAP[id] = body.lines.map(l => ({ so_line_no: l.so_line_no, item_id: null })); S.F.lines.forEach((l, i) => { SDV_MAP[id][i].item_id = l.item_id; }); sdvKnown(S.F);
          try { sdvMerge(S.F, (await API.get(path + "/deliverable/" + S.F.sales_order_id)).data, false); } catch (e) { /* abaikan */ }
        }
        if (thenPost) {
          const r = await API.post("/documents/sales_delivery/" + id + "/post");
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
SCREENS["pengiriman_pesanan"] = sdvScreen();

/* ====================================================================== Uang Muka Penjualan */
const SDP_TOK = { n: 0 };
const sdpBank = b => (b.kode_akun ? b.kode_akun + " - " : "") + (b.nama_akun || b.nama_bank || "Rekening") + (b.is_aktif === false ? " (nonaktif)" : "");
const sdpBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), contact_id: "", rekening_penerimaan_id: "", sales_order_id: "", nominal: "", memo: "", sisa: null, alasan_void: null });
function sdpFromServer(d) {
  const s = v => v == null ? "" : String(v), F = sdpBlank();
  return Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, contact_id: s(d.contact_id), rekening_penerimaan_id: s(d.rekening_penerimaan_id),
    sales_order_id: s(d.sales_order_id), nominal: f4(u4(d.nominal)), memo: s(d.memo), sisa: d.sisa_belum_dipakai, alasan_void: d.alasan_void || null });
}
function sdpPayload(F) {
  const o = { tanggal: F.tanggal, contact_id: payInt(F.contact_id), rekening_penerimaan_id: payInt(F.rekening_penerimaan_id), sales_order_id: payInt(F.sales_order_id),
    nominal: f4(u4(F.nominal)), memo: F.memo.trim() || null };
  if (F.id) o.version = F.version;
  return o;
}
function sdpScreen() {
  return async function (f, m, j) {
    const tok = ++SDP_TOK.n, alive = () => tok === SDP_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    sdpScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/sales-down-payments";
    const refs = async () => S.R || (S.R = await (async () => {
      const [party, so] = await Promise.all([invRef("/customers?limit=100"), invRef("/sales-orders?limit=100")]);
      let banks = { ok: false, list: [] };
      try { const r = await API.get("/bank-accounts", { silent: true }); banks = { ok: true, list: (r.data && r.data.rekening) || [] }; } catch (e) { /* tanpa hak: pilihan rekening dikunci */ }
      return { party, so, banks };
    })());
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? p.nama : "#" + id; };
    const soNo = id => { if (id == null) return "-"; const p = ((S.R && S.R.so.list) || []).find(x => x.id === id); return p ? (p.nomor || "(Draft)") : "#" + id; };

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
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Pelanggan</th><th>Pesanan</th><th class="num">Nominal</th><th class="num">Sisa belum dipakai</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td>${esc(soNo(d.sales_order_id))}</td><td class="num">${rp(u4(d.nominal) / 1e4)}</td><td class="num">${d.status === "posted" ? rp(u4(d.sisa_belum_dipakai) / 1e4) : "-"}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada uang muka penjualan${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} uang muka</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = sdpBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = sdpFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", title = F.id ? (F.nomor || "Draft") : "Baru";
      const sos = R.so.list.filter(x => (x.status === "open" || x.status === "partial") && String(x.contact_id) === String(F.contact_id) || String(x.id) === String(F.sales_order_id));
      const banks = R.banks.list.filter(b => b.is_aktif !== false || String(b.id) === String(F.rekening_penerimaan_id));
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Uang muka ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${[["Pelanggan", R.party], ["Rekening", R.banks], ["Pesanan", R.so]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Pelanggan *</span><select data-f="contact_id" ${d || (R.party.ok ? "" : "disabled")}>${psgOpt(R.party.list.map(x => ({ id: x.contact_id, kode: x.kode, nama: x.nama })), F.contact_id, invKn)}</select></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label><span>Rekening penerimaan *</span><select data-f="rekening_penerimaan_id" ${d || (R.banks.ok ? "" : "disabled")}>${psgOpt(banks, F.rekening_penerimaan_id, sdpBank)}</select></label>
        <label><span>Nominal *</span><input type="number" min="0" step="any" data-f="nominal" value="${esc(F.nominal)}" style="text-align:right" ${d}></label>
        <label><span>Pesanan penjualan (opsional)</span><select data-f="sales_order_id" ${d || (R.so.ok ? "" : "disabled")}>${psgOpt(sos, F.sales_order_id, x => (x.nomor || "(Draft)") + " - " + rp(u4(x.total) / 1e4))}</select></label>
        ${F.status === "posted" ? `<label><span>Sisa belum dipakai</span><input value="${esc(rp(u4(F.sisa) / 1e4))}" disabled></label>` : ""}
        <label style="grid-column:1/-1"><span>Catatan</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div>
        ${F.status === "draft" ? `<div class="warn i">Total uang muka aktif sebuah pesanan tidak boleh melebihi total pesanan (dicek server saat simpan dan saat posting). PPN atas uang muka belum didukung; pajak dihitung di Faktur Penjualan.</div>` : ""}</div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
        S.F[el.dataset.f] = el.value; S.dirty = true;
        if (el.dataset.f === "contact_id") { S.F.sales_order_id = ""; drawForm(); }
      });
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "sales_down_payment", "Jurnal pembalik dibuat. Ditolak bila uang muka sudah dipakai.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; loadList(false); });
    }
    function check() {
      const F = S.F;
      if (!F.contact_id) return "Pelanggan wajib dipilih.";
      if (!F.rekening_penerimaan_id) return "Rekening penerimaan wajib dipilih.";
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
          const body = sdpPayload(S.F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = sdpFromServer(r.data); saved = true;
        }
        if (thenPost) {
          const r = await API.post("/documents/sales_down_payment/" + id + "/post");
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
SCREENS["uang_muka_penjualan"] = sdpScreen();
