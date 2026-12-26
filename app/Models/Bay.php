<?php

namespace App\Models;

use Database\Factories\BayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'is_active'])]
class Bay extends Model
{
    /** @use HasFactory<BayFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<BookingUnit, $this>
     */
    public function bookingUnits(): HasMany
    {
        return $this->hasMany(BookingUnit::class);
    }

    /**
     * @return HasMany<BlockedPeriod, $this>
     */
    public function blockedPeriods(): HasMany
    {
        return $this->hasMany(BlockedPeriod::class);
    }
}
