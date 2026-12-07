<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\BudgetRequest;
use App\Services\Ledger\Budgets\BudgetRequestExcel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduh Excel untuk satu dokumen RAB (Tahunan, Bulanan, ringkas). Hak sama dengan cetak PDF: 'pengajuan_anggaran,print'.
 * Pencarian dokumen memakai query yang sama dengan cetak PDF (BudgetRequest::query()->findOrFail), jadi batas perusahaan ikut.
 */
class BudgetRequestExcelController extends Controller
{
    public const FITUR = 'pengajuan_anggaran';

    public function __invoke(Request $request, BudgetRequestExcel $excel, int $id): BinaryFileResponse
    {
        $req = BudgetRequest::query()->findOrFail($id);
        $path = $excel->file($req, $request->user());

        return response()->download($path, $excel->filename($req), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
