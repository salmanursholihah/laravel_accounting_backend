@extends('superadmin.layout')
@section('title', $c->nama)
@section('content')
<div class="grid4">
    <div class="card kpi"><small>Status</small><b>{{ $c->status }}</b></div>
    <div class="card kpi"><small>Anggota aktif</small><b>{{ $agg['anggota'] }}</b></div>
    <div class="card kpi"><small>Jumlah transaksi (jurnal)</small><b>{{ number_format($agg['transaksi'], 0, ',', '.') }}</b></div>
    <div class="card kpi"><small>Ukuran data (jumlah baris inti)</small><b>{{ number_format($agg['baris_data'], 0, ',', '.') }}</b></div>
</div>
<div class="card" style="padding:1rem">
    <p><b>NPWP:</b> {{ $c->npwp ?? '-' }} · <b>Mode pajak:</b> {{ $c->is_pkp ? 'PKP' : 'Non-PKP' }} · <b>Mulai pembukuan:</b> {{ $c->tanggal_mulai_pembukuan?->format('d/m/Y') }}</p>
    <p><b>Pemilik:</b> @forelse ($owners as $o){{ $o->user?->name }} ({{ $o->user?->email }})@if (! $loop->last), @endif @empty - @endforelse</p>
    <p><b>Paket:</b> {{ $sub['mode'] === 'legacy' ? 'belum ada (tanpa batas)' : ($sub['plan']->nama ?? '-') . ($sub['mode'] === 'fallback' ? ' (bawaan, langganan berakhir)' : '') }}@if ($c->status_reason) · <b>Alasan status terakhir:</b> {{ $c->status_reason }} @endif</p>
</div>
<h3>Tindakan</h3>
@if ($c->status === 'active')
    @include('superadmin.partials.reason-form', ['action' => route('sa.companies.suspend', $c->public_id), 'label' => 'Tangguhkan perusahaan', 'danger' => true])
@endif
@if ($c->status === 'suspended')
    @include('superadmin.partials.reason-form', ['action' => route('sa.companies.activate', $c->public_id), 'label' => 'Aktifkan kembali'])
@endif
@if ($c->status !== 'closed')
    @include('superadmin.partials.reason-form', ['action' => route('sa.companies.close', $c->public_id), 'label' => 'Tutup perusahaan', 'danger' => true])
    @include('superadmin.partials.reason-form', ['action' => route('sa.companies.owner', $c->public_id), 'label' => 'Ganti pemilik', 'extra' => view('superadmin.partials.owner-select', ['members' => $members])])
@endif
@include('superadmin.partials.subscription', ['c' => $c, 'sub' => $sub, 'usage' => $usage, 'history' => $history, 'plans' => $plansAll, 'flags' => $flagsAll, 'overrides' => $overrides])
<h3>Anggota per role</h3>
@php $perRole = $members->where('status', 'active')->groupBy(fn ($m) => $m->role?->nama ?? '-')->map->count(); @endphp
<x-table>
    <x-slot:head><tr><th>Role</th><th>Anggota aktif</th></tr></x-slot:head>
    @forelse ($perRole as $nama => $jml)<tr><td>{{ $nama }}</td><td>{{ $jml }}</td></tr>@empty<tr><td colspan="2" class="na">Belum ada anggota aktif.</td></tr>@endforelse
</x-table>
<h3>Anggota</h3>
<x-table>
    <x-slot:head><tr><th>Nama</th><th>Email</th><th>Role</th><th>Status</th></tr></x-slot:head>
    @foreach ($members as $m)
        <tr><td>{{ $m->user?->name }}</td><td>{{ $m->user?->email }}</td><td>{{ $m->role?->nama }}</td><td>{{ $m->status }}</td></tr>
    @endforeach
</x-table>
<h3>Catatan internal</h3>
<form method="POST" action="{{ route('sa.companies.note', $c->public_id) }}" class="row">@csrf
    <div class="field" style="flex:1"><textarea name="catatan" class="input" rows="2" required maxlength="2000"></textarea></div>
    <button class="btn btn-sm btn-brand" type="submit">Simpan</button></form>
@foreach ($notes as $n)<p class="hint">{{ \Illuminate\Support\Carbon::parse($n->created_at)->format('d/m/Y H:i') }}: {{ $n->catatan }}</p>@endforeach
@endsection
