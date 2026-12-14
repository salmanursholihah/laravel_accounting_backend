@props(['name', 'label', 'options' => [], 'value' => null, 'placeholder' => null, 'hint' => null])
{{--
    Kolom pilih dengan pencarian. Sama seperti <x-form.select>: $options = [nilai => teks], nilai terpilih dikirim lewat input tersembunyi bernama $name.
    Teks opsi berformat "kode - nama (...)": ketik satu huruf langsung muncul akun yang namanya berawalan huruf itu (urut abjad),
    lalu yang kodenya berawalan, lalu yang salah satu katanya berawalan. Ketik angka untuk mencari lewat kode.
    Kolom boleh dikosongkan (nilai kosong). Teks yang diketik tapi tidak dipilih dihapus saat kolom ditinggalkan.
--}}
@php
    $current = (string) old($name, $value);
    $items = [];
    foreach ($options as $k => $t) { $items[] = ['v' => (string) $k, 't' => (string) $t]; }
    $currentText = $current !== '' ? (string) ($options[$current] ?? '') : '';
@endphp
<div class="field" data-combobox data-options="{{ json_encode($items, JSON_UNESCAPED_UNICODE) }}">
    <label class="label" for="{{ $name }}">{{ $label }}</label>
    <div class="cb-box">
        <input type="hidden" name="{{ $name }}" value="{{ $current !== '' && $currentText !== '' ? $current : '' }}">
        <input type="text" id="{{ $name }}" class="input cb-input {{ $errors->has($name) ? 'is-invalid' : '' }}" role="combobox" aria-autocomplete="list"
               aria-expanded="false" aria-controls="{{ $name }}-lb" autocomplete="off" value="{{ $currentText }}" placeholder="{{ $placeholder ?? 'Ketik untuk mencari...' }}">
        <ul class="cb-list" id="{{ $name }}-lb" role="listbox" hidden></ul>
    </div>
    @if ($hint)
        <p class="hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="err">{{ $message }}</p>
    @enderror
</div>

@once
    @push('styles')
        <style>
            .cb-box { position: relative; }
            .cb-list { position: absolute; z-index: 40; left: 0; right: 0; max-height: 260px; overflow: auto; margin: 3px 0 0; padding: 4px; list-style: none; background: var(--sf); border: 1px solid var(--ln); border-radius: 9px; box-shadow: 0 8px 24px rgba(14, 43, 38, .15); }
            .cb-list[hidden] { display: none; }
            .cb-list li { padding: 6px 9px; border-radius: 6px; cursor: pointer; }
            .cb-list li[aria-selected="true"] { background: var(--pri); color: #fff; }
            .cb-list li.cb-empty { color: var(--mut); cursor: default; }
        </style>
    @endpush
    @push('scripts')
        <script>
            (function () {
                function nameOf(t) { var i = t.indexOf(' - '); return i > -1 ? t.slice(i + 3) : t; }
                function codeOf(t) { var i = t.indexOf(' - '); return i > -1 ? t.slice(0, i) : ''; }

                function init(root) {
                    var data = JSON.parse(root.getAttribute('data-options') || '[]');
                    var hid = root.querySelector('input[type=hidden]');
                    var inp = root.querySelector('.cb-input');
                    var list = root.querySelector('.cb-list');
                    var shown = [], active = -1;

                    function rank(q) {
                        q = q.trim().toLowerCase();
                        var out = [];
                        data.forEach(function (o) {
                            var t = o.t.toLowerCase(), n = nameOf(t), k = codeOf(t), r;
                            if (q === '') { r = 4; }
                            else if (n.indexOf(q) === 0) { r = 0; }
                            else if (k.indexOf(q) === 0) { r = 1; }
                            else if (n.split(/[\s\/(),.-]+/).some(function (w) { return w.indexOf(q) === 0; })) { r = 2; }
                            else if (q.length > 1 && t.indexOf(q) > -1) { r = 3; }
                            else { return; }
                            out.push({ o: o, r: r, key: r === 1 ? k : n });
                        });
                        out.sort(function (a, b) { return a.r - b.r || a.key.localeCompare(b.key, 'id', { numeric: true }); });
                        return out.slice(0, 50).map(function (x) { return x.o; });
                    }

                    function paint() {
                        list.innerHTML = '';
                        if (shown.length === 0) {
                            var e = document.createElement('li');
                            e.className = 'cb-empty';
                            e.textContent = 'Tidak ada akun yang cocok';
                            list.appendChild(e);
                            return;
                        }
                        shown.forEach(function (o, i) {
                            var li = document.createElement('li');
                            li.setAttribute('role', 'option');
                            li.setAttribute('aria-selected', i === active ? 'true' : 'false');
                            li.textContent = o.t;
                            li.addEventListener('mousedown', function (ev) { ev.preventDefault(); choose(o); });
                            list.appendChild(li);
                        });
                        var a = list.children[active];
                        if (a && a.scrollIntoView) { a.scrollIntoView({ block: 'nearest' }); }
                    }

                    function open(q) {
                        shown = rank(q);
                        active = shown.length ? 0 : -1;
                        list.hidden = false;
                        inp.setAttribute('aria-expanded', 'true');
                        paint();
                    }
                    function close() { list.hidden = true; inp.setAttribute('aria-expanded', 'false'); active = -1; }
                    function choose(o) { hid.value = o.v; inp.value = o.t; close(); }

                    inp.addEventListener('focus', function () { inp.select(); open(''); });
                    inp.addEventListener('input', function () { hid.value = ''; open(inp.value); });
                    inp.addEventListener('keydown', function (ev) {
                        if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
                            ev.preventDefault();
                            if (list.hidden) { open(inp.value); return; }
                            if (!shown.length) { return; }
                            active = (active + (ev.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length;
                            paint();
                        } else if (ev.key === 'Enter') {
                            if (!list.hidden) { ev.preventDefault(); if (active > -1 && shown[active]) { choose(shown[active]); } }
                        } else if (ev.key === 'Escape') {
                            close();
                        }
                    });
                    inp.addEventListener('blur', function () {
                        close();
                        var t = inp.value.trim();
                        if (t === '') { hid.value = ''; inp.value = ''; return; }
                        if (hid.value === '') {
                            var hit = data.filter(function (o) { return o.t.toLowerCase() === t.toLowerCase(); })[0];
                            if (hit) { hid.value = hit.v; inp.value = hit.t; } else { inp.value = ''; }
                        }
                    });
                }

                document.querySelectorAll('[data-combobox]').forEach(init);
            })();
        </script>
    @endpush
@endonce
