/* Langkah 9d: Desain Cetakan (desain_cetakan). Dimuat setelah invoice.js dan akses.js (memakai STATUS tidak; memakai accErr, accTitle).
   Backend: /print-templates (GET daftar ?doc_type=, GET/POST/PUT/DELETE), GET /print-templates/default/{doc_type}. Hak: fitur desain_cetakan.
   Aturan server yang diikuti UI: PUT memvalidasi SEMUA isian pokok (jenis dokumen, nama, ukuran kertas, orientasi), jadi selalu dikirim lengkap;
   nama unik per jenis dokumen; hanya satu desain bawaan per jenis; desain nonaktif tidak boleh jadi bawaan; Hapus = Nonaktifkan (tidak benar-benar dihapus).
   Layout: header (teks, logo, alamat), kolom (maks 20; kunci, label, lebar 1-100), footer (teks, tanda tangan maks 6). */
const CTK_TOK = { n: 0 };
const CTK_DOC = [["sales_invoice", "Faktur Penjualan"], ["purchase_invoice", "Faktur Pembelian"], ["sales_receipt", "Penerimaan Penjualan"], ["purchase_payment", "Pembayaran Pembelian"],
  ["sales_return", "Retur Penjualan"], ["purchase_return", "Retur Pembelian"], ["sales_order", "Pesanan Penjualan"], ["purchase_order", "Pesanan Pembelian"], ["sales_quotation", "Penawaran"], ["sales_delivery", "Pengiriman"]];
const CTK_KERTAS = ["A4", "A5", "Letter", "Thermal80"];
const ctkDocName = k => { const x = CTK_DOC.find(d => d[0] === k); return x ? x[1] : k; };
const ctkBlank = () => ({ id: null, doc_type: "sales_invoice", nama: "", ukuran_kertas: "A4", orientasi: "portrait", is_default: false, is_aktif: true,
  header: { teks: "", tampil_logo: true, tampil_alamat: true }, kolom: [{ key: "deskripsi", label: "Uraian", lebar: 50 }, { key: "qty", label: "Qty", lebar: 15 }, { key: "harga", label: "Harga", lebar: 15 }, { key: "jumlah", label: "Jumlah", lebar: 20 }], footer: { teks: "", tanda_tangan: [] } });
function ctkFromServer(d) {
  const L = d.layout_json || {}, h = L.header || {}, ft = L.footer || {};
  return { id: d.id, doc_type: d.doc_type, nama: d.nama, ukuran_kertas: d.ukuran_kertas, orientasi: d.orientasi, is_default: !!d.is_default, is_aktif: !!d.is_aktif,
    header: { teks: h.teks || "", tampil_logo: h.tampil_logo !== false, tampil_alamat: h.tampil_alamat !== false },
    kolom: (L.kolom || []).map(k => ({ key: k.key, label: k.label, lebar: k.lebar == null ? "" : k.lebar })), footer: { teks: ft.teks || "", tanda_tangan: (ft.tanda_tangan || []).slice() } };
}
function ctkPayload(F) {
  return { doc_type: F.doc_type.trim(), nama: F.nama.trim(), ukuran_kertas: F.ukuran_kertas, orientasi: F.orientasi, is_default: !!F.is_default, is_aktif: !!F.is_aktif,
    layout_json: { header: { teks: F.header.teks.trim() || null, tampil_logo: !!F.header.tampil_logo, tampil_alamat: !!F.header.tampil_alamat },
      kolom: F.kolom.map(k => { const o = { key: k.key.trim(), label: k.label.trim() }; if (String(k.lebar).trim() !== "") o.lebar = parseInt(k.lebar, 10); return o; }),
      footer: { teks: F.footer.teks.trim() || null, tanda_tangan: F.footer.tanda_tangan.map(s => s.trim()).filter(Boolean) } } };
}

SCREENS.desain_cetakan = async function (f, m, j) {
  const tok = ++CTK_TOK.n, alive = () => tok === CTK_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { view: "list", rows: [], doc: "", loading: true, err: null, F: null, busy: false };
  SCREENS.desain_cetakan.last = S; S.openDoc = openDoc; S.openNew = openNew;
  const can_ = a => can(f.slug, a);

  async function loadList() {
    S.loading = true; S.err = null;
    try { const r = await API.get("/print-templates" + (S.doc ? "?doc_type=" + encodeURIComponent(S.doc) : "")); if (!alive()) return; S.rows = r.data || []; }
    catch (e) { if (!alive()) return; S.err = accErr(e); }
    S.loading = false; drawList();
  }
  function drawList() {
    if (!alive() || S.view !== "list") return;
    pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Desain baru</button>` : "") + `<div class="card tw"><div class="fl">
      <select id="fs" aria-label="Jenis dokumen"><option value="">Semua jenis dokumen</option>${CTK_DOC.map(d => `<option value="${d[0]}" ${S.doc === d[0] ? "selected" : ""}>${esc(d[1])}</option>`).join("")}</select></div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Nama</th><th>Jenis dokumen</th><th>Kertas</th><th>Status</th></tr></thead><tbody>
      ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nama)}</b></td><td>${esc(ctkDocName(d.doc_type))}</td><td>${esc(d.ukuran_kertas)} · ${d.orientasi === "landscape" ? "Lanskap" : "Potret"}</td>
        <td>${d.is_default ? `<span class="bd ok">Bawaan</span> ` : ""}<span class="bd ${d.is_aktif ? "gr" : "er"}">${d.is_aktif ? "Aktif" : "Nonaktif"}</span></td></tr>`).join("")}</tbody></table>
      ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada desain cetakan${S.doc ? " untuk jenis ini" : ""}. Dokumen memakai tata letak bawaan sistem.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}</div>`;
    const ad = $("#ad"); if (ad) ad.onclick = openNew;
    $("#fs").onchange = e => { S.doc = e.target.value; loadList(); };
    const rt = $("#rt"); if (rt) rt.onclick = loadList;
    pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
  }

  function openNew() { S.view = "form"; S.F = ctkBlank(); drawForm(); }
  async function openDoc(id) {
    try { const r = await API.get("/print-templates/" + id); if (!alive()) return; S.view = "form"; S.F = ctkFromServer(r.data); drawForm(); }
    catch (e) { toast(accErr(e)); }
  }

  function previewHtml(F) {
    const cols = F.kolom.filter(k => k.key.trim());
    return `<div style="border:1px solid var(--bd,#ccc);padding:12px;background:#fff;color:#111;max-width:560px">
      ${F.header.tampil_logo ? `<div style="font-weight:700;margin-bottom:4px">[Logo]</div>` : ""}${F.header.tampil_alamat ? `<div style="font-size:12px;color:#555">[Alamat perusahaan]</div>` : ""}
      ${F.header.teks.trim() ? `<div style="margin:6px 0;font-weight:600">${esc(F.header.teks)}</div>` : ""}
      <table style="width:100%;font-size:12px;border-collapse:collapse;margin:8px 0"><thead><tr>${cols.map(k => `<th style="border-bottom:1px solid #999;text-align:left;width:${esc(k.lebar) || "auto"}%">${esc(k.label)}</th>`).join("")}</tr></thead>
      <tbody><tr>${cols.map(() => `<td style="color:#888">…</td>`).join("")}</tr></tbody></table>
      ${F.footer.teks.trim() ? `<div style="font-size:12px">${esc(F.footer.teks)}</div>` : ""}
      ${F.footer.tanda_tangan.filter(s => s.trim()).length ? `<div style="display:flex;gap:16px;margin-top:20px;font-size:12px">${F.footer.tanda_tangan.filter(s => s.trim()).map(s => `<div style="flex:1;border-top:1px solid #999;padding-top:4px;text-align:center">${esc(s)}</div>`).join("")}</div>` : ""}</div>`;
  }

  function drawForm() {
    if (!alive()) return;
    const F = S.F, ro = F.id ? !can_("update") : !can_("create"), d = ro ? "disabled" : "";
    const known = CTK_DOC.some(x => x[0] === F.doc_type);
    pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn p" id="sv">Simpan</button> ` : ""}${F.id && F.is_aktif && can_("delete") ? `<button class="btn d" id="dl">Nonaktifkan</button>` : ""}`) +
      `<div class="card"><h3 style="margin:0 0 10px">Desain ${F.id ? esc(F.nama) : "baru"}</h3><div id="me"></div>
      <div class="gh">
      <label><span>Jenis dokumen *</span><select data-f="doc_type" ${d}>${CTK_DOC.map(x => `<option value="${x[0]}" ${F.doc_type === x[0] ? "selected" : ""}>${esc(x[1])}</option>`).join("")}${known ? "" : `<option value="${esc(F.doc_type)}" selected>${esc(F.doc_type)}</option>`}</select></label>
      <label><span>Nama desain *</span><input data-f="nama" maxlength="150" value="${esc(F.nama)}" ${d}></label>
      <label><span>Ukuran kertas *</span><select data-f="ukuran_kertas" ${d}>${CTK_KERTAS.map(k => `<option ${F.ukuran_kertas === k ? "selected" : ""}>${k}</option>`).join("")}</select></label>
      <label><span>Orientasi *</span><select data-f="orientasi" ${d}><option value="portrait" ${F.orientasi === "portrait" ? "selected" : ""}>Potret</option><option value="landscape" ${F.orientasi === "landscape" ? "selected" : ""}>Lanskap</option></select></label>
      <label><input type="checkbox" data-f="is_default" ${F.is_default ? "checked" : ""} ${d}> Jadikan bawaan untuk jenis dokumen ini</label>
      <label><input type="checkbox" data-f="is_aktif" ${F.is_aktif ? "checked" : ""} ${d}> Aktif</label></div></div>
      <div class="card"><h3 style="margin:0 0 8px">Kepala</h3><div class="gh"><label style="grid-column:1/-1"><span>Teks kepala</span><input data-h="teks" maxlength="500" value="${esc(F.header.teks)}" ${d}></label>
      <label><input type="checkbox" data-h="tampil_logo" ${F.header.tampil_logo ? "checked" : ""} ${d}> Tampilkan logo</label><label><input type="checkbox" data-h="tampil_alamat" ${F.header.tampil_alamat ? "checked" : ""} ${d}> Tampilkan alamat</label></div></div>
      <div class="card tw"><h3 style="margin:0 0 8px">Kolom tabel</h3><table><thead><tr><th>Kunci</th><th>Judul</th><th class="num">Lebar %</th><th></th></tr></thead><tbody>
      ${F.kolom.map((k, i) => `<tr><td><input data-k="${i}:key" maxlength="40" value="${esc(k.key)}" ${d}></td><td><input data-k="${i}:label" maxlength="60" value="${esc(k.label)}" ${d}></td>
        <td class="num"><input data-k="${i}:lebar" inputmode="numeric" style="width:70px;text-align:right" value="${esc(k.lebar)}" ${d}></td><td>${ro ? "" : `<button class="btn d" data-rk="${i}" aria-label="Hapus kolom ${i + 1}">×</button>`}</td></tr>`).join("")}</tbody></table>
      ${!ro && F.kolom.length < 20 ? `<p style="margin:8px 0 0"><button class="btn" id="ak">+ Kolom</button></p>` : ""}</div>
      <div class="card"><h3 style="margin:0 0 8px">Kaki</h3><div class="gh"><label style="grid-column:1/-1"><span>Teks kaki</span><input data-ft="teks" maxlength="500" value="${esc(F.footer.teks)}" ${d}></label>
      <label style="grid-column:1/-1"><span>Tanda tangan (satu per baris, maksimal 6)</span><textarea data-ft="ttd" rows="3" ${d}>${esc(F.footer.tanda_tangan.join("\n"))}</textarea></label></div></div>
      <div class="card"><h3 style="margin:0 0 8px">Pratinjau kasar</h3>${previewHtml(F)}<p style="color:var(--mut);margin:8px 0 0">Pratinjau hanya perkiraan tata letak, bukan hasil cetak sebenarnya.</p></div>`;
    bind();
  }

  function bind() {
    const F = S.F;
    pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" || el.type === "checkbox" ? "onchange" : "oninput"] = () => { F[el.dataset.f] = el.type === "checkbox" ? el.checked : el.value; });
    pg.querySelectorAll("[data-h]").forEach(el => el[el.type === "checkbox" ? "onchange" : "oninput"] = () => { F.header[el.dataset.h] = el.type === "checkbox" ? el.checked : el.value; });
    pg.querySelectorAll("[data-k]").forEach(el => el.oninput = () => { const [i, k] = el.dataset.k.split(":"); F.kolom[+i][k] = el.value; });
    const ft = pg.querySelector("[data-ft=teks]"); if (ft) ft.oninput = () => { F.footer.teks = ft.value; };
    const tt = pg.querySelector("[data-ft=ttd]"); if (tt) tt.oninput = () => { F.footer.tanda_tangan = tt.value.split("\n"); };
    pg.querySelectorAll("[data-rk]").forEach(el => el.onclick = () => { F.kolom.splice(+el.dataset.rk, 1); drawForm(); });
    const ak = $("#ak"); if (ak) ak.onclick = () => { F.kolom.push({ key: "", label: "", lebar: "" }); drawForm(); };
    $("#bk").onclick = () => { S.view = "list"; loadList(); };
    const sv = $("#sv"); if (sv) sv.onclick = save; const dl = $("#dl"); if (dl) dl.onclick = askOff;
  }

  const showErr = e => { const el = $("#me"); el ? el.innerHTML = `<div class="warn e">${esc(accErr(e))}</div>` : toast(accErr(e)); };

  function check() {
    const F = S.F;
    if (!/^[a-z_]{3,40}$/.test(F.doc_type.trim())) return "Jenis dokumen tidak valid.";
    if (!F.nama.trim()) return "Nama desain wajib diisi.";
    if (F.is_default && !F.is_aktif) return "Desain nonaktif tidak boleh dijadikan bawaan.";
    const tt = F.footer.tanda_tangan.map(s => s.trim()).filter(Boolean); if (tt.length > 6) return "Tanda tangan maksimal 6.";
    const seen = new Set();
    for (const [i, k] of F.kolom.entries()) {
      if (!k.key.trim() || !k.label.trim()) return "Kolom " + (i + 1) + ": kunci dan judul wajib diisi.";
      if (seen.has(k.key.trim())) return "Kolom " + (i + 1) + ": kunci '" + k.key.trim() + "' dipakai dua kali.";
      seen.add(k.key.trim());
      const w = String(k.lebar).trim(); if (w !== "" && (!/^\d+$/.test(w) || +w < 1 || +w > 100)) return "Kolom " + (i + 1) + ": lebar harus angka 1 sampai 100.";
    }
    return null;
  }

  async function save() {
    if (S.busy) return; const msg = check(); if (msg) return showErr(new Error(msg));
    S.busy = true;
    try {
      const body = ctkPayload(S.F), r = S.F.id ? await API.put("/print-templates/" + S.F.id, body) : await API.post("/print-templates", body);
      S.busy = false; toast("Desain tersimpan"); openDoc(r.data.id);
    } catch (e) { S.busy = false; showErr(e); }
  }
  function askOff() {
    dlg(`<h3>Nonaktifkan desain ini?</h3><p style="color:var(--mut);margin:0 0 8px">Desain tidak dihapus, hanya dinonaktifkan dan tidak lagi menjadi bawaan. Anda bisa mengaktifkannya lagi dengan mencentang Aktif.</p><div id="de"></div>
      <div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Nonaktifkan</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => {
      $("#ok").disabled = true;
      try { await API.del("/print-templates/" + S.F.id); cl(); toast("Desain dinonaktifkan"); openDoc(S.F.id); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }
    };
  }

  pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  loadList();
};
