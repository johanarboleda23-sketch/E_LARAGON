<?php

namespace App\Http\Controllers;

use App\Models\EmployeeLoan;
use App\Models\ThirdParty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeLoanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['third_party_id' => 'required|exists:third_parties,id']);

        $loans = EmployeeLoan::where('third_party_id', $data['third_party_id'])
            ->where('active', true)
            ->where('balance', '>', 0)
            ->orderBy('granted_date')
            ->get(['id', 'amount', 'balance', 'description', 'granted_date']);

        return response()->json(['loans' => $loans]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'third_party_id' => 'required|exists:third_parties,id',
            'amount' => 'required|numeric|min:1',
            'description' => 'nullable|string|max:255',
            'granted_date' => 'nullable|date',
        ]);

        $employee = ThirdParty::where('is_employee', true)->findOrFail($data['third_party_id']);

        $loan = EmployeeLoan::create([
            'third_party_id' => $employee->id,
            'amount' => $data['amount'],
            'balance' => $data['amount'],
            'description' => $data['description'] ?? null,
            'granted_date' => $data['granted_date'] ?? now()->toDateString(),
            'active' => true,
        ]);

        return response()->json(['loan' => $loan], 201);
    }
}
