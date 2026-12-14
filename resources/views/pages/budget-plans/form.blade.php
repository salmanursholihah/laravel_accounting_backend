@extends('layouts.app')
@section('title', $req ? 'Ubah RAB Tahunan ' . ($req->nomor ?? '(draft)') : 'Susun RAB Tahunan')
@section('content')
@php
    $action = $req ? route('web.ledger.budget-plans.update', $req->id) : route('web.ledger.budget-plans.store');
    $initial = old('items', $row['items'] ?? []);
    $initial = is_array($initial) ? array_values($initial) : [];
    $saran = $kategori;
    $jenisOpsi = array_combine(\App\Services\Ledger\Budgets\BudgetPlanService::JENIS_PENGELUARAN, \App\Services\Ledger\Budgets\BudgetPlanService::JENIS_PENGELUARAN);
    $cfg = ['rows' => $initial, 'bulan' => $bulan, 'akun' => $akun, 'bisaIsiAkun' => $bisaIsiAkun, 'jenis' => $jenisOpsi];
@endphp
<form method="POST" class="card" action="{{ $action }}" id="rab-form">
    @csrf
    @if ($req) @method('PUT') @endif
    @include('pages.partials._form_errors')
    @if ($req && $req->status === 'ditolak')
        <div class="alert alert-err" role="status">RAB Tahunan ini ditolak: {{ $req->alasan_tolak }}. Perbaiki lalu ajukan ulang.</div>
    @endif
    <p class="hint">RAB Tahunan menjadi acuan RAB Bulanan divisi pada tahun anggaran yang sama. RAB ini tidak langsung mengisi menu Anggaran. Harga adalah estimasi tanpa PPN; lampirkan penawaran vendor di halaman RAB setelah disimpan.</p>
    @if ($req && $req->revisi_dari_id)
        <div class="alert alert-ok" role="status">Revisi ke-{{ $req->revisi_ke }}. Divisi dan tahun anggaran tetap. Item yang sudah dipakai RAB Bulanan ditandai terkunci: tidak bisa dihapus, dan uraian, volume, harga, serta kode akunnya tidak bisa diubah.</div>
        <input type="hidden" name="division_id" value="{{ $req->division_id }}">
        <input type="hidden" name="tahun" value="{{ $req->tahun }}">
    @else
    <div class="grid2">
        <label class="fld">
            <span>Divisi</span>
            <select class="input" name="division_id" required>
                @if (count($divisi) !== 1)<option value="">— Pilih divisi —</option>@endif
                @foreach ($divisi as $id => $t)<option value="{{ $id }}" @selected((string) old('division_id', $row['division_id'] ?? '') === (string) $id || count($divisi) === 1)>{{ $t }}</option>@endforeach
            </select>
            @if (count($divisi) === 0)<small class="err">Belum ada divisi untuk Anda. Admin perlu membuat divisi dan menautkan akun Anda (Pengaturan &gt; Divisi).</small>@endif
        </label>
        <x-form.input name="tahun" label="Tahun anggaran" type="number" min="2000" max="2100" step="1" :value="$row['tahun'] ?? null" required />
    </div>
    @endif
    <div class="grid2">
        <x-form.input name="judul" label="Judul (opsional)" :value="$row['judul'] ?? null" maxlength="150" hint="Kosongkan untuk judul otomatis: RAB Tahunan [tahun] - [divisi]." />
        <x-form.input name="cadangan_persen" label="Cadangan tak terduga (%)" :value="$row['cadangan_persen'] ?? '0'" maxlength="8" hint="Dihitung dari total item. Isi 0 bila tidak dipakai." />
    </div>
    <x-form.input name="keterangan" label="Keterangan / dasar pengajuan" :value="$row['keterangan'] ?? null" maxlength="1000" />

    <h3 style="margin:1rem 0 .4rem">Rincian item</h3>
    @if ($bisaIsiAkun)<p class="hint">Sebagai Akuntan/Owner, Anda juga bisa mengisi kode akun dan jenis pengeluaran. Kode akun wajib lengkap sebelum RAB bisa disetujui.</p>@else<p class="hint">Kode akun dan jenis pengeluaran dilengkapi Akuntan saat peninjauan.</p>@endif
    <datalist id="kat-list">@foreach ($saran as $k)<option value="{{ $k }}">@endforeach</datalist>
    <div id="rab-items"></div>
    <div class="actions"><button type="button" class="btn btn-sm" id="rab-add">+ Tambah item</button></div>
    <div class="rab-tot" aria-live="polite">
        <div><span>Total item</span><b id="t-sub">0,00</b></div>
        <div><span>Cadangan tak terduga</span><b id="t-cad">0,00</b></div>
        <div><span>Total keseluruhan</span><b id="t-all">0,00</b></div>
    </div>

    <div class="actions">
        <button type="submit" name="aksi" value="simpan" class="btn">Simpan draft</button>
        <button type="submit" name="aksi" value="ajukan" class="btn btn-brand" onclick="return confirm('Ajukan RAB Tahunan ini untuk persetujuan? Setelah diajukan, RAB tidak bisa diubah kecuali ditarik kembali.')">Simpan &amp; ajukan</button>
        <a href="{{ $req ? route('web.ledger.budget-requests.show', $req->id) : route('web.ledger.budget-plans.index') }}" class="btn">Batal</a>
    </div>
</form>
<script type="application/json" id="rab-cfg">@json($cfg)</script>
@endsection

@push('styles')
    <style>
        .it { border:1px solid #e2e8f0; border-radius:8px; padding:.7rem; margin-bottom:.7rem; background:#fff; }
        .it-h { display:flex; justify-content:space-between; align-items:center; margin-bottom:.4rem; }
        .it-g { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:.5rem; margin-bottom:.5rem; }
        .it-f { display:flex; flex-direction:column; gap:.15rem; font-size:.85rem; }
        .it-f .input { width:100%; }
        .it-f.wide { grid-column:1 / -1; }
        .it .rm { color:var(--danger); cursor:pointer; background:none; border:0; }
        .it .jml { font-weight:700; padding:.45rem 0; }
        .rab-tot { display:flex; gap:2rem; justify-content:flex-end; flex-wrap:wrap; margin:.8rem 0; }
        .rab-tot div { display:flex; flex-direction:column; text-align:right; }
        .rab-tot span { font-size:.8rem; color:#64748b; }
    </style>
@endpush
@push('scripts')
    <script>
        (function () {
            var cfg = JSON.parse(document.getElementById('rab-cfg').textContent);
            var box = document.getElementById('rab-items');
            var idx = 0;

            function num(v) { var n = parseFloat(String(v || '').replace(',', '.')); return isNaN(n) ? 0 : n; }
            function fmt(n) { return n.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
            function val(v, k) { return v[k] === null || v[k] === undefined ? '' : String(v[k]); }

            function wrap(label, node, wide) {
                var w = document.createElement('label');
                w.className = 'it-f' + (wide ? ' wide' : '');
                var s = document.createElement('span');
                s.textContent = label;
                w.appendChild(s);
                w.appendChild(node);
                return w;
            }

            function select(name, opts, current, placeholder) {
                var s = document.createElement('select');
                s.className = 'input';
                s.name = name;
                var o0 = document.createElement('option');
                o0.value = '';
                o0.textContent = placeholder;
                s.appendChild(o0);
                Object.keys(opts).forEach(function (k) {
                    var o = document.createElement('option');
                    o.value = k;
                    o.textContent = opts[k];
                    if (String(current) === String(k)) { o.selected = true; }
                    s.appendChild(o);
                });
                return s;
            }

            function renumber() {
                box.querySelectorAll('.it').forEach(function (r, i) { r.querySelector('.no').textContent = 'Item ' + (i + 1); });
            }

            function recalc() {
                var sub = 0;
                box.querySelectorAll('.it').forEach(function (r) {
                    var j = num(r.querySelector('.f-vol').value) * num(r.querySelector('.f-harga').value);
                    r.querySelector('.jml').textContent = fmt(j);
                    sub += j;
                });
                var cad = sub * num(document.querySelector('[name=cadangan_persen]').value) / 100;
                document.getElementById('t-sub').textContent = fmt(sub);
                document.getElementById('t-cad').textContent = fmt(cad);
                document.getElementById('t-all').textContent = fmt(sub + cad);
            }

            function addRow(v) {
                v = v || {};
                var i = idx++;
                var nm = function (k) { return 'items[' + i + '][' + k + ']'; };
                var row = document.createElement('div');
                row.className = 'it';

                var head = document.createElement('div');
                head.className = 'it-h';
                var no = document.createElement('b');
                no.className = 'no';
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'rm';
                rm.textContent = 'Hapus item';
                rm.addEventListener('click', function () { row.remove(); renumber(); recalc(); });
                head.appendChild(no);
                if (val(v, 'terkunci') === '1') {
                    var kc = document.createElement('span');
                    kc.className = 'rm';
                    kc.style.cursor = 'default';
                    kc.style.color = '#8A5A00';
                    kc.textContent = 'Terkunci: sudah dipakai RAB Bulanan';
                    head.appendChild(kc);
                } else {
                    head.appendChild(rm);
                }
                row.appendChild(head);

                var hid = document.createElement('input');
                hid.type = 'hidden';
                hid.name = nm('id');
                hid.value = val(v, 'id');
                row.appendChild(hid);

                function inp(k, type, cls, extra) {
                    var e = document.createElement(type === 'textarea' ? 'textarea' : 'input');
                    if (type !== 'textarea') { e.type = type; }
                    e.className = 'input ' + (cls || '');
                    e.name = nm(k);
                    e.value = val(v, k);
                    Object.keys(extra || {}).forEach(function (a) { e.setAttribute(a, extra[a]); });
                    return e;
                }

                var g1 = document.createElement('div');
                g1.className = 'it-g';
                g1.appendChild(wrap('Kategori', inp('kategori', 'text', '', { list: 'kat-list', maxlength: 100, required: 'required' })));
                g1.appendChild(wrap('Uraian item', inp('uraian', 'text', '', { maxlength: 255, required: 'required' })));
                g1.appendChild(wrap('Bulan rencana (opsional)', select(nm('bulan_rencana'), cfg.bulan, val(v, 'bulan_rencana'), '— tidak ditentukan —')));
                row.appendChild(g1);

                row.appendChild(wrap('Spesifikasi (satu butir per baris)', inp('spesifikasi', 'textarea', '', { rows: 2, maxlength: 4000 }), true));

                var g2 = document.createElement('div');
                g2.className = 'it-g';
                var vol = inp('volume', 'text', 'f-vol', { inputmode: 'decimal', required: 'required' });
                if (vol.value === '') { vol.value = '1'; }
                g2.appendChild(wrap('Volume', vol));
                g2.appendChild(wrap('Satuan', inp('satuan', 'text', '', { maxlength: 30, placeholder: 'Unit, Kali, ...' })));
                g2.appendChild(wrap('Harga satuan (Rp)', inp('harga_satuan', 'text', 'f-harga', { inputmode: 'decimal', required: 'required' })));
                var jm = document.createElement('div');
                jm.className = 'jml';
                jm.textContent = '0,00';
                g2.appendChild(wrap('Jumlah (otomatis)', jm));
                row.appendChild(g2);

                var g3 = document.createElement('div');
                g3.className = 'it-g';
                g3.appendChild(wrap('Sumber harga / keterangan', inp('sumber_harga', 'text', '', { maxlength: 500 })));
                var on = document.createElement('input');
                on.type = 'checkbox';
                on.name = nm('is_online');
                on.value = '1';
                on.checked = ['1', 'true', 'on'].indexOf(val(v, 'is_online')) !== -1;
                g3.appendChild(wrap('Dibeli online (*)', on));
                if (cfg.bisaIsiAkun) {
                    g3.appendChild(wrap('Kode akun', select(nm('account_id'), cfg.akun, val(v, 'account_id'), '— pilih akun —')));
                    var jenisOpsi = Object.assign({}, cfg.jenis);
                    var jenisLama = val(v, 'jenis_pengeluaran');
                    if (jenisLama !== '' && !jenisOpsi[jenisLama]) { jenisOpsi[jenisLama] = jenisLama; }
                    g3.appendChild(wrap('Jenis pengeluaran', select(nm('jenis_pengeluaran'), jenisOpsi, jenisLama, '— pilih jenis —')));
                }
                row.appendChild(g3);

                if (val(v, 'terkunci') === '1') {
                    ['uraian', 'volume', 'harga_satuan', 'account_id'].forEach(function (k) {
                        var e = row.querySelector('[name="' + nm(k) + '"]');
                        if (!e) { return; }
                        if (e.tagName === 'SELECT') { e.style.pointerEvents = 'none'; e.setAttribute('aria-readonly', 'true'); e.tabIndex = -1; } else { e.readOnly = true; }
                    });
                }
                row.addEventListener('input', recalc);
                box.appendChild(row);
                renumber();
                recalc();
            }

            document.getElementById('rab-add').addEventListener('click', function () {
                var last = box.querySelector('.it:last-child [name$="[kategori]"]');
                addRow({ kategori: last ? last.value : '' });
            });
            document.querySelector('[name=cadangan_persen]').addEventListener('input', recalc);

            (cfg.rows.length ? cfg.rows : [{}]).forEach(addRow);
        })();
    </script>
@endpush
