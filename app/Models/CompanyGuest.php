<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person on a company's guest list — picked as a guest when booking for the company.
 */
class CompanyGuest extends Model
{
    protected $fillable = ['customer_id', 'name', 'phone'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
