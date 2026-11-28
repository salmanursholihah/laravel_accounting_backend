@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Buat ') . $s['judul'])
@section('content')
@php
    $src = $s['source'] ?? null;
    $isSource = $s['mode'] === 'source';
    $partnerLabel = $s['side'] === 'sales' ? 'Pelanggan' : 'Pemasok';
    $phPartner = '— Pilih ' . strtolower($partnerLabel) . ' —';
@endphp
<form method="POST" class="card"
      action="{{ $isEdit ? route("web.trade.{$doc}.update", $d->id) : route("web.trade.{$doc}.store") }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $d->version }}">
    @endif
    @include('pages.partials._form_errors')

    @if ($isSource)
        <input type="hidden" name="{{ $src['key'] }}" value="{{ $d->{$src['key']} }}">
        <p class="hint" style="margin-bottom:.75rem">Dibuat dari {{ $src['label'] }} <b>{{ $sourceNomor ?: '(belum bernomor)' }}</b>.</p>
    @endif

    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$d->tanggal ? \Carbon\Carbon::parse($d->tanggal)->toDateString() : now()->toDateString()" />

        @if ($isSource)
            <div class="field"><span class="label">{{ $partnerLabel }}</span><div>{{ $contactId ? ($contacts[$contactId] ?? '—') : '—' }}</div></div>
        @else
            <x-form.select name="contact_id" :label="$partnerLabel" :options="$partners" :value="$d->contact_id" :placeholder="$phPartner" />
        @endif

        @foreach ($s['fields'] as $fld)
            @php
                $name = $fld['name'];
                $type = $fld['type'];
                $val = $d->{$name} ?? ($fld['default'] ?? null);
                if ($type === 'date' && $val) { $val = \Carbon\Carbon::parse($val)->toDateString(); }
                if ($type === 'number' && $val !== null && $val !== '') { $val = (float) $val > 0 ? rtrim(rtrim((string) $val, '0'), '.') : ''; }
                $opts = $type === 'select' ? (is_array($fld['options']) ? $fld['options'] : ($lookups[$fld['options']] ?? [])) : [];
            @endphp
            @if ($type === 'select')
                <x-form.select :name="$name" :label="$fld['label']" :options="$opts" :value="$val" :placeholder="$fld['placeholder'] ?? null" :hint="$fld['hint'] ?? null" />
            @elseif ($type === 'checkbox')
                <x-form.checkbox :name="$name" :label="$fld['label']" :checked="(bool) $val" />
            @elseif ($type === 'number')
                <x-form.input :name="$name" :label="$fld['label']" :value="$val" inputmode="decimal" :hint="$fld['hint'] ?? 'Pakai titik untuk desimal, mis. 1500000.50'" />
            @else
                <x-form.input :name="$name" :label="$fld['label']" :type="$type" :value="$val" :maxlength="$fld['maxlength'] ?? null" :hint="$fld['hint'] ?? null" />
            @endif
        @endforeach
    </div>
    <x-form.input name="memo" label="Memo" :value="$d->memo" maxlength="500" />

    <h3 style="margin:1rem 0 .5rem">{{ $isSource ? 'Baris dari ' . $src['label'] : 'Rincian' }}</h3>

    @if ($isSource)
        <div class="tbl-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th style="width:2.5rem">#</th><th>Barang/Akun</th><th>Deskripsi</th><th>Keterangan</th>
                        <th class="r">{{ $src['max_label'] }}</th><th class="r" style="width:9rem">{{ $src['qty_label'] }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($prefill as $i => $l)
                        <tr>
                            <td>{{ $l['no'] }}<input type="hidden" name="lines[{{ $i }}][{{ $src['no'] }}]" value="{{ $l['no'] }}"></td>
                            <td>{{ $l['item_id'] ? ($items[$l['item_id']] ?? '#' . $l['item_id']) : ($l['account_id'] ? ($accounts[$l['account_id']] ?? '#' . $l['account_id']) : '—') }}</td>
                            <td>{{ $l['deskripsi'] ?: '—' }}</td>
                            <td class="hint">{{ $l['info'] ?: '—' }}</td>
                            <td class="r">{{ $l['max'] }}</td>
                            <td><input type="text" inputmode="decimal" class="input" style="text-align:right"
                                       name="lines[{{ $i }}][qty]"
                                       value="{{ old("lines.{$i}.qty", $l['qty'] ?? ($isEdit || $src['helper'] === 'returnable' ? '' : $l['max'])) }}"
                                       placeholder="0"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @error('lines') <p class="err">{{ $message }}</p> @enderror
        <p class="hint">Isi qty hanya untuk baris yang diproses; baris dengan qty kosong atau 0 dilewati. Pakai titik untuk desimal.</p>
    @else
        <x-form.lines name="lines" :rows="$rows" :min="1" :columns="[
            ['key' => 'item_id', 'label' => 'Barang/Jasa', 'type' => 'select', 'options' => $items, 'placeholder' => '— Pilih barang —', 'width' => '14rem'],
            ['key' => 'account_id', 'label' => 'Akun (bila tanpa barang)', 'type' => 'select', 'options' => $accounts, 'placeholder' => '—', 'width' => '13rem'],
            ['key' => 'deskripsi', 'label' => 'Deskripsi', 'type' => 'text'],
            ['key' => 'qty', 'label' => 'Qty', 'type' => 'number', 'width' => '6rem'],
            ['key' => 'harga', 'label' => 'Harga satuan', 'type' => 'number', 'width' => '9rem'],
            ['key' => 'diskon_persen', 'label' => 'Diskon %', 'type' => 'number', 'width' => '5.5rem'],
            ['key' => 'tax_code_id', 'label' => 'Pajak', 'type' => 'select', 'options' => ['none' => 'Tanpa pajak'] + $taxes, 'placeholder' => 'Ikut barang', 'width' => '9rem'],
            ['key' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'options' => $lookups['warehouses'], 'placeholder' => 'Bawaan', 'width' => '9rem'],
        ]" />
        <p class="hint">
            Isi barang/jasa atau akun. Harga kosong memakai harga master barang; mengubah harga atau memberi diskon butuh hak khusus.
            Pajak kosong mengikuti pengaturan barang. Harga sebelum pajak kecuali kotak "termasuk pajak" dicentang. Pakai titik untuk desimal.
        </p>
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan Draft</button>
        @if ($s['flow'] === 'post')
            <button type="button" class="btn" data-preview-url="{{ route("web.trade.{$doc}.preview-journal") }}" data-preview-mode="form" @if ($isEdit) data-draft-id="{{ $d->id }}" @endif>Pratinjau Jurnal</button>
        @else
            <span class="hint">Dokumen ini tidak menghasilkan jurnal.</span>
        @endif
        <a href="{{ $isEdit ? route("web.trade.{$doc}.show", $d->id) : route("web.trade.{$doc}.index") }}" class="btn">Batal</a>
    </div>
</form>
{{-- batch3-preview --}}
@include('pages.partials._journal_preview_host', [
    'assistUrl' => route("web.trade.{$doc}.form-info"),
    'side' => $s['side'],
    'checkStock' => in_array($doc, ['sales_invoice', 'sales_delivery', 'purchase_return'], true),
])
@endsection
