<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CleaningStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CleaningStaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $staff = CleaningStaff::query()
            ->when($request->boolean('active'), fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return response()->json($staff);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], ['name.required' => 'يرجى إدخال اسم العامل']);

        return response()->json(CleaningStaff::create($data), 201);
    }

    public function update(Request $request, CleaningStaff $cleaningStaff): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.required' => 'يرجى إدخال اسم العامل']);

        $cleaningStaff->update($data);

        return response()->json($cleaningStaff);
    }

    /**
     * A worker with cleanings on record is deactivated instead, so their history stays.
     */
    public function destroy(CleaningStaff $cleaningStaff): JsonResponse
    {
        if ($cleaningStaff->records()->exists()) {
            $cleaningStaff->update(['is_active' => false]);
            return response()->json(['message' => 'تم إيقاف العامل — له سجل نظافة محفوظ', 'deactivated' => true]);
        }

        $cleaningStaff->delete();

        return response()->json(['message' => 'تم حذف العامل']);
    }
}
