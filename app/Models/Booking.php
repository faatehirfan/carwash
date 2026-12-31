<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\VehicleType;
use Carbon\CarbonInterface;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property VehicleType $vehicle_type
 * @property BookingStatus $status
 * @property int $amount_sen
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $confirmed_at
 * @property CarbonInterface|null $cancelled_at
 */
#[Fillable([
    'ulid',
    'reference',
    'service_option_id',
    'bay_id',
    'customer_name',
    'customer_email',
    'customer_phone',
    'plate_number',
    'vehicle_type',
    'starts_at',
    'ends_at',
    'amount_sen',
    'status',
    'expires_at',
    'confirmed_at',
    'cancelled_at',
    'cancel_reason',
])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vehicle_type' => VehicleType::class,
            'status' => BookingStatus::class,
            'amount_sen' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ServiceOption, $this>
     */
    public function serviceOption(): BelongsTo
    {
        return $this->belongsTo(ServiceOption::class);
    }

    /**
     * @return BelongsTo<Bay, $this>
     */
    public function bay(): BelongsTo
    {
        return $this->belongsTo(Bay::class);
    }

    /**
     * @return HasMany<BookingUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(BookingUnit::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
