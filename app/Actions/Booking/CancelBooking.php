<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Events\SlotReleased;
use App\Models\Booking;
use DomainException;
use Illuminate\Support\Facades\DB;

class CancelBooking
{
    /**
     * Cancel a pending or confirmed booking and release its reserved units.
     *
     * @throws DomainException
     */
    public function handle(Booking $booking, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $reason): Booking {
            $locked = Booking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            if (! in_array($locked->status, [BookingStatus::PendingPayment, BookingStatus::Confirmed], true)) {
                throw new DomainException("Booking cannot be cancelled from status {$locked->status->value}.");
            }

            $locked->update([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now()->utc(),
                'cancel_reason' => $reason !== null ? trim($reason) : null,
            ]);

            $locked->units()->delete();

            $date = $locked->starts_at
                ->setTimezone((string) config('carwash.timezone', 'Asia/Kuala_Lumpur'))
                ->toDateString();

            SlotReleased::dispatch($date);
            BookingCancelled::dispatch($locked);

            return $locked;
        });
    }
}
