<?php

namespace App\Services;

use App\Models\Bay;
use App\Models\BlockedPeriod;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\ServiceOption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

class AvailabilityService
{
    /**
     * Get available 30-minute start times for the given date and service option.
     *
     * @return list<array{value: string, label: string}>
     */
    public function availableSlots(CarbonImmutable $date, ServiceOption $option): array
    {
        $timezone = (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
        $selectedDate = $date->setTimezone($timezone)->startOfDay();
        $dateString = $selectedDate->toDateString();

        $now = Date::now($timezone)->toImmutable();
        $today = $now->startOfDay();
        $maxDay = $today->addDays((int) config('carwash.max_days_ahead', 14));

        if ($selectedDate->lt($today) || $selectedDate->gt($maxDay)) {
            return [];
        }

        $businessHour = BusinessHour::query()
            ->where('weekday', $selectedDate->dayOfWeek)
            ->first();

        if (! $businessHour || $businessHour->is_closed || ! $businessHour->opens_at || ! $businessHour->closes_at) {
            return [];
        }

        /** @var list<int> $activeBayIds */
        $activeBayIds = array_values(array_map(
            'intval',
            Bay::query()
                ->where('is_active', true)
                ->pluck('id')
                ->all(),
        ));

        if ($activeBayIds === []) {
            return [];
        }

        $unitMinutes = (int) config('carwash.unit_minutes', 30);
        $minLeadTime = $now->addMinutes((int) config('carwash.min_lead_minutes', 60));
        $durationMinutes = $option->duration_minutes;
        $unitsNeeded = (int) ceil($durationMinutes / $unitMinutes);

        $opensAt = CarbonImmutable::parse("{$dateString} {$businessHour->opens_at}", $timezone);
        $closesAt = CarbonImmutable::parse("{$dateString} {$businessHour->closes_at}", $timezone);

        if ($closesAt->lte($opensAt)) {
            return [];
        }

        $windowStartUtc = $opensAt->utc();
        $windowEndUtc = $closesAt->utc();

        $occupied = [];
        BookingUnit::query()
            ->whereIn('bay_id', $activeBayIds)
            ->where('unit_starts_at', '>=', $windowStartUtc)
            ->where('unit_starts_at', '<', $windowEndUtc)
            ->get(['bay_id', 'unit_starts_at'])
            ->each(function (BookingUnit $unit) use (&$occupied): void {
                $occupied[$unit->bay_id][$unit->unit_starts_at->utc()->getTimestamp()] = true;
            });

        $blockedPeriods = BlockedPeriod::query()
            ->where(function ($query) use ($activeBayIds): void {
                $query->whereNull('bay_id')
                    ->orWhereIn('bay_id', $activeBayIds);
            })
            ->where('starts_at', '<', $windowEndUtc)
            ->where('ends_at', '>', $windowStartUtc)
            ->get(['bay_id', 'starts_at', 'ends_at']);

        $slots = [];
        $cursor = $opensAt;

        while ($cursor->addMinutes($durationMinutes)->lte($closesAt)) {
            if ($cursor->gte($minLeadTime)) {
                $slotStartUtc = $cursor->utc();
                $slotEndUtc = $cursor->addMinutes($unitsNeeded * $unitMinutes)->utc();

                if ($this->hasAvailableBay($activeBayIds, $slotStartUtc, $slotEndUtc, $unitsNeeded, $unitMinutes, $occupied, $blockedPeriods)) {
                    $slots[] = [
                        'value' => $cursor->format('H:i'),
                        'label' => $cursor->format('g:i A'),
                    ];
                }
            }

            $cursor = $cursor->addMinutes($unitMinutes);
        }

        return $slots;
    }

    /**
     * Get active bay IDs that pass business-hour, lead-time, and blocked-period checks for a start time.
     *
     * @return list<int>
     */
    public function candidateBayIds(CarbonImmutable $startsAt, ServiceOption $option): array
    {
        $timezone = (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
        $unitMinutes = (int) config('carwash.unit_minutes', 30);
        $startsAtLocal = $startsAt->setTimezone($timezone);

        if ($startsAtLocal->second !== 0 || ($startsAtLocal->minute % $unitMinutes) !== 0) {
            return [];
        }

        $selectedDate = $startsAtLocal->startOfDay();
        $now = Date::now($timezone)->toImmutable();
        $today = $now->startOfDay();
        $maxDay = $today->addDays((int) config('carwash.max_days_ahead', 14));
        $minLeadTime = $now->addMinutes((int) config('carwash.min_lead_minutes', 60));

        if ($selectedDate->lt($today) || $selectedDate->gt($maxDay) || $startsAtLocal->lt($minLeadTime)) {
            return [];
        }

        $businessHour = BusinessHour::query()
            ->where('weekday', $selectedDate->dayOfWeek)
            ->first();

        if (! $businessHour || $businessHour->is_closed || ! $businessHour->opens_at || ! $businessHour->closes_at) {
            return [];
        }

        $dateString = $selectedDate->toDateString();
        $opensAt = CarbonImmutable::parse("{$dateString} {$businessHour->opens_at}", $timezone);
        $closesAt = CarbonImmutable::parse("{$dateString} {$businessHour->closes_at}", $timezone);
        $durationMinutes = $option->duration_minutes;

        if ($closesAt->lte($opensAt) || $startsAtLocal->lt($opensAt) || $startsAtLocal->addMinutes($durationMinutes)->gt($closesAt)) {
            return [];
        }

        /** @var list<int> $activeBayIds */
        $activeBayIds = array_values(array_map(
            'intval',
            Bay::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->pluck('id')
                ->all(),
        ));

        if ($activeBayIds === []) {
            return [];
        }

        $unitsNeeded = (int) ceil($durationMinutes / $unitMinutes);
        $slotStartUtc = $startsAtLocal->utc();
        $slotEndUtc = $startsAtLocal->addMinutes($unitsNeeded * $unitMinutes)->utc();

        $blockedPeriods = BlockedPeriod::query()
            ->where(function ($query) use ($activeBayIds): void {
                $query->whereNull('bay_id')
                    ->orWhereIn('bay_id', $activeBayIds);
            })
            ->where('starts_at', '<', $slotEndUtc)
            ->where('ends_at', '>', $slotStartUtc)
            ->get(['bay_id', 'starts_at', 'ends_at']);

        $candidates = [];

        foreach ($activeBayIds as $bayId) {
            $bayBlocked = false;

            foreach ($blockedPeriods as $period) {
                $appliesToBay = $period->bay_id === null || $period->bay_id === $bayId;

                if ($appliesToBay && $period->starts_at->lt($slotEndUtc) && $period->ends_at->gt($slotStartUtc)) {
                    $bayBlocked = true;

                    break;
                }
            }

            if (! $bayBlocked) {
                $candidates[] = $bayId;
            }
        }

        return $candidates;
    }

    /**
     * @param  list<int>  $activeBayIds
     * @param  array<int, array<int, bool>>  $occupied
     * @param  Collection<int, BlockedPeriod>  $blockedPeriods
     */
    private function hasAvailableBay(
        array $activeBayIds,
        CarbonImmutable $slotStartUtc,
        CarbonImmutable $slotEndUtc,
        int $unitsNeeded,
        int $unitMinutes,
        array $occupied,
        Collection $blockedPeriods,
    ): bool {
        foreach ($activeBayIds as $bayId) {
            $bayBlocked = false;

            foreach ($blockedPeriods as $period) {
                $appliesToBay = $period->bay_id === null || $period->bay_id === $bayId;

                if ($appliesToBay && $period->starts_at->lt($slotEndUtc) && $period->ends_at->gt($slotStartUtc)) {
                    $bayBlocked = true;

                    break;
                }
            }

            if ($bayBlocked) {
                continue;
            }

            $unitTaken = false;

            for ($i = 0; $i < $unitsNeeded; $i++) {
                $unitTimestamp = $slotStartUtc->addMinutes($i * $unitMinutes)->getTimestamp();

                if (isset($occupied[$bayId][$unitTimestamp])) {
                    $unitTaken = true;

                    break;
                }
            }

            if (! $unitTaken) {
                return true;
            }
        }

        return false;
    }
}
