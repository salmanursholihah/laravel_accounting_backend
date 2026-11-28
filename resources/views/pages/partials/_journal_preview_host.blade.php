{{--
    Tuan rumah Pratinjau Jurnal + info bantu form (Batch 3). Dipasang di form dan halaman show dokumen.
    Parameter:
      $assistUrl  (opsional) URL info bantu (limit kredit, stok/HPP); hanya di form.
      $side       'sales' | 'purchase' (opsional)
      $checkStock true bila qty melebihi stok perlu diberi peringatan (faktur penjualan, pengiriman, retur pembelian)
    Tombol pemicu: <button type="button" data-preview-url="..." data-preview-mode="form|get">.
--}}
@php
    $closed = \Illuminate\Support\Facades\DB::table('accounting_periods')
        ->where('company_id', app(\App\Services\Platform\Tenancy\CurrentCompany::class)->id())
        ->where('status', 'closed')->get(['tanggal_mulai', 'tanggal_selesai'])
        ->map(fn ($p) => [\Carbon\Carbon::parse($p->tanggal_mulai)->toDateString(), \Carbon\Carbon::parse($p->tanggal_selesai)->toDateString()])->all();
@endphp
<div id="jp-panel" class="card" style="margin-top:1rem;display:none" aria-live="polite"></div>
<div id="fa-box" class="card" style="display:none;margin:.75rem 0" aria-live="polite"></div>

@push('styles')
    <style>
        .jp-head { display:flex; gap:.75rem; align-items:baseline; flex-wrap:wrap; }
        .jp-result .tbl tfoot td { font-weight:700; background:#f8fafc; }
        .fa-warn { color:#b45309; } .fa-bad { color:var(--danger, #b91c1c); } .fa-ok { color:#15803d; }
        #fa-box ul { margin:.25rem 0 0 1.1rem; padding:0; }
    </style>
@endpush
@push('scripts')
    <script>
        (function () {
            var cfg = {
                assistUrl: @json($assistUrl ?? null),
                side: @json($side ?? null),
                checkStock: @json((bool) ($checkStock ?? false)),
                closed: @json($closed),
            };
            var panel = document.getElementById('jp-panel');
            var box = document.getElementById('fa-box');
            var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content
                || ((document.querySelector('input[name="_token"]') || {}).value);

            function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
            function num(v) { var n = parseFloat(String(v || '').replace(',', '.')); return isNaN(n) ? 0 : n; }
            function rp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
            function qty(n) { return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 4 }); }

            // ---------------------------------------------------------------- Pratinjau Jurnal
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-preview-url]');
                if (!btn) { return; }
                e.preventDefault();
                var form = btn.closest('form');
                var isForm = btn.getAttribute('data-preview-mode') === 'form' && form;
                panel.style.display = 'block';
                panel.innerHTML = '<p class="hint">Menyusun pratinjau…</p>';
                btn.disabled = true;

                var opts = { headers: { 'Accept': 'application/json, text/html', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf || '' }, credentials: 'same-origin' };
                if (isForm) {
                    var fd = new FormData(form);
                    fd.delete('_method');
                    var draft = btn.getAttribute('data-draft-id');
                    if (draft) { fd.set('draft_id', draft); }
                    opts.method = 'POST';
                    opts.body = fd;
                }
                fetch(btn.getAttribute('data-preview-url'), opts).then(function (res) {
                    if (res.status === 422) {
                        return res.json().then(function (j) {
                            var msgs = [];
                            Object.keys(j.errors || {}).forEach(function (k) { (j.errors[k] || []).forEach(function (m) { msgs.push(m); }); });
                            panel.innerHTML = '<div class="alert alert-err" role="alert"><b>Lengkapi form dulu:</b><ul>' + msgs.map(function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul></div>';
                        });
                    }
                    if (!res.ok) { throw new Error('http ' + res.status); }
                    return res.text().then(function (html) { panel.innerHTML = html; panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); });
                }).catch(function () {
                    panel.innerHTML = '<div class="alert alert-err" role="alert">Pratinjau gagal dimuat. Coba lagi.</div>';
                }).finally(function () { btn.disabled = false; });
            });

            // ---------------------------------------------------------------- info bantu form + periode terkunci
            var form = document.querySelector('form.card[method="POST"]');
            if (!form) { return; }

            function inClosed(d) {
                if (!d) { return false; }
                return cfg.closed.some(function (r) { return d >= r[0] && d <= r[1]; });
            }

            function lineData() {
                var rows = {};
                form.querySelectorAll('[name^="lines["]').forEach(function (el) {
                    var m = el.name.match(/^lines\[(\d+)\]\[(\w+)\]$/);
                    if (!m) { return; }
                    (rows[m[1]] = rows[m[1]] || {})[m[2]] = el.value;
                });
                return Object.keys(rows).map(function (k) { rows[k].__i = Number(k) + 1; return rows[k]; });
            }

            var timer = null;
            function schedule() { clearTimeout(timer); timer = setTimeout(refresh, 450); }

            function refresh() {
                var parts = [];
                var tgl = (form.querySelector('[name="tanggal"]') || {}).value;
                if (inClosed(tgl)) {
                    parts.push('<p class="fa-bad"><b>Periode terkunci:</b> tanggal ' + esc(tgl) + ' berada di periode yang sudah ditutup. Posting akan ditolak; gunakan tanggal di periode terbuka atau jurnal koreksi.</p>');
                }
                if (!cfg.assistUrl) { render(parts); return; }

                var rows = lineData().filter(function (r) { return r.item_id; });
                var q = new URLSearchParams();
                if (cfg.side) { q.set('side', cfg.side); }
                var contact = form.querySelector('[name="contact_id"]');
                if (contact && contact.value) { q.set('contact_id', contact.value); }
                var seen = {};
                rows.forEach(function (r) {
                    var key = r.item_id + ':' + (r.warehouse_id || '');
                    if (!seen[key]) { seen[key] = 1; q.append('p[]', key); }
                });
                if (!q.has('contact_id') && rows.length === 0) { render(parts); return; }

                fetch(cfg.assistUrl + '?' + q.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (info) {
                        if (!info) { render(parts); return; }
                        var c = info.customer;
                        if (c) {
                            var est = rows.reduce(function (s, r) { return s + num(r.qty) * num(r.harga) * (1 - num(r.diskon_persen) / 100); }, 0);
                            var line = 'Info pelanggan: ';
                            if (c.limit === null) { line += 'tanpa limit kredit'; }
                            else {
                                var sisa = num(c.sisa_limit);
                                line += 'sisa limit ' + rp(sisa);
                                if (est > 0 && est > sisa) { line = '<span class="fa-warn">' + line + ' (perkiraan faktur ini ' + rp(est) + ' sebelum pajak, melebihi sisa limit)</span>'; }
                            }
                            line += ' &middot; piutang berjalan ' + rp(num(c.piutang)) + ' &middot; piutang jatuh tempo ' + rp(num(c.piutang_jt));
                            parts.push('<p>' + line + '</p>');
                        }
                        var stockLines = [];
                        rows.forEach(function (r) {
                            var s = (info.stock || {})[r.item_id + ':' + (r.warehouse_id || '')];
                            if (!s || s.jasa) { return; }
                            var txt = 'Baris ' + r.__i + ': stok ' + qty(s.qty);
                            if (s.hpp !== null && s.hpp !== undefined) { txt += ', HPP rata-rata ' + rp(num(s.hpp)); }
                            if (cfg.checkStock && num(r.qty) > num(s.qty)) {
                                txt = '<span class="fa-bad">' + txt + ' &mdash; qty ' + qty(num(r.qty)) + ' melebihi stok (posting ditolak bila stok minus diblokir)</span>';
                            }
                            stockLines.push('<li>' + txt + '</li>');
                        });
                        if (stockLines.length) { parts.push('<p>Stok per baris (gudang baris, atau gudang bawaan):</p><ul>' + stockLines.join('') + '</ul>'); }
                        render(parts);
                    }).catch(function () { render(parts); });
            }

            function render(parts) {
                if (!parts.length) { box.style.display = 'none'; box.innerHTML = ''; return; }
                var grid = form.querySelector('.grid2');
                if (grid && box.previousElementSibling !== grid && grid.parentNode === form) { form.insertBefore(box, grid.nextSibling); }
                box.style.display = 'block';
                box.innerHTML = parts.join('');
            }

            form.addEventListener('change', schedule);
            form.addEventListener('input', function (e) { if (e.target.matches('[name^="lines["]')) { schedule(); } });
            form.addEventListener('submit', function (e) {
                var tgl = (form.querySelector('[name="tanggal"]') || {}).value;
                if (inClosed(tgl) && !window.confirm('Tanggal ' + tgl + ' ada di periode yang sudah ditutup. Draft tetap bisa disimpan, tetapi tidak bisa diposting sebelum periode dibuka. Lanjutkan simpan?')) {
                    e.preventDefault();
                }
            });
            refresh();
        })();
    </script>
@endpush
