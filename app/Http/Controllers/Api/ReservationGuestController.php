<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\ReservationGuest;
use App\Models\ReservationStatusLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Guests of a company reservation. The reservation's own check-in (key cards, arrival
 * date, room checks) admits the first arrivals and its check-out sends off whoever is
 * left; in between, each guest arrives and leaves on their own here.
 */
class ReservationGuestController extends Controller
{
    public function store(Request $request, Reservation $reservation): JsonResponse
    {
        if ($error = $this->ensureEditable($reservation)) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], ['name.required' => 'يرجى إدخال اسم النزيل']);

        $guest = $reservation->guests()->create(['name' => trim($data['name']), 'phone' => $data['phone'] ?? null]);
        $reservation->customer->rememberGuest($guest->name, $guest->phone);
        $this->log($reservation, "إضافة نزيل: {$guest->name}", $request);

        return response()->json($this->fresh($reservation), 201);
    }

    public function update(Request $request, Reservation $reservation, ReservationGuest $guest): JsonResponse
    {
        if ($error = $this->ensureEditable($reservation) ?? $this->ensureBelongs($reservation, $guest)) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], ['name.required' => 'يرجى إدخال اسم النزيل']);

        $guest->update(['name' => trim($data['name']), 'phone' => $data['phone'] ?? null]);

        return response()->json($this->fresh($reservation));
    }

    public function destroy(Request $request, Reservation $reservation, ReservationGuest $guest): JsonResponse
    {
        if ($error = $this->ensureEditable($reservation) ?? $this->ensureBelongs($reservation, $guest)) {
            return $error;
        }
        if ($guest->checked_in_at) {
            return response()->json(['message' => 'لا يمكن حذف نزيل سجّل وصوله'], 422);
        }

        $guest->delete();
        $this->log($reservation, "حذف نزيل: {$guest->name}", $request);

        return response()->json($this->fresh($reservation));
    }

    public function checkIn(Request $request, Reservation $reservation, ReservationGuest $guest): JsonResponse
    {
        if ($error = $this->ensureBelongs($reservation, $guest)) {
            return $error;
        }
        // The first arrival goes through the reservation's check-in (key cards, arrival date)
        if ($reservation->status !== 'checked_in') {
            return response()->json(['message' => 'سجّل وصول الحجز أولاً، ثم سجّل وصول باقي النزلاء'], 422);
        }
        if ($guest->checked_in_at) {
            return response()->json(['message' => 'تم تسجيل وصول هذا النزيل مسبقاً'], 422);
        }

        $guest->update(['checked_in_at' => now(), 'checked_in_by' => $request->user()?->id]);
        $this->log($reservation, "وصول نزيل: {$guest->name}", $request);

        return response()->json($this->fresh($reservation));
    }

    public function checkOut(Request $request, Reservation $reservation, ReservationGuest $guest): JsonResponse
    {
        if ($error = $this->ensureBelongs($reservation, $guest)) {
            return $error;
        }
        if ($reservation->status !== 'checked_in' || !$guest->checked_in_at || $guest->checked_out_at) {
            return response()->json(['message' => 'هذا النزيل غير مقيم حالياً'], 422);
        }

        // The last one out closes the reservation: key cards, cleaning, early checkout
        $othersInHouse = $reservation->guests()
            ->where('id', '<>', $guest->id)
            ->whereNotNull('checked_in_at')
            ->whereNull('checked_out_at')
            ->exists();
        if (!$othersInHouse) {
            return response()->json(['message' => 'هذا آخر نزيل مقيم — سجّل مغادرة الحجز بدلاً من ذلك'], 422);
        }

        $guest->update(['checked_out_at' => now(), 'checked_out_by' => $request->user()?->id]);
        $this->log($reservation, "مغادرة نزيل: {$guest->name}", $request);

        return response()->json($this->fresh($reservation));
    }

    private function ensureEditable(Reservation $reservation): ?JsonResponse
    {
        if (in_array($reservation->status, ['cancelled', 'checked_out'])) {
            return response()->json(['message' => 'لا يمكن تعديل نزلاء حجز ملغي أو منتهٍ'], 422);
        }
        if ($reservation->customer?->type !== 'company') {
            return response()->json(['message' => 'قائمة النزلاء متاحة لحجوزات الشركات فقط'], 422);
        }

        return null;
    }

    private function ensureBelongs(Reservation $reservation, ReservationGuest $guest): ?JsonResponse
    {
        return (int) $guest->reservation_id === (int) $reservation->id
            ? null
            : response()->json(['message' => 'النزيل غير موجود في هذا الحجز'], 404);
    }

    private function log(Reservation $reservation, string $notes, Request $request): void
    {
        ReservationStatusLog::create([
            'reservation_id' => $reservation->id,
            'notes' => $notes,
            'user_id' => $request->user()?->id,
        ]);
    }

    private function fresh(Reservation $reservation): Reservation
    {
        return $reservation->fresh()->load(['customer', 'rooms.type', 'transactions', 'guests']);
    }
}
