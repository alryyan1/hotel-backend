<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A cleaning worker. Inactive staff are no longer offered for new cleanings but
 * keep their history and ratings.
 */
class CleaningStaff extends Model
{
    protected $table = 'cleaning_staff';

    protected $fillable = ['name', 'phone', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function records(): BelongsToMany
    {
        return $this->belongsToMany(CleaningRecord::class, 'cleaning_record_staff')
            ->withPivot(['rating', 'rated_by', 'rated_at'])
            ->withTimestamps();
    }
}
