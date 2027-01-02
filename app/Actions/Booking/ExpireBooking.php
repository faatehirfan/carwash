<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Events\SlotReleased;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;

class ExpireBooking
{
    public function handle(Booking $booking): bool
    {
        return DB::transaction(function () use ($booking): bool {
            $locked = Booking::query()
                ->lockForUpdate()
                ->find($booking->id);

            if (! $locked || $locked->status !== BookingStatus::PendingPayment) {
                return false;
            }

            if ($locked->expires_at === null || $locked->expires_at->isFuture()) {
                return false;
            }

            $locked->update([
                'status' => BookingStatus::Expired,
            ]);

            $locked->units()->delete();

            $date = $locked->starts_at
                ->setTimezone((string) config('carwash.timezone', 'Asia/Kuala_Lumpur'))
                ->toDateString();

            SlotReleased::dispatch($date);

            return true;
        });
    }
}
