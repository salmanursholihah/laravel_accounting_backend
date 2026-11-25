<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\IndexTaxCodeRequest;
use App\Http\Requests\Api\Accounting\StoreTaxCodeRequest;
use App\Http\Resources\TaxCodeResource;
use App\Models\TaxCode;
use App\Services\Accounting\Tax\TaxCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxCodeController extends Controller
{
    /** ?tanggal=YYYY-MM-DD hanya versi yang berlaku pada tanggal itu; ?aktif=1 hanya yang aktif. */
    public function index(IndexTaxCodeRequest $request): JsonResponse
    {
        $q = TaxCode::query()->orderBy('kode')->orderBy('berlaku_dari');
        if ($request->filled('tanggal')) {
            $t = $request->date('tanggal')->toDateString();
            $q->where('berlaku_dari', '<=', $t)->where(fn ($w) => $w->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $t));
        }
        if ($request->boolean('aktif')) {
            $q->where('is_aktif', true);
        }
        if ($request->filled('jenis')) {
            $q->where('jenis', $request->input('jenis'));
        }

        return response()->json(['data' => $q->get()->map(fn (TaxCode $t) => TaxCodeResource::make($t)->resolve())->values()]);
    }

    public function store(StoreTaxCodeRequest $request, TaxCodeService $taxes): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => TaxCodeResource::make($taxes->create($data, $request->user()))->resolve()], 201);
    }

    public function update(Request $request, int $id, TaxCodeService $taxes): JsonResponse
    {
        $tax = TaxCode::query()->findOrFail($id);

        $data = $request->validate([
            'nama' => ['sometimes', 'string', 'max:120'],
            'tarif' => ['sometimes', 'numeric', 'between:0,1'],
            'dpp_pembilang' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'dpp_penyebut' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'akun_penjualan_id' => ['sometimes', 'nullable', 'integer'],
            'akun_pembelian_id' => ['sometimes', 'nullable', 'integer'],
            'berlaku_dari' => ['sometimes', 'date'],
            'berlaku_sampai' => ['sometimes', 'nullable', 'date'],
            'is_aktif' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => TaxCodeResource::make($taxes->update($tax, $data, $request->user()))->resolve()]);
    }

    public function destroy(int $id, TaxCodeService $taxes): JsonResponse
    {
        $taxes->delete(TaxCode::query()->findOrFail($id));

        return response()->json(['message' => 'Kode pajak dihapus.']);
    }
}