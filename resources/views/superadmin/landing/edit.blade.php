@extends('superadmin.layout')
@section('title', 'Halaman depan: ' . $s['label'])
@section('content')
@php
    $isi = $c['isi'];
    $field = function (array $f, string $name, $val) use ($errors) {
        $id = 'x' . md5($name);
        $old = old(str_replace(['[', ']'], ['.', ''], $name), null);
        $v = $old ?? $val;
        if ($f['t'] === 'lines') { $v = is_array($v) ? implode("\n", $v) : (string) $v; }
        $out = '<div class="field"><label class="label" for="' . $id . '">' . e($f['l']) . '</label>';
        if ($f['t'] === 'bool') {
            $out = '<div class="field"><input type="hidden" name="' . e($name) . '" value="0"><label class="check"><input type="checkbox" name="' . e($name) . '" value="1"' . ($v ? ' checked' : '') . '> ' . e($f['l']) . '</label>';
        } elseif (in_array($f['t'], ['textarea', 'lines'], true)) {
            $out .= '<textarea id="' . $id . '" name="' . e($name) . '" class="input" rows="' . ($f['t'] === 'lines' ? 4 : 3) . '" maxlength="' . (($f['max'] ?? 300) * ($f['t'] === 'lines' ? 12 : 1)) . '">' . e((string) $v) . '</textarea>';
        } else {
            $type = $f['t'] === 'num' ? 'number' : 'text';
            $out .= '<input id="' . $id . '" name="' . e($name) . '" type="' . $type . '" class="input" value="' . e((string) $v) . '"' . ($f['t'] === 'num' ? ' min="0"' : ' maxlength="' . ($f['max'] ?? 300) . '"') . ($f['t'] === 'link' ? ' placeholder="https://… atau /panel/daftar atau #harga"' : '') . '>';
        }
        $key = str_replace(['[', ']'], ['.', ''], $name);
        $msg = $errors->first($key);

        return new \Illuminate\Support\HtmlString($out . ($msg ? '<p class="err">' . e($msg) . '</p>' : '') . '</div>');
    };
@endphp
<p><a href="{{ route('sa.landing.index') }}">&larr; Kembali</a> &middot; <a href="{{ route('landing', ['pratinjau' => 1]) }}" target="_blank" rel="noopener">Lihat halaman depan &nearr;</a></p>
@if ($s['hint'])<p class="hint">{{ $s['hint'] }}</p>@endif

<div class="card">
<form method="POST" action="{{ route('sa.landing.update', $kunci) }}">@csrf @method('PUT')
    @if ($s['toggle'])
        <div class="field"><input type="hidden" name="aktif" value="0"><label class="check"><input type="checkbox" name="aktif" value="1" @checked(old('aktif', $c['aktif']))> Tampilkan bagian ini di halaman depan</label></div>
    @endif

    @foreach ($s['fields'] as $f)
        {{ $field($f, 'f[' . $f['k'] . ']', $isi[$f['k']] ?? null) }}
    @endforeach

    @if (! empty($s['items']))
        @php
            $it = $s['items'];
            $rows = array_values((array) ($isi[$it['k']] ?? []));
            $jumlah = min($it['max'], count($rows) + 2);
        @endphp
        <h3>{{ $it['l'] }} <small>(maks. {{ $it['max'] }}; baris kosong diabaikan)</small></h3>
        <div id="rows">
        @for ($n = 0; $n < $jumlah; $n++)
            <div class="card" style="margin-bottom:.6rem" data-row>
                <b>{{ $it['l'] }} {{ $n + 1 }}</b>
                @foreach ($it['fields'] as $f)
                    {{ $field($f, 'i[' . $it['k'] . '][' . $n . '][' . $f['k'] . ']', $rows[$n][$f['k']] ?? null) }}
                @endforeach
            </div>
        @endfor
        </div>
    @endif

    <div class="field"><label class="label" for="catatan">Catatan perubahan (opsional)</label><input id="catatan" name="catatan" class="input" maxlength="500" value="{{ old('catatan') }}"></div>
    @error('form')<p class="err">{{ $message }}</p>@enderror
    <button class="btn btn-brand" type="submit">Simpan</button>
</form>
</div>

<div class="card">
    <h3>Kembalikan ke isi bawaan</h3>
    <form method="POST" action="{{ route('sa.landing.reset', $kunci) }}" onsubmit="return confirm('Kembalikan bagian ini ke isi bawaan? Isi yang sudah Anda ubah akan hilang.')">@csrf
        <button class="btn btn-sm btn-danger" type="submit">Kembalikan ke bawaan</button>
    </form>
</div>
@endsection
