<?php

namespace App\Console\Commands;

use App\Models\CleaningNotification;
use App\Models\CleaningRecord;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Periodic cleaning for occupied apartments: once two days have passed since the
 * last cleaning (or since check-in when it was never cleaned during the stay),
 * a "periodic" alert is raised. Idempotent — safe to run every hour, so a missed
 * run catches up instead of skipping the room until the next even day.
 */
class CheckCleaningNotifications extends Command
{
    private const INTERVAL_DAYS = 2;

    protected $signature = 'cleaning:check-notifications
                            {--reset : Dismiss all pending periodic alerts first (the 2-day count restarts from today)}';

    protected $description = 'Raise periodic cleaning alerts for occupied rooms (every 2 days since the last cleaning)';

    public function handle(): int
    {
        $today = today();

        if ($this->option('reset')) {
            $dismissed = CleaningNotification::where('type', 'periodic')
                ->where('status', 'pending')
                ->update(['status' => 'dismissed', 'updated_at' => now()]);
            $this->info("Dismissed {$dismissed} pending periodic alert(s).");
        }

        // Rooms with a guest in house. No check-out upper bound: a guest who
        // stayed past the check-out date still needs the room cleaned.
        $rooms = Room::with(['reservations' => function ($query) use ($today) {
            $query->wherePivotNull('transferred_at')
                ->where('reservations.status', 'checked_in')
                ->where('reservations.check_in_date', '<=', $today->toDateString())
                ->orderByDesc('reservations.check_in_date');
        }])->get();

        $created = 0;

        foreach ($rooms as $room) {
            $reservation = $room->reservations->first();
            if (!$reservation) {
                continue;
            }

            // One open periodic alert per room is enough
            $hasPending = CleaningNotification::where('room_id', $room->id)
                ->where('type', 'periodic')
                ->where('status', 'pending')
                ->exists();
            if ($hasPending) {
                continue;
            }

            $checkIn = Carbon::parse($reservation->check_in_date)->startOfDay();
            $lastCleaned = CleaningRecord::where('room_id', $room->id)
                ->where('cleaned_at', '>=', $checkIn)
                ->max('cleaned_at');
            // Dismissing a periodic alert ("إلغاء") also restarts the count, so a
            // dismissed alert doesn't come straight back on the next run
            $lastDismissed = CleaningNotification::where('room_id', $room->id)
                ->where('type', 'periodic')
                ->where('status', 'dismissed')
                ->where('updated_at', '>=', $checkIn)
                ->max('updated_at');

            $since = collect([$checkIn, $lastCleaned, $lastDismissed])
                ->filter()
                ->map(fn ($d) => Carbon::parse($d)->startOfDay())
                ->max();

            $days = (int) $since->diffInDays($today);
            if ($days < self::INTERVAL_DAYS) {
                continue;
            }

            CleaningNotification::create([
                'room_id' => $room->id,
                'reservation_id' => $reservation->id,
                'type' => 'periodic',
                'status' => 'pending',
                'notes' => $lastCleaned || $lastDismissed ? "آخر نظافة قبل {$days} يوم" : "لم تُنظَّف منذ الوصول ({$days} يوم)",
                'notified_at' => now(),
            ]);

            $created++;
            $this->info("Periodic cleaning alert for room #{$room->number} ({$days} days)");
        }

        $this->info("Created {$created} cleaning notification(s).");

        return self::SUCCESS;
    }
}
