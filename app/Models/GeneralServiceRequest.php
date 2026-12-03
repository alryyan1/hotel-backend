<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneralServiceRequest extends Model
{
    protected $fillable = ['reservation_id', 'room_id', 'general_service_id', 'status'];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function generalService(): BelongsTo
    {
        return $this->belongsTo(GeneralService::class);
    }
}
