@extends('layouts.app')
@section('title', 'Transaksi Berulang')
@section('content')
<div class="head">
    <h2>Transaksi berulang</h2>
    @if ($can['create'])
        <a href="{{ route('web.hr.recurring.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="status" label="Status" :options="['aktif' => 'Aktif', 'jeda' => 'Dijeda', 'selesai' => 'Selesai']" :value="$filters['status']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Jenis dokumen</th><th>Jadwal</th><th>Jalan berikut</th><th>Terakhir</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        <tr>
            <td><b>{{ $t['nama'] }}</b></td>
            <td>{{ $jenis[$t['doc_type']] ?? $t['doc_type'] }}</td>
            <td>Tiap {{ $t['interval'] }} {{ strtolower($frekuensi[$t['frekuensi']] ?? $t['frekuensi']) }}</td>
            <td>{{ $t['run_berikut'] ?? '—' }}</td>
            <td>{{ $t['terakhir_run'] ?? '—' }}</td>
            <td><x-ui.badge :tone="$t['status'] === 'aktif' ? 'ok' : 'off'">{{ ['aktif' => 'Aktif', 'jeda' => 'Dijeda', 'selesai' => 'Selesai'][$t['status']] ?? $t['status'] }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.hr.recurring.edit', $t['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.hr.recurring.destroy', $t['id']) }}" class="inline"
                          onsubmit="return confirm('Hapus template ini beserta riwayat jalannya? Dokumen yang sudah dibuat tidak ikut terhapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada transaksi berulang.</td></tr>
    @endforelse
</x-table>
@endsection
