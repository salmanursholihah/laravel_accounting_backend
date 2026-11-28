@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Buat ') . $s['judul'])
@section('content')
@php
    $isOpname = $s['mode'] === 'opname';
    $dateKey = $s['date'];
    $dateVal = $d->{$dateKey} ? \Carbon\Carbon::parse($d->{$dateKey})->toDateString() : now()->toDateString();
    $columns = array_map(function ($c) use ($lookups) {
        if (is_string($c['options'] ?? null)) {
            $c['options'] = $lookups[$c['options']] ?? [];
        }

        return $c;
    }, $s['columns'] ?? []);
    $trimNum = fn ($v) => ($v === null || $v === '') ? '' : (str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v);
@endphp
<form method="POST" class="card"
      action="{{ $isEdit ? route("web.stockdoc.{$doc}.update", $d->id) : route("web.stockdoc.{$doc}.store") }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $d->version }}">
    @endif
    @include('pages.partials._form_errors')

    @if ($isOpname)
        <input type="hidden" name="order_id" value="{{ $d->order_id }}">
        <p class="hint" style="margin-bottom:.75rem">Dibuat dari {{ $s['source']['label'] }} <b>{{ $orderNomor ?: '(belum bernomor)' }}</b>.</p>
    @endif

    <div class="grid2">
        <x-form.input :name="$dateKey" :label="$s['date_label'] ?? 'Tanggal'" type="date" :value="$dateVal" />

        @foreach ($s['fields'] as $fld)
            @php
                $name = $fld['name'];
                $type = $fld['type'];
                $val = $d->{$name} ?? null;
                if ($type === 'date' && $val) { $val = \Carbon\Carbon::parse($val)->toDateString(); }
                if ($type === 'number') { $val = $trimNum($val); }
                $opts = $type === 'select' ? (is_array($fld['options']) ? $fld['options'] : ($lookups[$fld['options']] ?? [])) : [];
            @endphp
            @if ($type === 'select')
                <x-form.select :name="$name" :label="$fld['label']" :options="$opts" :value="$val" :placeholder="$fld['placeholder'] ?? null" :hint="$fld['hint'] ?? null" />
            @elseif ($type === 'number')
                <x-form.input :name="$name" :label="$fld['label']" :value="$val" inputmode="decimal" :hint="$fld['hint'] ?? 'Pakai titik untuk desimal, mis. 12.5'" />
            @else
                <x-form.input :name="$name" :label="$fld['label']" :type="$type" :value="$val" :maxlength="$fld['maxlength'] ?? null" :hint="$fld['hint'] ?? null" />
            @endif
        @endforeach
    </div>

    <h3 style="margin:1rem 0 .5rem">{{ $isOpname ? 'Hasil hitungan fisik' : ($s['heading'] ?? 'Rincian') }}</h3>

    @if ($isOpname)
        <div class="tbl-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th style="width:2.5rem">#</th><th>Barang</th><th class="r">Qty sistem</th>
                        <th class="r" style="width:9rem">Qty fisik</th><th class="r" style="width:10rem">Harga satuan (selisih +)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orderRows as $i => $r)
                        <tr>
                            <td>{{ $i + 1 }}<input type="hidden" name="lines[{{ $i }}][item_id]" value="{{ $r['item_id'] }}"></td>
                            <td>{{ $lookups['items'][$r['item_id']] ?? ('#' . $r['item_id']) }}</td>
                            <td class="r">{{ $r['qty_sistem'] }}</td>
                            <td><input type="text" inputmode="decimal" class="input" style="text-align:right" name="lines[{{ $i }}][qty_fisik]"
                                       value="{{ old("lines.{$i}.qty_fisik", $r['qty_fisik']) }}" placeholder="belum dihitung"></td>
                            <td><input type="text" inputmode="decimal" class="input" style="text-align:right" name="lines[{{ $i }}][harga_satuan]"
                                       value="{{ old("lines.{$i}.harga_satuan", $r['harga_satuan']) }}" placeholder="HPP rata-rata"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @error('lines') <p class="err">{{ $message }}</p> @enderror
        <p class="hint">
            Isi qty fisik hanya untuk barang yang sudah dihitung; baris kosong dianggap belum dihitung dan dilewati (bukan nol).
            Selisih = fisik - sistem. Harga satuan hanya boleh diisi bila selisihnya plus. Pakai titik untuk desimal.
        </p>
    @else
        <x-form.lines :name="$s['lines_key']" :rows="$rows" :min="1" :columns="$columns" />
        <p class="hint">{{ $s['hint'] ?? 'Isi barang dan qty. Baris kosong dibuang. Pakai titik untuk desimal.' }}</p>
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan Draft</button>
        @if (($s['flow'] ?? '') === 'post')
            <button type="button" class="btn" data-preview-url="{{ route("web.stockdoc.{$doc}.preview-journal") }}" data-preview-mode="form" @if ($isEdit) data-draft-id="{{ $d->id }}" @endif>Pratinjau Jurnal</button>
        @endif
        <a href="{{ $isEdit ? route("web.stockdoc.{$doc}.show", $d->id) : route("web.stockdoc.{$doc}.index") }}" class="btn">Batal</a>
    </div>
</form>
{{-- batch3-preview --}}
@if (($s['flow'] ?? '') === 'post')
    @include('pages.partials._journal_preview_host', ['assistUrl' => null, 'side' => null, 'checkStock' => false])
@endif
@endsection
