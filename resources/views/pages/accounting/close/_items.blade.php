@php
    $tone = ['ok' => 'ok', 'warning' => 'off', 'failed' => 'off', 'na' => 'off'];
    $label = ['ok' => 'Lulus', 'warning' => 'Peringatan', 'failed' => 'Gagal', 'na' => 'Belum tersedia'];
    $flat = function ($v) {
        if (is_array($v)) {
            $parts = [];
            foreach ($v as $k => $x) {
                $parts[] = is_array($x) ? (is_int($k) ? '' : "{$k}: ") . collect($x)->map(fn ($y) => is_scalar($y) ? $y : json_encode($y, JSON_UNESCAPED_UNICODE))->implode(', ') : (is_int($k) ? $x : "{$k}: {$x}");
            }
            return implode('; ', $parts);
        }
        return $v;
    };
@endphp
<x-table>
    <x-slot:head>
        <tr><th>Pemeriksaan</th><th>Hasil</th><th>Keterangan</th></tr>
    </x-slot:head>
    @foreach ($items as $it)
        <tr>
            <td><b>{{ $it['label'] }}</b></td>
            <td><x-ui.badge :tone="$tone[$it['status']] ?? 'off'">{{ $label[$it['status']] ?? $it['status'] }}</x-ui.badge></td>
            <td>
                {{ $it['pesan'] }}
                @if (! empty($it['detail']))
                    @foreach ($it['detail'] as $k => $v)
                        <div class="hint">{{ str_replace('_', ' ', $k) }}: {{ $flat($v) }}</div>
                    @endforeach
                @endif
            </td>
        </tr>
    @endforeach
</x-table>
