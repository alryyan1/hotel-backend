<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GeneralServiceRequest;
use App\Models\Reservation;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Http\Request;

class GeneralServiceRequestController extends Controller
{
    public function __construct(private WhatsAppCloudApiService $whatsappService)
    {
    }

    /**
     * Rooms a guest can pick from: every room attached to a currently
     * checked-in reservation, for the guest "which room am I in" step.
     */
    public function occupiedRooms()
    {
        $reservations = Reservation::query()
            ->where('status', 'checked_in')
            ->with('rooms')
            ->get();

        $rooms = [];
        foreach ($reservations as $reservation) {
            foreach ($reservation->rooms as $room) {
                $rooms[] = [
                    'room_id' => $room->id,
                    'number' => $room->number,
                    'reservation_id' => $reservation->id,
                ];
            }
        }

        usort($rooms, fn ($a, $b) => strnatcmp($a['number'], $b['number']));

        return response()->json($rooms);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'reservation_id' => ['required', 'exists:reservations,id'],
            'room_id' => ['required', 'exists:rooms,id'],
            'general_service_id' => ['required', 'exists:general_services,id'],
        ]);

        $serviceRequest = GeneralServiceRequest::create([
            ...$data,
            'status' => 'pending',
        ]);

        $serviceRequest->load(['room', 'generalService']);

        $this->whatsappService->sendGeneralServiceRequestTemplate($serviceRequest);

        return response()->json($serviceRequest, 201);
    }
}
