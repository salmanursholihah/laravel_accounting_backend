{{-- Sel angka laporan. Variabel: $cell (jumlah[, pembanding, selisih, persen]), $url (boleh null), $cmp (bool). --}}
<td class="r {{ (float) $cell['jumlah'] < 0 ? 'neg' : '' }}">@if (! empty($url))<a href="{{ $url }}">{{ \App\Support\Web\Fmt::rp($cell['jumlah']) }}</a>@else{{ \App\Support\Web\Fmt::rp($cell['jumlah']) }}@endif</td>
@if ($cmp)
    <td class="r">{{ \App\Support\Web\Fmt::rp($cell['pembanding'] ?? 0) }}</td>
    <td class="r {{ (float) ($cell['selisih'] ?? 0) < 0 ? 'neg' : '' }}">{{ \App\Support\Web\Fmt::rp($cell['selisih'] ?? 0) }}</td>
    <td class="r">{{ \App\Support\Web\Fmt::persen($cell['persen'] ?? null) }}</td>
@endif
