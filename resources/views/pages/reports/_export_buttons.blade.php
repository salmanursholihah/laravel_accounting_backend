{{-- Batch 4: tombol PDF dan Excel. Variabel: $slug (kunci laporan di ReportExportController::REPORTS). Filter yang sedang dipakai ikut terbawa. --}}
@php
    $__rn = 'web.reports.export.' . $slug;
    $__q = collect(request()->query())->except(['cursor', 'page', 'format'])->all();
@endphp
@if (\Illuminate\Support\Facades\Route::has($__rn))
    <a class="btn btn-sm" href="{{ route($__rn, ['format' => 'pdf'] + $__q) }}" target="_blank" rel="noopener">PDF</a>
    <a class="btn btn-sm" href="{{ route($__rn, ['format' => 'xlsx'] + $__q) }}">Excel</a>
@endif
