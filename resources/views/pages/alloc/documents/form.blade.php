@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Buat ') . $s['judul'])
@section('content')
@php
    $alloc = $s['kind'] === 'alloc';
    $key = $s['alloc_key'] ?? null;
    $oldRows = old('allocations', $rows);
    $given = collect($oldRows)->filter(fn ($r) => is_array($r))->mapWithKeys(fn ($r) => [(int) ($r[$key] ?? 0) => (string) ($r['nominal'] ?? '')])->all();
@endphp
<form method="POST" class="card"
      action="{{ $isEdit ? route("web.alloc.{$doc}.update", $d->id) : route("web.alloc.{$doc}.store") }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $d->version }}">
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$d->tanggal ? \Carbon\Carbon::parse($d->tanggal)->toDateString() : now()->toDateString()" />
        <x-form.select name="contact_id" :label="$s['party_label']" :options="$contacts" :value="$d->contact_id" placeholder="— Pilih —" />
        <x-form.select name="rekening" :label="$s['bank_label']" :options="$banks" :value="old('rekening', $d->{$s['bank_col']})" placeholder="— Pilih rekening —" />
        <x-form.input name="nominal" label="Nominal" :value="$d->nominal !== null ? rtrim(rtrim((string) $d->nominal, '0'), '.') : null" inputmode="decimal" hint="Pakai titik untuk desimal, mis. 1500000.50" />
        @if (! $alloc)
            <x-form.select :name="$s['order_col']" :label="$s['order_label'] . ' (opsional)'" :options="$orders" :value="$d->{$s['order_col']}" placeholder="— Tanpa pesanan —" />
        @endif
    </div>
    <x-form.input name="memo" label="Memo" :value="$d->memo" maxlength="500" />

    @if ($alloc)
        <h3 style="margin:1rem 0 .5rem">Alokasi ke faktur</h3>
        <p class="hint">Kosongkan semua nominal bila ingin dialokasikan otomatis saat Posting (jatuh tempo terlama dulu). Isi sendiri bila ingin menentukan faktur.</p>
        <div class="actions" style="margin-bottom:.5rem"><button type="button" class="btn btn-sm" id="alloc-auto">Isi otomatis dari nominal</button></div>
        <div style="overflow-x:auto">
            <table class="table" id="alloc-table">
                <thead><tr><th>Faktur</th><th>Jatuh tempo</th><th class="r">Sisa tagihan</th><th class="r" style="width:12rem">Alokasi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="hint" id="alloc-total"></p>
        <script>
        (function () {
            var invoices = @json($invoices);
            var given = @json((object) $given);
            var key = @json($key);
            var contact = document.getElementById('contact_id');
            var nominal = document.getElementById('nominal');
            var body = document.querySelector('#alloc-table tbody');
            var totalEl = document.getElementById('alloc-total');
            var n = 0;
            function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]; }); }
            function render() {
                var cid = parseInt(contact.value || '0', 10);
                body.innerHTML = '';
                n = 0;
                invoices.filter(function (i) { return i.contact_id === cid; }).forEach(function (i) {
                    var v = given[i.id] !== undefined ? given[i.id] : '';
                    var tr = document.createElement('tr');
                    tr.innerHTML = '<td>' + esc(i.nomor) + '<input type="hidden" name="allocations[' + n + '][' + key + ']" value="' + i.id + '"></td>'
                        + '<td>' + esc(i.jatuh_tempo) + '</td><td class="r">' + esc(i.sisa) + '</td>'
                        + '<td class="r"><input type="text" inputmode="decimal" class="alloc-in" data-sisa="' + esc(i.sisa) + '" name="allocations[' + n + '][nominal]" value="' + esc(v) + '" style="text-align:right;width:100%"></td>';
                    body.appendChild(tr);
                    n++;
                });
                if (!n) { body.innerHTML = '<tr><td colspan="4" class="empty">Tidak ada faktur terbuka untuk kontak ini.</td></tr>'; }
                sum();
            }
            function sum() {
                var t = 0;
                body.querySelectorAll('.alloc-in').forEach(function (e) { t += parseFloat(e.value || '0') || 0; });
                totalEl.textContent = t > 0 ? 'Total alokasi: ' + t.toLocaleString('id-ID', {minimumFractionDigits: 2}) : '';
            }
            document.getElementById('alloc-auto').addEventListener('click', function () {
                var left = parseFloat(nominal.value || '0') || 0;
                body.querySelectorAll('.alloc-in').forEach(function (e) {
                    var take = Math.max(0, Math.min(left, parseFloat(e.dataset.sisa)));
                    e.value = take > 0 ? String(Math.round(take * 10000) / 10000) : '';
                    left -= take;
                });
                sum();
            });
            body.addEventListener('input', sum);
            contact.addEventListener('change', function () { given = {}; render(); });
            render();
        })();
        </script>
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan Draft</button>
        <a href="{{ $isEdit ? route("web.alloc.{$doc}.show", $d->id) : route("web.alloc.{$doc}.index") }}" class="btn">Batal</a>
    </div>
</form>
@endsection
