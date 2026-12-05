@extends('superadmin.layout')
@section('title', 'Peta akun sistem')
@section('content')
<p class="hint">Baca saja. Kunci akun sistem dipakai langsung oleh aturan posting jurnal di kode, jadi menambah atau menghapus kunci butuh rilis. Pemetaan ke akun nyata dilakukan tiap perusahaan di pengaturan mereka. Di sini hanya jumlah perusahaan yang sudah memetakan (dari {{ $perusahaan }} perusahaan aktif); tidak ada nama akun atau saldo.</p>
<x-table>
    <x-slot:head><tr><th>Kunci</th><th>Label</th><th>Tipe akun yang boleh</th><th>Perusahaan yang sudah memetakan</th></tr></x-slot:head>
    @foreach ($akun as $kunci => $a)
        <tr><td>{{ $kunci }}</td><td>{{ $a['label'] }}</td><td>{{ implode(', ', $a['tipe']) }}</td><td>{{ $dipetakan[$kunci] ?? 0 }}</td></tr>
    @endforeach
</x-table>
@endsection
