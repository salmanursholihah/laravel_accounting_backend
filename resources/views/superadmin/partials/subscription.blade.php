{{-- Props: $c (Company), $sub (array dari PlanResolver::for), $history, $plans, $flags, $overrides --}}
<h3>Paket & langganan</h3>
<div class="card" style="padding:1rem">
    @if ($sub['mode'] === 'legacy')
        <p><b>Belum punya langganan</b> (perusahaan lama): tanpa batas, semua fitur aktif sampai paket ditetapkan.</p>
    @else
        <p><b>Paket berlaku:</b> {{ $sub['plan']->nama ?? '-' }}@if ($sub['mode'] === 'fallback') <span class="na">(langganan kedaluwarsa/dibatalkan, memakai paket bawaan)</span>@endif
            @if ($sub['subscription']) · {{ $sub['subscription']->status }} · {{ $sub['subscription']->mulai_pada }} s.d. {{ $sub['subscription']->berakhir_pada ?? 'tanpa batas' }}@endif</p>
        @if ($sub['plan'])<p>Pengguna: {{ $usage['pengguna'] }}/{{ $sub['plan']->max_users ?? '∞' }} · Transaksi bulan ini: {{ $usage['transaksi'] }}/{{ $sub['plan']->max_tx_month ?? '∞' }}</p>@endif
    @endif
</div>
@if ($c->status !== 'closed')
    @include('superadmin.partials.reason-form', ['action' => route('sa.companies.subscription', $c->public_id), 'label' => 'Tetapkan / naikkan / turunkan paket', 'extra' => view('superadmin.partials.subscription-fields', ['plans' => $plans])])
    @if ($sub['subscription'] && $sub['subscription']->berakhir_pada)
        @include('superadmin.partials.reason-form', ['action' => route('sa.companies.extend', $c->public_id), 'label' => 'Perpanjang masa aktif', 'extra' => new \Illuminate\Support\HtmlString('<div class="field"><label class="label">Berakhir pada</label><input type="date" name="berakhir" class="input" required></div>')])
    @endif
@endif
<h4>Feature flag perusahaan</h4>
<x-table>
    <x-slot:head><tr><th>Flag</th><th>Efektif</th><th>Override</th><th></th></tr></x-slot:head>
    @foreach ($flags as $f)
        <tr><td>{{ $f->nama }}</td><td>{{ app(\App\Services\Platform\Plans\FeatureFlags::class)->enabled($c->getKey(), $f->kode) ? 'aktif' : 'nonaktif' }}</td>
            <td>{{ isset($overrides[$f->kode]) ? ($overrides[$f->kode]->enabled ? 'dipaksa aktif' : 'dipaksa nonaktif') : 'ikuti paket' }}</td>
            <td>@include('superadmin.partials.reason-form', ['action' => route('sa.companies.override', $c->public_id), 'label' => 'Ubah', 'extra' => view('superadmin.partials.override-fields', ['kode' => $f->kode])])</td></tr>
    @endforeach
</x-table>
<h4>Riwayat langganan</h4>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Paket</th><th>Jenis</th><th>Status</th><th>Periode</th><th>Alasan</th></tr></x-slot:head>
    @forelse ($history as $h)<tr><td>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('d/m/Y H:i') }}</td><td>{{ $h->plan_nama }}</td><td>{{ $h->jenis }}</td><td>{{ $h->status }}</td><td>{{ $h->mulai_pada }} - {{ $h->berakhir_pada ?? '∞' }}</td><td>{{ $h->alasan }}</td></tr>
    @empty<tr><td colspan="6" class="empty">Belum ada riwayat.</td></tr>@endforelse
</x-table>
