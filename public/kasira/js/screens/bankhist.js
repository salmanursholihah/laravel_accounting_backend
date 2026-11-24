/* Batch A: Histori Bank (fitur histori_bank, pola laporan P6).
   Backend (dibaca, bukan ditebak): GET /bank-accounts -> { data: { as_of, rekening: [{id, account_id, kode_akun, nama_akun, nama_bank, no_rekening, atas_nama, is_kas, is_aktif, saldo?}], total? } }
   dan GET /reports/bank-history/{id}?dari=&sampai=&cursor=&limit= -> { data: { bank_account, account, dari, sampai, saldo_awal, total_debit, total_kredit,
   saldo_akhir, rows: [{line_id, journal_id, nomor, tanggal, tipe, source_type, source_id, memo, contact_id, debit, kredit, saldo, jenis_dokumen}], next_cursor } }.
   Sudut pandang buku: debit = uang masuk ke rekening, kredit = uang keluar. Semua angka resmi dari server; layar hanya menampilkan.
   Tombol "Histori Akun" membuka akun buku rekening itu (hanya bila boleh melihat Histori Akun). Dimuat setelah report.js (memakai RTOK, RPRESET, rErr,
   rTitle, rAmt, rDash, rInt, rTgl, rBtns, rWire, rDrill, rBulanAwal, invToday, invRef). */

function bankHistScreen() {
  return async function (f, m, j) {
    const tok = ++RTOK.n, alive = () => tok === RTOK.n && cur && cur[0] === m && cur[1] === j;
    const S = { bank: "", dari: rBulanAwal(), sampai: invToday(), B: null, D: null, rows: [], loading: false, err: null, seq: 0 };
    bankHistScreen.last = S;   // dipakai pengujian
    const bankLabel = b => (b.nama_bank || b.nama_akun || "Rekening #" + b.id) + (b.no_rekening ? " · " + b.no_rekening : "") + (b.is_aktif === false ? " (nonaktif)" : "");

    function shell() {
      const B = S.B, opts = B.list.map(b => `<option value="${b.id}" ${String(b.id) === String(S.bank) ? "selected" : ""}>${esc(bankLabel(b))}${b.saldo != null ? " — " + esc(rAmt(b.saldo)) : ""}</option>`).join("");
      pg.innerHTML = head(f, m, "") + rBtns(f.slug) + `<div class="card noprint"><div class="fl rf">
        <label style="flex:1;min-width:220px"><span>Rekening</span><select id="fb"><option value="">Pilih rekening…</option>${opts}</select></label>
        <label><span>Dari tanggal</span><input id="fd" type="date" value="${esc(S.dari)}"></label><label><span>Sampai tanggal</span><input id="fs" type="date" value="${esc(S.sampai)}"></label></div>
        ${!B.ok ? `<div class="warn e">Daftar rekening tidak bisa dimuat. ${esc(B.err || "")}</div>` : !B.list.length ? `<div class="warn">Belum ada rekening kas/bank. Tambahkan di Rekening Kas &amp; Bank lebih dulu.</div>` : ""}</div><div id="rb"></div>`;
      const on = (id, fn) => { $(id).onchange = e => { fn(e.target); load(); }; };
      on("#fb", e => { S.bank = e.value; }); on("#fd", e => { S.dari = e.value; }); on("#fs", e => { S.sampai = e.value; });
      rWire(pg, "histori_bank", csv);
      drawBody();
    }

    async function load(more) {
      const seq = ++S.seq; S.err = null;
      if (!S.bank || !S.dari || !S.sampai) { S.D = null; S.rows = []; S.loading = false; drawBody(); return; }
      if (S.sampai < S.dari) { S.D = null; S.rows = []; S.loading = false; S.err = "Tanggal akhir tidak boleh lebih awal dari tanggal awal."; drawBody(); return; }
      if (!more) { S.D = null; S.rows = []; }
      S.loading = true; drawBody();
      try {
        const qs = `dari=${S.dari}&sampai=${S.sampai}&limit=100${more && S.D && S.D.next_cursor ? "&cursor=" + encodeURIComponent(S.D.next_cursor) : ""}`;
        const r = await API.get("/reports/bank-history/" + encodeURIComponent(S.bank) + "?" + qs);
        if (!alive() || seq !== S.seq) return;
        S.D = r.data; S.rows = more ? S.rows.concat(r.data.rows) : r.data.rows;
      } catch (e) {
        if (!alive() || seq !== S.seq) return;
        if (!more) { S.D = null; S.rows = []; }
        S.err = e.status === 404 ? "Rekening tidak ditemukan di perusahaan ini." : (e.first ? e.first() : (e.message || "Gagal memuat histori."));
      }
      S.loading = false; drawBody();
    }

    function drawBody() {
      const el = $("#rb"); if (!el || !alive()) return;
      if (S.loading && !S.rows.length) { el.innerHTML = `<div class="card"><div class="empty">Memuat…</div></div>`; return; }
      if (S.err) { el.innerHTML = rErr(S, "rt"); $("#rt").onclick = () => load(); return; }
      if (!S.D) { el.innerHTML = `<div class="card"><div class="empty">Pilih rekening dan rentang tanggal untuk melihat mutasi.</div></div>`; return; }
      const D = S.D, bk = D.bank_account || {};
      el.innerHTML = `<div class="card">${rTitle("Histori Bank: " + bankLabel(bk), rTgl(D.dari) + " s.d. " + rTgl(D.sampai))}
        <div class="rsum"><div><span>Saldo awal</span><b class="num">${rAmt(D.saldo_awal)}</b></div><div><span>Total masuk</span><b class="num">${rAmt(D.total_debit)}</b></div><div><span>Total keluar</span><b class="num">${rAmt(D.total_kredit)}</b></div><div><span>Saldo akhir</span><b class="num">${rAmt(D.saldo_akhir)}</b></div></div>
        <div class="tw" style="margin-top:10px"><table class="rtb"><thead><tr><th>Tanggal</th><th>Nomor</th><th>Jenis dokumen</th><th>Memo</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Saldo</th></tr></thead><tbody>
        <tr class="sub"><td colspan="6">Saldo awal</td><td class="num">${rAmt(D.saldo_awal)}</td></tr>
        ${S.rows.map(r => `<tr><td>${esc(rTgl(r.tanggal))}</td><td>${esc(r.nomor || "-")}</td><td>${esc(r.jenis_dokumen || "")}</td><td>${esc(r.memo || "")}</td><td class="num">${rDash(r.debit)}</td><td class="num">${rDash(r.kredit)}</td><td class="num">${rAmt(r.saldo)}</td></tr>`).join("")}
        <tr class="tt"><td colspan="4">Total mutasi</td><td class="num">${rAmt(D.total_debit)}</td><td class="num">${rAmt(D.total_kredit)}</td><td class="num">${rAmt(D.saldo_akhir)}</td></tr></tbody></table></div>
        ${!S.rows.length ? `<div class="empty">Tidak ada mutasi pada rentang ini.</div>` : ""}
        <div class="ft"><span>${S.rows.length} baris mutasi${D.next_cursor ? "" : " (semua)"} · dari semua dokumen yang menyentuh rekening ini</span>${D.next_cursor ? `<a class="lk noprint" id="more">${S.loading ? "Memuat…" : "Muat lainnya"}</a>` : "<span></span>"}</div>
        ${can("histori_akun") && findFeature("histori_akun") && bk.account_id ? `<p class="noprint" style="margin:8px 0 0"><a class="lk" id="ha">Lihat akun buku rekening ini di Histori Akun</a></p>` : ""}</div>`;
      const mo = $("#more"); if (mo) mo.onclick = () => { if (!S.loading) load(true); };
      const ha = $("#ha"); if (ha) ha.onclick = () => rDrill(bk.account_id, D.dari, D.sampai);
    }

    function csv() {
      if (!S.D || S.err) return null;
      const D = S.D;
      return [["Tanggal", "Nomor", "Jenis dokumen", "Memo", "Masuk", "Keluar", "Saldo"], ["", "", "", "Saldo awal", "", "", rInt(D.saldo_awal)]]
        .concat(S.rows.map(r => [r.tanggal, r.nomor || "", r.jenis_dokumen || "", r.memo || "", rInt(r.debit), rInt(r.kredit), rInt(r.saldo)]),
          [["", "", "", "Total mutasi", rInt(D.total_debit), rInt(D.total_kredit), rInt(D.saldo_akhir)]]);
    }

    pg.innerHTML = head(f, m, "") + `<div class="card"><div class="empty">Memuat…</div></div>`;
    try {
      const r = await API.get("/bank-accounts", { silent: true });   // data.rekening (bukan array di data), seperti cash.js dan bank.js
      if (!alive()) return;
      S.B = { ok: true, err: "", list: (r.data && r.data.rekening) || [] };
    } catch (e) { if (!alive()) return; S.B = { ok: false, err: e.first ? e.first() : (e.message || ""), list: [] }; }
    shell();
  };
}
SCREENS["histori_bank"] = bankHistScreen();
