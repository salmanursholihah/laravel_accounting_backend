/* Langkah 4o-1: Penomoran (slug penomoran). GET /numbering (semua jenis dokumen: doc_type, label, prefix, format, reset none|yearly|monthly, contoh_berikut),
   PUT /numbering/{doc_type} {prefix, format, reset}. Awalan: huruf/angka/- _ . maksimal 20. Format wajib memuat {SEQ} atau {SEQ:n}; token lain: {PREFIX} {YYYY} {YY} {MM}.
   Reset bulanan butuh tahun + {MM}; reset tahunan butuh tahun (aturan yang sama dicek server, pesannya ditampilkan). Dimuat setelah payment.js (memakai esc, dlg, cl, toast, can, head). */
const NUM_TOK = { n: 0 };
const NUM_RESET = { none: "Tidak pernah", yearly: "Tahunan", monthly: "Bulanan" };
function numError(prefix, format, reset) {
  if (!prefix.trim() || prefix.length > 20 || !/^[A-Za-z0-9\-_.]+$/.test(prefix)) return "Awalan wajib diisi (maks. 20), hanya huruf, angka, - _ .";
  if (!/\{SEQ(:\d+)?\}/.test(format)) return "Format wajib memuat {SEQ} atau {SEQ:n}.";
  if (/\{(?!(PREFIX|YYYY|YY|MM|SEQ(:\d+)?)\})/.test(format)) return "Format memuat token yang tidak dikenal. Token yang tersedia: {PREFIX} {YYYY} {YY} {MM} {SEQ:n}.";
  const th = format.includes("{YYYY}") || format.includes("{YY}");
  if (reset === "monthly" && !(th && format.includes("{MM}"))) return "Reset bulanan mewajibkan format memuat tahun ({YYYY}/{YY}) dan bulan ({MM}).";
  if (reset === "yearly" && !th) return "Reset tahunan mewajibkan format memuat tahun ({YYYY}/{YY}).";
  return null;
}
SCREENS.penomoran = async function (f, m, j) {
  const tok = ++NUM_TOK.n, alive = () => tok === NUM_TOK.n && cur && cur[0] === m && cur[1] === j;
  const S = { rows: [], loading: true, err: null, q: "" }, canU = can(f.slug, "update");
  SCREENS.penomoran.last = S;
  const errMsg = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");
  async function load() {
    S.loading = true; S.err = null; draw();
    try { const r = await API.get("/numbering"); if (!alive()) return; S.rows = r.data || []; } catch (e) { if (!alive()) return; S.err = errMsg(e); }
    S.loading = false; draw();
  }
  function draw() {
    if (!alive()) return;
    const q = S.q.trim().toLowerCase(), L = S.rows.filter(r => !q || (r.label + " " + r.doc_type).toLowerCase().includes(q));
    pg.innerHTML = head(f, m, "") + `<div class="card tw"><div class="fl"><input id="q" placeholder="Cari jenis dokumen" value="${esc(S.q)}" aria-label="Cari"></div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      <table><thead><tr><th>Jenis dokumen</th><th>Awalan</th><th>Format</th><th>Reset</th><th>Nomor berikut</th><th></th></tr></thead><tbody>
      ${L.map(r => `<tr><td><b>${esc(r.label)}</b></td><td>${esc(r.prefix)}</td><td><code>${esc(r.format)}</code></td><td>${esc(NUM_RESET[r.reset] || r.reset)}</td><td>${esc(r.contoh_berikut || "")}</td><td>${canU ? `<button class="btn" data-t="${esc(r.doc_type)}">Ubah</button>` : ""}</td></tr>`).join("")}</tbody></table>
      ${!L.length && !S.loading && !S.err ? `<div class="empty">Tidak ada jenis dokumen yang cocok.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}</div>
      <div class="warn i">Perubahan berlaku untuk nomor berikutnya. Nomor yang sudah terbit tidak berubah.</div>`;
    const qi = $("#q"); qi.oninput = e => { S.q = e.target.value; const p = e.target.selectionStart; draw(); const n = $("#q"); n.focus(); n.setSelectionRange(p, p); };
    const rt = $("#rt"); if (rt) rt.onclick = load;
    pg.querySelectorAll("[data-t]").forEach(b => b.onclick = () => edit(b.dataset.t));
  }
  function edit(t) {
    const r = S.rows.find(x => x.doc_type === t); if (!r) return;
    dlg(`<h3>Ubah penomoran ${esc(r.label)}</h3><div id="de"></div>
      <label><span>Awalan</span><input id="np" maxlength="20" value="${esc(r.prefix)}"></label>
      <label><span>Format</span><input id="nf" maxlength="100" value="${esc(r.format)}"></label>
      <label><span>Reset nomor urut</span><select id="nr">${Object.keys(NUM_RESET).map(k => `<option value="${k}" ${r.reset === k ? "selected" : ""}>${NUM_RESET[k]}</option>`).join("")}</select></label>
      <p style="color:var(--mut);margin:8px 0">Token: {PREFIX} {YYYY} {YY} {MM} {SEQ:5}. Contoh: {PREFIX}/{YYYY}/{MM}/{SEQ:5}</p>
      <div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn p" id="ok">Simpan</button></div>`);
    $("#x").onclick = cl;
    $("#ok").onclick = async () => {
      const prefix = $("#np").value.trim(), format = $("#nf").value.trim(), reset = $("#nr").value, msg = numError(prefix, format, reset);
      if (msg) { $("#de").innerHTML = `<div class="warn e">${esc(msg)}</div>`; return; }
      $("#ok").disabled = true;
      try { const res = await API.put("/numbering/" + encodeURIComponent(t), { prefix, format, reset }); Object.assign(r, res.data); cl(); toast("Penomoran tersimpan"); load(); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; }
    };
  }
  load();
};
