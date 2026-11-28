{{-- Baris subtotal (Laba Kotor, Laba Usaha, Laba Bersih). Variabel: $label, $cell, $cmp. --}}
<tr class="tot"><td>{{ $label }}</td>@include('pages.reports._stmt_cells', ['cell' => $cell, 'url' => null, 'cmp' => $cmp])</tr>
