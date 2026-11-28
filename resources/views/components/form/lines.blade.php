@props(['name' => 'lines', 'columns', 'rows' => [], 'totals' => [], 'min' => 1, 'balance' => null, 'addLabel' => '+ Tambah baris'])
{{--
    Baris dinamis untuk dokumen header-baris (Penerimaan, Pembayaran, Jurnal Umum, dst).
    $columns : list of ['key','label','type' => select|text|number, 'options' => [id => teks], 'placeholder' => teks opsi kosong, 'width' => css]
    $rows    : baris awal (list of array); old($name) menang bila ada (setelah gagal validasi).
    $totals  : kunci kolom number yang dijumlahkan di kaki tabel.
    $balance : [kunciA, kunciB] bila dua kolom harus seimbang (Jurnal Umum: ['debit','kredit']).
    Kirim ke server sebagai {name}[i][key]; baris kosong dibuang oleh controller.
--}}
@php
    $initial = old($name, $rows);
    $initial = is_array($initial) ? array_values($initial) : [];
    $cfgColumns = [];
    foreach ($columns as $c) {
        $opts = [];
        foreach (($c['options'] ?? []) as $v => $t) {
            $opts[] = ['v' => (string) $v, 't' => (string) $t];
        }
        $cfgColumns[] = [
            'key' => $c['key'], 'label' => $c['label'], 'type' => $c['type'] ?? 'text',
            'options' => $opts, 'placeholder' => $c['placeholder'] ?? null, 'width' => $c['width'] ?? null,
        ];
    }
    $config = ['name' => $name, 'columns' => $cfgColumns, 'rows' => $initial, 'totals' => array_values($totals), 'min' => (int) $min, 'balance' => $balance];
    $lineErrors = collect($errors->getMessages())->filter(fn ($m, $k) => $k === $name || str_starts_with($k, $name . '.'))->flatten()->unique()->all();
@endphp
<div class="lines" data-lines>
    <div class="tbl-wrap">
        <table class="tbl lines-tbl">
            <thead>
                <tr>
                    <th style="width:2rem">#</th>
                    @foreach ($columns as $c)
                        <th class="{{ ($c['type'] ?? 'text') === 'number' ? 'r' : '' }}" @if (! empty($c['width'])) style="width:{{ $c['width'] }}" @endif>{{ $c['label'] }}</th>
                    @endforeach
                    <th style="width:2.5rem"></th>
                </tr>
            </thead>
            <tbody data-rows></tbody>
            <tfoot data-foot></tfoot>
        </table>
    </div>
    <div class="actions"><button type="button" class="btn btn-sm" data-add>{{ $addLabel }}</button></div>
    @foreach ($lineErrors as $msg)
        <p class="err">{{ $msg }}</p>
    @endforeach
    <script type="application/json" data-config>@json($config)</script>
</div>

@once
    @push('styles')
        <style>
            .lines-tbl td { padding:.4rem .5rem; }
            .lines-tbl .input { width:100%; min-width:6rem; }
            .lines-tbl input[data-type="number"] { text-align:right; }
            .lines-tbl tfoot td { font-weight:700; background:#f8fafc; }
            .lines-tbl .rm { color:var(--danger); cursor:pointer; background:none; border:0; font-size:1.1rem; line-height:1; }
            .lines .bad { color:var(--danger); }
            .lines .good { color:#15803d; }
        </style>
    @endpush
    @push('scripts')
        <script>
            (function () {
                function fmt(n) { return n.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
                function num(v) { var n = parseFloat(String(v || '').replace(',', '.')); return isNaN(n) ? 0 : n; }

                document.querySelectorAll('[data-lines]').forEach(function (root) {
                    var cfg = JSON.parse(root.querySelector('[data-config]').textContent);
                    var body = root.querySelector('[data-rows]');
                    var foot = root.querySelector('[data-foot]');
                    var idx = 0;

                    function field(col, i, val) {
                        var el;
                        var nm = cfg.name + '[' + i + '][' + col.key + ']';
                        if (col.type === 'select') {
                            el = document.createElement('select');
                            if (col.placeholder !== null) {
                                var o0 = document.createElement('option');
                                o0.value = ''; o0.textContent = col.placeholder;
                                el.appendChild(o0);
                            }
                            col.options.forEach(function (op) {
                                var o = document.createElement('option');
                                o.value = op.v; o.textContent = op.t;
                                if (val !== null && val !== undefined && String(val) === op.v) { o.selected = true; }
                                el.appendChild(o);
                            });
                        } else {
                            el = document.createElement('input');
                            el.type = 'text';
                            if (col.type === 'number') { el.inputMode = 'decimal'; el.setAttribute('data-type', 'number'); el.placeholder = '0'; }
                            el.value = (val === null || val === undefined) ? '' : val;
                        }
                        el.name = nm;
                        el.className = 'input';
                        el.addEventListener('input', recalc);
                        el.addEventListener('change', recalc);
                        var td = document.createElement('td');
                        td.appendChild(el);
                        return td;
                    }

                    function renumber() {
                        Array.prototype.forEach.call(body.children, function (tr, n) { tr.firstChild.textContent = n + 1; });
                    }

                    function addRow(values) {
                        values = values || {};
                        var i = idx++;
                        var tr = document.createElement('tr');
                        var no = document.createElement('td');
                        tr.appendChild(no);
                        cfg.columns.forEach(function (col) { tr.appendChild(field(col, i, values[col.key])); });
                        var act = document.createElement('td');
                        var rm = document.createElement('button');
                        rm.type = 'button'; rm.className = 'rm'; rm.title = 'Hapus baris'; rm.textContent = '\u00d7';
                        rm.addEventListener('click', function () {
                            if (body.children.length > cfg.min) { body.removeChild(tr); renumber(); recalc(); }
                        });
                        act.appendChild(rm);
                        tr.appendChild(act);
                        body.appendChild(tr);
                        renumber();
                    }

                    function sumOf(key) {
                        var t = 0;
                        body.querySelectorAll('input[name$="[' + key + ']"]').forEach(function (el) { t += num(el.value); });
                        return t;
                    }

                    function recalc() {
                        foot.innerHTML = '';
                        if (!cfg.totals.length) { return; }
                        var tr = document.createElement('tr');
                        var lead = document.createElement('td');
                        lead.colSpan = 1; lead.textContent = '';
                        tr.appendChild(lead);
                        var sums = {};
                        cfg.columns.forEach(function (col) {
                            var td = document.createElement('td');
                            if (cfg.totals.indexOf(col.key) >= 0) {
                                sums[col.key] = sumOf(col.key);
                                td.className = 'r'; td.style.textAlign = 'right';
                                td.textContent = fmt(sums[col.key]);
                            } else if (tr.children.length === 1) {
                                td.textContent = 'Total';
                            }
                            tr.appendChild(td);
                        });
                        tr.appendChild(document.createElement('td'));
                        foot.appendChild(tr);
                        if (cfg.balance) {
                            var diff = (sums[cfg.balance[0]] || 0) - (sums[cfg.balance[1]] || 0);
                            var tr2 = document.createElement('tr');
                            var td2 = document.createElement('td');
                            td2.colSpan = cfg.columns.length + 2;
                            var ok = Math.abs(diff) < 0.005;
                            td2.className = ok ? 'good' : 'bad';
                            td2.textContent = ok ? 'Seimbang.' : 'Selisih ' + fmt(Math.abs(diff)) + ' (' + (diff > 0 ? cfg.balance[0] : cfg.balance[1]) + ' lebih besar).';
                            tr2.appendChild(td2);
                            foot.appendChild(tr2);
                        }
                    }

                    var start = cfg.rows.length ? cfg.rows : [];
                    start.forEach(function (r) { addRow(r); });
                    while (body.children.length < cfg.min) { addRow({}); }
                    root.querySelector('[data-add]').addEventListener('click', function () { addRow({}); });
                    recalc();
                });
            })();
        </script>
    @endpush
@endonce
