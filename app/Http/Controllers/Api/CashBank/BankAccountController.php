<?php

namespace App\Http\Controllers\Api\CashBank;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CashBank\StoreBankAccountRequest;
use App\Http\Requests\Api\CashBank\UpdateBankAccountRequest;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\CashBank\History\BankHistoryService;
use App\Models\BankAccount;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Master Rekening Kas/Bank. Pemilih rekening di form dokumen boleh dibaca siapa pun yang bisa membuat dokumen Kas & Bank. */
class BankAccountController extends Controller
{
    /** Fitur yang membutuhkan daftar rekening (Kasir hanya punya penerimaan/pembayaran/transfer_bank). */
    private const READ_FEATURES = ['penerimaan', 'pembayaran', 'transfer_bank', 'pencatatan_beban', 'pembayaran_pembelian', 'penerimaan_penjualan', 'histori_bank', 'akun_perkiraan', 'rekonsiliasi_bank', 'rekening_koran'];

    public function index(Request $request, PermissionChecker $perm, BankHistoryService $service): JsonResponse
    {
        $user = $request->user();
        $allowed = collect(self::READ_FEATURES)->contains(fn ($f) => $perm->can($user, $f, 'view'));
        abort_unless($allowed, 403, 'Anda tidak punya akses ke fitur ini.');

        $request->validate(['as_of' => ['sometimes', 'date'], 'aktif' => ['sometimes', 'boolean']]);

        // saldo hanya untuk yang boleh melihat laporan kas/bank; pemilih form cukup daftar
        $withBalance = $perm->can($user, 'histori_bank', 'view') || $perm->can($user, 'akun_perkiraan', 'view');
        $data = $service->balances($request->input('as_of'), $request->boolean('aktif'));
        if (! $withBalance) {
            $data['rekening'] = array_map(fn ($r) => array_diff_key($r, ['saldo' => 1]), $data['rekening']);
            unset($data['total']);
        }

        return response()->json(['data' => $data]);
    }

    public function store(StoreBankAccountRequest $request, BankAccountService $service, BankHistoryService $history): JsonResponse
    {
        $data = $request->validated();

        $bank = $service->create($data, $request->user());

        return response()->json(['data' => $history->present($bank->load('account'))], 201);
    }

    public function update(UpdateBankAccountRequest $request, int $id, BankAccountService $service, BankHistoryService $history): JsonResponse
    {
        $data = $request->validated();

        $bank = $service->update(BankAccount::query()->findOrFail($id), $data, $request->user());

        return response()->json(['data' => $history->present($bank->load('account'))]);
    }

    public function destroy(int $id, BankAccountService $service): JsonResponse
    {
        $service->delete(BankAccount::query()->findOrFail($id));

        return response()->json(null, 204);
    }
}
