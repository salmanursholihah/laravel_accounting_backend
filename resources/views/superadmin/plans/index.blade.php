@extends('superadmin.layout')
@section('title', 'Paket & langganan')
@section('content')
@php $n = fn ($v) => $v === null ? 'tanpa batas' : number_format($v, 0, ',', '.'); @endphp
<p class="hint">Penagihan manual: paket dan masa aktif diatur di sini dan di halaman detail perusahaan. Perusahaan tanpa langganan (lama) dianggap tanpa batas sampai diberi paket. Langganan kedaluwarsa jatuh ke paket bawaan.</p>
<x-table>
    <x-slot:head><tr><th>Paket</th><th>Pengguna</th><th>Perusahaan/akun</th><th>Transaksi/bln</th><th>Berkas (MB)</th><th>Masa aktif</th><th>Trial</th><th>Fitur</th><th>Perusahaan</th><th>Status</th></tr></x-slot:head>
    @foreach ($plans as $p)
        <tr>
            <td><b>{{ $p->nama }}</b> <small>({{ $p->kode }})</small>@if ($p->is_default) <span class="badge">bawaan</span>@endif</td>
            <td>{{ $n($p->max_users) }}</td><td>{{ $n($p->max_companies) }}</td><td>{{ $n($p->max_tx_month) }}</td><td>{{ $n($p->max_file_mb) }}</td>
            <td>{{ $p->masa_aktif_hari ? $p->masa_aktif_hari . ' hari' : 'tanpa batas' }}</td><td>{{ $p->trial_days ? $p->trial_days . ' hari' : '-' }}</td>
            <td>{{ implode(', ', (array) json_decode($p->features_json ?? '[]', true)) ?: '-' }}</td>
            <td>{{ $pakai[$p->id] ?? 0 }}</td><td>{{ $p->is_active ? 'aktif' : 'nonaktif' }}</td>
        </tr>
        <tr><td colspan="10">
            <details><summary class="btn btn-sm">Ubah {{ $p->nama }}</summary>
                @include('superadmin.plans._form', ['action' => route('sa.plans.update', $p->id), 'p' => $p, 'flags' => $flags])
                <div class="row">
                    @if (! $p->is_default && $p->is_active)
                        @include('superadmin.partials.reason-form', ['action' => route('sa.plans.default', $p->id), 'label' => 'Jadikan paket bawaan'])
                    @endif
                    @if (! $p->is_default)
                        @include('superadmin.partials.reason-form', ['action' => route('sa.plans.toggle', $p->id), 'label' => $p->is_active ? 'Nonaktifkan paket' : 'Aktifkan paket', 'danger' => $p->is_active, 'extra' => new \Illuminate\Support\HtmlString('<input type="hidden" name="aktif" value="' . ($p->is_active ? 0 : 1) . '">')])
                    @endif
                </div>
            </details>
        </td></tr>
    @endforeach
</x-table>
<h3>Paket baru</h3>
<details><summary class="btn btn-sm btn-brand">Buat paket</summary>
    @include('superadmin.plans._form', ['action' => route('sa.plans.store'), 'p' => null, 'flags' => $flags])
</details>
@endsection
