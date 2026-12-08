<?php

namespace App\Services;

use App\Models\Room;
use Illuminate\Support\Collection;

/**
 * Rooms that are empty and ready right now: no guest staying in them (checked in,
 * including one past their departure date who hasn't checked out) and not marked
 * under maintenance or cleaning. Used for the cleaning supervisor's morning message.
 */
class AvailableRoomsService
{
    /** @return Collection<int, Room> */
    public function availableRooms(): Collection
    {
        return Room::query()
            ->whereDoesntHave('status', fn ($q) => $q->whereIn('code', ['maintenance', 'cleaning']))
            ->whereDoesntHave('reservations', fn ($q) => $q
                ->where('reservations.status', 'checked_in')
                ->whereNull('reservation_room.transferred_at'))
            ->get()
            ->sortBy(fn ($room) => $room->number, SORT_NATURAL)
            ->values();
    }
}
