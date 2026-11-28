/* Langkah 8c: Transaksi Berulang (slug transaksi_berulang). Backend: app/Modules/Hr/Recurring. Template = isi dokumen (JSON, tanpa tanggal/nomor/status) + jadwal.
   Setiap jatuh tempo server membuat DRAFT lewat service dokumennya (tidak diposting). GET/POST/PUT/DELETE /recurring-templates (balasan { data }, daftar tanpa paginasi),
   POST /recurring-templates/{id}/run (jalankan jadwal yang jatuh tempo sampai hari ini; hak ubah) -> { data: [ {tanggal,status:ok|gagal,dokumen_id|error} ] }.
   Jenis dokumen: expense, sales_invoice, purchase_invoice, payroll_run. Mulai hanya bisa digeser sebelum template pernah jalan. Status: aktif | jeda | selesai (diatur server saat melewati tanggal selesai).
   Template ditulis sebagai JSON karena bentuknya berbeda per jenis dokumen; layar memeriksa bahwa isinya objek JSON yang sah. Dimuat setelah invoice.js (esc, dlg, cl, toast, can, head, payInt). */
const REC_TOK = { n: 0 };
const REC_TYPES = [["expense", "Pencatatan Beban"], ["sales_invoice", "Faktur Penjualan"], ["purchase_invoice", "Faktur Pembelian"], ["payroll_run", "Pencatatan Gaji"]];
const REC_FREQ = [["harian", "Harian"], ["mingguan", "Mingguan"], ["bulanan", "Bulanan"], ["tahunan", "Tahunan"]];
const REC_UNIT = { harian: "hari", mingguan: "minggu", bulanan: "bulan", tahunan: "tahun" };
const REC_ST = { aktif: ["Aktif", "ok"], jeda: ["Jeda", "wn"], selesai: ["Selesai", "gr"] };
const REC_SKEL = { payroll_run: { dari_karyawan: true, memo: "Gaji bulanan" }, sales_invoice: { contact_id: null, lines: [{ item_id: null, qty: "1", harga: "0" }] }, purchase_invoice: { contact_id: null, lines: [{ item_id: null, qty: "1", harga: "0" }] }, expense: { memo: "" } };
const recLbl = (arr, k) => (arr.find(x => x[0] === k) || [k, k])[1];
const recJadwal = t => (t.interval > 1 ? "Setiap " + t.interval + " " + (REC_UNIT[t.frekuensi] || "") : recLbl(REC_FREQ, t.frekuensi));
const recBlank = () => ({ id: null, nama: "", doc_type: "payroll_run", frekuensi: "bulanan", interval: "1", mulai: invToday(), selesai: "", status: "aktif", tpl: JSON.stringify(REC_SKEL.payroll_run, null, 2), terakhir_run: null, riwayat: [] });
const recFrom = d => ({ id: d.id, nama: d.nama, doc_type: d.doc_type, frekuensi: d.frekuensi, interval: String(d.interval), mulai: d.mulai || "", selesai: d.selesai || "", status: d.status, run_berikut: d.run_berikut, terakhir_run: d.terakhir_run, riwayat: d.riwayat || [], tpl: JSON.stringify(d.template == null ? {} : d.template, null, 2) });

SCREENS.transaksi_berulang = async function (f, m, j) {
  const tok = ++REC_TOK.n, alive = () => tok === REC_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { view: "list", rows: [], status: "", loading: true, err: null, F: null, busy: false, dirty: false };
  SCREENS.transaksi_berulang.last = S; S.openDoc = openDoc; S.openNew = openNew;  // dipakai pengujian
  const can_ = a => can(f.slug, a), path = "/recurring-templates", errMsg = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");

  async function load() {
    S.loading = true; S.err = null;
    try { const r = await API.get(path + (S.status ? "?status=" + S.status : "")); if (!alive()) return; S.rows = r.data || []; } catch (e) { if (!alive()) return; S.err = errMsg(e); }
    S.loading = false; drawList();
  }
  function drawList() {
    if (!alive() || S.view !== "list") return;
    pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ Template baru</button>` : "") + `<div class="card tw"><div class="fl">
      <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(REC_ST).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${REC_ST[k][0]}</option>`).join("")}</select></div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Nama</th><th>Jenis dokumen</th><th>Jadwal</th><th>Berikutnya</th><th>Terakhir</th><th>Status</th></tr></thead><tbody>
      ${S.rows.map(t => `<tr class="row" data-id="${t.id}" tabindex="0"><td><b>${esc(t.nama)}</b></td><td>${esc(recLbl(REC_TYPES, t.doc_type))}</td><td>${esc(recJadwal(t))}</td><td>${esc(t.run_berikut || "-")}</td><td>${esc(t.terakhir_run || "-")}</td><td><span class="bd ${(REC_ST[t.status] || [0, "gr"])[1]}">${esc((REC_ST[t.status] || [t.status])[0])}</span></td></tr>`).join("")}</tbody></table>
      ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada transaksi berulang.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
      <div class="ft"><span>${S.rows.length} template</span><span></span></div></div>`;
    const ad = $("#ad"); if (ad) ad.onclick = openNew;
    pg.querySelectorAll(".row").forEach(r => { const o = () => openDoc(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
    $("#fs").onchange = e => { S.status = e.target.value; load(); };
    const rt = $("#rt"); if (rt) rt.onclick = load;
  }
  function openNew() { S.view = "form"; S.F = recBlank(); S.dirty = false; drawForm(); }
  async function openDoc(id) { try { const r = await API.get(path + "/" + id); if (!alive()) return; S.view = "form"; S.dirty = false; S.F = recFrom(r.data); drawForm(); } catch (e) { toast(errMsg(e)); } }

  function drawForm() {
    if (!alive()) return;
    const F = S.F, ro = F.id ? !can_("update") : !can_("create"), d = ro ? "disabled" : "", done = F.status === "selesai", ran = !!F.terakhir_run;
    pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn p" id="sv">Simpan</button> ` : ""}${F.id && can_("update") && !done ? `<button class="btn" id="rn">Jalankan sekarang</button> ` : ""}${F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus</button>` : ""}`) +
      `<div class="card"><h3 style="margin:0 0 10px">${F.id ? esc(F.nama) : "Template baru"} ${F.id ? `<span class="bd ${(REC_ST[F.status] || [0, "gr"])[1]}">${esc((REC_ST[F.status] || [F.status])[0])}</span>` : ""}</h3>
      ${done ? `<div class="warn i">Template sudah selesai. Perpanjang tanggal selesai (atau kosongkan) lalu simpan untuk mengaktifkannya lagi.</div>` : ""}
      <div class="warn i">Setiap jatuh tempo sistem membuat draf dokumen (tidak langsung diposting) dengan tanggal sesuai jadwal. Periksa dan posting drafnya dari layar dokumen masing-masing.</div><div id="me"></div>
      <div class="gh" style="margin-top:10px">
      <label><span>Nama *</span><input data-f="nama" maxlength="120" value="${esc(F.nama)}" ${d}></label>
      <label><span>Jenis dokumen *</span><select data-f="doc_type" ${d}>${REC_TYPES.map(([k, n]) => `<option value="${k}" ${F.doc_type === k ? "selected" : ""}>${esc(n)}</option>`).join("")}</select></label>
      <label><span>Frekuensi *</span><select data-f="frekuensi" ${d}>${REC_FREQ.map(([k, n]) => `<option value="${k}" ${F.frekuensi === k ? "selected" : ""}>${n}</option>`).join("")}</select></label>
      <label><span>Setiap (kelipatan)</span><input data-f="interval" type="number" min="1" max="365" value="${esc(F.interval)}" ${d}></label>
      <label><span>Mulai *</span><input data-f="mulai" type="date" value="${esc(F.mulai)}" ${d || (ran ? "disabled" : "")}></label>
      <label><span>Selesai</span><input data-f="selesai" type="date" value="${esc(F.selesai)}" ${d}></label>
      <label><span>Status</span><select data-f="status" ${d || (done ? "disabled" : "")}><option value="aktif" ${F.status === "aktif" ? "selected" : ""}>Aktif</option><option value="jeda" ${F.status === "jeda" ? "selected" : ""}>Jeda</option>${done ? `<option value="selesai" selected>Selesai</option>` : ""}</select></label></div>
      ${ran ? `<p style="color:var(--mut);margin:6px 0 0">Tanggal mulai tidak bisa digeser karena template sudah pernah berjalan (terakhir ${esc(F.terakhir_run)}).</p>` : ""}
      <label style="display:block;margin-top:10px"><span>Isi template (JSON) *</span><textarea data-f="tpl" rows="10" style="width:100%;font-family:monospace" ${d}>${esc(F.tpl)}</textarea></label>
      <p style="color:var(--mut);margin:6px 0 0">Isi sama seperti permintaan pembuatan dokumen tanpa tanggal, nomor, dan status. Untuk Pencatatan Gaji, <code>dari_karyawan: true</code> mengisi baris dari karyawan aktif dan periode diambil dari tanggal jadwal.</p></div>
      ${F.id ? `<div class="card"><h3 style="margin:0 0 8px">Riwayat</h3>${F.riwayat.length ? `<div class="tw"><table><thead><tr><th>Tanggal jadwal</th><th>Hasil</th><th>Keterangan</th></tr></thead><tbody>${F.riwayat.map(h => `<tr><td>${esc(h.tanggal_run)}</td><td><span class="bd ${h.status === "ok" ? "ok" : "er"}">${h.status === "ok" ? "Draf dibuat" : "Gagal"}</span></td><td>${h.status === "ok" ? "Dokumen #" + esc(h.dokumen_hasil_id) : esc(h.error || "")}</td></tr>`).join("")}</tbody></table></div>` : `<div class="empty">Belum pernah berjalan. Berikutnya: ${esc(F.run_berikut || "-")}.</div>`}</div>` : ""}`;
    bindForm();
  }
  function bindForm() {
    const F = S.F;
    pg.querySelectorAll("[data-f]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
      const k = el.dataset.f; F[k] = el.value; S.dirty = true;
      if (k === "doc_type" && !F.id) { F.tpl = JSON.stringify(REC_SKEL[F.doc_type] || {}, null, 2); const t = pg.querySelector('[data-f="tpl"]'); if (t) t.value = F.tpl; }
    });
    $("#bk").onclick = () => { S.view = "list"; S.dirty = false; load(); };
    const sv = $("#sv"); if (sv) sv.onclick = save; const rn = $("#rn"); if (rn) rn.onclick = run; const dl = $("#dl"); if (dl) dl.onclick = askDelete;
  }
  const showErr = e => { const el = $("#me"); const msg = errMsg(e); el ? el.innerHTML = `<div class="warn e">${esc(msg)}</div>` : toast(msg); };

  function parseTpl() {
    let v; try { v = JSON.parse(S.F.tpl); } catch (e) { return { err: "Isi template bukan JSON yang sah: " + e.message }; }
    if (v === null || typeof v !== "object" || Array.isArray(v)) return { err: "Isi template harus berupa objek JSON, contoh {\"memo\": \"...\"}." };
    return { v };
  }
  function check() {
    const F = S.F;
    if (!F.nama.trim()) return "Nama wajib diisi."; if (!F.mulai) return "Tanggal mulai wajib diisi.";
    if (!/^\d{1,3}$/.test(String(F.interval).trim()) || +F.interval < 1 || +F.interval > 365) return "Kelipatan harus angka 1 sampai 365.";
    if (F.selesai && F.selesai < F.mulai) return "Tanggal selesai tidak boleh sebelum tanggal mulai.";
    return parseTpl().err || null;
  }
  async function save() {
    if (S.busy) return; const msg = check(); if (msg) return showErr(new Error(msg));
    const F = S.F, body = { nama: F.nama.trim(), doc_type: F.doc_type, frekuensi: F.frekuensi, interval: payInt(F.interval), selesai: F.selesai || null, template: parseTpl().v };
    if (!F.terakhir_run) body.mulai = F.mulai;
    if (F.status !== "selesai") body.status = F.status;
    S.busy = true;
    try { const r = F.id ? await API.put(path + "/" + F.id, body) : await API.post(path, body); S.busy = false; if (!alive()) return; S.dirty = false; S.F = recFrom(r.data); toast("Template tersimpan"); drawForm(); }
    catch (e) { S.busy = false; showErr(e); }
  }
  async function run() {
    if (S.busy) return; if (S.dirty) return showErr(new Error("Simpan perubahan dulu sebelum menjalankan."));
    S.busy = true; const id = S.F.id;
    try {
      const r = await API.post(path + "/" + id + "/run"); S.busy = false; const L = r.data || [];
      dlg(`<h3>Hasil menjalankan</h3>${L.length ? `<div class="tw"><table><thead><tr><th>Tanggal jadwal</th><th>Hasil</th></tr></thead><tbody>${L.map(x => `<tr><td>${esc(x.tanggal)}</td><td>${x.status === "ok" ? `<span class="bd ok">Draf dibuat</span> Dokumen #${esc(x.dokumen_id)}${x.dilewati ? " (sudah ada)" : ""}` : `<span class="bd er">Gagal</span> ${esc(x.error || "")}`}</td></tr>`).join("")}</tbody></table></div>` : `<p style="color:var(--mut)">Belum ada jadwal yang jatuh tempo.</p>`}<div style="text-align:right;margin-top:10px"><button class="btn p" id="x">Tutup</button></div>`);
      $("#x").onclick = cl; openDoc(id);
    } catch (e) { S.busy = false; showErr(e); }
  }
  function askDelete() {
    const F = S.F;
    dlg(`<h3>Hapus template ${esc(F.nama)}?</h3><p style="color:var(--mut);margin:0 0 8px">Jadwal dan riwayat template dihapus. Draf dokumen yang sudah dibuat tidak ikut terhapus.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Hapus</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => { $("#ok").disabled = true;
      try { await API.del(path + "/" + F.id); cl(); toast("Template dihapus"); S.view = "list"; S.dirty = false; load(); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; } };
  }

  pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  load();
};
