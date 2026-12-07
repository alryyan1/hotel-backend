<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property string|null $national_id
 * @property string|null $address
 * @property string|null $date_of_birth
 * @property string|null $gender
 * @property string|null $document_path
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read string|null $document_url
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Payment> $payments
 * @property-read int|null $payments_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Reservation> $reservations
 * @property-read int|null $reservations_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereDateOfBirth($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereDocumentPath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereGender($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereNationalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'national_id',
        'address',
        'date_of_birth',
        'gender',
        'type',
        'contact_name_1',
        'contact_name_2',
        'document_path',
    ];

    // A company's guest list goes wherever the company does (lists, reservations, ledger)
    protected $with = ['guests'];

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Company only: the people it books rooms for. Replaces contact_name_1/2.
     */
    public function guests(): HasMany
    {
        return $this->hasMany(CompanyGuest::class)->orderBy('id');
    }

    /**
     * Add a name booked for this company to its guest list, unless it is already there.
     */
    public function rememberGuest(string $name, ?string $phone = null): void
    {
        $name = trim($name);
        if ($this->type !== 'company' || $name === '') {
            return;
        }

        $existing = $this->guests()->get()
            ->first(fn ($g) => mb_strtolower(trim($g->name)) === mb_strtolower($name));

        if (!$existing) {
            $this->guests()->create(['name' => $name, 'phone' => $phone]);
        } elseif ($phone && !$existing->phone) {
            $existing->update(['phone' => $phone]);
        }
    }

    /**
     * Replace the company's guest list with the one submitted from the customer form.
     *
     * @param array<int, array{id?: int|null, name: string, phone?: string|null}> $guests
     */
    public function syncGuests(array $guests): void
    {
        $keep = [];
        foreach ($guests as $guest) {
            $name = trim($guest['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $attributes = ['name' => $name, 'phone' => ($guest['phone'] ?? null) ?: null];
            $row = !empty($guest['id']) ? $this->guests()->find($guest['id']) : null;
            if ($row) {
                $row->update($attributes);
            } else {
                $row = $this->guests()->create($attributes);
            }
            $keep[] = $row->id;
        }

        $this->guests()->whereNotIn('id', $keep)->delete();
        $this->unsetRelation('guests');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class)->latest();
    }

    /**
     * Get the document URL attribute.
     */
    public function getDocumentUrlAttribute(): ?string
    {
        if (!$this->document_path) {
            return null;
        }

        return Storage::disk('public')->url($this->document_path);
    }
}
