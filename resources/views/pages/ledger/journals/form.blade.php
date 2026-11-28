@extends('layouts.app')
@section('title', 'Buat Jurnal Umum')
@section('content')
<form method="POST" class="card" action="{{ route('web.ledger.journals.store') }}">
    @csrf
    @include('pages.partials._form_errors')
    <p class="hint" style="margin:0 0 1rem">Jurnal umum langsung diposting saat disimpan dan tidak bisa diubah. Untuk membatalkan, gunakan Void (jurnal pembalik). Total debit harus sama dengan total kredit.</p>

    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="now()->toDateString()" />
        <x-form.input name="memo" label="Memo" maxlength="500" />
    </div>

    <h3 style="margin:1rem 0 .5rem">Baris jurnal</h3>
    <x-form.lines name="lines" :min="2" :totals="['debit', 'kredit']" :balance="['debit', 'kredit']" :columns="[
        ['key' => 'account_id', 'label' => 'Akun', 'type' => 'select', 'options' => $accounts, 'placeholder' => '— Pilih akun —'],
        ['key' => 'debit', 'label' => 'Debit', 'type' => 'number', 'width' => '10rem'],
        ['key' => 'kredit', 'label' => 'Kredit', 'type' => 'number', 'width' => '10rem'],
        ['key' => 'memo', 'label' => 'Memo baris', 'type' => 'text'],
        ['key' => 'contact_id', 'label' => 'Kontak', 'type' => 'select', 'options' => $contacts, 'placeholder' => '—', 'width' => '11rem'],
    ]" />
    <p class="hint">Satu baris hanya boleh berisi debit atau kredit. Pakai titik untuk desimal.</p>

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan &amp; posting</button>
        <a href="{{ route('web.ledger.journals.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
