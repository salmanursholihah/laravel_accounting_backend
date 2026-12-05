@extends('superadmin.layout')
@section('title', 'Komunikasi: rincian pengiriman')
@section('content')
@include('superadmin.comms._tabs')
<p><a href="{{ route('sa.comms.email') }}">&larr; Kembali ke email massal</a></p>
<h3>{{ $mail->subjek }}</h3>
<p class="hint">Status per penerima. Alamat ditampilkan tersamar dan isi email tidak dicatat. Terkirim berarti diterima server surat keluar, bukan sudah dibaca. Target {{ $mail->jumlah_target }}, terkirim {{ (int) ($ringkas['terkirim'] ?? 0) }}, gagal {{ (int) ($ringkas['gagal'] ?? 0) }}.</p>
<p>
    <a href="{{ route('sa.comms.email.recipients', $mail->id) }}">Semua</a> |
    <a href="{{ route('sa.comms.email.recipients', [$mail->id, 'status' => 'terkirim']) }}">Terkirim</a> |
    <a href="{{ route('sa.comms.email.recipients', [$mail->id, 'status' => 'gagal']) }}">Gagal</a>
</p>
<x-table>
    <x-slot:head><tr><th>Penerima</th><th>Status</th><th>Jenis galat</th><th>Waktu</th></tr></x-slot:head>
    @forelse ($rows as $r)
        <tr><td>{{ $r->email_tersamar }}</td><td>{{ $r->status }}</td><td>{{ $r->galat_kelas ?? '-' }}</td><td>{{ $r->diproses_pada }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty">Belum ada catatan penerima.</td></tr>
    @endforelse
</x-table>
{{ $rows->links() }}
@endsection
