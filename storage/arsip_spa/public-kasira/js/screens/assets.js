/* Langkah 4m: Kategori Aset (mesin master) dan Aset Tetap (layar khusus). Dimuat setelah rules.js.
   Kategori Aset: /asset-categories (kode tidak bisa diubah; tiga akun + umur default). Dihapus bila belum dipakai (server yang memutuskan).
   Aset Tetap: /fixed-assets (daftar before_id/next_before_id, filter status aktif|dilepas, kategori, cari), tambah, ubah, hapus, jadwal penyusutan.
   Aturan server: setelah ada jadwal penyusutan, harga/residu/umur/tanggal/kategori terkunci (409 asset_locked); aset yang sudah dilepas tidak bisa diubah;
   aset yang punya jadwal atau disposisi tidak bisa dihapus. Penyusutan dijalankan lewat Proses Akhir Bulan, bukan dari layar ini. Metode hanya garis lurus.
   Disposisi (melepas aset) ada di fitur sendiri (langkah berikutnya). */

MASTERS.kategori_aset = {
  path: "/asset-categories", noun: "kategori aset", paged: false, toggle: true, deletable: true,
  cols: [{ key: "kode", label: "Kode" }, { key: "nama", label: "Nama" }, { key: "umur_default_bulan", label: "Umur default (bulan)", num: true }],
  fields: [
    { key: "kode", label: "Kode", req: true, createOnly: true },
    { key: "nama", label: "Nama", req: true },
    { key: "akun_aset_id", label: "Akun aset", type: "int", req: true, ref: refAkun },
    { key: "akun_akumulasi_id", label: "Akun akumulasi penyusutan", type: "int", req: true, ref: refAkun },
    { key: "akun_beban_id", label: "Akun beban penyusutan", type: "int", req: true, ref: refAkun },
    { key: "umur_default_bulan", label: "Umur manfaat default (bulan)", type: "int", min: 1, max: 600, nullable: true },
  ],
  note: "Kategori yang sudah dipakai aset hanya bisa dinonaktifkan. Metode penyusutan: garis lurus.",
};
SCREENS.kategori_aset = masterScreen(MASTERS.kategori_aset);

const AST_TOK = { n: 0 };
const astTgl = s => String(s || "").slice(0, 10);
const astNum = s => /^\d+([.,]\d{1,4})?$/.test(String(s).trim());

SCREENS.aset_tetap = (f, m, j) => {
  const tok = ++AST_TOK.n, alive = () => tok === AST_TOK.n && cur && cur[0] === m && cur[1] === j;
  const canC = can(f.slug, "create"), canU = can(f.slug, "update"), canD = can(f.slug, "delete");
  const S = { rows: [], next: null, sel: null, q: "", st: "", cat: "", cats: [], catOk: true, loading: true, err: null, sch: null, busy: false };
  pg.innerHTML = head(f, m, canC ? `<button class="btn p" id="ad">+ Baru</button>` : "") + `<div class="card"><div class="empty">Memuat…</div></div>`;

  async function load(more) {
    S.loading = true; S.err = null;
    try {
      const qs = new URLSearchParams({ limit: "50" });
      if (S.q) qs.set("q", S.q); if (S.st) qs.set("status", S.st); if (S.cat) qs.set("category_id", S.cat);
      if (more && S.next) qs.set("before_id", S.next);
      const r = await API.get("/fixed-assets?" + qs);
      if (!alive()) return;
      S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
    } catch (e) { if (!alive()) return; S.err = e.message || "Gagal memuat data."; }
    S.loading = false; draw();
  }
  async function loadCats() {
    try { const r = await API.get("/asset-categories"); if (!alive()) return; S.cats = r.data || []; S.catOk = true; } catch (e) { S.catOk = false; }
    if (alive()) draw();
  }
  async function loadSch(id) {
    S.sch = null;
    try { const r = await API.get("/fixed-assets/" + id + "/schedule"); if (alive() && S.sel === id) { S.sch = r.data || []; draw(); } } catch (e) { if (alive() && S.sel === id) { S.sch = "err"; draw(); } }
  }
  const catName = id => { const c = S.cats.find(x => x.id === id); return c ? c.kode + " - " + c.nama : "Kategori #" + id; };
  const row = () => S.rows.find(r => r.id === S.sel) || null;

  function field(label, inner, wide) { return `<label ${wide ? 'style="grid-column:1/-1"' : ""}><span>${label}</span>${inner}</label>`; }

  function panel(creating, r) {
    const dis = !creating && (r.status === "dilepas" || !canU), locked = !creating && Array.isArray(S.sch) && S.sch.length > 0;
    const kd = dis || locked ? "disabled" : "", v = k => creating ? "" : esc(r[k] == null ? "" : r[k]);
    const cats = S.cats.filter(c => c.is_aktif || (r && c.id === r.category_id));
    return `<div class="card"><h3 style="margin:0 0 8px">${creating ? "Aset baru" : esc(r.kode)}</h3>
      ${!creating && r.status === "dilepas" ? `<div class="warn i">Aset sudah dilepas dan tidak bisa diubah. Void disposisinya bila salah.</div>` : ""}
      ${locked ? `<div class="warn i">Sudah ada jadwal penyusutan: harga, residu, umur, tanggal, dan kategori terkunci.</div>` : ""}
      ${!S.catOk ? `<div class="warn e">Daftar kategori tidak dapat dimuat (perlu hak lihat Kategori Aset).</div>` : ""}
      <div class="gh" style="grid-template-columns:1fr">
        ${field("Kode *", `<input id="fk" maxlength="30" value="${v("kode")}" ${creating ? "" : "disabled"}>`)}
        ${field("Nama *", `<input id="fn" maxlength="150" value="${v("nama")}" ${dis ? "disabled" : ""}>`)}
        ${field("Kategori *", `<select id="fc" ${kd}><option value="">Pilih…</option>${cats.map(c => `<option value="${c.id}" ${!creating && c.id === r.category_id ? "selected" : ""}>${esc(c.kode + " - " + c.nama)}</option>`).join("")}</select>`)}
        ${field("Tanggal perolehan *", `<input id="ft" type="date" value="${creating ? "" : astTgl(r.tanggal_perolehan)}" ${kd}>`)}
        ${field("Harga perolehan (Rp) *", `<input id="fh" inputmode="decimal" value="${creating ? "" : esc(+r.harga_perolehan)}" ${kd}>`)}
        ${field("Nilai residu (Rp)", `<input id="fr" inputmode="decimal" value="${creating ? "0" : esc(+r.nilai_residu)}" ${kd}>`)}
        ${field("Umur manfaat (bulan)", `<input id="fu" inputmode="numeric" placeholder="Kosong = umur default kategori" value="${creating ? "" : esc(r.umur_bulan)}" ${kd}>`)}
        ${field("Keterangan", `<textarea id="fm" maxlength="2000" ${dis ? "disabled" : ""}>${v("keterangan")}</textarea>`, true)}
      </div><div id="de"></div>
      <p style="margin:14px 0 0">${dis ? "" : `<button class="btn p" id="sv">Simpan</button> `}${!creating && canD ? `<button class="btn d" id="dl">Hapus</button> ` : ""}<button class="btn" id="cx">Tutup</button></p>
      ${creating ? "" : sched()}</div>`;
  }
  function sched() {
    if (S.sch === "err") return `<div class="warn e" style="margin-top:12px">Jadwal penyusutan tidak dapat dimuat.</div>`;
    if (!S.sch) return `<div class="empty">Memuat jadwal…</div>`;
    if (!S.sch.length) return `<div class="warn i" style="margin-top:12px">Belum ada penyusutan. Jadwal terbentuk saat Proses Akhir Bulan menjalankan penyusutan.</div>`;
    return `<h3 style="margin:14px 0 6px">Jadwal penyusutan</h3><div class="tw"><table><thead><tr><th>Ke</th><th>Periode</th><th class="r">Penyusutan</th><th class="r">Akumulasi</th><th class="r">Nilai buku</th></tr></thead><tbody>${S.sch.map(x => `<tr><td>${esc(x.bulan_ke)}</td><td>${esc(astTgl(x.periode).slice(0, 7))}</td><td class="num">${rp(+x.nilai_penyusutan)}</td><td class="num">${rp(+x.akumulasi)}</td><td class="num">${rp(+x.nilai_buku)}</td></tr>`).join("")}</tbody></table></div>`;
  }

  function draw() {
    if (!alive()) return;
    const creating = S.sel === "new", r = row(), open = creating || r;
    pg.innerHTML = head(f, m, canC ? `<button class="btn p" id="ad">+ Baru</button>` : "") +
      `<div class="cols" style="grid-template-columns:1fr ${open ? "400px" : "0"}"><div class="card tw">
      <div class="fl"><input id="mq" placeholder="Cari kode atau nama…" value="${esc(S.q)}" style="flex:1;min-width:160px">
        <select id="ms" aria-label="Status"><option value="">Semua status</option><option value="aktif" ${S.st === "aktif" ? "selected" : ""}>Aktif</option><option value="dilepas" ${S.st === "dilepas" ? "selected" : ""}>Dilepas</option></select>
        ${S.cats.length ? `<select id="mc" aria-label="Kategori"><option value="">Semua kategori</option>${S.cats.map(c => `<option value="${c.id}" ${String(c.id) === S.cat ? "selected" : ""}>${esc(c.nama)}</option>`).join("")}</select>` : ""}</div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Perolehan</th><th class="r">Harga</th><th>Status</th></tr></thead><tbody>
      ${S.rows.map(x => `<tr class="row ${x.id === S.sel ? "sel" : ""}" data-id="${x.id}" tabindex="0"><td>${esc(x.kode)}</td><td>${esc(x.nama)}</td><td>${esc(S.cats.length ? catName(x.category_id) : "")}</td><td>${esc(astTgl(x.tanggal_perolehan))}</td><td class="num">${rp(+x.harga_perolehan)}</td><td>${x.status === "dilepas" ? '<span class="bd gr">Dilepas</span>' : '<span class="bd ok">Aktif</span>'}</td></tr>`).join("")}</tbody></table>
      ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada aset${S.q || S.st || S.cat ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
      <div class="ft"><span>${S.rows.length} aset</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>
      ${open ? panel(creating, r) : ""}</div>`;
    const ad = $("#ad"); if (ad) ad.onclick = () => { S.sel = "new"; S.sch = null; draw(); };
    pg.querySelectorAll("tr.row").forEach(t => t.onclick = () => { S.sel = +t.dataset.id; loadSch(S.sel); draw(); });
    const mq = $("#mq"); mq.onchange = () => { S.q = mq.value.trim(); load(false); };
    $("#ms").onchange = e => { S.st = e.target.value; load(false); };
    const mc = $("#mc"); if (mc) mc.onchange = e => { S.cat = e.target.value; load(false); };
    const rt = $("#rt"); if (rt) rt.onclick = () => load(false);
    const mo = $("#more"); if (mo) mo.onclick = () => load(true);
    const cx = $("#cx"); if (cx) cx.onclick = () => { S.sel = null; draw(); };
    const sv = $("#sv"); if (sv) sv.onclick = () => save(creating, r);
    const dl = $("#dl"); if (dl) dl.onclick = () => askDel(r);
  }

  async function save(creating, r) {
    if (S.busy) return;
    const err = t => { $("#de").innerHTML = `<div class="warn e">${esc(t)}</div>`; }, val = id => { const e = $("#" + id); return e && !e.disabled ? e.value.trim() : undefined; };
    const kode = val("fk"), nama = val("fn"), cat = val("fc"), tgl = val("ft"), harga = val("fh"), res = val("fr"), umur = val("fu"), ket = val("fm");
    if (creating && !kode) return err("Kode wajib diisi.");
    if (nama !== undefined && !nama) return err("Nama wajib diisi.");
    if (cat !== undefined && !cat) return err("Pilih kategori.");
    if (tgl !== undefined && !tgl) return err("Isi tanggal perolehan.");
    if (harga !== undefined && (!astNum(harga) || !(parseFloat(harga.replace(",", ".")) > 0))) return err("Harga perolehan harus angka lebih dari nol, tanpa pemisah ribuan.");
    if (res !== undefined && res !== "" && !astNum(res)) return err("Nilai residu harus angka nol atau lebih, tanpa pemisah ribuan.");
    if (umur !== undefined && umur !== "" && !(/^\d+$/.test(umur) && +umur >= 1 && +umur <= 600)) return err("Umur manfaat 1 sampai 600 bulan.");
    const all = { nama, category_id: cat === undefined ? undefined : +cat, tanggal_perolehan: tgl, harga_perolehan: harga === undefined ? undefined : harga.replace(",", "."),
      nilai_residu: res === undefined ? undefined : (res || "0").replace(",", "."), umur_bulan: umur ? +umur : undefined, keterangan: ket === undefined ? undefined : (ket || null) };
    let body = {};
    if (creating) { body.kode = kode; Object.keys(all).forEach(k => { if (all[k] !== undefined) body[k] = all[k]; }); if (body.keterangan === null) delete body.keterangan; }
    else {   // hanya isian yang berubah: server menolak kunci keuangan bila jadwal sudah ada, walau nilainya sama
      const was = { nama: r.nama, category_id: r.category_id, tanggal_perolehan: astTgl(r.tanggal_perolehan), harga_perolehan: String(+r.harga_perolehan), nilai_residu: String(+r.nilai_residu), umur_bulan: r.umur_bulan, keterangan: r.keterangan || null };
      Object.keys(all).forEach(k => { if (all[k] === undefined) return; const a = k === "harga_perolehan" || k === "nilai_residu" ? String(+all[k]) : all[k]; if (a !== was[k]) body[k] = all[k]; });
      if (!Object.keys(body).length) { S.sel = null; draw(); return; }
    }
    S.busy = true; const b = $("#sv"); b.disabled = true; $("#de").innerHTML = "";
    try {
      const res2 = creating ? await API.post("/fixed-assets", body) : await API.put("/fixed-assets/" + r.id, body);
      S.busy = false; toast(creating ? "Aset ditambahkan" : "Aset diperbarui");
      if (!alive()) return;
      S.sel = res2.data ? res2.data.id : null; if (S.sel) loadSch(S.sel); await load(false);
    } catch (e) { S.busy = false; if (alive() && $("#sv")) { $("#sv").disabled = false; err(e.first ? e.first() : "Tidak dapat menghubungi server."); } }
  }

  function askDel(r) {
    dlg(`<h3>Hapus aset</h3><p style="color:var(--mut);margin:0 0 8px">Aset <b>${esc(r.kode)} - ${esc(r.nama)}</b> dihapus permanen. Aset yang sudah punya jadwal penyusutan atau disposisi tidak bisa dihapus.</p>
      <div id="dde"></div><div style="text-align:right"><button class="btn" id="dx">Batal</button> <button class="btn d" id="dok">Hapus</button></div>`);
    $("#dx").onclick = cl;
    $("#dok").onclick = async () => {
      if (S.busy) return; S.busy = true; const b = $("#dok"); b.disabled = true; $("#dx").disabled = true;
      try { await API.del("/fixed-assets/" + r.id); S.busy = false; cl(); toast("Aset dihapus"); if (alive()) { S.sel = null; load(false); } }
      catch (e) { S.busy = false; b.disabled = false; $("#dx").disabled = false; $("#dde").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : "Tidak dapat menghubungi server.")}</div>`; }
    };
  }

  load(false); loadCats();
};
