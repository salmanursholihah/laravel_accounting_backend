@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Buat ') . $s['judul'])
@section('content')
<form method="POST" class="card"
      action="{{ $isEdit ? route("web.docs.{$doc}.update", $d->id) : route("web.docs.{$doc}.store") }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $d->version }}">
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$d->tanggal ? \Carbon\Carbon::parse($d->tanggal)->toDateString() : now()->toDateString()" />

        @if ($s['lines'])
            <x-form.select name="rekening_id" :label="$s['bank_label']" :options="$banks" :value="$d->{$s['bank_col']}"
                           :placeholder="$doc === 'expense' ? '— Tanpa rekening (dicatat sebagai utang) —' : '— Pilih rekening —'" />
            <x-form.select name="contact_id" label="Kontak" :options="$contacts" :value="$d->contact_id" placeholder="— Tanpa kontak —"
                           :hint="$doc === 'expense' ? 'Wajib bila beban dicatat sebagai utang (pemasok).' : null" />
            @if ($doc === 'expense')
                <x-form.select name="jenis_pembayaran" label="Cara pembayaran" :options="['kas_bank' => 'Kas/Bank (langsung dibayar)', 'utang' => 'Utang usaha (belum dibayar)']" :value="$d->jenis_pembayaran ?? 'kas_bank'" />
                <x-form.input name="no_faktur_pajak" label="No. faktur pajak" :value="$d->no_faktur_pajak" maxlength="50" hint="Wajib bila ada PPN Masukan yang dikreditkan." />
            @endif
        @elseif ($doc === 'supplier_transfer')
            <x-form.select name="contact_id" label="Pemasok" :options="app(\App\Support\Web\LookupOptions::class)->suppliers()" :value="$d->contact_id" placeholder="— Pilih pemasok —" />
            <x-form.select name="bank_account_id" label="Bayar dari rekening" :options="$banks" :value="$d->bank_account_id" placeholder="— Pilih rekening —" />
            <x-form.input name="rekening_tujuan_pemasok" label="Rekening tujuan pemasok" :value="$d->rekening_tujuan_pemasok" maxlength="60" hint="Nomor rekening pemasok, boleh kosong." />
            <x-form.input name="nominal" label="Nominal" :value="$d->nominal !== null ? rtrim(rtrim((string) $d->nominal, '0'), '.') : null" inputmode="decimal" hint="Pakai titik untuk desimal, mis. 1500000.50" />
            <x-form.input name="biaya_admin" label="Biaya admin bank" :value="($d->biaya_admin ?? null) !== null ? rtrim(rtrim((string) $d->biaya_admin, '0'), '.') : null" inputmode="decimal" hint="Boleh kosong. Dibebankan ke rekening bank." />
        @else
            <x-form.select name="rekening_asal_id" label="Dari rekening" :options="$banks" :value="$d->rekening_asal_id" placeholder="— Pilih rekening —" />
            <x-form.select name="rekening_tujuan_id" label="Ke rekening" :options="$banks" :value="$d->rekening_tujuan_id" placeholder="— Pilih rekening —" />
            <x-form.input name="nominal" label="Nominal" :value="$d->nominal !== null ? rtrim(rtrim((string) $d->nominal, '0'), '.') : null" inputmode="decimal" hint="Pakai titik untuk desimal, mis. 1500000.50" />
            <x-form.input name="biaya_admin" label="Biaya admin bank" :value="($d->biaya_admin ?? null) !== null ? rtrim(rtrim((string) $d->biaya_admin, '0'), '.') : null" inputmode="decimal" hint="Boleh kosong. Dibebankan ke rekening asal." />
        @endif
    </div>
    <x-form.input name="memo" label="Memo" :value="$d->memo" maxlength="500" />

    @if ($doc === 'expense')
        <x-form.checkbox name="dapat_dikreditkan" label="PPN Masukan dapat dikreditkan" :checked="$d->dapat_dikreditkan ?? true" />
    @endif

    @if ($s['lines'])
        <h3 style="margin:1rem 0 .5rem">Rincian</h3>
        <x-form.lines name="lines" :rows="$rows" :min="1" :totals="['nominal']" :columns="[
            ['key' => 'account_id', 'label' => $s['akun_label'], 'type' => 'select', 'options' => $accounts, 'placeholder' => '— Pilih akun —'],
            ['key' => 'deskripsi', 'label' => 'Deskripsi', 'type' => 'text'],
            ['key' => 'nominal', 'label' => 'Nominal (sebelum pajak)', 'type' => 'number', 'width' => '11rem'],
            ['key' => 'tax_code_id', 'label' => 'Pajak', 'type' => 'select', 'options' => $taxes, 'placeholder' => 'Tanpa pajak', 'width' => '11rem'],
        ]" />
        <p class="hint">Nominal baris adalah harga sebelum pajak; pajak dihitung saat disimpan. Pakai titik untuk desimal.</p>
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan Draft</button>
        <a href="{{ $isEdit ? route("web.docs.{$doc}.show", $d->id) : route("web.docs.{$doc}.index") }}" class="btn">Batal</a>
    </div>
</form>
@endsection
