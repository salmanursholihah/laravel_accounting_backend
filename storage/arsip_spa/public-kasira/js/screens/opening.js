/* Langkah 4o-2: Saldo Awal (#/saldo_awal). Bukan fitur katalog; dibuka dari tombol "Saldo awal" di Jurnal Umum. Izin memakai fitur jurnal_umum (view/create/post/void), sama dengan server.
   Kontak diambil dari /customers dan /suppliers (contact_id), karena tidak ada endpoint /contacts.
   Akun: GET/PUT /opening-balances (rows: account_id, contact_id, jumlah; PUT mengganti seluruh baris draf; jumlah positif = sesuai saldo normal akun, negatif = berlawanan; nol dilewati).
   Stok: GET/PUT /opening-stock (rows: item_id, warehouse_id, qty, harga_satuan). Nilai stok masuk ke akun persediaan otomatis, jadi akun itu tidak boleh diisi manual.
   Posting: POST /opening-balances/post (satu jurnal, wajib seimbang; akun piutang/utang wajib kontak). Void: POST /opening-balances/void {alasan}. Setelah posting, baris tidak bisa diubah.
   Dimuat setelah payment.js (memakai invRef, payInt, rp, u4, f4, esc, dlg, cl, toast, can). */
const OPN_TOK = { n: 0 };
const opnAmt = s => /^-?\d{1,15}(\.\d{1,4})?$/.test(String(s).trim());
const opnQty = s => /^\d{1,14}(\.\d{1,4})?$/.test(String(s).trim());
const opnPrice = s => /^\d{1,15}(\.\d{1,4})?$/.test(String(s).trim());
const opnS = v => v == null ? "" : String(v);
const opnFmt = v => opnS(v).replace(/(\.\d*?)0+$/, "$1").replace(/\.$/, "") || "0";

function openOpening(fromHash) {
  const tok = ++OPN_TOK.n, alive = () => tok === OPN_TOK.n && cur && cur[0] === -1;
  cur = [-1, -1]; rail(-1); closeF();
  if (!fromHash && location.hash !== "#/saldo_awal") history.pushState(null, "", "#/saldo_awal");
  const S = { tab: "akun", status: "draft", nomor: null, accRows: [], stkRows: [], R: null, loading: true, err: null, busy: false, dirty: false };
  openOpening.last = S;  // dipakai pengujian
  const cV = a => can("jurnal_umum", a), errMsg = e => e.first ? e.first() : (e.message || "Terjadi kesalahan.");
  const top = btns => `<div class="hd"><div><div class="crumb"><a class="lk" id="jb">Jurnal Umum</a> / Saldo awal</div><h1>Saldo Awal</h1></div><div>${btns || ""}</div></div>`;
  if (!cV("view")) { pg.innerHTML = top("") + `<div class="card"><span class="bd er">Tidak ada akses</span><p>Peran ${esc(APP.company.role)} tidak boleh melihat saldo awal.</p></div>`; $("#jb").onclick = () => { const h = findFeature("jurnal_umum"); if (h) show(h[0], h[1]); }; return; }

  async function load() {
    S.loading = true; S.err = null; draw();
    try {
      const [a, s] = await Promise.all([API.get("/opening-balances"), API.get("/opening-stock").catch(() => ({ data: { rows: [] } }))]);
      const R = S.R || (S.R = await (async () => { const [acc, cus, sup, items, wh] = await Promise.all([invRef("/accounts?postable=1"), invRef("/customers?limit=100"), invRef("/suppliers?limit=100"), invRef("/items?limit=100&is_aktif=1&tipe=barang"), invRef("/warehouses?limit=100")]); const kn_ = (x, t) => ({ id: x.contact_id, nama: (x.kode ? x.kode + " - " : "") + x.nama + " (" + t + ")" }); const con = { ok: cus.ok || sup.ok, list: cus.list.map(x => kn_(x, "Pelanggan")).concat(sup.list.map(x => kn_(x, "Pemasok"))) }; return { acc, con, items, wh }; })());
      if (!alive()) return;
      S.status = a.data.status; S.nomor = a.data.nomor;
      S.accRows = (a.data.rows || []).map(r => ({ account_id: opnS(r.account_id), contact_id: opnS(r.contact_id), jumlah: opnFmt(r.jumlah) }));
      S.stkRows = ((s.data && s.data.rows) || []).map(r => ({ item_id: opnS(r.item_id), warehouse_id: opnS(r.warehouse_id), qty: opnFmt(r.qty), harga_satuan: opnFmt(r.harga_satuan) }));
      S.dirty = false;
    } catch (e) { if (!alive()) return; S.err = errMsg(e); }
    S.loading = false; draw();
  }

  const opt = (list, val, lb) => {
    const l = list.map(x => [x.id, lb(x)]);
    if (val !== "" && val != null && !l.some(([k]) => String(k) === String(val))) l.unshift([val, "(#" + val + ")"]);
    return `<option value="">-</option>` + l.map(([k, n]) => `<option value="${esc(k)}" ${String(k) === String(val) ? "selected" : ""}>${esc(n)}</option>`).join("");
  };
  const accLb = a => (a.kode ? a.kode + " " : "") + a.nama;

  function draw() {
    if (!alive()) return;
    const posted = S.status === "posted", ro = posted || !cV("create"), d = ro ? "disabled" : "", R = S.R;
    pg.innerHTML = top(`${!ro ? `<button class="btn" id="sv">Simpan draft</button> ` : ""}${!posted && cV("post") ? `<button class="btn p" id="po">Posting</button> ` : ""}${posted && cV("void") ? `<button class="btn d" id="vd">Void</button>` : ""}`) +
      `<div class="card"><h3 style="margin:0 0 8px">Saldo awal ${posted ? `<span class="bd ok">Diposting${S.nomor ? " · " + esc(S.nomor) : ""}</span>` : `<span class="bd gr">Draft</span>`}</h3>
      ${posted ? `<div class="warn i">Saldo awal sudah diposting. Untuk mengubahnya, Void dulu lalu isi ulang.</div>` : `<div class="warn i">Jumlah positif mengikuti saldo normal akun (mis. kas di debit); negatif berlawanan. Tulis angka tanpa pemisah ribuan. Total harus seimbang saat posting. Akun piutang/utang wajib memilih kontak. Nilai stok masuk ke akun persediaan otomatis, jangan isi akun itu manual.</div>`}
      ${S.err ? `<div class="warn e">${esc(S.err)} <a class="lk" id="rt">Coba lagi</a></div>` : ""}<div id="me"></div>
      <p style="margin:8px 0"><button class="btn ${S.tab === "akun" ? "p" : ""}" data-tab="akun">Akun (${S.accRows.length})</button> <button class="btn ${S.tab === "stok" ? "p" : ""}" data-tab="stok">Stok (${S.stkRows.length})</button></p>
      ${S.loading ? `<div class="empty">Memuat…</div>` : S.tab === "akun" ? accHtml(d, R) : stkHtml(d, R)}</div>`;
    bind();
  }
  function accHtml(d, R) {
    return `<div class="tw"><table class="ln"><thead><tr><th>Akun *</th><th>Kontak</th><th class="num">Jumlah *</th><th></th></tr></thead><tbody>
      ${S.accRows.map((r, i) => `<tr><td><select data-a="${i}:account_id" ${d || (R.acc.ok ? "" : "disabled")}>${opt(R.acc.list, r.account_id, accLb)}</select></td>
      <td><select data-a="${i}:contact_id" ${d || (R.con.ok ? "" : "disabled")}>${opt(R.con.list, r.contact_id, c => c.nama)}</select></td>
      <td><input data-a="${i}:jumlah" inputmode="decimal" value="${esc(r.jumlah)}" style="width:150px;text-align:right" ${d}></td>
      <td>${d ? "" : `<button class="btn" data-rma="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`).join("")}</tbody></table></div>
      ${!S.accRows.length ? `<div class="empty">Belum ada saldo awal akun.</div>` : ""}${d ? "" : `<p style="margin:10px 0 0"><button class="btn" id="aa">+ Tambah baris</button></p>`}`;
  }
  function stkHtml(d, R) {
    const tot = S.stkRows.reduce((a, r) => a + (opnQty(r.qty) && opnPrice(r.harga_satuan) ? u4(r.qty) * u4(r.harga_satuan) / 1e4 : 0), 0);
    return `<div class="tw"><table class="ln"><thead><tr><th>Barang *</th><th>Gudang *</th><th class="num">Qty *</th><th class="num">Harga satuan *</th><th class="num">Nilai</th><th></th></tr></thead><tbody>
      ${S.stkRows.map((r, i) => `<tr><td><select data-s="${i}:item_id" ${d || (R.items.ok ? "" : "disabled")}>${opt(R.items.list, r.item_id, x => (x.kode ? x.kode + " " : "") + x.nama)}</select></td>
      <td><select data-s="${i}:warehouse_id" ${d || (R.wh.ok ? "" : "disabled")}>${opt(R.wh.list, r.warehouse_id, w => (w.kode ? w.kode + " " : "") + w.nama)}</select></td>
      <td><input data-s="${i}:qty" inputmode="decimal" value="${esc(r.qty)}" style="width:110px;text-align:right" ${d}></td>
      <td><input data-s="${i}:harga_satuan" inputmode="decimal" value="${esc(r.harga_satuan)}" style="width:130px;text-align:right" ${d}></td>
      <td class="num" id="sn${i}">${opnQty(r.qty) && opnPrice(r.harga_satuan) ? rp(u4(r.qty) * u4(r.harga_satuan) / 1e8) : ""}</td>
      <td>${d ? "" : `<button class="btn" data-rms="${i}" aria-label="Hapus baris">✕</button>`}</td></tr>`).join("")}${S.stkRows.length ? `<tr><td colspan="4"><b>Total nilai stok</b></td><td class="num"><b>${rp(tot / 1e4)}</b></td><td></td></tr>` : ""}</tbody></table></div>
      ${!S.stkRows.length ? `<div class="empty">Belum ada saldo awal stok.</div>` : ""}${d ? "" : `<p style="margin:10px 0 0"><button class="btn" id="as">+ Tambah baris</button></p>`}`;
  }

  function bind() {
    $("#jb").onclick = () => { const h = findFeature("jurnal_umum"); if (h) show(h[0], h[1]); };
    pg.querySelectorAll("[data-tab]").forEach(b => b.onclick = () => { S.tab = b.dataset.tab; draw(); });
    pg.querySelectorAll("[data-a]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => { const [i, k] = el.dataset.a.split(":"); S.accRows[+i][k] = el.value; S.dirty = true; });
    pg.querySelectorAll("[data-s]").forEach(el => el[el.tagName === "SELECT" ? "onchange" : "oninput"] = () => {
      const [i, k] = el.dataset.s.split(":"), r = S.stkRows[+i]; r[k] = el.value; S.dirty = true;
      const n = $("#sn" + i); if (n) n.textContent = opnQty(r.qty) && opnPrice(r.harga_satuan) ? rp(u4(r.qty) * u4(r.harga_satuan) / 1e8) : "";
    });
    pg.querySelectorAll("[data-rma]").forEach(b => b.onclick = () => { S.accRows.splice(+b.dataset.rma, 1); S.dirty = true; draw(); });
    pg.querySelectorAll("[data-rms]").forEach(b => b.onclick = () => { S.stkRows.splice(+b.dataset.rms, 1); S.dirty = true; draw(); });
    const aa = $("#aa"); if (aa) aa.onclick = () => { S.accRows.push({ account_id: "", contact_id: "", jumlah: "" }); S.dirty = true; draw(); };
    const as = $("#as"); if (as) as.onclick = () => { S.stkRows.push({ item_id: "", warehouse_id: "", qty: "", harga_satuan: "" }); S.dirty = true; draw(); };
    const rt = $("#rt"); if (rt) rt.onclick = load;
    const sv = $("#sv"); if (sv) sv.onclick = () => save(false);
    const po = $("#po"); if (po) po.onclick = () => save(true);
    const vd = $("#vd"); if (vd) vd.onclick = askVoid;
  }
  const showErr = e => { const el = $("#me"); const msg = errMsg(e); el ? el.innerHTML = `<div class="warn e">${esc(msg)}</div>` : toast(msg); };

  function check() {
    for (let i = 0; i < S.accRows.length; i++) {
      const r = S.accRows[i];
      if (!r.account_id) return "Akun baris " + (i + 1) + " wajib dipilih.";
      if (!opnAmt(r.jumlah)) return "Akun baris " + (i + 1) + ": jumlah harus angka tanpa pemisah ribuan, contoh 1500000 atau -250000.";
    }
    for (let i = 0; i < S.stkRows.length; i++) {
      const r = S.stkRows[i];
      if (!r.item_id || !r.warehouse_id) return "Stok baris " + (i + 1) + ": barang dan gudang wajib dipilih.";
      if (!opnQty(r.qty)) return "Stok baris " + (i + 1) + ": qty harus angka tanpa pemisah ribuan (tidak negatif).";
      if (!opnPrice(r.harga_satuan)) return "Stok baris " + (i + 1) + ": harga satuan harus angka tanpa pemisah ribuan.";
    }
    return null;
  }

  async function save(thenPost) {
    if (S.busy) return; const msg = check(); if (msg) return showErr(new Error(msg));
    S.busy = true;
    try {
      if (S.dirty || !thenPost) {
        await API.put("/opening-balances", { rows: S.accRows.map(r => ({ account_id: payInt(r.account_id), contact_id: r.contact_id ? payInt(r.contact_id) : null, jumlah: r.jumlah.trim() })) });
        if (S.stkRows.length || S.dirty) await API.put("/opening-stock", { rows: S.stkRows.map(r => ({ item_id: payInt(r.item_id), warehouse_id: payInt(r.warehouse_id), qty: r.qty.trim(), harga_satuan: r.harga_satuan.trim() })) });
      }
      if (thenPost) { const r = await API.post("/opening-balances/post"); toast("Saldo awal diposting" + (r.data && r.data.nomor ? " sebagai " + r.data.nomor : "")); }
      else toast("Draft tersimpan");
      S.busy = false; await load();
    } catch (e) { S.busy = false; showErr(e); }
  }

  function askVoid() {
    dlg(`<h3>Batalkan saldo awal?</h3><p style="color:var(--mut);margin:0 0 8px">Jurnal pembalik dibuat dan gerakan stok awal dibalik. Alasan wajib diisi.</p><input id="rs" placeholder="Alasan pembatalan" style="width:100%"><div id="de"></div><div style="text-align:right;margin-top:10px"><button class="btn" id="x">Batal</button> <button class="btn d" id="ok" disabled>Void</button></div>`);
    $("#x").onclick = cl; $("#rs").oninput = e => { $("#ok").disabled = !e.target.value.trim(); };
    $("#ok").onclick = async () => {
      $("#ok").disabled = true;
      try { await API.post("/opening-balances/void", { alasan: $("#rs").value.trim() }); cl(); toast("Saldo awal dibatalkan"); load(); }
      catch (e) { $("#ok").disabled = false; $("#de").innerHTML = `<div class="warn e">${esc(errMsg(e))}</div>`; }
    };
  }

  pg.innerHTML = top("") + `<div class="card"><div class="empty">Memuat…</div></div>`;
  $("#jb").onclick = () => { const h = findFeature("jurnal_umum"); if (h) show(h[0], h[1]); };
  load();
}
