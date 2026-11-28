{{-- Batch 4: kerangka PDF laporan (DomPDF). Khusus PDF, jadi memakai warna tetap, bukan variabel tema. Tanpa flex/grid/variabel CSS. --}}
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 36px 36px 46px 36px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: {{ $cols > 6 ? '7.5' : '8.5' }}pt; color: #14211E; }
    .co { font-size: 13pt; font-weight: bold; }
    .ttl { font-size: 11pt; font-weight: bold; margin-top: 2px; }
    .note { color: #444; margin-top: 2px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th { background: #E8ECEA; text-align: left; font-weight: bold; padding: 4px 5px; border-bottom: 1px solid #999; }
    td { padding: 3px 5px; border-bottom: 1px solid #E2E6E4; vertical-align: top; }
    tr { page-break-inside: avoid; }
    .r { text-align: right; white-space: nowrap; }
    tr.sec td { font-weight: bold; background: #F2F5F2; }
    tr.tot td { font-weight: bold; border-top: 1px solid #555; }
    thead { display: table-header-group; }
</style>
</head>
<body>
<div class="co">{{ $company }}</div>
<div class="ttl">{{ $title }}</div>
@foreach ($notes as $n)
    <div class="note">{{ $n }}</div>
@endforeach
@foreach ($tables as $t)
    <table>
        @if ($t['head'] !== [])
            <thead><tr>@foreach ($t['head'] as $c)<th class="{{ $c['r'] ? 'r' : '' }}">{{ $c['t'] }}</th>@endforeach</tr></thead>
        @endif
        <tbody>
        @foreach ($t['rows'] as $row)
            <tr class="{{ $row['cls'] }}">@foreach ($row['cells'] as $c)<td class="{{ $c['r'] ? 'r' : '' }}">{{ $c['t'] }}</td>@endforeach</tr>
        @endforeach
        </tbody>
    </table>
@endforeach
</body>
</html>
