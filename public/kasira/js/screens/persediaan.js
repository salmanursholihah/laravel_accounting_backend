/* Langkah 6b/6d/6f: layar Persediaan lanjutan.
   - pemindahan_barang    -> /stock-transfers            (Draft; Posting/Void: /documents/stock_transfer/{id}/post|void)
   - perintah_stok_opname -> /stock-opname-orders        (tanpa posting: buat + snapshot qty sistem, lihat lembar hitung, batalkan)
   - hasil_stok_opname    -> /stock-opname-results       (Draft; Posting/Void: /documents/stock_opname_result/{id}/post|void)
   Aturan backend yang diikuti UI:
   * Pemindahan: gudang asal <> tujuan, barang (bukan jasa) tidak boleh dobel, qty > 0. Tanpa jurnal; nilai dihitung server saat posting.
   * Perintah: mode semua/pilihan; qty sistem adalah snapshot saat dibuat. Tidak bisa dibatalkan bila sudah punya Hasil.
   * Hasil: dibuat dari Perintah yang masih berjalan (satu hasil aktif per perintah), tanggal >= tanggal perintah, perintah tidak bisa diganti
     setelah disimpan. Harga satuan hanya untuk selisih plus. Baris yang qty fisiknya dikosongkan tidak dikirim.
   Dimuat setelah adjust.js (memakai STATUS, payBadge, invRef, invToday, invKn, u4, f4, payInt). */

const PSG_TOK = { n: 0 }, PSG_PRESET = { order_id: null };
const PSG_ORD = { berjalan: ["Berjalan", "wn"], selesai: ["Selesai", "ok"], batal: ["Dibatalkan", "er"] };
const psgOrdBadge = d => { const s = PSG_ORD[d.status] || [d.status, "gr"]; return `<span class="bd ${s[1]}">${esc(s[0])}</span>`; };
const psgMsg = e => e.first ? e.first() : e.message;
const psgOpt = (list, val, lb) => {
  const l = list.map(x => [x.id, lb(x)]);
  if (val !== "" && val != null && !l.some(([k]) => String(k) === String(val))) l.unshift([val, "(#" + val + ")"]);
  return `<option value="">-</option>` + l.map(([k, n]) => `<option value="${esc(k)}" ${String(k) === String(val) ? "selected" : ""}>${esc(n)}</option>`).join("");
};
const psgRefs = async () => {
  const [items, wh, units] = await Promise.all([invRef("/items?limit=100&is_aktif=1&tipe=barang"), invRef("/warehouses?limit=100"), invRef("/units?limit=100")]);
  return { items, wh, units };
};
const psgWh = (R, id) => { const w = ((R && R.wh.list) || []).find(x => x.id === id); return w ? invKn(w) : "#" + id; };
const psgUnit = (R, id) => { const it = ((R && R.items.list) || []).find(x => String(x.id) === String(id)); if (!it) return ""; const u = R.units.list.find(x => x.id === it.unit_id); return u ? (u.kode || u.nama) : ""; };
const psgShowErr = e => { const el = $("#me"); const msg = psgMsg(e); el ? el.innerHTML = `<div class="warn e">${esc(msg)}</div>` : toast(msg); };

/* Void dan hapus draft dipakai bersama oleh Pemindahan dan Hasil Opname. */
function psgAskVoid(F, docType, hint, reopen) {
  dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">${esc(hint)} Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok" disabled>Void</button></div>`);
  $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
  $("#ok").onclick = async () => {
    $("#ok").disabled = true;
    try {
      const r = await API.post("/documents/" + docType + "/" + F.id + "/void", { alasan: $("#rs").value.trim() });
      cl(); toast(r.data.status === "pending_approval" ? "Pembatalan diajukan untuk persetujuan" : "Dibatalkan"); reopen(F.id);
    } catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
  };
}
function psgAskDelete(path, F, done) {
  dlg(`<h3>Hapus draft ini?</h3><p style="color:var(--mut);margin:0 0 8px">Draft yang dihapus tidak bisa dikembalikan.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Hapus</button></div>`);
  $("#x").onclick = cl;
  $("#ok").onclick = async () => {
    $("#ok").disabled = true;
    try { await API.del(path + "/" + F.id); cl(); toast("Draft dihapus"); done(); }
    catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
  };
}
const psgDocBtns = (F, can_, ro) => `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${F.status === "draft" && F.id && can_("post") ? `<button class="btn p" id="po">Posting</button> ` : ""}${!ro && !F.id && can_("post") && can_("create") ? `<button class="btn p" id="po">Simpan &amp; posting</button> ` : ""}${F.status === "posted" && can_("void") ? `<button class="btn d" id="vd">Void</button> ` : ""}${F.status === "draft" && F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus draft</button>` : ""}`;
const psgDocBanners = (F, f) => `${F.status === "pending_approval" ? `<div class="warn">Diajukan dan menunggu persetujuan. Dokumen tidak bisa diubah sampai diputuskan.</div>` : ""}${F.status === "void" && F.alasan_void ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_void)}</div>` : ""}${f.j ? `<div class="warn i">Pola jurnal: ${esc(f.j)}</div>` : ""}`;

/* ====================================================================== Pemindahan Barang */
const trfLine = () => ({ item_id: "", deskripsi: "", qty: "" });
const trfBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), gudang_asal_id: "", gudang_tujuan_id: "", memo: "", lines: [trfLine()], alasan_void: null });
function trfFromServer(d) {
  const s = v => v == null ? "" : String(v), F = trfBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, gudang_asal_id: s(d.gudang_asal_id), gudang_tujuan_id: s(d.gudang_tujuan_id), memo: s(d.memo), alasan_void: d.alasan_void });
  F.lines = (d.lines || []).map(l => ({ item_id: s(l.item_id), deskripsi: s(l.deskripsi), qty: f4(u4(l.qty)), harga_satuan: l.harga_satuan, nilai: l.nilai }));
  if (!F.lines.length) F.lines = [trfLine()];
  return F;
}
function trfPayload(F) {
  const o = { tanggal: F.tanggal, gudang_asal_id: payInt(F.gudang_asal_id), gudang_tujuan_id: payInt(F.gudang_tujuan_id), memo: F.memo.trim() || null,
    lines: F.lines.map(l => ({ item_id: payInt(l.item_id), deskripsi: l.deskripsi.trim() || null, qty: f4(u4(l.qty)) })) };
  if (F.id) o.version = F.version;
  return o;
}

function trfScreen() {
  return async function (f, m, j) {
    const tok = ++PSG_TOK.n, alive = () => tok === PSG_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, busy: false, dirty: false };
    trfScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/stock-transfers";
    const refs = async () => S.R || (S.R = await psgRefs());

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Pemindahan baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Gudang asal</th><th>Gudang tujuan</th><th class="num">Baris</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(psgWh(S.R, d.gudang_asal_id))}</td><td>${esc(psgWh(S.R, d.gudang_tujuan_id))}</td><td class="num">${d.jumlah_baris == null ? "" : d.jumlah_baris}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada pemindahan barang${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} pemindahan</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    async function openNew() { await refs(); if (!alive()) return; S.view = "form"; S.F = trfBlank(); S.dirty = false; drawForm(); }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = trfFromServer(r.data); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const ig = d || (R.items.ok ? "" : "disabled"), wg = d || (R.wh.ok ? "" : "disabled"), title = F.id ? (F.nomor || "Draft") : "Baru";
      const hasNilai = F.id && !S.dirty && F.status !== "draft" && F.lines.every(l => l.nilai != null);
      const nilaiTot = F.lines.reduce((a, l) => a + (l.nilai != null ? u4(l.nilai) : 0), 0);
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Pemindahan ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${[["Barang", R.items], ["Gudang", R.wh]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); isian itu dikunci.</div>`).join("")}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Gudang asal *</span><select data-f="gudang_asal_id" ${wg}>${psgOpt(R.wh.list, F.gudang_asal_id, invKn)}</select></label>
        <label><span>Gudang tujuan *</span><select data-f="gudang_tujuan_id" ${wg}>${psgOpt(R.wh.list, F.gudang_tujuan_id, invKn)}</select></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Rincian</h3><div class="tw"><table class="ln"><thead><tr><th>Barang *</th><th>Deskripsi</th><th class="num">Qty *</th><th>Satuan</th>${hasNilai ? `<th class="num">HPP asal</th><th class="num">Nilai</th>` : ""}<th></th></tr></thead><tbody>
        ${F.lines.map((l, i) => `<tr>
          <td><select data-l="${i}:item_id" ${ig}>${psgOpt(R.items.list, l.item_id, invKn)}</select></td>
          <td><input data-l="${i}:deskripsi" value="${esc(l.deskripsi)}" ${d}></td>
          <td><input data-l="${i}:qty" type="number" min="0" step="any" value="${esc(l.qty)}" style="width:110px;text-align:right" ${d}></td>
          <td id="un${i}">${esc(psgUnit(R, l.item_id))}</td>
          ${hasNilai ? `<td class="num">${rp(u4(l.harga_satuan) / 1e4)}</td><td class="num">${rp(u4(l.nilai) / 1e4)}</td>` : ""}
          <td>${ro || F.lines.length < 2 ? "" : `<button class="btn" data-rm="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`).join("")}${hasNilai ? `<tr><td colspan="5"><b>Total nilai dipindahkan</b></td><td class="num"><b>${rp(nilaiTot / 1e4)}</b></td><td></td></tr>` : ""}</tbody></table></div>
        ${ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="al">+ Tambah baris</button></p>`}
        ${hasNilai ? "" : `<div class="warn i">Tanpa jurnal. Nilai dipindahkan memakai HPP gudang asal dan dihitung server saat posting; stok gudang asal tidak boleh menjadi minus.</div>`}</div>`;
      bindForm();
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      pg.querySelectorAll("[data-l]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
        const [i, k] = el.dataset.l.split(":"), l = S.F.lines[+i]; l[k] = el.value; S.dirty = true;
        if (k === "item_id") { const u = $("#un" + i); if (u) u.textContent = psgUnit(S.R, l.item_id); }
      });
      pg.querySelectorAll("[data-rm]").forEach(b => b.onclick = () => { S.F.lines.splice(+b.dataset.rm, 1); S.dirty = true; drawForm(); });
      const al = $("#al"); if (al) al.onclick = () => { S.F.lines.push(trfLine()); S.dirty = true; drawForm(); };
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "stock_transfer", "Stok dikembalikan ke gudang asal dan dikurangi dari gudang tujuan.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; S.dirty = false; loadList(false); });
    }
    function check() {
      const F = S.F, seen = new Set();
      if (!F.gudang_asal_id) return "Gudang asal wajib dipilih.";
      if (!F.gudang_tujuan_id) return "Gudang tujuan wajib dipilih.";
      if (F.gudang_asal_id === F.gudang_tujuan_id) return "Gudang asal dan tujuan tidak boleh sama.";
      if (!F.tanggal) return "Tanggal wajib diisi.";
      for (let i = 0; i < F.lines.length; i++) {
        const l = F.lines[i];
        if (!l.item_id) return "Baris " + (i + 1) + ": barang wajib dipilih.";
        if (u4(l.qty) <= 0) return "Baris " + (i + 1) + ": qty harus lebih dari 0.";
        if (seen.has(l.item_id)) return "Baris " + (i + 1) + ": barang sudah ada di baris lain; gabungkan qty-nya.";
        seen.add(l.item_id);
      }
      return null;
    }
    async function save(thenPost) {
      if (S.busy) return; const F = S.F, msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false;
      try {
        let id = F.id;
        if (!id || S.dirty) {
          const body = trfPayload(F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = trfFromServer(r.data); saved = true;
        }
        if (thenPost) {
          const r = await API.post("/documents/stock_transfer/" + id + "/post");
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
SCREENS["pemindahan_barang"] = trfScreen();

/* ====================================================================== Perintah Stok Opname */
function opoScreen() {
  return async function (f, m, j) {
    const tok = ++PSG_TOK.n, alive = () => tok === PSG_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, D: null, R: null, N: null, busy: false };
    opoScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/stock-opname-orders";
    const refs = async () => S.R || (S.R = { wh: await invRef("/warehouses?limit=100"), items: await invRef("/items?limit=100&is_aktif=1&tipe=barang") });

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
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Perintah baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(PSG_ORD).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(PSG_ORD[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Gudang</th><th>Catatan</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "-")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(psgWh(S.R, d.warehouse_id))}</td><td>${esc(d.catatan || "")}</td><td>${psgOrdBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada perintah stok opname${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} perintah</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    /* ---------- perintah baru ---------- */
    async function openNew() {
      await refs(); if (!alive()) return;
      S.view = "new"; S.N = { tanggal: invToday(), warehouse_id: "", catatan: "", mode: "semua", pilih: new Set() }; drawNew();
    }
    function drawNew() {
      if (!alive()) return; const N = S.N, R = S.R;
      pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> <button class="btn p" id="sv">Buat perintah</button>`) +
        `<div class="card"><h3 style="margin:0 0 10px">Perintah stok opname baru</h3>
        ${!R.wh.ok ? `<div class="warn">Daftar Gudang tidak bisa dimuat (tanpa hak lihat).</div>` : ""}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Gudang *</span><select data-n="warehouse_id" ${R.wh.ok ? "" : "disabled"}>${psgOpt(R.wh.list, N.warehouse_id, invKn)}</select></label>
        <label><span>Tanggal *</span><input type="date" data-n="tanggal" value="${esc(N.tanggal)}"></label>
        <label style="grid-column:1/-1"><span>Catatan</span><input data-n="catatan" maxlength="500" value="${esc(N.catatan)}"></label></div>
        <div style="margin-top:10px"><label style="margin-right:16px"><input type="radio" name="md" value="semua" ${N.mode === "semua" ? "checked" : ""}> Semua barang di gudang ini</label>
        <label><input type="radio" name="md" value="pilihan" ${N.mode === "pilihan" ? "checked" : ""}> Barang pilihan</label></div>
        ${N.mode === "pilihan" ? (R.items.ok ? `<div class="tw" style="max-height:280px;overflow:auto;margin-top:8px"><table><tbody>${R.items.list.map(it => `<tr><td style="width:32px"><input type="checkbox" data-pi="${it.id}" ${N.pilih.has(it.id) ? "checked" : ""} aria-label="Pilih ${esc(it.nama)}"></td><td>${esc(invKn(it))}</td></tr>`).join("")}</tbody></table></div><div class="warn i" id="pc">${N.pilih.size} barang dipilih.</div>` : `<div class="warn">Daftar Barang tidak bisa dimuat (tanpa hak lihat); gunakan mode semua barang.</div>`) : ""}
        <div class="warn i">Qty sistem dicatat (snapshot) saat perintah dibuat. Hitungan fisik dimasukkan di Hasil Stok Opname.</div></div>`;
      pg.querySelectorAll("[data-n]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { N[el.dataset.n] = el.value; });
      pg.querySelectorAll("[name=md]").forEach(r => r.onchange = () => { N.mode = r.value; drawNew(); });
      pg.querySelectorAll("[data-pi]").forEach(c => c.onchange = () => { const id = +c.dataset.pi; c.checked ? N.pilih.add(id) : N.pilih.delete(id); const w = $("#pc"); if (w) w.textContent = N.pilih.size + " barang dipilih."; });
      $("#bk").onclick = () => { S.view = "list"; loadList(false); };
      $("#sv").onclick = createOrder;
    }
    async function createOrder() {
      if (S.busy) return; const N = S.N;
      if (!N.warehouse_id) return psgShowErr(new Error("Gudang wajib dipilih."));
      if (!N.tanggal) return psgShowErr(new Error("Tanggal wajib diisi."));
      if (N.mode === "pilihan" && !N.pilih.size) return psgShowErr(new Error("Pilih minimal satu barang, atau gunakan mode semua barang."));
      S.busy = true;
      try {
        const body = { tanggal: N.tanggal, warehouse_id: payInt(N.warehouse_id), catatan: N.catatan.trim() || null, mode: N.mode };
        if (N.mode === "pilihan") body.item_ids = [...N.pilih];
        const r = await API.post(path, body); S.busy = false; toast("Perintah " + (r.data.nomor || "") + " dibuat"); openDoc(r.data.id);
      } catch (e) { S.busy = false; psgShowErr(e); }
    }

    /* ---------- lembar hitung ---------- */
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        if (!alive()) return; S.view = "doc"; S.D = r.data; drawDoc();
      } catch (e) { toast(e.message); }
    }
    function drawDoc() {
      if (!alive()) return; const D = S.D;
      const canRes = D.status === "berjalan" && can("hasil_stok_opname", "create");
      pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${canRes ? `<button class="btn p" id="hs">Buat Hasil Stok Opname</button> ` : ""}${D.status === "berjalan" && can_("update") ? `<button class="btn d" id="cn">Batalkan perintah</button>` : ""}`) +
        `<div class="card"><h3 style="margin:0 0 10px">Perintah ${esc(D.nomor || "")} ${psgOrdBadge(D)}</h3><div id="me"></div>
        <div class="gh"><label><span>Gudang</span><input value="${esc(psgWh(S.R, D.warehouse_id))}" disabled></label><label><span>Tanggal</span><input value="${esc(D.tanggal)}" disabled></label>
        <label style="grid-column:1/-1"><span>Catatan</span><input value="${esc(D.catatan || "")}" disabled></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Lembar hitung</h3><div class="tw"><table class="ln"><thead><tr><th>Kode</th><th>Barang</th><th class="num">Qty sistem</th><th class="num">Qty fisik (isi manual saat menghitung)</th></tr></thead><tbody>
        ${D.lines.map(l => `<tr><td>${esc(l.kode || "")}</td><td>${esc(l.nama || "#" + l.item_id)}</td><td class="num">${esc(f4(u4(l.qty_sistem)))}</td><td class="num" style="color:var(--mut)">______</td></tr>`).join("")}</tbody></table></div>
        <div class="warn i">${D.lines.length} barang. Gunakan tombol cetak peramban untuk membawa lembar ini ke gudang.</div></div>`;
      $("#bk").onclick = () => { S.view = "list"; loadList(false); };
      const hs = $("#hs"); if (hs) hs.onclick = () => { PSG_PRESET.order_id = D.id; const r = findFeature("hasil_stok_opname"); if (r) show(r[0], r[1]); };
      const cn = $("#cn"); if (cn) cn.onclick = askCancel;
    }
    function askCancel() {
      const D = S.D;
      dlg(`<h3>Batalkan perintah ${esc(D.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">Perintah yang dibatalkan tidak bisa dihitung lagi. Tidak ada jurnal atau stok yang berubah.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Kembali</button> <button class="btn d" id="ok">Batalkan perintah</button></div>`);
      $("#x").onclick = cl;
      $("#ok").onclick = async () => {
        $("#ok").disabled = true;
        try { await API.post(path + "/" + D.id + "/cancel"); cl(); toast("Perintah dibatalkan"); openDoc(D.id); }
        catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(psgMsg(e))}</div>`; }
      };
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}
SCREENS["perintah_stok_opname"] = opoScreen();

/* ====================================================================== Hasil Stok Opname */
const hsoBlank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), order_id: "", warehouse_id: "", memo: "", lines: [], alasan_void: null, journal_id: null });
function hsoFromServer(d, names) {
  const s = v => v == null ? "" : String(v), F = hsoBlank();
  Object.assign(F, { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, order_id: s(d.order_id), warehouse_id: s(d.warehouse_id), memo: s(d.memo), alasan_void: d.alasan_void, journal_id: d.journal_id });
  F.lines = (d.lines || []).map(l => ({ item_id: s(l.item_id), nama: (names && names[l.item_id]) || "#" + l.item_id, deskripsi: s(l.deskripsi), qty_sistem: l.qty_sistem, qty_fisik: f4(u4(l.qty_fisik)), harga_satuan: l.harga_satuan == null ? "" : f4(u4(l.harga_satuan)), nilai: l.nilai }));
  return F;
}
const hsoSel = l => u4(l.qty_fisik) - u4(l.qty_sistem);   // selisih dalam unit 1e-4 (fisik kosong dihitung 0 hanya untuk tampilan)
function hsoPayload(F) {
  const o = { order_id: payInt(F.order_id), tanggal: F.tanggal, memo: F.memo.trim() || null,
    lines: F.lines.filter(l => l.qty_fisik !== "").map(l => ({ item_id: payInt(l.item_id), deskripsi: l.deskripsi.trim() || null, qty_fisik: f4(u4(l.qty_fisik)), harga_satuan: (hsoSel(l) > 0 && l.harga_satuan !== "") ? f4(u4(l.harga_satuan)) : null })) };
  if (F.id) o.version = F.version;
  return o;
}

function hsoScreen() {
  return async function (f, m, j) {
    const tok = ++PSG_TOK.n, alive = () => tok === PSG_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, status: "", loading: true, err: null, F: null, R: null, O: null, orderDate: "", orders: { ok: true, list: [] }, busy: false, dirty: false };
    hsoScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;
    const can_ = a => can(f.slug, a), path = "/stock-opname-results";
    const refs = async () => S.R || (S.R = { wh: await invRef("/warehouses?limit=100"), items: await invRef("/items?limit=100&is_aktif=1&tipe=barang") });
    const orderNo = id => { const o = S.O && S.O[id]; return o ? (o.nomor || "#" + id) : "#" + id; };
    const rememberOrder = o => { (S.O = S.O || {})[o.id] = o; };

    async function loadList(more) {
      S.loading = true; S.err = null;
      try {
        const qs = new URLSearchParams(); qs.set("limit", "50");
        if (S.status) qs.set("status", S.status);
        if (more && S.next) qs.set("before_id", S.next);
        const [r, o] = await Promise.all([API.get(path + "?" + qs), invRef("/stock-opname-orders?limit=100"), refs()]);
        if (!alive()) return;
        (o.list || []).forEach(rememberOrder);
        S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
      } catch (e) { if (!alive()) return; S.err = e.message || "Gagal memuat data."; }
      S.loading = false; drawList();
    }
    function drawList() {
      if (!alive() || S.view !== "list") return;
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Hasil opname baru</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>Perintah</th><th>Gudang</th><th class="num">Baris</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(orderNo(d.order_id))}</td><td>${esc(psgWh(S.R, d.warehouse_id))}</td><td class="num">${d.jumlah_baris == null ? "" : d.jumlah_baris}</td><td>${payBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada hasil stok opname${S.status ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} hasil</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
      $("#fs").onchange = e => { S.status = e.target.value; loadList(false); };
      const rt = $("#rt"); if (rt) rt.onclick = () => loadList(false); const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    /* ---------- baru: pilih perintah yang masih berjalan, lalu isi qty fisik ---------- */
    async function openNew(orderId) {
      await refs();
      S.orders = await invRef("/stock-opname-orders?status=berjalan&limit=100"); (S.orders.list || []).forEach(rememberOrder);
      if (!alive()) return;
      S.view = "form"; S.F = hsoBlank(); S.dirty = false; S.orderDate = "";
      if (orderId) await pickOrder(String(orderId)); else drawForm();
    }
    async function pickOrder(id) {
      const F = S.F; F.order_id = id; F.lines = []; F.warehouse_id = ""; S.dirty = true;
      if (!id) return drawForm();
      try {
        const r = await API.get("/stock-opname-orders/" + id); if (!alive()) return;
        rememberOrder(r.data); S.orderDate = r.data.tanggal; F.warehouse_id = String(r.data.warehouse_id);
        if (F.tanggal < r.data.tanggal) F.tanggal = r.data.tanggal;
        F.lines = r.data.lines.map(l => ({ item_id: String(l.item_id), nama: (l.kode ? l.kode + " - " : "") + (l.nama || "#" + l.item_id), deskripsi: "", qty_sistem: l.qty_sistem, qty_fisik: "", harga_satuan: "" }));
      } catch (e) { toast(psgMsg(e)); F.order_id = ""; }
      drawForm();
    }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(path + "/" + id), refs()]);
        let names = {};
        try { const o = await API.get("/stock-opname-orders/" + r.data.order_id); rememberOrder(o.data); S.orderDate = o.data.tanggal; o.data.lines.forEach(l => names[l.item_id] = (l.kode ? l.kode + " - " : "") + (l.nama || "")); } catch (e) { /* tanpa hak lihat perintah: nama barang jatuh ke #id */ }
        if (!alive()) return;
        S.view = "form"; S.dirty = false; S.F = hsoFromServer(r.data, names); drawForm();
      } catch (e) { toast(e.message); }
    }

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, isNew = !F.id, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "";
      const title = F.id ? (F.nomor || "Draft") : "Baru", showNilai = F.id && !S.dirty && F.status !== "draft" && F.lines.every(l => l.nilai != null);
      const sums = F.lines.filter(l => l.qty_fisik !== "").reduce((a, l) => { const s = hsoSel(l); s > 0 ? a.plus++ : s < 0 ? a.minus++ : a.sama++; return a; }, { plus: 0, minus: 0, sama: 0 });
      const orders = S.orders.list || [];
      pg.innerHTML = head(f, m, psgDocBtns(F, can_, ro)) +
        `<div class="card"><h3 style="margin:0 0 10px">Hasil opname ${esc(title)} ${F.id ? payBadge(F) : ""}</h3>${psgDocBanners(F, f)}
        ${F.status === "posted" && F.journal_id ? `<div class="warn i">Selisih sudah dibukukan lewat jurnal #${esc(F.journal_id)}.</div>` : ""}
        ${isNew && !S.orders.ok ? `<div class="warn">Daftar Perintah Stok Opname tidak bisa dimuat (tanpa hak lihat).</div>` : ""}<div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label><span>Perintah opname *</span>${isNew ? `<select data-o ${S.orders.ok ? "" : "disabled"}><option value="">-</option>${orders.map(o => `<option value="${o.id}" ${String(o.id) === F.order_id ? "selected" : ""}>${esc((o.nomor || "#" + o.id) + " · " + psgWh(R, o.warehouse_id) + " · " + o.tanggal)}</option>`).join("")}</select>` : `<input value="${esc(orderNo(+F.order_id))}" disabled>`}</label>
        <label><span>Gudang</span><input value="${esc(F.warehouse_id ? psgWh(R, +F.warehouse_id) : "")}" disabled></label>
        <label><span>Tanggal *</span><input type="date" data-f="tanggal" ${S.orderDate ? `min="${esc(S.orderDate)}"` : ""} value="${esc(F.tanggal)}" ${d}></label>
        <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" maxlength="500" value="${esc(F.memo)}" ${d}></label></div></div>
        <div class="card"><h3 style="margin:0 0 8px">Hasil hitungan</h3>
        ${isNew && !F.order_id ? `<div class="empty">Pilih perintah opname untuk memuat daftar barang.</div>` : `<div class="tw"><table class="ln"><thead><tr><th>Barang</th><th class="num">Qty sistem</th><th class="num">Qty fisik</th><th class="num">Selisih</th><th class="num">Harga satuan (hanya selisih plus)</th>${showNilai ? `<th class="num">Nilai</th>` : ""}</tr></thead><tbody>
        ${F.lines.map((l, i) => { const s = hsoSel(l), has = l.qty_fisik !== ""; return `<tr>
          <td>${esc(l.nama)}</td><td class="num">${esc(f4(u4(l.qty_sistem)))}</td>
          <td><input data-l="${i}:qty_fisik" type="number" min="0" step="any" value="${esc(l.qty_fisik)}" style="width:110px;text-align:right" ${d}></td>
          <td class="num" id="sl${i}">${has ? (s > 0 ? "+" : "") + f4(s) : ""}</td>
          <td><input data-l="${i}:harga_satuan" type="number" min="0" step="any" value="${esc(l.harga_satuan)}" style="width:130px;text-align:right" ${d || (has && s > 0 ? "" : "disabled")}></td>
          ${showNilai ? `<td class="num">${rp(u4(l.nilai) / 1e4)}</td>` : ""}</tr>`; }).join("")}</tbody></table></div>
        ${ro ? "" : `<p style="margin:10px 0 0"><button class="btn" id="fa">Isi semua = qty sistem</button></p>`}
        <div class="warn i" id="sm">${sums.plus} lebih, ${sums.minus} kurang, ${sums.sama} sama. Baris dengan qty fisik kosong tidak dikirim (dianggap tidak dihitung). Selisih plus tanpa harga memakai HPP rata-rata; nilai resmi dihitung server.</div>`}</div>`;
      bindForm();
    }
    function refreshRow(i) {
      const l = S.F.lines[i], s = hsoSel(l), has = l.qty_fisik !== "", sl = $("#sl" + i), h = pg.querySelector(`[data-l="${i}:harga_satuan"]`);
      if (sl) sl.textContent = has ? (s > 0 ? "+" : "") + f4(s) : "";
      const plus = has && s > 0; if (!plus) { l.harga_satuan = ""; if (h) h.value = ""; } if (h) h.disabled = !plus;
      const a = S.F.lines.filter(x => x.qty_fisik !== "").reduce((o, x) => { const v = hsoSel(x); v > 0 ? o.p++ : v < 0 ? o.m++ : o.s++; return o; }, { p: 0, m: 0, s: 0 });
      const sm = $("#sm"); if (sm) sm.textContent = a.p + " lebih, " + a.m + " kurang, " + a.s + " sama. Baris dengan qty fisik kosong tidak dikirim (dianggap tidak dihitung). Selisih plus tanpa harga memakai HPP rata-rata; nilai resmi dihitung server.";
    }
    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => el.oninput = () => { S.F[el.dataset.f] = el.value; S.dirty = true; });
      const o = pg.querySelector("[data-o]"); if (o) o.onchange = () => pickOrder(o.value);
      pg.querySelectorAll("[data-l]").forEach(el => el.oninput = () => { const [i, k] = el.dataset.l.split(":"); S.F.lines[+i][k] = el.value; S.dirty = true; if (k === "qty_fisik") refreshRow(+i); });
      const fa = $("#fa"); if (fa) fa.onclick = () => { S.F.lines.forEach(l => { l.qty_fisik = f4(u4(l.qty_sistem)) || "0"; l.harga_satuan = ""; }); S.dirty = true; drawForm(); };
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = () => psgAskVoid(S.F, "stock_opname_result", "Jurnal pembalik dibuat dan stok dikembalikan ke qty sebelum opname.", openDoc);
      const dl = $("#dl"); if (dl) dl.onclick = () => psgAskDelete(path, S.F, () => { S.view = "list"; S.dirty = false; loadList(false); });
    }
    function check() {
      const F = S.F;
      if (!F.order_id) return "Perintah opname wajib dipilih.";
      if (!F.tanggal) return "Tanggal wajib diisi.";
      if (S.orderDate && F.tanggal < S.orderDate) return "Tanggal hasil tidak boleh lebih awal dari tanggal perintah (" + S.orderDate + ").";
      const filled = F.lines.filter(l => l.qty_fisik !== "");
      if (!filled.length) return "Isi qty fisik minimal satu barang.";
      for (const l of filled) if (u4(l.qty_fisik) < 0) return l.nama + ": qty fisik tidak boleh negatif.";
      return null;
    }
    async function save(thenPost) {
      if (S.busy) return; const F = S.F, msg = check();
      if (msg) return psgShowErr(new Error(msg));
      S.busy = true; let saved = false; const names = {}; F.lines.forEach(l => names[l.item_id] = l.nama);
      try {
        let id = F.id;
        if (!id || S.dirty) {
          const body = hsoPayload(F), r = id ? await API.put(path + "/" + id, body) : await API.post(path, body);
          id = r.data.id; S.dirty = false; S.F = hsoFromServer(r.data, names); saved = true;
        }
        if (thenPost) {
          const r = await API.post("/documents/stock_opname_result/" + id + "/post");
          toast(r.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (r.data.nomor || ""));
          S.busy = false; return openDoc(id);
        }
        toast("Draft tersimpan"); S.busy = false; drawForm();
      } catch (e) { S.busy = false; if (saved) drawForm(); psgShowErr(e); }
    }

    if (PSG_PRESET.order_id) { const oid = PSG_PRESET.order_id; PSG_PRESET.order_id = null; pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`; return openNew(oid); }
    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}
SCREENS["hasil_stok_opname"] = hsoScreen();
