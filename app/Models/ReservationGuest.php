<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person staying under a company reservation, with their own arrival and departure.
 */
class ReservationGuest extends Model
{
    protected $fillable = [
        'reservation_id',
        'name',
        'phone',
        'checked_in_at',
        'checked_in_by',
        'checked_out_at',
        'checked_out_by',
    ];

    protected $casts = [
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
    ];

    protected $appends = ['stay_status'];

    /** not_arrived | in_house | departed */
    public function getStayStatusAttribute(): string
    {
        if ($this->checked_out_at) {
            return 'departed';
        }

        return $this->checked_in_at ? 'in_house' : 'not_arrived';
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by');
    }
}
