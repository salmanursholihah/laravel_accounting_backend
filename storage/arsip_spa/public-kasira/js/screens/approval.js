/* Langkah 4k: Kotak Persetujuan (#/persetujuan).
   Bukan fitur di katalog (tidak ada izin sendiri): dibuka dari lonceng di bilah atas atau dari "Perlu perhatian" di Beranda.
   Backend (ApprovalController): siapa pun yang masuk ke perusahaan boleh membuka kotaknya; isinya dibatasi server per peran.
   - Tab: Menunggu saya (waiting), Diajukan saya (mine), Riwayat (history). GET /approvals?tab=&limit=&before_id=
   - Setujui: POST /approvals/{id}/approve. Server langsung memposting atau membatalkan dokumennya dalam transaksi yang sama;
     bila posting gagal (periode terkunci, stok, dst.) keputusan ikut batal dan pengajuan tetap menunggu.
   - Tolak: POST /approvals/{id}/reject { alasan } (wajib). Dokumen kembali Draft (pengajuan posting) atau tetap Posted (pengajuan void).
   - Tarik kembali: POST /approvals/{id}/cancel (pengaju atau Owner).
   Pembuat tidak boleh memutuskan pengajuannya sendiri; server menolaknya (403), layar hanya tidak menampilkan tombolnya.
   Dimuat setelah shell.js (memakai can, findFeature, show, rp, dlg, cl, toast). */

const APR_TOK = { n: 0 };
const APR_TABS = [["waiting", "Menunggu saya"], ["mine", "Diajukan saya"], ["history", "Riwayat"]];
const APR_STATUS = { pending: ["Menunggu", "wn", "◷"], approved: ["Disetujui", "ok", "✓"], rejected: ["Ditolak", "er", "✕"], cancelled: ["Dibatalkan", "gr", "–"] };
/* Jenis dokumen backend -> [nama di layar, slug fitur untuk tombol "Buka dokumen"] */
const APR_DOC = {
  sales_invoice: ["Faktur Penjualan", "faktur_penjualan"], purchase_invoice: ["Faktur Pembelian", "faktur_pembelian"],
  sales_receipt: ["Penerimaan Penjualan", "penerimaan_penjualan"], purchase_payment: ["Pembayaran Pembelian", "pembayaran_pembelian"],
  cash_receipt: ["Penerimaan Kas/Bank", "penerimaan"], cash_payment: ["Pembayaran Kas/Bank", "pembayaran"],
  expense: ["Pencatatan Beban", "pencatatan_beban"], bank_transfer: ["Transfer Bank", "transfer_bank"],
  stock_adjustment: ["Penyesuaian Persediaan", "penyesuaian_persediaan"], asset_disposal: ["Disposisi Aset Tetap", "disposisi_aset_tetap"],
};
const aprDocName = t => (APR_DOC[t] || [t])[0];
const aprTgl = s => { if (!s) return ""; const d = new Date(s); return isNaN(d) ? "" : d.toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" }) + ", " + d.toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit" }); };

/* Angka lonceng = jumlah pengajuan yang menunggu keputusan pengguna ini (maks 100, lalu "100+"). Gagal diam-diam. */
async function aprBadge(known) {
  const bn = $("#bl .n"); if (!bn) return;
  try {
    let n = known;
    if (n == null) { const r = await API.get("/approvals?tab=waiting&limit=100", { silent: true }); n = r.next_before_id ? "100+" : (r.data || []).length; }
    bn.textContent = n ? String(n) : ""; bn.style.display = n ? "" : "none";
  } catch (e) { /* biarkan angka lama */ }
}

function openApproval(fromHash) {
  const tok = ++APR_TOK.n, alive = () => tok === APR_TOK.n && cur && cur[0] === -1;
  cur = [-1, -1]; rail(-1); closeF();
  if (!fromHash && location.hash !== "#/persetujuan") history.pushState(null, "", "#/persetujuan");
  const S = { tab: "waiting", rows: [], next: null, loading: true, err: null, busy: false, wait: null };
  openApproval.last = S;  // dipakai pengujian

  async function load(more) {
    S.loading = true; S.err = null; draw();
    const tab = S.tab;
    try {
      const qs = new URLSearchParams({ tab, limit: "50" });
      if (more && S.next) qs.set("before_id", S.next);
      const r = await API.get("/approvals?" + qs);
      if (!alive() || tab !== S.tab) return;
      S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
    } catch (e) { if (!alive() || tab !== S.tab) return; S.err = e.message || "Gagal memuat pengajuan."; }
    S.loading = false; draw();
  }

  /* hitung "Menunggu saya" untuk label tab walau tab lain yang aktif */
  async function loadWait() {
    try {
      const r = await API.get("/approvals?tab=waiting&limit=100", { silent: true }), n = r.next_before_id ? "100+" : r.data.length;
      aprBadge(n);                                   // lonceng ikut diperbarui
      if (alive()) { S.wait = n; draw(); }
    } catch (e) { /* label tanpa angka */ }
  }

  function card(a) {
    const st = APR_STATUS[a.status] || [a.status, "gr", ""], d = a.dokumen || {}, isVoid = a.aksi === "void", own = !!a.milik_saya;
    const hit = (APR_DOC[a.doc_type] || [])[1], link = hit && can(hit) && findFeature(hit);
    const meta = [aprTgl(a.diajukan_pada), d.nominal != null ? rp(+d.nominal) : null, d.tanggal ? "tanggal dokumen " + d.tanggal : null].filter(Boolean).map(esc).join(" · ");
    let right = "";
    if (a.status === "pending") {
      if (S.tab === "waiting") right = `<button class="btn s" data-r="${a.id}">Tolak…</button> <button class="btn p s" data-a="${a.id}">${isVoid ? "Setujui &amp; batalkan" : "Setujui &amp; posting"}</button>`;
      else right = own ? `<span class="bd wn">◷ Menunggu ${esc(a.role_penyetuju || "penyetuju")}</span> <button class="btn s" data-c="${a.id}">Tarik kembali</button>` : `<span class="bd wn">◷ Menunggu</span>`;
    } else {
      right = `<span class="bd ${st[1]}">${st[2]} ${st[0]}</span>`;
    }
    const why = isVoid && a.alasan_void ? `<div class="mut">Alasan pembatalan: ${esc(a.alasan_void)}</div>` : "";
    const rj = a.status === "rejected" && a.alasan_tolak ? `<div class="mut">Alasan penolakan: ${esc(a.alasan_tolak)}</div>` : a.status === "cancelled" && a.alasan_tolak ? `<div class="mut">${esc(a.alasan_tolak)}</div>` : "";
    const who = a.diputuskan_pada && a.approver_nama ? `<div class="mut">Diputuskan oleh ${esc(a.approver_nama)} · ${esc(aprTgl(a.diputuskan_pada))}</div>` : "";
    return `<div class="chk" data-id="${a.id}"><div class="ap" style="flex:1"><div style="min-width:0">
      <strong>${esc(aprDocName(a.doc_type))} ${esc(d.nomor || "(Draft)")}</strong>
      <span class="chip kk">${isVoid ? "Pembatalan" : "Posting"}</span>
      <br><small class="mut">Diajukan oleh ${esc(a.pengaju_nama || "pengguna #" + a.pengaju)} · ${meta}</small>${why ? "<br>" + why : ""}${rj}${who}
      ${link ? `<br><a class="lk" data-o="${a.id}">Buka dokumen</a>` : ""}</div><div>${right}</div></div></div>`;
  }

  function draw() {
    if (!alive()) return;
    const empty = { waiting: "Tidak ada pengajuan yang menunggu keputusan Anda.", mine: "Anda belum mengajukan dokumen untuk persetujuan.", history: "Belum ada pengajuan yang diputuskan." }[S.tab];
    pg.innerHTML = `<div class="hd"><div><div class="crumb">Kotak persetujuan</div><h1>Kotak Persetujuan</h1></div><div>${can("khusus", "ubah_preferensi") ? `<button class="btn" id="al">Aturan persetujuan</button> ` : ""}<button class="btn" id="ar">Muat ulang</button></div></div>
      <div class="card"><div class="tabs" role="tablist">${APR_TABS.map(t => `<button role="tab" aria-selected="${t[0] === S.tab}" class="${t[0] === S.tab ? "on" : ""}" data-t="${t[0]}">${t[1]}${t[0] === "waiting" && S.wait ? " (" + S.wait + ")" : ""}</button>`).join("")}</div>
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
      ${S.rows.map(card).join("")}
      ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">${empty}</div>` : ""}${S.loading && !S.rows.length ? `<div class="empty">Memuat…</div>` : ""}
      ${S.next ? `<div class="ft"><span></span><a class="lk" id="more">Muat lainnya</a></div>` : ""}
      <div class="warn i">ⓘ Pembuat tidak bisa menyetujui dokumennya sendiri. Penolakan wajib disertai alasan. Saat disetujui, dokumen langsung diposting atau dibatalkan.</div></div>`;
    pg.querySelectorAll("[data-t]").forEach(b => b.onclick = () => { if (S.tab === b.dataset.t) return; S.tab = b.dataset.t; S.rows = []; S.next = null; load(false); });
    pg.querySelectorAll("[data-a]").forEach(b => b.onclick = () => askApprove(+b.dataset.a));
    pg.querySelectorAll("[data-r]").forEach(b => b.onclick = () => askReject(+b.dataset.r));
    pg.querySelectorAll("[data-c]").forEach(b => b.onclick = () => askCancel(+b.dataset.c));
    pg.querySelectorAll("[data-o]").forEach(b => b.onclick = () => { const a = S.rows.find(x => x.id === +b.dataset.o), hit = a && findFeature(APR_DOC[a.doc_type][1]); if (hit) show(hit[0], hit[1]); });
    $("#ar").onclick = () => { load(false); loadWait(); };
    const al = $("#al"); if (al) al.onclick = () => openRules();
    const rt = $("#rt"); if (rt) rt.onclick = () => load(false);
    const mo = $("#more"); if (mo) mo.onclick = () => load(true);
  }

  /* Dialog keputusan: satu tempat untuk setuju, tolak, tarik kembali. Galat server tampil di dialog dan pengajuan tetap menunggu. */
  function decide(a, title, body, label, cls, path, payload, okMsg, needReason) {
    dlg(`<h3>${esc(title)}</h3><p style="color:var(--mut);margin:0 0 8px">${body}</p>
      ${needReason ? `<textarea id="al" placeholder="Alasan penolakan (wajib)" maxlength="500" aria-label="Alasan penolakan"></textarea>` : ""}
      <div id="de"></div><div style="text-align:right"><button class="btn" id="dx">Batal</button> <button class="btn ${cls}" id="dok" ${needReason ? "disabled" : ""}>${label}</button></div>`);
    $("#dx").onclick = cl;
    if (needReason) { $("#al").oninput = e => { $("#dok").disabled = !e.target.value.trim(); }; $("#al").focus(); }
    $("#dok").onclick = async () => {
      if (S.busy) return; S.busy = true; const b = $("#dok"); b.disabled = true; $("#dx").disabled = true; $("#de").innerHTML = "";
      try {
        await API.post(path, needReason ? { alasan: $("#al").value.trim() } : undefined);
        S.busy = false; cl(); toast(okMsg);
        if (alive()) { load(false); loadWait(); } else aprBadge();
      } catch (e) {
        S.busy = false; $("#de").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : "Tidak dapat menghubungi server.")}</div>`;
        b.disabled = needReason ? !$("#al").value.trim() : false; $("#dx").disabled = false;
        if (e.status === 409 || e.status === 404) { load(false); loadWait(); }  // pengajuan sudah berubah: segarkan daftar di belakang dialog
      }
    };
  }
  const find = id => S.rows.find(x => x.id === id);
  const lbl = a => `${esc(aprDocName(a.doc_type))} ${esc((a.dokumen && a.dokumen.nomor) || "(Draft)")}`;
  function askApprove(id) {
    const a = find(id); if (!a) return; const v = a.aksi === "void";
    decide(a, v ? "Setujui pembatalan" : "Setujui dan posting", v ? `${lbl(a)} akan dibatalkan dan jurnal pembalik dibuat. Alasan pengaju: ${esc(a.alasan_void || "-")}.` : `${lbl(a)} akan langsung diposting dan jurnalnya dibuat. Bila posting gagal, pengajuan tetap menunggu.`,
      v ? "Setujui &amp; batalkan" : "Setujui &amp; posting", "p", `/approvals/${id}/approve`, undefined, v ? "Disetujui, dokumen dibatalkan" : "Disetujui dan diposting", false);
  }
  function askReject(id) {
    const a = find(id); if (!a) return;
    decide(a, "Tolak pengajuan", a.aksi === "void" ? `${lbl(a)} tetap berstatus Posted.` : `${lbl(a)} dikembalikan ke pembuat sebagai Draft.`, "Tolak", "d", `/approvals/${id}/reject`, null,
      a.aksi === "void" ? "Pengajuan ditolak, dokumen tetap Posted" : "Ditolak, dokumen kembali ke Draft", true);
  }
  function askCancel(id) {
    const a = find(id); if (!a) return;
    decide(a, "Tarik kembali pengajuan", a.aksi === "void" ? `Pengajuan pembatalan ${lbl(a)} ditarik; dokumen tetap Posted.` : `${lbl(a)} kembali ke Draft dan bisa diubah lagi.`, "Tarik kembali", "p", `/approvals/${id}/cancel`, undefined,
      "Pengajuan ditarik kembali", false);
  }

  load(false); loadWait();
}
