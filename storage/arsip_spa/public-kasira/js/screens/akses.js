/* Langkah 9a-9c: Pengguna (pengguna), Akses Grup (akses_grup), Log Aktivitas (log_aktivitas), Log Aktivitas Jurnal (log_aktivitas_jurnal).
   Dimuat setelah invoice.js (memakai invRef). Backend: app/Modules/Platform (routes_access.php).
   Hak: melihat = fitur pengguna / akses_grup; mengubah = hak khusus kelola_pengguna; Log Aktivitas = hak khusus lihat_log (server menegakkan semuanya).
   - Pengguna: GET /users -> {members, invitations}. Undangan membalas token ASLI sekali saja (server hanya menyimpan hash), jadi token ditampilkan sekali di dialog.
     Pengguna tidak bisa mengubah dirinya sendiri; role Owner hanya oleh Owner (pesan dari server ditampilkan).
   - Akses Grup: role bawaan hanya bisa diduplikat; role buatan sendiri bisa diubah (nama + matriks hak) dan dihapus bila tidak dipakai.
     Isian hanya_miliknya dan nilai_batas pada hak yang dipertahankan ikut dikirim apa adanya (layar ini tidak mengubahnya).
   - Log Aktivitas: keyset (before_id), filter pengguna, aksi, tanggal, jenis entitas. */
const ACC_TOK = { n: 0 };
const accErr = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");
const accTitle = s => String(s).replace(/_/g, " ").replace(/^./, c => c.toUpperCase());
const accRoleOpt = (roles, val) => `<option value="">-</option>` + roles.map(r => `<option value="${r.id}" ${String(r.id) === String(val) ? "selected" : ""}>${esc(r.nama)}</option>`).join("");

/* ---------------------------------------------------------------- Pengguna */
SCREENS.pengguna = async function (f, m, j) {
  const tok = ++ACC_TOK.n, alive = () => tok === ACC_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { members: [], inv: [], roles: null, loading: true, err: null };
  SCREENS.pengguna.last = S;
  const manage = can("khusus", "kelola_pengguna");

  async function load() {
    S.loading = true; S.err = null;
    try {
      const [u, r] = await Promise.all([API.get("/users"), S.roles ? Promise.resolve(null) : invRef("/access-groups")]);
      if (!alive()) return;
      S.members = u.data.members || []; S.inv = u.data.invitations || []; if (r) S.roles = r;
    } catch (e) { if (!alive()) return; S.err = accErr(e); }
    S.loading = false; draw();
  }

  function draw() {
    if (!alive()) return;
    const roles = (S.roles && S.roles.list) || [], rok = S.roles && S.roles.ok;
    pg.innerHTML = head(f, m, manage ? `<button class="btn p" id="iv">+ Undang pengguna</button>` : "") + `<div class="card tw">
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}<div id="me"></div>
      ${manage && !rok && S.roles ? `<div class="warn">Daftar grup akses tidak bisa dimuat; ubah role dan undangan dikunci.</div>` : ""}
      <table><thead><tr><th>Nama</th><th>Email</th><th>Grup akses</th><th>Status</th><th>Login terakhir</th>${manage ? "<th></th>" : ""}</tr></thead><tbody>
      ${S.members.map(u => `<tr><td><b>${esc(u.name)}</b>${u.is_me ? ` <span class="chip kk">Anda</span>` : ""}</td><td>${esc(u.email)}</td>
        <td>${manage && !u.is_me && rok ? `<select data-role="${u.id}" aria-label="Grup akses ${esc(u.name)}">${accRoleOpt(roles, u.role_id)}</select>` : esc(u.role)}</td>
        <td><span class="bd ${u.status === "active" ? "ok" : "gr"}">${u.status === "active" ? "Aktif" : "Nonaktif"}</span></td><td>${esc(u.last_login || "-")}</td>
        ${manage ? `<td>${u.is_me ? "" : `<button class="btn" data-st="${u.id}" data-to="${u.status === "active" ? "inactive" : "active"}">${u.status === "active" ? "Nonaktifkan" : "Aktifkan"}</button>`}</td>` : ""}</tr>`).join("")}</tbody></table>
      ${!S.members.length && !S.loading && !S.err ? `<div class="empty">Belum ada pengguna.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}</div>
      <div class="card tw"><h3 style="margin:0 0 8px">Undangan tertunda</h3>
      ${S.inv.length ? `<table><thead><tr><th>Email</th><th>Grup akses</th><th>Kedaluwarsa</th>${manage ? "<th></th>" : ""}</tr></thead><tbody>
        ${S.inv.map(i => `<tr><td>${esc(i.email)}</td><td>${esc(i.role)}</td><td>${esc(i.kedaluwarsa_pada)}</td>${manage ? `<td><button class="btn d" data-rv="${i.id}">Batalkan</button></td>` : ""}</tr>`).join("")}</tbody></table>` : `<div class="empty">Tidak ada undangan tertunda.</div>`}</div>`;
    const rt = $("#rt"); if (rt) rt.onclick = load;
    const iv = $("#iv"); if (iv) iv.onclick = askInvite;
    pg.querySelectorAll("[data-role]").forEach(el => el.onchange = async () => {
      if (!el.value) { draw(); return; }
      try { await API.put("/users/" + el.dataset.role + "/role", { role_id: parseInt(el.value, 10) }); toast("Grup akses diubah"); load(); }
      catch (e) { draw(); $("#me").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }   // gambar ulang dulu (mengembalikan pilihan lama), baru tampilkan galat
    });
    pg.querySelectorAll("[data-st]").forEach(el => el.onclick = async () => {
      try { await API.put("/users/" + el.dataset.st + "/status", { status: el.dataset.to }); toast("Status diperbarui"); load(); }
      catch (e) { $("#me").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }
    });
    pg.querySelectorAll("[data-rv]").forEach(el => el.onclick = async () => {
      try { await API.del("/users/invitations/" + el.dataset.rv); toast("Undangan dibatalkan"); load(); }
      catch (e) { $("#me").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }
    });
  }

  function askInvite() {
    const roles = (S.roles && S.roles.list) || [];
    dlg(`<h3>Undang pengguna</h3><p style="color:var(--mut);margin:0 0 8px">Undangan berlaku 7 hari. Token hanya ditampilkan sekali setelah undangan dibuat.</p>
      <label><span>Email *</span><input id="ie" type="email" maxlength="190" style="width:100%"></label>
      <label><span>Grup akses *</span><select id="ir" style="width:100%">${accRoleOpt(roles, "")}</select></label><div id="de"></div>
      <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn p" id="ok">Buat undangan</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => {
      const email = $("#ie").value.trim(), role = $("#ir").value;
      if (!/^\S+@\S+\.\S+$/.test(email)) { $("#de").innerHTML = `<div class="warn e">Email tidak valid.</div>`; return; }
      if (!role) { $("#de").innerHTML = `<div class="warn e">Pilih grup akses.</div>`; return; }
      $("#ok").disabled = true;
      try {
        const r = await API.post("/users/invitations", { email, role_id: parseInt(role, 10) });
        dlg(`<h3>Undangan dibuat</h3><p style="margin:0 0 8px">Berikan token ini kepada <b>${esc(r.data.email)}</b> (grup ${esc(r.data.role)}). Token tidak bisa dilihat lagi.</p>
          <input id="tk" readonly value="${esc(r.data.token)}" style="width:100%"><p style="color:var(--mut);margin:8px 0">Kedaluwarsa ${esc(r.data.kedaluwarsa_pada)}.</p>
          <div style="text-align:right"><button class="btn p" id="x">Selesai</button></div>`);
        $("#x").onclick = cl; $("#tk").select(); load();
      } catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }
    };
  }

  pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  load();
};

/* ---------------------------------------------------------------- Akses Grup */
SCREENS.akses_grup = async function (f, m, j) {
  const tok = ++ACC_TOK.n, alive = () => tok === ACC_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { view: "list", rows: [], err: null, loading: true, D: null, sel: null, nama: "", dirty: false, busy: false };
  SCREENS.akses_grup.last = S;
  const manage = can("khusus", "kelola_pengguna");
  const key = (a, b) => a + ":" + b;

  async function loadList() {
    S.loading = true; S.err = null;
    try { const r = await API.get("/access-groups"); if (!alive()) return; S.rows = r.data || []; }
    catch (e) { if (!alive()) return; S.err = accErr(e); }
    S.loading = false; drawList();
  }

  function drawList() {
    if (!alive() || S.view !== "list") return;
    pg.innerHTML = head(f, m, manage ? `<button class="btn p" id="nw">+ Grup baru</button>` : "") + `<div class="card tw">
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Nama</th><th>Jenis</th><th class="num">Hak</th><th class="num">Pengguna</th></tr></thead><tbody>
      ${S.rows.map(r => `<tr class="row" data-id="${r.id}" tabindex="0"><td><b>${esc(r.nama)}</b></td><td>${r.is_sistem ? `<span class="chip kk">Bawaan</span>` : `<span class="chip">Buatan sendiri</span>`}</td><td class="num">${r.jumlah_hak}</td><td class="num">${r.jumlah_pengguna}</td></tr>`).join("")}</tbody></table>
      ${S.loading ? `<div class="empty">Memuat…</div>` : ""}</div>`;
    const rt = $("#rt"); if (rt) rt.onclick = loadList;
    const nw = $("#nw"); if (nw) nw.onclick = askNew;
    pg.querySelectorAll(".row").forEach(r => { const o = () => openRole(+r.dataset.id); r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
  }

  async function openRole(id) {
    try {
      const r = await API.get("/access-groups/" + id); if (!alive()) return;
      S.D = r.data; S.sel = new Map(r.data.grants.map(g => [key(g.fitur, g.aksi), g])); S.nama = r.data.role.nama; S.dirty = false; S.view = "form"; drawForm();
    } catch (e) { toast(accErr(e)); }
  }

  function drawForm() {
    if (!alive()) return;
    const D = S.D, ro = D.role.is_sistem || !manage, d = ro ? "disabled" : "";
    const mods = D.catalog.modules.map(md => `<div class="card"><h3 style="margin:0 0 8px">${esc(accTitle(md.kode))}</h3><div class="tw"><table><thead><tr><th>Fitur</th><th>Hak</th></tr></thead><tbody>
      ${md.fitur.filter(x => x.aksi.length).map(x => `<tr><td>${esc(accTitle(x.fitur))}</td><td>${x.aksi.map(a => { const g = S.sel.get(key(x.fitur, a));
        return `<label style="margin-right:12px;white-space:nowrap"><input type="checkbox" data-g="${esc(key(x.fitur, a))}" ${g ? "checked" : ""} ${d}> ${esc(AKSI[a] || a)}${g && g.hanya_miliknya ? " <small>(milik sendiri)</small>" : ""}${g && g.nilai_batas ? " <small>(batas " + esc(g.nilai_batas) + ")</small>" : ""}</label>`; }).join("")}</td></tr>`).join("")}</tbody></table></div></div>`).join("");
    const kh = D.catalog.khusus.length ? `<div class="card"><h3 style="margin:0 0 8px">Hak khusus</h3><p style="color:var(--mut);margin:0 0 6px">Hak khusus hanya bisa diberikan oleh yang memilikinya sendiri.</p>
      ${D.catalog.khusus.map(a => `<label style="display:inline-block;margin-right:14px"><input type="checkbox" data-g="${esc(key("khusus", a))}" ${S.sel.has(key("khusus", a)) ? "checked" : ""} ${d}> ${esc(accTitle(a))}</label>`).join("")}</div>` : "";
    pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${manage && D.role.is_sistem ? `<button class="btn p" id="dp">Duplikat</button> ` : ""}${!ro ? `<button class="btn p" id="sv">Simpan</button> <button class="btn d" id="dl">Hapus grup</button>` : ""}`) +
      `<div class="card"><h3 style="margin:0 0 8px">${esc(D.role.nama)} ${D.role.is_sistem ? `<span class="chip kk">Bawaan</span>` : ""}</h3>
      ${D.role.is_sistem ? `<div class="warn i">Grup bawaan tidak bisa diubah atau dihapus. Gunakan Duplikat untuk membuat salinan yang bisa diatur.</div>` : ""}
      ${!manage ? `<div class="warn">Anda hanya bisa melihat. Mengubah grup membutuhkan hak khusus kelola pengguna.</div>` : ""}<div id="me"></div>
      <label><span>Nama grup</span><input id="gn" maxlength="80" value="${esc(S.nama)}" ${d}></label></div>${mods}${kh}`;
    $("#bk").onclick = () => { S.view = "list"; loadList(); };
    const gn = $("#gn"); if (gn) gn.oninput = () => { S.nama = gn.value; S.dirty = true; };
    pg.querySelectorAll("[data-g]").forEach(el => el.onchange = () => {
      const k = el.dataset.g;
      if (el.checked) { const [fi, ak] = k.split(":"); S.sel.set(k, S.sel.get(k) || { fitur: fi, aksi: ak, hanya_miliknya: false, nilai_batas: null }); } else S.sel.delete(k);
      S.dirty = true;
    });
    const sv = $("#sv"); if (sv) sv.onclick = save;
    const dl = $("#dl"); if (dl) dl.onclick = askDelete;
    const dp = $("#dp"); if (dp) dp.onclick = askDup;
  }

  const showErr = e => { const el = $("#me"); el ? el.innerHTML = `<div class="warn e">${esc(accErr(e))}</div>` : toast(accErr(e)); };

  async function save() {
    if (S.busy) return;
    if (!S.nama.trim()) return showErr(new Error("Nama grup wajib diisi."));
    S.busy = true;
    try {
      await API.put("/access-groups/" + S.D.role.id, { nama: S.nama.trim(), grants: [...S.sel.values()].map(g => ({ fitur: g.fitur, aksi: g.aksi, hanya_miliknya: !!g.hanya_miliknya, nilai_batas: g.nilai_batas == null ? null : g.nilai_batas })) });
      S.busy = false; toast("Grup disimpan"); openRole(S.D.role.id);
    } catch (e) { S.busy = false; showErr(e); }
  }

  function askNew() { nameDialog("Grup baru", "Grup baru dimulai dari salinan hak grup yang Anda pilih; atur haknya setelah dibuat.", null, true); }
  function askDup() { nameDialog("Duplikat " + S.D.role.nama, "Salinan memuat semua hak grup ini.", S.D.role.id, false); }
  function nameDialog(title, note, copyFrom, choose) {
    dlg(`<h3>${esc(title)}</h3><p style="color:var(--mut);margin:0 0 8px">${esc(note)}</p><input id="nn" maxlength="80" placeholder="Nama grup" style="width:100%">
      ${choose ? `<label><span>Salin hak dari *</span><select id="cf" style="width:100%">${accRoleOpt(S.rows, "")}</select></label>` : ""}<div id="de"></div>
      <div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn p" id="ok">Buat</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => {
      const nama = $("#nn").value.trim(); if (!nama) { $("#de").innerHTML = `<div class="warn e">Nama grup wajib diisi.</div>`; return; }
      const src = choose ? parseInt($("#cf").value, 10) : copyFrom; if (!src) { $("#de").innerHTML = `<div class="warn e">Pilih grup sumber hak.</div>`; return; }
      $("#ok").disabled = true;
      try { const r = await API.post("/access-groups", { nama, copy_from: src }); cl(); toast("Grup dibuat"); openRole(r.data.id); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }
    };
  }
  function askDelete() {
    dlg(`<h3>Hapus grup ${esc(S.D.role.nama)}?</h3><p style="color:var(--mut);margin:0 0 8px">Grup yang masih dipakai pengguna atau undangan tidak bisa dihapus.</p><div id="de"></div>
      <div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Hapus</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => {
      $("#ok").disabled = true;
      try { await API.del("/access-groups/" + S.D.role.id); cl(); toast("Grup dihapus"); S.view = "list"; loadList(); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(accErr(e))}</div>`; }
    };
  }

  pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  loadList();
};

/* ---------------------------------------------------------------- Log Aktivitas (+ varian Jurnal) */
const ACC_AKSI = ["create", "update", "delete", "post", "void", "invite", "revoke", "login", "logout"];
function accLogScreen(fixedEntity) {
  return async function (f, m, j) {
    const tok = ++ACC_TOK.n, alive = () => tok === ACC_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { rows: [], next: null, loading: true, err: null, users: [], fl: { user_id: "", aksi: "", dari: "", sampai: "", entity_type: "", entity_id: "" }, open: null };
    SCREENS[f.slug].last = S;
    if (!can("khusus", "lihat_log")) { pg.innerHTML = head(f, m, "") + `<div class="card"><span class="bd er">Tidak ada akses</span><p>Log aktivitas membutuhkan hak khusus lihat log. Hubungi Owner perusahaan.</p></div>`; return; }

    async function load(more) {
      S.loading = true; S.err = null;
      try {
        const qs = new URLSearchParams({ limit: "50" });
        Object.entries(S.fl).forEach(([k, v]) => { if (v) qs.set(k, v); });
        if (fixedEntity) qs.set("entity_type", fixedEntity);
        if (more && S.next) qs.set("before_id", S.next);
        const r = await API.get("/activity-logs?" + qs); if (!alive()) return;
        S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
      } catch (e) { if (!alive()) return; S.err = accErr(e); }
      S.loading = false; draw();
    }

    const jsonBox = v => v == null ? "-" : `<pre style="margin:0;white-space:pre-wrap;font-size:12px">${esc(JSON.stringify(v, null, 1))}</pre>`;
    function draw() {
      if (!alive()) return;
      const F = S.fl;
      pg.innerHTML = head(f, m, "") + `<div class="card tw"><div class="fl">
        <select id="fu" aria-label="Pengguna"><option value="">Semua pengguna</option>${S.users.map(u => `<option value="${u.user_id}" ${String(F.user_id) === String(u.user_id) ? "selected" : ""}>${esc(u.name)}</option>`).join("")}</select>
        <select id="fa" aria-label="Jenis aksi"><option value="">Semua aksi</option>${ACC_AKSI.map(a => `<option value="${a}" ${F.aksi === a ? "selected" : ""}>${esc(accTitle(a))}</option>`).join("")}</select>
        <input type="date" id="fd" value="${esc(F.dari)}" aria-label="Dari"><input type="date" id="fs" value="${esc(F.sampai)}" aria-label="Sampai">
        ${fixedEntity ? `<input id="fi" inputmode="numeric" placeholder="ID jurnal" value="${esc(F.entity_id)}" style="width:110px">` : `<input id="fe" placeholder="Jenis entitas (mis. journal)" value="${esc(F.entity_type)}">`}
        <button class="btn" id="go">Terapkan</button></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Waktu</th><th>Pengguna</th><th>Entitas</th><th>Aksi</th><th>Alasan</th><th>IP</th></tr></thead><tbody>
        ${S.rows.map(r => `<tr class="row" data-id="${r.id}" tabindex="0"><td>${esc(r.waktu)}</td><td>${esc(r.user || "-")}</td><td>${esc(r.entity_type)}${r.entity_id ? " #" + r.entity_id : ""}</td><td>${esc(r.aksi)}</td><td>${esc(r.alasan || "")}</td><td>${esc(r.ip || "")}</td></tr>
        ${S.open === r.id ? `<tr><td colspan="6"><div class="gh"><div><b>Sebelum</b>${jsonBox(r.before)}</div><div><b>Sesudah</b>${jsonBox(r.after)}</div></div></td></tr>` : ""}`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Tidak ada aktivitas yang cocok.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} catatan</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      $("#go").onclick = () => {
        S.fl = { user_id: $("#fu").value, aksi: $("#fa").value, dari: $("#fd").value, sampai: $("#fs").value, entity_type: fixedEntity ? "" : $("#fe").value.trim(), entity_id: fixedEntity ? $("#fi").value.trim() : "" };
        if (S.fl.dari && S.fl.sampai && S.fl.sampai < S.fl.dari) { toast("Tanggal sampai tidak boleh sebelum tanggal dari."); return; }
        if (S.fl.entity_id && !/^\d+$/.test(S.fl.entity_id)) { toast("ID jurnal harus angka."); return; }
        load(false);
      };
      const rt = $("#rt"); if (rt) rt.onclick = () => load(false); const mo = $("#more"); if (mo) mo.onclick = () => load(true);
      pg.querySelectorAll(".row").forEach(r => { const o = () => { S.open = S.open === +r.dataset.id ? null : +r.dataset.id; draw(); }; r.onclick = o; r.onkeydown = e => { if (e.key === "Enter") o(); }; });
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    if (can("pengguna")) { try { const u = await API.get("/users", { silent: true }); if (!alive()) return; S.users = u.data.members || []; } catch (e) { /* tanpa hak lihat pengguna: filter pengguna kosong */ } }
    load(false);
  };
}
SCREENS.log_aktivitas = accLogScreen(null);
SCREENS.log_aktivitas_jurnal = accLogScreen("journal");
