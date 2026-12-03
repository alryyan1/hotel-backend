<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GeneralService;
use Illuminate\Http\Request;

class GeneralServiceController extends Controller
{
    /**
     * Admin listing (Settings management) — all services, active or not.
     */
    public function index()
    {
        return response()->json(GeneralService::orderBy('sort_order')->orderBy('id')->get());
    }

    /**
     * Guest-facing listing — active services only, in display order.
     */
    public function publicIndex()
    {
        return response()->json(
            GeneralService::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $service = GeneralService::create($validated);
        return response()->json($service, 201);
    }

    public function update(Request $request, GeneralService $generalService)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $generalService->update($validated);
        return response()->json($generalService);
    }

    public function destroy(GeneralService $generalService)
    {
        if ($generalService->requests()->exists()) {
            return response()->json(['message' => 'لا يمكن حذف هذه الخدمة نظراً لارتباطها بطلبات نزلاء مسجلة'], 422);
        }

        $generalService->delete();
        return response()->json(null, 204);
    }
}
