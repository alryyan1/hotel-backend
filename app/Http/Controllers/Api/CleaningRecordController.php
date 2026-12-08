<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CleaningNotification;
use App\Models\CleaningRecord;
use App\Models\CleaningStaff;
use App\Models\Room;
use App\Models\RoomStatus;
use App\Services\AvailableRoomsService;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CleaningRecordController extends Controller
{
    /**
     * Cleaning log, newest first, filterable by date range, room and worker.
     */
    public function index(Request $request): JsonResponse
    {
        $records = $this->filtered($request)
            ->with(['room:id,number', 'recorder:id,name', 'staff'])
            ->orderByDesc('cleaned_at')
            ->paginate(min((int) $request->get('per_page', 20), 100));

        return response()->json($records);
    }

    /**
     * Per worker, for the same filters: cleanings done and average supervisor rating.
     */
    public function summary(Request $request): JsonResponse
    {
        $recordIds = $this->filtered($request)->pluck('id');

        $rows = DB::table('cleaning_record_staff')
            ->whereIn('cleaning_record_id', $recordIds)
            ->when($request->filled('staff_id'), fn ($q) => $q->where('cleaning_staff_id', $request->staff_id))
            ->groupBy('cleaning_staff_id')
            ->select(
                'cleaning_staff_id',
                DB::raw('COUNT(*) as cleanings'),
                DB::raw('COUNT(rating) as rated'),
                DB::raw('AVG(rating) as average_rating')
            )
            ->get();

        $names = CleaningStaff::whereIn('id', $rows->pluck('cleaning_staff_id'))->pluck('name', 'id');

        return response()->json($rows->map(fn ($r) => [
            'staff_id' => $r->cleaning_staff_id,
            'name' => $names[$r->cleaning_staff_id] ?? '-',
            'cleanings' => (int) $r->cleanings,
            'rated' => (int) $r->rated,
            'average_rating' => $r->average_rating !== null ? round((float) $r->average_rating, 1) : null,
        ])->sortByDesc('cleanings')->values());
    }

    /**
     * "تمت النظافة": record who cleaned the room, mark it available again and close
     * its pending cleaning alerts. Ratings are saved only for supervisors.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'exists:rooms,id'],
            'staff_ids' => ['required', 'array', 'min:1'],
            'staff_ids.*' => ['integer', 'exists:cleaning_staff,id'],
            'ratings' => ['nullable', 'array'],
            'ratings.*' => ['nullable', 'integer', 'min:1', 'max:5'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'staff_ids.required' => 'يرجى اختيار من قام بالنظافة',
            'staff_ids.min' => 'يرجى اختيار من قام بالنظافة',
        ]);

        $user = $request->user();
        $canRate = CleaningRecord::canRate($user);
        $room = Room::with('status')->findOrFail($data['room_id']);

        $record = DB::transaction(function () use ($data, $user, $canRate, $room) {
            $record = CleaningRecord::create([
                'room_id' => $room->id,
                'recorded_by' => $user?->id,
                'cleaned_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $staff = [];
            foreach (array_unique($data['staff_ids']) as $staffId) {
                $rating = $canRate ? ($data['ratings'][$staffId] ?? null) : null;
                $staff[$staffId] = [
                    'rating' => $rating,
                    'rated_by' => $rating ? $user?->id : null,
                    'rated_at' => $rating ? now() : null,
                ];
            }
            $record->staff()->attach($staff);

            // The room is clean: back to available, unless it is under maintenance
            if (($room->status->code ?? null) === 'cleaning') {
                $emptyId = RoomStatus::where('code', 'empty')->value('id');
                if ($emptyId) {
                    $room->update(['room_status_id' => $emptyId]);
                }
            }

            CleaningNotification::where('room_id', $room->id)
                ->where('status', 'pending')
                ->update(['status' => 'completed', 'completed_at' => now(), 'notes' => $data['notes'] ?? null]);

            return $record;
        });

        return response()->json($record->load(['room:id,number', 'recorder:id,name', 'staff']), 201);
    }

    /**
     * Supervisor rating of each worker on a cleaning (permission: /cleaning/rate).
     */
    public function rate(Request $request, CleaningRecord $cleaningRecord): JsonResponse
    {
        if (!CleaningRecord::canRate($request->user())) {
            return response()->json(['message' => 'ليس لديك صلاحية تقييم عمّال النظافة'], 403);
        }

        $data = $request->validate([
            'ratings' => ['required', 'array'],
            'ratings.*' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        $attached = $cleaningRecord->staff()->pluck('cleaning_staff.id')->all();
        foreach ($data['ratings'] as $staffId => $rating) {
            if (!in_array((int) $staffId, $attached)) {
                continue;
            }
            $cleaningRecord->staff()->updateExistingPivot($staffId, [
                'rating' => $rating,
                'rated_by' => $rating ? $request->user()->id : null,
                'rated_at' => $rating ? now() : null,
            ]);
        }

        return response()->json($cleaningRecord->fresh()->load(['room:id,number', 'recorder:id,name', 'staff']));
    }

    /**
     * Rooms the supervisor's 08:00 message lists, with a manual "send now".
     */
    public function availableRooms(AvailableRoomsService $service): JsonResponse
    {
        return response()->json($service->availableRooms()->map(fn ($room) => [
            'id' => $room->id,
            'number' => $room->number,
        ])->values());
    }

    public function sendAvailableRooms(WhatsAppCloudApiService $whatsapp): JsonResponse
    {
        $result = $whatsapp->sendAvailableRoomsToSupervisor();

        if (($result['recipients'] ?? 0) === 0) {
            return response()->json(['message' => 'لا يوجد رقم مشرف نظافة مضاف في الإعدادات'], 422);
        }

        return response()->json($result + [
            'message' => "تم الإرسال إلى {$result['sent']} من {$result['recipients']}",
        ]);
    }

    private function filtered(Request $request)
    {
        return CleaningRecord::query()
            ->when($request->filled('date_from'), fn ($q) => $q->where('cleaned_at', '>=', Carbon::parse($request->date_from)->startOfDay()))
            ->when($request->filled('date_to'), fn ($q) => $q->where('cleaned_at', '<=', Carbon::parse($request->date_to)->endOfDay()))
            ->when($request->filled('room_id'), fn ($q) => $q->where('room_id', $request->room_id))
            ->when($request->filled('staff_id'), fn ($q) => $q->whereHas('staff', fn ($s) => $s->where('cleaning_staff.id', $request->staff_id)));
    }
}
