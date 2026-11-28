{{-- Satu bagian laporan (Aset, Pendapatan, dst). Variabel: $judul, $sec (rows,total), $cmp, $drill (closure baris => url|null). --}}
<tr class="sec"><td colspan="{{ $cmp ? 5 : 2 }}">{{ $judul }}</td></tr>
@forelse ($sec['rows'] as $r)
    <tr>
        <td class="sub">@if (! empty($r['kode']))<span class="kode">{{ $r['kode'] }}</span>@endif{{ $r['nama'] }}</td>
        @include('pages.reports._stmt_cells', ['cell' => $r, 'url' => $drill($r), 'cmp' => $cmp])
    </tr>
@empty
    <tr><td class="sub" colspan="{{ $cmp ? 5 : 2 }}"><span class="rpt-note">Tidak ada saldo.</span></td></tr>
@endforelse
<tr class="tot"><td>Total {{ $judul }}</td>@include('pages.reports._stmt_cells', ['cell' => $sec['total'], 'url' => null, 'cmp' => $cmp])</tr>
