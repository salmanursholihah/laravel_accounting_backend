@extends('layouts.app')
@section('title', 'Rekening Kas/Bank')
@section('content')
<div class="head">
    <h2>Rekening kas / bank</h2>
    @if ($can['create'])
        <a href="{{ route('web.cashbank.accounts.create') }}" class="btn btn-brand">+ Tambah rekening</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="as_of" label="Saldo per tanggal" type="date" :value="$asOf" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Akun</th><th>Bank / No. rekening</th><th>Atas nama</th><th>Jenis</th><th class="r">Saldo</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($data['rekening'] as $b)
        <tr>
            <td><b>{{ $b['kode_akun'] }}</b> {{ $b['nama_akun'] }}</td>
            <td>{{ $b['nama_bank'] ?: '—' }}@if ($b['no_rekening']) <span class="hint">{{ $b['no_rekening'] }}</span>@endif</td>
            <td>{{ $b['atas_nama'] ?: '—' }}</td>
            <td>{{ $b['is_kas'] ? 'Kas' : 'Bank' }}</td>
            <td class="r">{{ number_format((float) $b['saldo'], 2, ',', '.') }}</td>
            <td><x-ui.badge :tone="$b['is_aktif'] ? 'ok' : 'off'">{{ $b['is_aktif'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.cashbank.accounts.edit', $b['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.cashbank.accounts.destroy', $b['id']) }}" class="inline"
                          onsubmit="return confirm('Hapus rekening ini? Rekening yang sudah punya transaksi tidak bisa dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada rekening kas/bank.</td></tr>
    @endforelse
    @if (count($data['rekening']))
        <tr><td colspan="4" class="r"><b>Total per {{ \Carbon\Carbon::parse($data['as_of'])->format('d/m/Y') }}</b></td><td class="r"><b>{{ number_format((float) $data['total'], 2, ',', '.') }}</b></td><td colspan="2"></td></tr>
    @endif
</x-table>
@endsection
