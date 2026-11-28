/* Langkah 4p: Preferensi (slug preferensi) = pengaturan perusahaan + Akun Sistem.
   Pengaturan: GET/PUT /settings (izinkan_stok_minus, metode_persediaan average|fifo, toleransi_kirim_persen 0-100, aturan_awal_penyusutan acquisition_month|next_month,
   tanggal_void_periode_terkunci today|next_open_period, kebijakan_draft_akhir_bulan warn|block, mode_pajak pkp|non_pkp). PUT hanya mengirim isian yang berubah.
   Server menolak ganti metode persediaan bila sudah ada transaksi stok (422 inventory_method_locked). Nama, NPWP, dan alamat perusahaan tidak punya endpoint ubah, jadi tidak ada di layar ini.
   Akun Sistem: GET /system-accounts (kunci_akun, label, tipe_diizinkan, account), PUT /system-accounts/{kunci} {account_id}; server menolak akun induk, nonaktif, atau tipe tidak cocok.
   Melihat = fitur preferensi; mengubah = hak khusus ubah_preferensi (Owner dan Admin). Dimuat setelah payment.js (memakai invRef, payInt, esc, toast, can, head). */
const PRF_TOK = { n: 0 };
const PRF_OPTS = {
  mode_pajak: [["pkp", "PKP (Pengusaha Kena Pajak)"], ["non_pkp", "Non-PKP"]],
  metode_persediaan: [["average", "Rata-rata"], ["fifo", "FIFO"]],
  izinkan_stok_minus: [["0", "Tidak"], ["1", "Ya"]],
  aturan_awal_penyusutan: [["acquisition_month", "Bulan perolehan"], ["next_month", "Bulan berikutnya"]],
  tanggal_void_periode_terkunci: [["today", "Hari ini"], ["next_open_period", "Awal periode terbuka berikutnya"]],
  kebijakan_draft_akhir_bulan: [["warn", "Beri peringatan"], ["block", "Blokir penutupan"]],
};
const PRF_FIELDS = [
  ["mode_pajak", "Status pajak"], ["metode_persediaan", "Metode persediaan"], ["izinkan_stok_minus", "Izinkan stok minus"],
  ["toleransi_kirim_persen", "Toleransi kirim (%)"], ["aturan_awal_penyusutan", "Awal penyusutan aset"],
  ["tanggal_void_periode_terkunci", "Tanggal void di periode terkunci"], ["kebijakan_draft_akhir_bulan", "Draf saat tutup bulan"],
];
const prfVal = (k, v) => k === "izinkan_stok_minus" ? (v ? "1" : "0") : k === "toleransi_kirim_persen" ? (v == null ? "0" : String(v)) : (v == null ? "" : String(v));

SCREENS.preferensi = async function (f, m, j) {
  const tok = ++PRF_TOK.n, alive = () => tok === PRF_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { cfg: null, F: {}, sys: [], acc: null, sel: {}, loading: true, err: null, busy: false };
  SCREENS.preferensi.last = S;
  const canE = can("khusus", "ubah_preferensi"), errMsg = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");

  async function load() {
    S.loading = true; S.err = null; draw();
    try {
      const [c, s, acc] = await Promise.all([API.get("/settings"), API.get("/system-accounts"), S.acc || invRef("/accounts?postable=1")]);
      if (!alive()) return;
      S.cfg = c.data; S.F = {}; PRF_FIELDS.forEach(([k]) => S.F[k] = prfVal(k, c.data[k]));
      S.sys = s.data || []; S.acc = acc; S.sel = {};
    } catch (e) { if (!alive()) return; S.err = errMsg(e); }
    S.loading = false; draw();
  }

  function fieldHtml(k, lb, d) {
    const v = S.F[k];
    if (PRF_OPTS[k]) return `<label><span>${lb}</span><select data-p="${k}" ${d}>${PRF_OPTS[k].map(([a, b]) => `<option value="${a}" ${v === a ? "selected" : ""}>${esc(b)}</option>`).join("")}</select></label>`;
    return `<label><span>${lb}</span><input data-p="${k}" inputmode="decimal" value="${esc(v)}" ${d}></label>`;
  }
  const accOptions = r => {
    const cur_ = r.account ? r.account.id : null, sel = S.sel[r.kunci_akun] !== undefined ? S.sel[r.kunci_akun] : (cur_ == null ? "" : String(cur_));
    const list = ((S.acc && S.acc.list) || []).filter(a => !a.is_header && a.is_aktif !== false && (!a.tipe || (r.tipe_diizinkan || []).includes(a.tipe)));
    const opts = list.map(a => [String(a.id), (a.kode ? a.kode + " " : "") + a.nama]);
    if (cur_ != null && !opts.some(([k]) => k === String(cur_))) opts.unshift([String(cur_), (r.account.kode ? r.account.kode + " " : "") + r.account.nama]);
    return `<option value="">-</option>` + opts.map(([k, n]) => `<option value="${esc(k)}" ${k === sel ? "selected" : ""}>${esc(n)}</option>`).join("");
  };

  function draw() {
    if (!alive()) return;
    const d = canE ? "" : "disabled", dirty = S.cfg && PRF_FIELDS.some(([k]) => S.F[k] !== prfVal(k, S.cfg[k]));
    pg.innerHTML = head(f, m, canE && S.cfg ? `<button class="btn p" id="sv" ${dirty ? "" : "disabled"}>Simpan preferensi</button>` : "") +
      (S.err ? `<div class="card"><div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div></div>` : "") +
      (S.loading && !S.cfg ? `<div class="card"><div class="empty">Memuat…</div></div>` : S.cfg ? `
      <div class="card"><h3 style="margin:0 0 8px">Pengaturan perusahaan</h3>
      ${canE ? "" : `<div class="warn i">Peran ${esc(APP.company.role)} hanya bisa melihat. Pengubahan hanya untuk Owner dan Admin.</div>`}<div id="me"></div>
      <div class="gh">${PRF_FIELDS.map(([k, lb]) => fieldHtml(k, lb, d)).join("")}</div>
      <p style="color:var(--mut);margin:8px 0 0">Metode persediaan tidak bisa diganti setelah ada transaksi stok. Mengganti status pajak mengubah perilaku pajak pada dokumen berikutnya.</p></div>
      <div class="card"><h3 style="margin:0 0 8px">Akun sistem</h3><div class="warn i">Akun default yang dipakai jurnal otomatis. Pilihan hanya akun aktif, bukan induk, dengan tipe yang sesuai. ${S.acc && !S.acc.ok ? "Daftar akun tidak bisa dimuat (tanpa hak lihat Akun Perkiraan)." : ""}</div><div id="se"></div>
      <div class="tw"><table><thead><tr><th>Fungsi</th><th>Akun</th><th></th></tr></thead><tbody>
      ${S.sys.map(r => { const ch = S.sel[r.kunci_akun] !== undefined && S.sel[r.kunci_akun] !== (r.account ? String(r.account.id) : ""); return `<tr><td><b>${esc(r.label)}</b>${r.account ? "" : ` <span class="bd wn">Belum diatur</span>`}</td>
        <td><select data-k="${esc(r.kunci_akun)}" ${canE && S.acc && S.acc.ok ? "" : "disabled"}>${accOptions(r)}</select></td>
        <td>${canE ? `<button class="btn" data-sv="${esc(r.kunci_akun)}" ${ch && S.sel[r.kunci_akun] ? "" : "disabled"}>Simpan</button>` : ""}</td></tr>`; }).join("")}</tbody></table></div></div>` : "");
    bind();
  }

  function bind() {
    const rt = $("#rt"); if (rt) rt.onclick = load;
    pg.querySelectorAll("[data-p]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.p] = el.value; const b = $("#sv"); if (b) b.disabled = !PRF_FIELDS.some(([k]) => S.F[k] !== prfVal(k, S.cfg[k])); });
    pg.querySelectorAll("[data-k]").forEach(el => el.onchange = () => { S.sel[el.dataset.k] = el.value; const b = pg.querySelector(`[data-sv="${el.dataset.k}"]`), r = S.sys.find(x => x.kunci_akun === el.dataset.k); if (b) b.disabled = !el.value || el.value === (r && r.account ? String(r.account.id) : ""); });
    pg.querySelectorAll("[data-sv]").forEach(b => b.onclick = () => saveSys(b.dataset.sv));
    const sv = $("#sv"); if (sv) sv.onclick = save;
  }

  async function save() {
    if (S.busy) return;
    const body = {}, me = $("#me");
    PRF_FIELDS.forEach(([k]) => { if (S.F[k] !== prfVal(k, S.cfg[k])) body[k] = k === "izinkan_stok_minus" ? S.F[k] === "1" : S.F[k]; });
    if ("toleransi_kirim_persen" in body) {
      const t = String(S.F.toleransi_kirim_persen).trim().replace(",", ".");
      if (!/^\d{1,3}(\.\d{1,2})?$/.test(t) || +t > 100) { me.innerHTML = `<div class="warn e">Toleransi kirim harus angka 0 sampai 100.</div>`; return; }
      body.toleransi_kirim_persen = +t;
    }
    if (!Object.keys(body).length) return;
    S.busy = true;
    try { const r = await API.put("/settings", body); S.busy = false; if (!alive()) return; S.cfg = r.data; PRF_FIELDS.forEach(([k]) => S.F[k] = prfVal(k, r.data[k])); toast("Preferensi tersimpan"); draw(); }
    catch (e) { S.busy = false; const el = $("#me"); el ? el.innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>` : toast(errMsg(e)); }
  }

  async function saveSys(key) {
    if (S.busy) return; const v = S.sel[key]; if (!v) return;
    S.busy = true;
    try { const r = await API.put("/system-accounts/" + encodeURIComponent(key), { account_id: payInt(v) }); S.busy = false; if (!alive()) return; S.sys = r.data || S.sys; delete S.sel[key]; toast("Akun sistem tersimpan"); draw(); }
    catch (e) { S.busy = false; const el = $("#se"); el ? el.innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>` : toast(errMsg(e)); }
  }

  load();
};
