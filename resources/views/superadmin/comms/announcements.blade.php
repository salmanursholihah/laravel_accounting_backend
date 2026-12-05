@extends('superadmin.layout')
@section('title', 'Komunikasi')
@section('content')
@include('superadmin.comms._tabs')
<p class="hint">Pengumuman tampil sebagai banner teks di panel semua perusahaan pada rentang tampilnya (maksimal 3 banner, yang paling penting dulu). Pemberitahuan pemeliharaan menambahkan jadwal jendela pemeliharaan pada banner.</p>

@php $f = fn ($a = null) => [
    'jenis' => $a->jenis ?? 'pengumuman', 'judul' => $a->judul ?? '', 'isi' => $a->isi ?? '', 'tingkat' => $a->tingkat ?? 'info',
    'tampil_mulai' => \Illuminate\Support\Carbon::parse($a->tampil_mulai ?? now())->format('Y-m-d\TH:i'),
    'tampil_sampai' => ($a->tampil_sampai ?? null) ? \Illuminate\Support\Carbon::parse($a->tampil_sampai)->format('Y-m-d\TH:i') : '',
    'jadwal_mulai' => ($a->jadwal_mulai ?? null) ? \Illuminate\Support\Carbon::parse($a->jadwal_mulai)->format('Y-m-d\TH:i') : '',
    'jadwal_selesai' => ($a->jadwal_selesai ?? null) ? \Illuminate\Support\Carbon::parse($a->jadwal_selesai)->format('Y-m-d\TH:i') : '',
]; @endphp
@php
    $fields = function ($v) {
        return view('superadmin.comms._announcement-fields', ['v' => $v])->render();
    };
@endphp
<details><summary class="btn btn-sm btn-brand">Buat pengumuman / pemeliharaan</summary>
    <form method="POST" action="{{ route('sa.comms.announcements.store') }}" class="row">@csrf
        {!! $fields($f()) !!}
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
        <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
    </form>
</details>

<x-table>
    <x-slot:head><tr><th>Jenis</th><th>Judul</th><th>Tingkat</th><th>Tampil</th><th>Status</th></tr></x-slot:head>
    @forelse ($rows as $a)
        <tr>
            <td>{{ $a->jenis }}</td><td><b>{{ $a->judul }}</b><br><small>{{ \Illuminate\Support\Str::limit($a->isi, 100) }}</small></td><td>{{ $a->tingkat }}</td>
            <td>{{ $a->tampil_mulai }} - {{ $a->tampil_sampai ?? 'tanpa batas' }}</td><td>{{ $a->is_active ? 'aktif' : 'nonaktif' }}</td>
        </tr>
        <tr><td colspan="5">
            <details><summary class="btn btn-sm">Ubah</summary>
                <form method="POST" action="{{ route('sa.comms.announcements.update', $a->id) }}" class="row">@csrf @method('PUT')
                    {!! $fields($f($a)) !!}
                    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
                    <button class="btn btn-sm btn-brand" type="submit">Simpan</button>
                </form>
                <form method="POST" action="{{ route('sa.comms.announcements.toggle', $a->id) }}" class="row">@csrf
                    <input type="hidden" name="aktif" value="{{ $a->is_active ? 0 : 1 }}">
                    <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5"></div>
                    <button class="btn btn-sm" type="submit">{{ $a->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
            </details>
        </td></tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada pengumuman.</td></tr>
    @endforelse
</x-table>
{{ $rows->links() }}
@endsection
