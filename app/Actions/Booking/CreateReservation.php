<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Events\BookingCreated;
use App\Events\SlotReserved;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\ServiceOption;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateReservation
{
    public function __construct(public AvailabilityService $availability) {}

    /**
     * Reserve the first available bay for the requested service option and start time.
     *
     * @param  array{
     *     service_option_id: int,
     *     starts_at: CarbonImmutable,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string,
     *     plate_number: string,
     * }  $data
     *
     * @throws SlotUnavailableException
     */
    public function handle(array $data): Booking
    {
        $option = ServiceOption::query()
            ->with('service')
            ->find($data['service_option_id']);

        if (! $option || ! $option->service || ! $option->service->is_active) {
            throw new SlotUnavailableException('The selected service is no longer available.');
        }

        $timezone = (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
        $unitMinutes = (int) config('carwash.unit_minutes', 30);
        $holdMinutes = (int) config('carwash.hold_minutes', 15);

        $startsAtLocal = $data['starts_at']->setTimezone($timezone);
        $startsAtUtc = $startsAtLocal->utc();
        $endsAtUtc = $startsAtUtc->addMinutes($option->duration_minutes);
        $unitsNeeded = (int) ceil($option->duration_minutes / $unitMinutes);

        $candidateBayIds = $this->availability->candidateBayIds($startsAtLocal, $option);

        if ($candidateBayIds === []) {
            throw new SlotUnavailableException;
        }

        $customerName = trim($data['customer_name']);
        $customerEmail = strtolower(trim($data['customer_email']));
        $customerPhone = trim($data['customer_phone']);
        $plateNumber = strtoupper(trim((string) preg_replace('/\s+/', ' ', $data['plate_number'])));

        foreach ($candidateBayIds as $bayId) {
            try {
                return DB::transaction(function () use (
                    $bayId,
                    $option,
                    $startsAtLocal,
                    $startsAtUtc,
                    $endsAtUtc,
                    $unitsNeeded,
                    $unitMinutes,
                    $holdMinutes,
                    $customerName,
                    $customerEmail,
                    $customerPhone,
                    $plateNumber,
                ): Booking {
                    $booking = Booking::query()->create([
                        'ulid' => (string) Str::ulid(),
                        'reference' => $this->generateReference($startsAtLocal),
                        'service_option_id' => $option->id,
                        'bay_id' => $bayId,
                        'customer_name' => $customerName,
                        'customer_email' => $customerEmail,
                        'customer_phone' => $customerPhone,
                        'plate_number' => $plateNumber,
                        'vehicle_type' => $option->vehicle_type,
                        'starts_at' => $startsAtUtc,
                        'ends_at' => $endsAtUtc,
                        'amount_sen' => $option->price_sen,
                        'status' => BookingStatus::PendingPayment,
                        'expires_at' => now()->utc()->addMinutes($holdMinutes),
                    ]);

                    $units = [];

                    for ($i = 0; $i < $unitsNeeded; $i++) {
                        $units[] = [
                            'booking_id' => $booking->id,
                            'bay_id' => $bayId,
                            'unit_starts_at' => $startsAtUtc->addMinutes($i * $unitMinutes)->toDateTimeString(),
                        ];
                    }

                    BookingUnit::query()->insert($units);

                    SlotReserved::dispatch($startsAtLocal->toDateString());
                    BookingCreated::dispatch($booking);

                    return $booking;
                });
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new SlotUnavailableException;
    }

    private function generateReference(CarbonImmutable $startsAtLocal): string
    {
        return 'CW-'.$startsAtLocal->format('Ymd').'-'.Str::upper(Str::random(6));
    }
}
