@extends('superadmin.layout')
@section('title', $label)
@section('content')
<p class="hint">Sumber saat ini: <b>{{ $row ? 'Kustom v' . $row->versi : 'Bawaan (config)' }}</b>. Isi di bawah adalah yang akan dipakai perusahaan baru. Sistem menolak template yang merusak aturan (akun sistem wajib ada, induk harus header dan bertipe sama, tarif 0..1, dst.).</p>
<form method="POST" action="{{ route('sa.templates.update', $kunci) }}">@csrf @method('PUT')
    <textarea name="data" class="input" rows="26" style="width:100%;font-family:monospace;font-size:.85rem" spellcheck="false">{{ old('data', $json) }}</textarea>
    <div class="row"><div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5" maxlength="500"></div><button class="btn btn-brand btn-sm" type="submit">Simpan versi baru</button></div>
</form>
@if ($row)
    @include('superadmin.partials.reason-form', ['action' => route('sa.templates.reset', $kunci), 'label' => 'Kembalikan ke bawaan config', 'danger' => true])
@endif
<h3>Riwayat perubahan</h3>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Versi</th><th>Alasan</th></tr></x-slot:head>
    @forelse ($revisi as $r)<tr><td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i') }}</td><td>{{ $r->versi === 0 ? 'kembali ke bawaan' : 'v' . $r->versi }}</td><td>{{ $r->alasan }}</td></tr>
    @empty<tr><td colspan="3" class="empty">Belum ada perubahan.</td></tr>@endforelse
</x-table>
@endsection
