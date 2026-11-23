<?php

namespace App\Modules\CashBank\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CashBank\Statements\BankStatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rekening Koran (UC-26): daftar, lihat, simpan (baris sudah terstruktur; CSV dipetakan di layar), hapus. */
class BankStatementController extends Controller
{
    public function index(Request $request, BankStatementService $svc): JsonResponse
    {
        $d = $request->validate(['bank_account_id' => ['sometimes', 'integer'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        [$rows, $next] = $svc->list(isset($d['bank_account_id']) ? (int) $d['bank_account_id'] : null, isset($d['before_id']) ? (int) $d['before_id'] : null, (int) ($d['limit'] ?? 50));

        return response()->json(['data' => $rows, 'next_before_id' => $next]);
    }

    public function store(Request $request, BankStatementService $svc): JsonResponse
    {
        $d = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'periode_mulai' => ['required', 'date_format:Y-m-d'],
            'periode_selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:periode_mulai'],
            'saldo_awal' => ['required', 'numeric'],
            'saldo_akhir' => ['required', 'numeric'],
            'sumber' => ['sometimes', 'in:impor,manual'],
            'baris' => ['required', 'array', 'min:1', 'max:' . BankStatementService::MAX_BARIS],
            'baris.*.tanggal' => ['required', 'date_format:Y-m-d'],
            'baris.*.deskripsi' => ['nullable', 'string', 'max:500'],
            'baris.*.debit' => ['nullable', 'numeric', 'min:0'],
            'baris.*.kredit' => ['nullable', 'numeric', 'min:0'],
            'baris.*.saldo' => ['nullable', 'numeric'],
        ]);

        return response()->json(['data' => $svc->create($d, $request->user())], 201);
    }

    public function show(int $id, BankStatementService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->show($id)]);
    }

    public function destroy(Request $request, int $id, BankStatementService $svc): JsonResponse
    {
        $svc->delete($id, $request->user());

        return response()->json(null, 204);
    }
}
