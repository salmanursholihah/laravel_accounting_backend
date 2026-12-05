@extends('layouts.app')
@section('title', 'Preferensi')
@section('content')
<div class="head"><h2>Preferensi perusahaan</h2></div>
<form method="POST" class="card" action="{{ route('web.settings.preferences.update') }}">
    @csrf
    @method('PUT')
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.select name="mode_pajak" label="Mode pajak" :options="['pkp' => 'PKP', 'non_pkp' => 'Non-PKP']" :value="$row['mode_pajak']" />
        <x-form.select name="metode_persediaan" label="Metode persediaan" :options="['average' => 'Rata-rata', 'fifo' => 'FIFO']" :value="$row['metode_persediaan']"
            :hint="$locked ? 'Terkunci: sudah ada transaksi stok.' : null" />
        <x-form.input name="toleransi_kirim_persen" label="Toleransi kirim (%)" type="number" step="0.01" min="0" max="100" :value="$row['toleransi_kirim_persen']" />
        <x-form.select name="aturan_awal_penyusutan" label="Awal penyusutan aset" :options="['acquisition_month' => 'Bulan perolehan', 'next_month' => 'Bulan berikutnya']" :value="$row['aturan_awal_penyusutan']" />
        <x-form.select name="tanggal_void_periode_terkunci" label="Tanggal void di periode terkunci" :options="['today' => 'Hari ini', 'next_open_period' => 'Periode terbuka berikutnya']" :value="$row['tanggal_void_periode_terkunci']" />
        <x-form.select name="kebijakan_draft_akhir_bulan" label="Draft saat akhir bulan" :options="['warn' => 'Peringatkan', 'block' => 'Blokir']" :value="$row['kebijakan_draft_akhir_bulan']" />
    </div>
    <x-form.checkbox name="izinkan_stok_minus" label="Izinkan stok minus" :checked="(bool) $row['izinkan_stok_minus']" />

    @if ($canSave)
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan</button></div>
    @else
        <p class="hint">Anda tidak punya hak mengubah preferensi.</p>
    @endif
</form>

{{-- ===== Akun Default ===== --}}
<div class="head" id="akun-default" style="margin-top:1.5rem"><h2>Akun default</h2></div>
<p class="hint" style="margin-bottom:.75rem">
    Akun yang dipakai jurnal otomatis. Pilihan hanya akun aktif, bukan induk, dengan tipe yang sesuai.
    Akun baru dibuat di <a href="{{ route('web.ledger.accounts.index') }}">Akun Perkiraan</a>.
</p>

@if ($errors->akun->any())
    <div class="alert alert-err" role="alert">{{ $errors->akun->first() }}</div>
@endif

@php($belum = collect($systemRows)->filter(fn ($r) => ! $r['account'])->count())
@if ($belum > 0)
    <div class="alert alert-err" role="status">{{ $belum }} akun default belum diatur. Dokumen yang membutuhkannya tidak bisa diposting.</div>
@endif

<form method="POST" action="{{ route('web.settings.preferences.system-accounts.update') }}">
    @csrf
    @method('PUT')
    <x-table>
        <x-slot:head>
            <tr><th>Fungsi</th><th>Akun</th><th>Status</th><th class="r">Aksi</th></tr>
        </x-slot:head>
        @foreach ($systemRows as $r)
            @php($k = $r['kunci_akun'])
            <tr>
                <td><b>{{ $r['label'] }}</b></td>
                <td>
                    <select name="akun[{{ $k }}]" class="input" aria-label="Akun untuk {{ $r['label'] }}" @disabled(! $canSave)>
                        <option value="">{{ $r['account'] ? '- pilih akun -' : '- belum diatur -' }}</option>
                        @foreach ($r['options'] as $id => $text)
                            <option value="{{ $id }}" @selected((string) ($r['account']['id'] ?? '') === (string) $id)>{{ $text }}</option>
                        @endforeach
                    </select>
                </td>
                <td>
                    @if ($r['account'])
                        <x-ui.badge tone="ok">Diatur</x-ui.badge>
                    @else
                        <x-ui.badge>Belum diatur</x-ui.badge>
                    @endif
                </td>
                <td class="r">
                    @if (! $r['account'] && $r['standar'] && $canSave && $canCreateAccount)
                        <button type="submit" form="buat-{{ $k }}" class="btn btn-sm"
                                title="Buat akun {{ $r['standar']['kode'] }} {{ $r['standar']['nama'] }} lalu petakan otomatis">
                            Buat akun standar
                        </button>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-table>

    @if ($canSave)
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan akun default</button></div>
    @else
        <p class="hint">Anda tidak punya hak mengubah preferensi.</p>
    @endif
</form>

{{-- Form terpisah (HTML tidak mengizinkan form bersarang); tombol di tabel menunjuk ke sini lewat atribut form="". --}}
@if ($canSave && $canCreateAccount)
    @foreach ($systemRows as $r)
        @if (! $r['account'] && $r['standar'])
            <form id="buat-{{ $r['kunci_akun'] }}" method="POST" style="display:none"
                  action="{{ route('web.settings.preferences.system-accounts.create', $r['kunci_akun']) }}">
                @csrf
            </form>
        @endif
    @endforeach
@endif
@endsection
