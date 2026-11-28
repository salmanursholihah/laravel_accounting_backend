@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Karyawan')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.hr.employees.update', $id) : route('web.hr.employees.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')
    @foreach ($errors->get('components.*') as $messages)
        @foreach ($messages as $m)<div class="alert alert-err">{{ $m }}</div>@endforeach
    @endforeach

    <h3 style="margin:0 0 .75rem;font-size:.95rem">Data kontak</h3>
    @unless ($isEdit)
        <x-form.select name="contact_id" label="Kontak yang sudah ada" :options="$contactOptions" :value="null" placeholder="— Buat kontak baru —"
            hint="Pilih untuk menjadikan kontak yang ada sebagai karyawan; kode dan nama di bawah diabaikan." />
    @endunless
    <div class="grid2">
        <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" :required="$isEdit" />
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="150" :required="$isEdit" />
        <x-form.input name="telepon" label="Telepon" :value="$row['telepon'] ?? null" maxlength="40" />
        <x-form.input name="email" label="Email" type="email" :value="$row['email'] ?? null" maxlength="150" />
        <x-form.input name="kota" label="Kota" :value="$row['kota'] ?? null" maxlength="100" />
        <x-form.input name="npwp" label="NPWP" :value="$row['npwp'] ?? null" maxlength="30" />
    </div>
    <x-form.textarea name="alamat" label="Alamat" :value="$row['alamat'] ?? null" />

    <h3 style="margin:1rem 0 .75rem;font-size:.95rem">Data kepegawaian</h3>
    <div class="grid2">
        <x-form.input name="nik" label="NIK" :value="$row['nik'] ?? null" maxlength="40" />
        <x-form.input name="tanggal_masuk" label="Tanggal masuk" type="date" :value="$row['tanggal_masuk'] ?? null" />
        <x-form.input name="jabatan" label="Jabatan" :value="$row['jabatan'] ?? null" maxlength="100" />
        <x-form.input name="departemen" label="Departemen" :value="$row['departemen'] ?? null" maxlength="100" />
        <x-form.input name="gaji_pokok" label="Gaji pokok" type="number" step="0.01" min="0" :value="$row['gaji_pokok'] ?? '0'" />
        <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" :value="$row['status'] ?? 'aktif'" />
    </div>

    <h3 style="margin:1rem 0 .25rem;font-size:.95rem">Komponen gaji tetap</h3>
    <p class="hint" style="margin:0 0 .75rem">Isi nominal per komponen; kosongkan atau 0 bila tidak dipakai.</p>
    @forelse ($comps as $c)
        @php
            $nominal = $assigned[$c->id] ?? null;
            $nominal = $nominal !== null ? rtrim(rtrim($nominal, '0'), '.') : '';
        @endphp
        <div class="field">
            <label class="label" for="komponen_{{ $c->id }}">{{ $c->kode }} - {{ $c->nama }}@unless ($c->is_aktif) (nonaktif)@endunless</label>
            <input id="komponen_{{ $c->id }}" name="komponen[{{ $c->id }}]" type="number" step="0.01" min="0" class="input"
                   value="{{ old("komponen.{$c->id}", $nominal) }}">
            @unless ($c->is_aktif)
                <p class="hint">Komponen ini sudah nonaktif; menyimpan akan melepasnya dari karyawan.</p>
            @endunless
        </div>
    @empty
        <p class="hint">Belum ada komponen gaji aktif.</p>
    @endforelse

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.hr.employees.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
