@extends('superadmin.layout')
@section('title', 'Komunikasi: email')
@section('content')
@include('superadmin.comms._tabs')
<p class="hint">Email massal dikirim sebagai teks biasa ke Owner perusahaan aktif (satu per alamat email), lewat antrean. Saat ini ada <b>{{ $penerima }}</b> penerima. Alamat email tidak ditampilkan di daftar ini dan tidak ada di log audit; hanya jumlahnya. Rincian per penerima (status saja, alamat tersamar) ada di tautan Rincian. Draf hanya bisa dikirim satu kali.</p>

<details><summary class="btn btn-sm btn-brand">Buat draf email massal</summary>
    <form method="POST" action="{{ route('sa.comms.email.store') }}" class="row">@csrf
        <div class="field"><label class="label">Subjek</label><input name="subjek" class="input" required maxlength="200"></div>
        <div class="field"><label class="label">Isi</label><textarea name="isi" class="input" rows="5" required maxlength="5000"></textarea></div>
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm btn-brand" type="submit">Simpan draf</button>
    </form>
</details>

<x-table>
    <x-slot:head><tr><th>Subjek</th><th>Status</th><th>Target</th><th>Terkirim</th><th>Gagal</th><th>Dikirim</th><th></th></tr></x-slot:head>
    @forelse ($mails as $m)
        <tr>
            <td><b>{{ $m->subjek }}</b><br><small>{{ \Illuminate\Support\Str::limit($m->isi, 80) }}</small></td><td>{{ $m->status }}</td>
            <td>{{ $m->jumlah_target }}</td><td>{{ $m->jumlah_terkirim }}</td><td>{{ $m->jumlah_gagal }}</td><td>{{ $m->dikirim_pada }}</td>
            <td>@if (in_array($m->status, ['mengirim', 'terkirim', 'sebagian_gagal'], true))<a href="{{ route('sa.comms.email.recipients', $m->id) }}">Rincian</a> @endif
                @if ($m->status === 'draft')
                @include('superadmin.partials.reason-form', ['action' => route('sa.comms.email.send', $m->id), 'label' => 'Kirim ke semua Owner', 'danger' => true])
            @endif</td>
        </tr>
        @if ($m->galat_json)<tr><td colspan="7"><small>Galat: {{ implode(' | ', (array) json_decode($m->galat_json, true)) }}</small></td></tr>@endif
    @empty
        <tr><td colspan="7" class="empty">Belum ada email massal.</td></tr>
    @endforelse
</x-table>

<h3>Templat email sistem</h3>
<p class="hint">Pengganti ditulis {nama_variabel}. Tanpa templat aktif, dipakai teks bawaan aplikasi.</p>
@foreach ($templates as $t)
    <details><summary class="btn btn-sm">{{ $t->nama }} <small>{{ $t->is_active ? 'aktif' : 'nonaktif' }}</small></summary>
        <form method="POST" action="{{ route('sa.comms.templates.update', $t->kode) }}" class="row">@csrf @method('PUT')
            <div class="field"><label class="label">Subjek</label><input name="subjek" class="input" required maxlength="200" value="{{ $t->subjek }}"></div>
            <div class="field"><label class="label">Isi</label><textarea name="isi" class="input" rows="6" required maxlength="5000">{{ $t->isi }}</textarea></div>
            <div class="field"><small>Variabel: {{ implode(', ', array_map(fn ($v) => '{' . $v . '}', (array) json_decode($t->variabel_json ?? '[]', true))) }}</small></div>
            <div class="field"><label class="label"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> Aktif</label></div>
            <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
            <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
        </form>
    </details>
@endforeach
@endsection
