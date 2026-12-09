<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationGuest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Before per-booking guests existed, a company booked for different people was
 * often entered as a separate company record per booking, with that booking's
 * guests in العميل 1 / العميل 2. Merging those records into one company moved the
 * bookings but not the names. This puts each merged record's names back on the
 * bookings it was created for.
 *
 * A booking belongs to the merged record created just before it (bookings are
 * made seconds after the customer is added), within --window seconds.
 *
 *   php artisan reservations:restore-merged-company-guests --dry-run
 *   php artisan reservations:restore-merged-company-guests
 */
class RestoreMergedCompanyGuests extends Command
{
    protected $signature = 'reservations:restore-merged-company-guests
        {--window=180 : أقصى عدد ثوانٍ بين إضافة الشركة المدمجة وإنشاء الحجز}
        {--dry-run : عرض النتيجة بدون حفظ}';

    protected $description = 'استرجاع أسماء نزلاء (العميل 1 و 2) لحجوزات الشركات التي دُمجت سجلاتها';

    public function handle(): int
    {
        $window = max(1, (int) $this->option('window'));

        // Merged (soft-deleted) company records that carried guest names
        $sources = Customer::onlyTrashed()
            ->where('type', 'company')
            ->where(fn ($q) => $q->whereNotNull('contact_name_1')->orWhereNotNull('contact_name_2'))
            ->orderBy('created_at')
            ->get();

        // Company bookings that still have no guests
        $reservations = Reservation::query()
            ->whereHas('customer', fn ($q) => $q->where('type', 'company'))
            ->whereDoesntHave('guests')
            ->with('customer')
            ->orderBy('id')
            ->get();

        $rows = [];
        foreach ($reservations as $reservation) {
            $created = $reservation->created_at;
            $source = $sources
                ->filter(fn ($c) => $c->created_at <= $created && $c->created_at->diffInSeconds($created) <= $window)
                ->last();

            if (!$source) {
                continue;
            }

            $names = collect([$source->contact_name_1, $source->contact_name_2])
                ->map(fn ($n) => trim((string) $n))
                ->filter()
                ->values();

            if ($names->isEmpty()) {
                continue;
            }

            $rows[] = compact('reservation', 'source', 'names');
        }

        if (!$rows) {
            $this->info('لا توجد حجوزات تحتاج استرجاع أسماء.');
            return self::SUCCESS;
        }

        $this->table(
            ['الحجز', 'الشركة الحالية', 'السجل المدمج', 'الأسماء', 'الحالة'],
            collect($rows)->map(fn ($r) => [
                '#' . $r['reservation']->id,
                $r['reservation']->customer->name,
                '#' . $r['source']->id,
                $r['names']->implode('، '),
                $r['reservation']->status,
            ])->all()
        );

        if ($this->option('dry-run')) {
            $this->warn('تجربة فقط — لم يُحفظ شيء. أعد التشغيل بدون --dry-run للحفظ.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $reservation = $row['reservation'];
                [$checkedIn, $checkedOut] = $this->stayTimes($reservation);

                foreach ($row['names'] as $name) {
                    ReservationGuest::create([
                        'reservation_id' => $reservation->id,
                        'name' => $name,
                        'checked_in_at' => $checkedIn,
                        'checked_out_at' => $checkedOut,
                    ]);
                }
            }
        });

        $this->info('تم استرجاع الأسماء لـ ' . count($rows) . ' حجز.');

        return self::SUCCESS;
    }

    /**
     * The guests arrived/left with the booking itself: take the times from the
     * booking's status log so their stay status matches the booking.
     */
    private function stayTimes(Reservation $reservation): array
    {
        $log = fn (string $status) => DB::table('reservation_status_logs')
            ->where('reservation_id', $reservation->id)
            ->where('to_status', $status)
            ->orderByDesc('id')
            ->value('created_at');

        $checkedIn = in_array($reservation->status, ['checked_in', 'checked_out'])
            ? ($log('checked_in') ?? $reservation->created_at)
            : null;
        $checkedOut = $reservation->status === 'checked_out'
            ? ($log('checked_out') ?? $reservation->updated_at)
            : null;

        return [$checkedIn, $checkedOut];
    }
}
