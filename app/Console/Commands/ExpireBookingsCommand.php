<?php

namespace App\Console\Commands;

use App\Actions\Booking\ExpireBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:expire')]
#[Description('Expire unpaid booking holds whose reservation window has elapsed')]
class ExpireBookingsCommand extends Command
{
    public function handle(ExpireBooking $expireBooking): int
    {
        $expiredCount = 0;

        Booking::query()
            ->where('status', BookingStatus::PendingPayment)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->utc())
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use ($expireBooking, &$expiredCount): void {
                foreach ($bookings as $booking) {
                    if ($expireBooking->handle($booking)) {
                        $expiredCount++;
                    }
                }
            });

        $this->info("Expired {$expiredCount} booking(s).");

        return self::SUCCESS;
    }
}
