<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One cleaning of a room: who did it, when, who recorded it, and each worker's rating.
 */
class CleaningRecord extends Model
{
    /** Permission (a page path in users.permissions) that allows rating cleaners */
    public const RATE_PERMISSION = '/cleaning/rate';

    protected $fillable = ['room_id', 'recorded_by', 'cleaned_at', 'notes'];

    protected $casts = ['cleaned_at' => 'datetime'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(CleaningStaff::class, 'cleaning_record_staff')
            ->withPivot(['rating', 'rated_by', 'rated_at'])
            ->withTimestamps();
    }

    public static function canRate(?User $user): bool
    {
        return $user && ($user->is_admin || in_array(self::RATE_PERMISSION, $user->permissions ?? [], true));
    }
}
