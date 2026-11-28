/* Batch A: Histori Bank (slug histori_bank). Dimuat SETELAH report.js (memakai rNum, rAmt, rDash, rTgl, rBulanAwal, rTitle, rErr, rBtns, rWire, invToday).
   Backend (app/Modules/CashBank/History): GET /reports/bank-history/{rekening_id}?dari=&sampai= -> { data: { saldo_awal, saldo_akhir, rows: [ {jenis_dokumen, saldo, ...} ] } }.
   Daftar rekening dan saldo semua rekening: GET /bank-accounts -> { data: { rekening: [...], total } } (tanpa hak, saldo dan total tidak ada; Kasir ditolak 403 di histori).
   Semua angka resmi dari server; layar hanya menampilkan.
   PENTING: nama kolom baris di luar jenis_dokumen dan saldo (yang dipastikan oleh tes PHP) dibaca lewat HB_KEYS di bawah, dengan beberapa nama kandidat.
   Jika BankHistoryService memakai nama lain, cukup ubah satu daftar itu. */
(function () {
  if (typeof rTitle === "undefined") { console.warn("histbank.js: report.js belum dimuat; Histori Bank tidak dipasang."); return; }

  const HB_KEYS = {
    tanggal: ["tanggal"], nomor: ["nomor", "nomor_dokumen"], jenis: ["jenis_dokumen"], memo: ["memo", "keterangan", "uraian"],
    masuk: ["masuk", "debit", "penerimaan"], keluar: ["keluar", "kredit", "pengeluaran"], nominal: ["nominal", "jumlah"], saldo: ["saldo"],
  };
  const pick = (r, ks) => { for (const k of ks) if (r[k] !== undefined && r[k] !== null) return r[k]; return null; };
  /* Masuk/keluar: kolom terpisah bila ada; kalau hanya ada satu angka bertanda, positif = masuk dan negatif = keluar. */
  function inOut(r) {
    const m = pick(r, HB_KEYS.masuk), k = pick(r, HB_KEYS.keluar);
    if (m !== null || k !== null) return [m, k];
    const n = pick(r, HB_KEYS.nominal);
    if (n === null) return [null, null];
    return rNum(n) >= 0 ? [n, null] : [null, String(-rNum(n))];
  }

  const TOK = { n: 0 };
  const errMsg = e => e.status === 403 ? "Anda tidak punya hak melihat histori bank." : e.status === 404 ? "Rekening tidak ditemukan di perusahaan ini." : (e.first ? e.first() : (e.message || "Gagal memuat histori bank."));
  const lbl = b => (b.nama_bank || "Rekening") + (b.no_rekening ? " (" + b.no_rekening + ")" : "") + (b.is_kas ? " · Kas" : "");

  SCREENS["histori_bank"] = async function (f, m, j) {
    const tok = ++TOK.n, alive = () => tok === TOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { bank: "", dari: rBulanAwal(), sampai: invToday(), B: { ok: false, list: [], total: null }, D: null, loading: false, err: null, seq: 0 };
    SCREENS.histori_bank.last = S;   // dipakai pengujian

    function shell() {
      const opts = S.B.list.map(b => `<option value="${b.id}" ${String(b.id) === String(S.bank) ? "selected" : ""}>${esc(lbl(b))}</option>`).join("");
      pg.innerHTML = head(f, m) + rBtns(f.slug) + `<div class="card noprint"><div class="fl rf">
        <label style="flex:1;min-width:220px"><span>Rekening</span><select id="fb" ${S.B.ok ? "" : "disabled"}><option value="">Pilih rekening…</option>${opts}</select></label>
        <label><span>Dari tanggal</span><input id="fd" type="date" value="${esc(S.dari)}"></label><label><span>Sampai tanggal</span><input id="fs" type="date" value="${esc(S.sampai)}"></label></div>
        ${!S.B.ok ? `<div class="warn">Daftar rekening tidak bisa dimuat. Pastikan Anda punya hak melihat rekening bank.</div>` : ""}
        ${S.B.total != null ? `<div class="warn i">Saldo semua rekening bank dan kas: <b>${esc(rAmt(S.B.total))}</b> (per hari ini)</div>` : ""}</div><div id="rb"></div>`;
      const on = (id, fn) => { $(id).onchange = e => { fn(e.target); load(); }; };
      on("#fb", e => { S.bank = e.value; }); on("#fd", e => { S.dari = e.value; }); on("#fs", e => { S.sampai = e.value; });
      rWire(pg, "histori_bank", csv);
      drawBody();
    }

    async function load() {
      const seq = ++S.seq; S.err = null;
      if (!S.bank || !S.dari || !S.sampai) { S.D = null; S.loading = false; drawBody(); return; }
      if (S.sampai < S.dari) { S.D = null; S.loading = false; S.err = "Tanggal akhir tidak boleh lebih awal dari tanggal awal."; drawBody(); return; }
      S.loading = true; S.D = null; drawBody();
      try {
        const r = await API.get("/reports/bank-history/" + encodeURIComponent(S.bank) + "?dari=" + S.dari + "&sampai=" + S.sampai);
        if (!alive() || seq !== S.seq) return;
        S.D = r.data;
      } catch (e) { if (!alive() || seq !== S.seq) return; S.D = null; S.err = errMsg(e); }
      S.loading = false; drawBody();
    }

    function drawBody() {
      const el = $("#rb"); if (!el || !alive()) return;
      if (S.loading) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
      if (S.err) { el.innerHTML = rErr(S, "rt"); $("#rt").onclick = load; return; }
      if (!S.D) { el.innerHTML = `<div class="card"><div class="empty">Pilih rekening dan rentang tanggal untuk melihat mutasi.</div></div>`; return; }
      const D = S.D, rows = D.rows || [], b = S.B.list.find(x => String(x.id) === String(S.bank));
      el.innerHTML = `<div class="card">${rTitle("Histori Bank: " + (b ? lbl(b) : "Rekening #" + S.bank), rTgl(S.dari) + " s.d. " + rTgl(S.sampai))}
        <div class="rsum"><div><span>Saldo awal</span><b class="num">${rAmt(D.saldo_awal)}</b></div><div><span>Saldo akhir</span><b class="num">${rAmt(D.saldo_akhir)}</b></div></div>
        <div class="tw" style="margin-top:10px"><table class="rtb"><thead><tr><th>Tanggal</th><th>Nomor</th><th>Jenis</th><th>Keterangan</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Saldo</th></tr></thead><tbody>
        <tr class="sub"><td colspan="6">Saldo awal</td><td class="num">${rAmt(D.saldo_awal)}</td></tr>
        ${rows.map(r => { const [mk, kl] = inOut(r); return `<tr><td>${esc(rTgl(pick(r, HB_KEYS.tanggal)))}</td><td>${esc(pick(r, HB_KEYS.nomor) || "-")}</td><td>${esc(pick(r, HB_KEYS.jenis) || "")}</td><td>${esc(pick(r, HB_KEYS.memo) || "")}</td><td class="num">${rDash(mk)}</td><td class="num">${rDash(kl)}</td><td class="num">${rAmt(pick(r, HB_KEYS.saldo))}</td></tr>`; }).join("")}
        <tr class="tt"><td colspan="6">Saldo akhir</td><td class="num">${rAmt(D.saldo_akhir)}</td></tr></tbody></table></div>
        ${!rows.length ? `<div class="empty">Tidak ada mutasi pada rentang ini.</div>` : ""}
        <div class="ft"><span>${rows.length} mutasi · gabungan Penerimaan, Pembayaran, dan Transfer Bank yang sudah diposting</span><span>Dalam Rupiah</span></div></div>`;
    }

    function csv() {
      if (!S.D || S.err) return null;
      const D = S.D;
      return [["Tanggal", "Nomor", "Jenis", "Keterangan", "Masuk", "Keluar", "Saldo"], ["", "", "", "Saldo awal", "", "", rInt(D.saldo_awal)]]
        .concat((D.rows || []).map(r => { const [mk, kl] = inOut(r); return [pick(r, HB_KEYS.tanggal) || "", pick(r, HB_KEYS.nomor) || "", pick(r, HB_KEYS.jenis) || "", pick(r, HB_KEYS.memo) || "", mk === null ? "" : rInt(mk), kl === null ? "" : rInt(kl), rInt(pick(r, HB_KEYS.saldo))]; }),
          [["", "", "", "Saldo akhir", "", "", rInt(D.saldo_akhir)]]);
    }

    /* ---------- mulai ---------- */
    pg.innerHTML = head(f, m) + `<div class="card"><div class="empty">Memuat…</div></div>`;
    try {
      const r = await API.get("/bank-accounts", { silent: true });
      if (!alive()) return;
      const d = r.data || {};
      S.B = { ok: true, list: (d.rekening || []).filter(x => x.is_aktif !== false), total: d.total !== undefined ? d.total : null };
    } catch (e) { if (!alive()) return; /* tanpa hak: pilihan rekening tidak tersedia */ }
    shell();
  };
})();
