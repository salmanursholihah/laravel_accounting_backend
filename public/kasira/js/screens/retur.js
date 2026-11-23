/* Langkah 5b dan 5d: Retur Penjualan dan Retur Pembelian (daftar, form, simpan draft, posting, void, hapus draft).
   Satu mesin dokumen, dua konfigurasi. Retur selalu merujuk SATU faktur Posted: pengguna memilih faktur, lalu hanya mengisi qty
   per baris (harga, diskon, pajak, satuan disalin server dari faktur). Angka resmi (subtotal, DPP, pajak, total) dari server.
   Memakai pembantu invoice.js (invToday, invNum, invInt, invBadge, invKn, invRef, STATUS), jadi dimuat SETELAH invoice.js. */

const RET_TOK = { n: 0 };
const retQ = v => (+v).toLocaleString("id-ID", { maximumFractionDigits: 4 });
const JENIS = { kurangi_piutang: "Kurangi piutang faktur", kredit_pelanggan: "Jadikan kredit pelanggan" };

function retScreen(cfg) {
  return async function (f, m, j) {
    const tok = ++RET_TOK.n, alive = () => tok === RET_TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { view: "list", rows: [], next: null, q: "", status: "", dari: "", sampai: "", loading: true, err: null, F: null, R: null, RL: null, Q: {}, inv: null, invOpts: [], invQ: "", dirty: false, busy: false };
    retScreen.last = S; S.openDoc = openDoc; S.openNew = openNew;  // dipakai pengujian
    const can_ = a => can(f.slug, a);

    async function refs() {
      if (S.R) return S.R;
      const [party, units, invs] = await Promise.all([invRef(cfg.partyPath), invRef("/units?limit=100"), invRef(cfg.invPath + "?limit=100")]);
      return S.R = { party, units, invs };
    }
    const partyName = id => { const p = ((S.R && S.R.party.list) || []).find(x => x.contact_id === id); return p ? invKn(p) : "#" + id; };
    const invNo = id => { const i = ((S.R && S.R.invs.list) || []).find(x => x.id === id); return i && i.nomor ? i.nomor : "#" + id; };
    const unitName = id => { const u = ((S.R && S.R.units.list) || []).find(x => x.id === id); return u ? (u.kode || u.nama) : ""; };

    /* ---------- daftar ---------- */
    async function loadList(more) {
      S.loading = true; S.err = null;
      try {
        const qs = new URLSearchParams(); qs.set("limit", "50");
        if (S.q) qs.set("q", S.q); if (S.status) qs.set("status", S.status); if (S.dari) qs.set("dari", S.dari); if (S.sampai) qs.set("sampai", S.sampai);
        if (more && S.next) qs.set("before_id", S.next);
        const [r] = await Promise.all([API.get(cfg.path + "?" + qs), refs()]);
        if (!alive()) return;
        S.rows = more ? S.rows.concat(r.data) : r.data; S.next = r.next_before_id || null;
      } catch (e) { if (!alive()) return; S.err = e.message || "Gagal memuat data."; }
      S.loading = false; drawList();
    }

    function drawList() {
      if (!alive() || S.view !== "list") return;
      pg.innerHTML = head(f, m, can_("create") ? `<button class="btn p" id="ad">+ ${esc(cfg.baru)}</button>` : "") + `<div class="card tw"><div class="fl">
        <select id="fs" aria-label="Status"><option value="">Semua status</option>${Object.keys(STATUS).map(k => `<option value="${k}" ${S.status === k ? "selected" : ""}>${esc(STATUS[k][0])}</option>`).join("")}</select>
        <input id="fq" placeholder="Cari nomor…" value="${esc(S.q)}" style="flex:1;min-width:140px"><input id="fd" type="date" value="${esc(S.dari)}" aria-label="Dari"><input id="fe" type="date" value="${esc(S.sampai)}" aria-label="Sampai"></div>
        ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}
        <table><thead><tr><th>Nomor</th><th>Tanggal</th><th>${esc(cfg.pihak)}</th><th>Faktur asal</th><th class="num">Total</th><th>Status</th></tr></thead><tbody>
        ${S.rows.map(d => `<tr class="row" data-id="${d.id}" tabindex="0"><td><b>${esc(d.nomor || "(Draft)")}</b></td><td>${esc(d.tanggal)}</td><td>${esc(partyName(d.contact_id))}</td><td>${esc(invNo(d[cfg.fakturKey]))}</td><td class="num">${rp(+d.total)}</td><td>${invBadge(d)}</td></tr>`).join("")}</tbody></table>
        ${!S.rows.length && !S.loading && !S.err ? `<div class="empty">Belum ada ${esc(cfg.noun)}${S.q || S.status || S.dari || S.sampai ? " yang cocok" : ""}.</div>` : ""}${S.loading ? `<div class="empty">Memuat…</div>` : ""}
        <div class="ft"><span>${S.rows.length} ${esc(cfg.noun)}</span>${S.next ? `<a class="lk" id="more">Muat lainnya</a>` : "<span></span>"}</div></div>`;
      const ad = $("#ad"); if (ad) ad.onclick = () => openNew();
      pg.querySelectorAll(".row").forEach(tr => { const o = () => openDoc(+tr.dataset.id); tr.onclick = o; tr.onkeydown = e => { if (e.key === "Enter") o(); }; });
      const re = () => loadList(false);
      $("#fs").onchange = e => { S.status = e.target.value; re(); }; $("#fd").onchange = e => { S.dari = e.target.value; re(); }; $("#fe").onchange = e => { S.sampai = e.target.value; re(); };
      $("#fq").oninput = e => { S.q = e.target.value; clearTimeout(retScreen.t); retScreen.t = setTimeout(() => re().then(() => { const q = $("#fq"); if (q) { q.focus(); q.setSelectionRange(S.q.length, S.q.length); } }), 300); };
      const rt = $("#rt"); if (rt) rt.onclick = re; const mo = $("#more"); if (mo) mo.onclick = () => loadList(true);
    }

    /* ---------- buka / baru ---------- */
    const blank = () => ({ id: null, version: null, status: "draft", nomor: null, tanggal: invToday(), invoice_id: "", contact_id: "", jenis_koreksi: "kurangi_piutang", alasan: "", memo: "", alasan_void: null, totals: null, lines: [] });

    async function loadInvoices(q) {
      const qs = new URLSearchParams({ status: "posted", limit: "100" }); if (q) qs.set("q", q);
      const r = await invRef(cfg.invPath + "?" + qs); S.invOpts = r.list;
    }
    async function openNew() {
      await refs(); await loadInvoices(""); if (!alive()) return;
      S.view = "form"; S.F = blank(); S.RL = null; S.Q = {}; S.inv = null; S.invQ = ""; S.dirty = false; drawForm();
    }
    async function openDoc(id) {
      try {
        const [r] = await Promise.all([API.get(cfg.path + "/" + id), refs()]);
        if (!alive()) return;
        const d = r.data, s = v => v == null ? "" : String(v);
        const F = Object.assign(blank(), { id: d.id, version: d.version, status: d.status, nomor: d.nomor, tanggal: d.tanggal, invoice_id: s(d[cfg.fakturKey]), contact_id: s(d.contact_id),
          jenis_koreksi: d.jenis_koreksi || "kurangi_piutang", alasan: s(d.alasan), memo: s(d.memo), alasan_void: d.alasan_void, journal_id: d.journal_id,
          totals: { subtotal: d.subtotal, diskon: d.diskon, dpp: d.dpp, total_pajak: d.total_pajak, total: d.total }, lines: d.lines || [] });
        S.F = F; S.dirty = false; S.RL = null; S.Q = {}; S.inv = null; S.warnRL = null;
        try { S.inv = (await API.get(cfg.invPath + "/" + F.invoice_id, { silent: true })).data; } catch (e) { /* faktur asal tidak terbaca: nomor jatuh ke #id */ }
        if (F.status === "draft") {
          try {
            S.RL = (await API.get(cfg.invPath + "/" + F.invoice_id + "/returnable-lines")).data;
            F.lines.forEach(l => { S.Q[l.source_line_id] = String(+l.qty); });
          } catch (e) { S.warnRL = e.first ? e.first() : e.message; }
        }
        if (!alive()) return;
        S.view = "form"; drawForm();
      } catch (e) { toast(e.message); }
    }

    async function pickInvoice(id) {
      S.F.invoice_id = id; S.RL = null; S.Q = {}; S.dirty = true; S.warnRL = null;
      if (id) {
        try {
          S.RL = (await API.get(cfg.invPath + "/" + id + "/returnable-lines")).data;
          S.F.contact_id = String(S.RL.faktur.contact_id);
        } catch (e) { S.warnRL = e.first ? e.first() : e.message; }
      }
      if (alive()) drawForm();
    }

    /* ---------- form ---------- */
    const invLabel = i => `${i.nomor || "#" + i.id} - ${partyName(i.contact_id)} (sisa ${rp(+i.sisa_tagihan)})`;
    const invOptions = () => {
      const l = S.invOpts.slice(), cur_ = S.F.invoice_id;
      if (cur_ && !l.some(i => String(i.id) === String(cur_)) && S.RL) l.unshift({ id: S.RL.faktur.id, nomor: S.RL.faktur.nomor, contact_id: S.RL.faktur.contact_id, sisa_tagihan: S.RL.faktur.sisa_tagihan });
      return `<option value="">- pilih faktur -</option>` + l.map(i => `<option value="${esc(i.id)}" ${String(i.id) === String(cur_) ? "selected" : ""}>${esc(invLabel(i))}</option>`).join("");
    };
    const estimate = () => !S.RL ? 0 : S.RL.lines.reduce((a, l) => a + (parseFloat(invNum(S.Q[l.source_line_id])) || 0) * (+l.harga) * (1 - (+l.diskon_persen || 0) / 100), 0);

    function drawForm() {
      if (!alive()) return;
      const F = S.F, R = S.R, isNew = !F.id, ro = F.status !== "draft" || (F.id ? !can_("update") : !can_("create")), d = ro ? "disabled" : "", T = F.totals;
      const fk = S.inv || (S.RL && S.RL.faktur), title = F.id ? (F.nomor || "Draft") : "Baru";
      const posted = F.status === "posted";
      pg.innerHTML = head(f, m, `<button class="btn" id="bk">Kembali</button> ${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${F.status === "draft" && F.id && can_("post") ? `<button class="btn p" id="po">Posting</button> ` : ""}${!ro && !F.id && can_("post") && can_("create") ? `<button class="btn p" id="po">Simpan &amp; posting</button> ` : ""}${posted && can_("void") ? `<button class="btn d" id="vd">Void</button> ` : ""}${F.status === "draft" && F.id && can_("delete") ? `<button class="btn d" id="dl">Hapus draft</button>` : ""}`) +
        `<div class="card"><h3 style="margin:0 0 10px">${esc(cfg.noun.charAt(0).toUpperCase() + cfg.noun.slice(1))} ${esc(title)} ${F.id ? invBadge(F) : ""}</h3>
        ${F.status === "pending_approval" ? `<div class="warn">Diajukan dan menunggu persetujuan. Dokumen tidak bisa diubah sampai diputuskan.</div>` : ""}
        ${F.status === "void" && F.alasan_void ? `<div class="warn e">Dibatalkan: ${esc(F.alasan_void)}</div>` : ""}
        ${posted ? `<div class="warn i">Retur sudah diposting dan tidak bisa diubah. Untuk membatalkan, gunakan Void.</div>` : ""}
        ${S.warnRL ? `<div class="warn e">${esc(S.warnRL)}</div>` : ""}
        <div id="me"></div>
        <div class="gh" style="margin-top:10px">
        <label style="grid-column:1/-1"><span>Faktur asal *</span>${isNew && !ro ? `<input id="fsr" placeholder="Cari nomor faktur…" value="${esc(S.invQ)}" style="margin-bottom:4px"><select id="fk" data-f="invoice_id">${invOptions()}</select>`
          : `<input value="${esc(fk && fk.nomor ? fk.nomor : "#" + F.invoice_id)} - ${esc(partyName(+F.contact_id))}" disabled>`}</label>
        <label><span>${esc(cfg.pihak)}</span><input value="${F.contact_id ? esc(partyName(+F.contact_id)) : "-"}" disabled></label>
        <label><span>Tanggal retur *</span><input type="date" data-f="tanggal" value="${esc(F.tanggal)}" ${d}></label>
        ${cfg.jenis ? `<label><span>Pengaruh ke piutang *</span><select data-f="jenis_koreksi" ${d}>${Object.keys(JENIS).map(k => `<option value="${k}" ${F.jenis_koreksi === k ? "selected" : ""}>${JENIS[k]}</option>`).join("")}</select></label>` : ""}
        <label style="grid-column:1/-1"><span>Alasan retur *</span><input data-f="alasan" value="${esc(F.alasan)}" maxlength="500" ${d}></label>
        <label style="grid-column:1/-1"><span>Memo</span><input data-f="memo" value="${esc(F.memo)}" maxlength="500" ${d}></label></div>
        ${fk && (F.status === "draft" || isNew) ? `<div class="warn i">Sisa tagihan faktur saat ini ${rp(+fk.sisa_tagihan)}. ${cfg.jenis ? "Bila faktur sudah dibayar, kelebihan retur otomatis menjadi kredit pelanggan." : "Total retur tidak boleh melebihi sisa tagihan; faktur yang sudah dibayar harus di-void pembayarannya dulu."}</div>` : ""}
        ${[["Pihak", R.party], ["Satuan", R.units]].filter(x => !x[1].ok).map(x => `<div class="warn">Daftar ${x[0]} tidak bisa dimuat (tanpa hak lihat); namanya tampil sebagai nomor.</div>`).join("")}</div>
        <div class="card"><h3 style="margin:0 0 8px">Barang yang diretur</h3>${F.status === "draft" ? draftLines(ro) : docLines(F)}
        <div style="max-width:340px;margin-left:auto;margin-top:12px">${F.status !== "draft" || (T && !S.dirty)
          ? totalsBox(T) : `<div style="display:flex;justify-content:space-between"><span>Perkiraan subtotal</span><b class="num" id="est">${rp(estimate())}</b></div><div class="warn i">Pajak, diskon header, dan total resmi dihitung server saat disimpan.</div>`}</div></div>`;
      bindForm();
    }

    const totalsBox = T => !T ? "" : [["Subtotal", T.subtotal], ["Diskon", T.diskon], ["DPP", T.dpp], ["Pajak", T.total_pajak]].map(x => `<div style="display:flex;justify-content:space-between"><span>${x[0]}</span><span class="num">${rp(+x[1])}</span></div>`).join("") +
      `<div style="display:flex;justify-content:space-between;border-top:1px solid var(--ln);margin-top:6px;padding-top:6px;font-size:17px"><b>Total retur</b><b class="num">${rp(+T.total)}</b></div>`;

    function draftLines(ro) {
      if (!S.RL) return `<div class="empty">Pilih faktur asal untuk menampilkan barang yang bisa diretur.</div>`;
      return `<div class="tw"><table class="ln"><thead><tr><th>Barang/Jasa</th><th class="num">Qty faktur</th><th class="num">Bisa diretur</th><th>Satuan</th><th class="num">Harga</th><th class="num">Disk %</th><th>Qty retur</th></tr></thead><tbody>
        ${S.RL.lines.map(l => { const max = +l.qty_bisa_diretur; return `<tr${max <= 0 ? ' style="opacity:.55"' : ""}><td>${esc(l.deskripsi || (l.item_id ? "Barang #" + l.item_id : "Akun #" + l.account_id))}</td><td class="num">${retQ(l.qty_faktur)}</td><td class="num">${retQ(max)}</td><td>${esc(unitName(l.unit_id))}</td><td class="num">${rp(+l.harga)}</td><td class="num">${+l.diskon_persen ? retQ(l.diskon_persen) : ""}</td>
          <td>${max > 0 ? `<input data-q="${l.source_line_id}" type="number" min="0" max="${max}" step="any" value="${esc(S.Q[l.source_line_id] || "")}" style="width:90px" ${ro ? "disabled" : ""}>` : `<small style="color:var(--mut)">sudah diretur penuh</small>`}</td></tr>`; }).join("")}</tbody></table></div>`;
    }
    function docLines(F) {
      return `<div class="tw"><table class="ln"><thead><tr><th>Barang/Jasa</th><th class="num">Qty</th><th>Satuan</th><th class="num">Harga</th><th class="num">Disk %</th><th class="num">Jumlah</th></tr></thead><tbody>
        ${F.lines.map(l => `<tr><td>${esc(l.deskripsi || (l.item_id ? "Barang #" + l.item_id : "Akun #" + l.account_id))}</td><td class="num">${retQ(l.qty)}</td><td>${esc(unitName(l.unit_id))}</td><td class="num">${rp(+l.harga)}</td><td class="num">${+l.diskon_persen ? retQ(l.diskon_persen) : ""}</td><td class="num">${rp(+l.jumlah)}</td></tr>`).join("")}</tbody></table></div>`;
    }

    function bindForm() {
      pg.querySelectorAll("[data-f]").forEach(el => { if (el.id === "fk") return; el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { S.F[el.dataset.f] = el.value; S.dirty = true; clrErr(); }; });
      pg.querySelectorAll("[data-q]").forEach(el => el.oninput = () => { S.Q[el.dataset.q] = el.value; S.dirty = true; clrErr(); const e = $("#est"); if (e) e.textContent = rp(estimate()); });
      const fk = $("#fk"); if (fk) fk.onchange = () => pickInvoice(fk.value);
      const fsr = $("#fsr"); if (fsr) fsr.oninput = () => { S.invQ = fsr.value; clearTimeout(retScreen.t2); retScreen.t2 = setTimeout(async () => { await loadInvoices(S.invQ.trim()); if (alive() && $("#fk")) $("#fk").innerHTML = invOptions(); }, 300); };
      $("#bk").onclick = () => { S.view = "list"; S.dirty = false; loadList(false); };
      const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
      const po = $("#po"); if (po) po.onclick = () => save(true);
      const vd = $("#vd"); if (vd) vd.onclick = askVoid;
      const dl = $("#dl"); if (dl) dl.onclick = askDelete;
    }

    const clrErr = () => { const el = $("#me"); if (el) el.innerHTML = ""; };
    const showErr = e => { const el = $("#me"); const msg = e.first ? e.first() : e.message; el ? el.innerHTML = `<div class="warn e">${esc(msg)}</div>` : toast(msg); };

    function payload() {
      const F = S.F, o = { [cfg.fakturKey]: invInt(F.invoice_id), tanggal: F.tanggal, alasan: F.alasan.trim(), memo: F.memo.trim() ? F.memo.trim() : null,
        lines: S.RL.lines.filter(l => parseFloat(invNum(S.Q[l.source_line_id])) > 0).map(l => ({ line_no: l.line_no, qty: invNum(S.Q[l.source_line_id]) })) };
      if (cfg.jenis) o.jenis_koreksi = F.jenis_koreksi;
      if (F.id) o.version = F.version;
      return o;
    }

    async function save(thenPost) {
      if (S.busy) return; const F = S.F;
      if (!F.invoice_id || !S.RL) return showErr(new Error("Faktur asal wajib dipilih."));
      if (!F.alasan.trim()) return showErr(new Error("Alasan retur wajib diisi."));
      let any = false;
      for (const l of S.RL.lines) {
        const q = parseFloat(invNum(S.Q[l.source_line_id]));
        if (!(q > 0)) continue; any = true;
        if (q > +l.qty_bisa_diretur) return showErr(new Error(`Qty retur "${l.deskripsi || "baris " + l.line_no}" melebihi sisa yang bisa diretur (${retQ(l.qty_bisa_diretur)}).`));
      }
      if (!any) return showErr(new Error("Isi qty retur minimal pada satu baris."));
      S.busy = true; let saved = false;
      try {
        const body = payload(), r = F.id ? await API.put(cfg.path + "/" + F.id, body) : await API.post(cfg.path, body);
        const id = r.data.id; saved = true; S.dirty = false;
        if (thenPost) {
          const p = await API.post("/documents/" + cfg.docType + "/" + id + "/post");
          toast(p.data.status === "pending_approval" ? "Diajukan untuk persetujuan" : "Diposting sebagai " + (p.data.nomor || ""));
        } else toast("Draft tersimpan");
        S.busy = false; return openDoc(id);
      } catch (e) {
        S.busy = false;
        if (saved && S.F.id == null) { /* draft baru sudah tersimpan tetapi posting gagal: buka drafnya agar tombol Posting tersedia, lalu tampilkan galat */
          try { const list = await API.get(cfg.path + "?limit=1"); if (list.data[0]) { await openDoc(list.data[0].id); } } catch (e2) { /* biarkan */ }
        }
        showErr(e);
      }
    }

    function askVoid() {
      const F = S.F;
      dlg(`<h3>Batalkan ${esc(F.nomor)}?</h3><p style="color:var(--mut);margin:0 0 8px">${esc(cfg.voidInfo)} Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok" disabled>Void</button></div>`);
      $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
      $("#ok").onclick = async () => {
        $("#ok").disabled = true;
        try {
          const r = await API.post("/documents/" + cfg.docType + "/" + F.id + "/void", { alasan: $("#rs").value.trim() });
          cl(); toast(r.data.status === "pending_approval" ? "Pembatalan diajukan untuk persetujuan" : "Dibatalkan, jurnal pembalik dibuat"); openDoc(F.id);
        } catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : e.message)}</div>`; }
      };
    }
    function askDelete() {
      const F = S.F;
      dlg(`<h3>Hapus draft ini?</h3><p style="color:var(--mut);margin:0 0 8px">Draft yang dihapus tidak bisa dikembalikan.</p><div id="de"></div><div style="text-align:right"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok">Hapus</button></div>`);
      $("#x").onclick = cl;
      $("#ok").onclick = async () => {
        $("#ok").disabled = true;
        try { await API.del(cfg.path + "/" + F.id); cl(); toast("Draft dihapus"); S.view = "list"; S.dirty = false; loadList(false); }
        catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(e.first ? e.first() : e.message)}</div>`; }
      };
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    loadList(false);
  };
}

const RETURNS = {
  retur_penjualan: {
    path: "/sales-returns", invPath: "/sales-invoices", docType: "sales_return", fakturKey: "sales_invoice_id", noun: "retur penjualan", baru: "Retur baru", pihak: "Pelanggan", partyPath: "/customers?limit=100",
    jenis: true, voidInfo: "Jurnal pembalik dibuat, stok keluar lagi, dan sisa tagihan faktur dipulihkan. Void ditolak bila kredit pelanggan dari retur ini sudah terpakai.",
  },
  retur_pembelian: {
    path: "/purchase-returns", invPath: "/purchase-invoices", docType: "purchase_return", fakturKey: "purchase_invoice_id", noun: "retur pembelian", baru: "Retur baru", pihak: "Pemasok", partyPath: "/suppliers?limit=100",
    jenis: false, voidInfo: "Jurnal pembalik dibuat, stok masuk lagi, dan sisa utang faktur dipulihkan.",
  },
};
Object.keys(RETURNS).forEach(slug => { SCREENS[slug] = retScreen(RETURNS[slug]); });
