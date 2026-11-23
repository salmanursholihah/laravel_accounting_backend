/* Langkah 4l: Aturan Persetujuan (#/aturan_persetujuan).
   Bukan fitur di katalog (prototipe tidak memilikinya): dibuka dari tombol "Aturan persetujuan" di Kotak Persetujuan.
   Izin = hak khusus `ubah_preferensi` (Owner dan Admin); server menegakkannya di semua endpoint /approval-rules.
   - GET /approval-rules: daftar aturan (doc_type, aksi, kondisi_json, approver_role_id, approver_role_nama, is_aktif).
   - GET /approval-rules/options: { roles: [{id, nama}], doc_types: [kode] } untuk isian form.
   - POST /approval-rules (satu aturan per jenis dokumen + aksi), PUT /approval-rules/{id} (jenis dokumen dan aksi tidak bisa diubah),
     DELETE /approval-rules/{id} (hanya menonaktifkan; aturan dirujuk pengajuan lama, jadi tidak pernah dihapus). Mengaktifkan lagi = PUT is_aktif.
   Kondisi yang dikenal server: amount_gte (nominal dokumen >= nilai) dan creator_role_not_in (peran pembuat tidak ada di daftar); semua harus terpenuhi.
   Dimuat setelah approval.js (memakai APR_DOC, aprDocName, can, esc, rp, dlg, cl, toast, show). */

const RUL_TOK = { n: 0 };
const RUL_ANY = "*";
const rulDocName = t => t === RUL_ANY ? "Semua dokumen" : aprDocName(t);
const rulAksi = a => a === "void" ? "Pembatalan" : "Posting";

/* Ringkasan kondisi dalam kalimat. Kunci yang tidak dikenal layar ditampilkan apa adanya (server memperlakukannya sebagai cocok). */
function rulKondisi(k) {
  if (!k || typeof k !== "object" || !Object.keys(k).length) return ["Selalu berlaku"];
  const out = [];
  for (const key of Object.keys(k)) {
    if (key === "amount_gte") out.push("Nominal mulai " + rp(+k[key]));
    else if (key === "creator_role_not_in") out.push("Dibuat oleh peran selain " + ((k[key] || []).map(esc).join(", ") || "-"));
    else out.push("Ketentuan lain: " + esc(key));
  }
  return out;
}

function openRules(fromHash) {
  const tok = ++RUL_TOK.n, alive = () => tok === RUL_TOK.n && cur && cur[0] === -1;
  cur = [-1, -1]; rail(-1); closeF();
  if (!fromHash && location.hash !== "#/aturan_persetujuan") history.pushState(null, "", "#/aturan_persetujuan");
  const S = { rules: [], roles: [], types: [], loading: true, err: null, busy: false, optErr: false };
  openRules.last = S;  // dipakai pengujian

  const top = `<div class="hd"><div><div class="crumb"><a class="lk" id="rb">Kotak persetujuan</a> / Aturan</div><h1>Aturan Persetujuan</h1></div><div><button class="btn p" id="rn">Tambah aturan</button></div></div>`;
  if (!can("khusus", "ubah_preferensi")) {
    pg.innerHTML = top.replace(`<button class="btn p" id="rn">Tambah aturan</button>`, "") +
      `<div class="card"><span class="bd er">Tidak ada akses</span><p>Peran ${esc(APP.company.role)} tidak boleh mengubah aturan persetujuan. Hubungi Owner atau Admin perusahaan.</p></div>`;
    $("#rb").onclick = () => openApproval();
    return;
  }

  async function load() {
    S.loading = true; S.err = null; draw();
    try {
      const [r, o] = await Promise.all([API.get("/approval-rules"), API.get("/approval-rules/options")]);
      if (!alive()) return;
      S.rules = r.data || []; S.roles = (o.data && o.data.roles) || []; S.types = (o.data && o.data.doc_types) || [];
    } catch (e) {
      if (!alive()) return;
      S.err = e.status === 403 ? "Peran Anda tidak boleh mengubah aturan persetujuan." : e.first ? e.first() : "Tidak dapat menghubungi server.";
    }
    S.loading = false; draw();
  }

  const row = r => {
    const kd = rulKondisi(r.kondisi_json).map(x => `<div>${x.indexOf("Selalu") === 0 ? `<span class="mut">${x}</span>` : x}</div>`).join("");
    const on = r.is_aktif;
    return `<tr data-id="${r.id}" ${on ? "" : `style="opacity:.62"`}>
      <td><strong>${esc(rulDocName(r.doc_type))}</strong></td>
      <td><span class="chip kk">${rulAksi(r.aksi)}</span></td>
      <td>${kd}</td>
      <td>${esc(r.approver_role_nama || "Peran #" + r.approver_role_id)}</td>
      <td>${on ? `<span class="bd ok">✓ Aktif</span>` : `<span class="bd gr">– Nonaktif</span>`}</td>
      <td class="r" style="white-space:nowrap"><button class="btn s" data-e="${r.id}">Ubah</button> ${on ? `<button class="btn s" data-x="${r.id}">Nonaktifkan</button>` : `<button class="btn s" data-v="${r.id}">Aktifkan</button>`}</td></tr>`;
  };

  function draw() {
    if (!alive()) return;
    pg.innerHTML = top + `<div class="card">
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      ${S.rules.length ? `<div class="tw"><table><thead><tr><th>Dokumen</th><th>Aksi</th><th>Berlaku bila</th><th>Disetujui oleh</th><th>Status</th><th></th></tr></thead><tbody>${S.rules.map(row).join("")}</tbody></table></div>` : ""}
      ${!S.rules.length && !S.loading && !S.err ? `<div class="empty">Belum ada aturan. Tanpa aturan, semua dokumen langsung diposting tanpa persetujuan.</div>` : ""}
      ${S.loading && !S.rules.length ? `<div class="empty">Memuat…</div>` : ""}
      <div class="warn i">ⓘ Aturan khusus satu jenis dokumen didahulukan sebelum aturan “Semua dokumen”; aturan pertama yang cocok yang dipakai, dan bila tidak ada yang cocok dokumen langsung diposting. Owner serta peran penyetuju tidak perlu menunggu persetujuan untuk dokumennya sendiri. Aturan tidak pernah dihapus, hanya dinonaktifkan, karena pengajuan lama merujuk padanya.</div></div>`;
    $("#rb").onclick = () => openApproval();
    const rn = $("#rn"); rn.onclick = () => form(null); rn.disabled = S.loading || !!S.err;
    const rt = $("#rt"); if (rt) rt.onclick = load;
    pg.querySelectorAll("[data-e]").forEach(b => b.onclick = () => { const r = find(+b.dataset.e); if (r) form(r); });
    pg.querySelectorAll("[data-x]").forEach(b => b.onclick = () => askOff(find(+b.dataset.x)));
    pg.querySelectorAll("[data-v]").forEach(b => b.onclick = () => turnOn(find(+b.dataset.v), b));
  }
  const find = id => S.rules.find(x => x.id === id);

  /* Form tambah dan ubah. Jenis dokumen dan aksi hanya bisa dipilih saat menambah (server tidak mengubahnya). */
  function form(r) {
    const edit = !!r, k = (r && r.kondisi_json) || {};
    const used = new Set(S.rules.map(x => x.doc_type + "|" + x.aksi));
    const types = [RUL_ANY, ...S.types.filter(t => t !== RUL_ANY)];
    const cr = new Set(Array.isArray(k.creator_role_not_in) ? k.creator_role_not_in : []);
    const roleNames = [...new Set([...S.roles.map(x => x.nama), ...cr])];
    const appr = r ? r.approver_role_id : null;
    const approverOpts = S.roles.some(x => x.id === appr) || !edit ? S.roles : [{ id: appr, nama: r.approver_role_nama || "Peran #" + appr }, ...S.roles];
    dlg(`<h3>${edit ? "Ubah aturan" : "Tambah aturan"}</h3>
      <div class="gh" style="grid-template-columns:1fr 1fr">
        <label><span>Dokumen *</span>${edit ? `<input value="${esc(rulDocName(r.doc_type))}" disabled>` : `<select id="fd"><option value="">Pilih…</option>${types.map(t => `<option value="${esc(t)}">${esc(rulDocName(t))}</option>`).join("")}</select>`}</label>
        <label><span>Aksi *</span>${edit ? `<input value="${rulAksi(r.aksi)}" disabled>` : `<select id="fa"><option value="post">Posting</option><option value="void">Pembatalan</option></select>`}</label>
        <label><span>Nominal mulai (Rp)</span><input id="fn" inputmode="decimal" placeholder="Kosong = berapa pun" value="${k.amount_gte != null ? esc(k.amount_gte) : ""}"></label>
        <label><span>Disetujui oleh *</span><select id="fp"><option value="">Pilih…</option>${approverOpts.map(x => `<option value="${x.id}" ${x.id === appr ? "selected" : ""}>${esc(x.nama)}</option>`).join("")}</select></label>
      </div>
      <fieldset style="border:1px solid var(--bd,#d8dbe0);border-radius:8px;margin:10px 0;padding:8px 12px"><legend style="padding:0 6px">Berlaku bila pembuat dokumen bukan</legend>
        ${roleNames.length ? roleNames.map((n, i) => `<label style="display:inline-flex;gap:6px;align-items:center;margin:2px 14px 2px 0"><input type="checkbox" data-rn="${i}" ${cr.has(n) ? "checked" : ""}> ${esc(n)}</label>`).join("") : `<span class="mut">Daftar peran tidak tersedia.</span>`}
        <div class="mut" style="margin-top:4px"><small>Tidak ada yang dicentang = berlaku untuk pembuat dari peran mana pun.</small></div></fieldset>
      ${edit ? `<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" id="fo" ${r.is_aktif ? "checked" : ""}> Aturan aktif</label>` : ""}
      <div id="de"></div><div style="text-align:right;margin-top:8px"><button class="btn" id="dx">Batal</button> <button class="btn p" id="dok">Simpan</button></div>`);
    $("#dx").onclick = cl;
    (edit ? $("#fn") : $("#fd")).focus();
    $("#dok").onclick = async () => {
      if (S.busy) return;
      const err = m => { $("#de").innerHTML = `<div class="warn e">${esc(m)}</div>`; };
      const doc = edit ? r.doc_type : $("#fd").value, aksi = edit ? r.aksi : $("#fa").value, role = +$("#fp").value;
      const raw = $("#fn").value.trim().replace(/\s/g, "");
      if (!doc) return err("Pilih jenis dokumen.");
      if (!role) return err("Pilih peran penyetuju.");
      if (raw !== "" && !/^\d+([.,]\d+)?$/.test(raw)) return err("Nominal harus berupa angka nol atau lebih, tanpa pemisah ribuan.");
      if (!edit && used.has(doc + "|" + aksi)) return err("Aturan untuk dokumen dan aksi ini sudah ada. Ubah aturan yang ada.");
      const kond = {};
      if (raw !== "") kond.amount_gte = +raw.replace(",", ".");
      const picked = roleNames.filter((n, i) => { const c = dlgRole(i); return c && c.checked; });
      if (picked.length) kond.creator_role_not_in = picked;
      const body = { kondisi_json: Object.keys(kond).length ? kond : null, approver_role_id: role };
      if (edit) body.is_aktif = $("#fo").checked; else { body.doc_type = doc; body.aksi = aksi; }
      S.busy = true; const b = $("#dok"); b.disabled = true; $("#dx").disabled = true; $("#de").innerHTML = "";
      try {
        if (edit) await API.put("/approval-rules/" + r.id, body); else await API.post("/approval-rules", body);
        S.busy = false; cl(); toast(edit ? "Aturan diperbarui" : "Aturan ditambahkan");
        if (alive()) load();
      } catch (e) {
        S.busy = false; b.disabled = false; $("#dx").disabled = false;
        err(e.first ? e.first() : "Tidak dapat menghubungi server.");
      }
    };
  }
  const dlgRole = i => document.querySelector(`#dlg [data-rn="${i}"]`);

  function askOff(r) {
    if (!r) return;
    const any = r.doc_type === RUL_ANY;
    dlg(`<h3>Nonaktifkan aturan</h3><p style="color:var(--mut);margin:0 0 8px">Aturan ${rulAksi(r.aksi).toLowerCase()} untuk <b>${esc(rulDocName(r.doc_type))}</b> berhenti berlaku. ${any ? "Semua dokumen yang tidak punya aturan khusus bisa dibatalkan tanpa persetujuan. " : "Dokumen jenis ini bisa langsung " + (r.aksi === "void" ? "dibatalkan" : "diposting") + " tanpa persetujuan. "}Pengajuan yang sudah menunggu tetap bisa diputuskan.</p>
      <div id="de"></div><div style="text-align:right"><button class="btn" id="dx">Batal</button> <button class="btn d" id="dok">Nonaktifkan</button></div>`);
    $("#dx").onclick = cl;
    $("#dok").onclick = async () => {
      if (S.busy) return; S.busy = true; const b = $("#dok"); b.disabled = true; $("#dx").disabled = true; $("#de").innerHTML = "";
      try { await API.del("/approval-rules/" + r.id); S.busy = false; cl(); toast("Aturan dinonaktifkan"); if (alive()) load(); }
      catch (e) { S.busy = false; b.disabled = false; $("#dx").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : "Tidak dapat menghubungi server.")}</div>`; }
    };
  }

  async function turnOn(r, btn) {
    if (!r || S.busy) return; S.busy = true; btn.disabled = true;
    try { await API.put("/approval-rules/" + r.id, { is_aktif: true }); S.busy = false; toast("Aturan diaktifkan"); if (alive()) load(); }
    catch (e) { S.busy = false; btn.disabled = false; toast(e.first ? e.first() : "Tidak dapat menghubungi server."); }
  }

  load();
}
