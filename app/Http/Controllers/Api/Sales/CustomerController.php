<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Sales\IndexCustomerRequest;
use App\Http\Requests\Api\Sales\StoreCustomerRequest;
use App\Http\Requests\Api\Sales\UpdateCustomerRequest;
use App\Services\Sales\Customers\CustomerService;
use Illuminate\Http\JsonResponse;

/** Pelanggan (UC-28). Hak: fitur 'pelanggan' (Kasir boleh membuat cepat dari form faktur). */
class CustomerController extends Controller
{
    public function index(IndexCustomerRequest $request, CustomerService $svc): JsonResponse
    {
        return response()->json($svc->list($request->input('q'), $request->has('aktif') ? $request->boolean('aktif') : null, (int) $request->input('limit', 50), $request->integer('after_id') ?: null));
    }

    public function show(int $id, CustomerService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->find($id)]);
    }

    public function store(StoreCustomerRequest $request, CustomerService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->create($request->validated(), $request->user())], 201);
    }

    public function update(UpdateCustomerRequest $request, int $id, CustomerService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->update($id, $request->validated(), $request->user())]);
    }
}