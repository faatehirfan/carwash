<?php

use App\Enums\BookingStatus;
use App\Events\SlotReleased;
use App\Events\SlotReserved;
use App\Models\Bay;
use App\Models\BlockedPeriod;
use App\Models\Booking;
use App\Models\BusinessHour;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Opening Hours')] class extends Component {
    /**
     * @var array<int, array{id: int, label: string, opens_at: string, closes_at: string, is_closed: bool}>
     */
    public array $hours = [];

    public string $blockBayId = '';

    public string $blockStartsAt = '';

    public string $blockEndsAt = '';

    public string $blockReason = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->authorize('viewAny', BusinessHour::class);
        $this->loadHours();
    }

    /**
     * @return Collection<int, Bay>
     */
    #[Computed]
    public function bays(): Collection
    {
        return Bay::query()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, BlockedPeriod>
     */
    #[Computed]
    public function blockedPeriods(): Collection
    {
        return BlockedPeriod::query()
            ->with('bay')
            ->orderBy('starts_at')
            ->get();
    }

    public function saveHours(): void
    {
        $this->clearMessages();

        $rules = [];
        foreach ($this->hours as $weekday => $row) {
            $isClosed = (bool) ($row['is_closed'] ?? false);
            $rules["hours.{$weekday}.is_closed"] = ['boolean'];
            $rules["hours.{$weekday}.opens_at"] = $isClosed ? ['nullable'] : ['required', 'date_format:H:i'];
            $rules["hours.{$weekday}.closes_at"] = $isClosed
                ? ['nullable']
                : ['required', 'date_format:H:i', "after:hours.{$weekday}.opens_at"];
        }

        $this->validate($rules, [
            'hours.*.closes_at.after' => __('Closing time must be after opening time.'),
        ]);

        foreach ($this->hours as $weekday => $row) {
            $businessHour = BusinessHour::query()->findOrFail($row['id']);
            $this->authorize('update', $businessHour);

            $isClosed = (bool) $row['is_closed'];

            $businessHour->update([
                'is_closed' => $isClosed,
                'opens_at' => $isClosed ? null : $row['opens_at'].':00',
                'closes_at' => $isClosed ? null : $row['closes_at'].':00',
            ]);
        }

        $this->loadHours();
        $this->statusMessage = __('Opening hours saved.');
    }

    public function createBlockedPeriod(): void
    {
        $this->clearMessages();
        $this->authorize('create', BlockedPeriod::class);

        $validated = $this->validate([
            'blockBayId' => ['nullable', 'exists:bays,id'],
            'blockStartsAt' => ['required', 'date_format:Y-m-d\TH:i'],
            'blockEndsAt' => ['required', 'date_format:Y-m-d\TH:i'],
            'blockReason' => ['nullable', 'string', 'max:255'],
        ]);

        $timezone = $this->timezone();
        $startsAtUtc = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $validated['blockStartsAt'], $timezone)->utc();
        $endsAtUtc = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $validated['blockEndsAt'], $timezone)->utc();

        if ($endsAtUtc->lte($startsAtUtc)) {
            $this->addError('blockEndsAt', __('End time must be after start time.'));

            return;
        }

        $bayId = $validated['blockBayId'] !== '' && $validated['blockBayId'] !== null
            ? (int) $validated['blockBayId']
            : null;

        $hasOverlappingBooking = Booking::query()
            ->whereIn('status', [BookingStatus::PendingPayment, BookingStatus::Confirmed])
            ->when($bayId !== null, fn ($query) => $query->where('bay_id', $bayId))
            ->where('starts_at', '<', $endsAtUtc)
            ->where('ends_at', '>', $startsAtUtc)
            ->exists();

        if ($hasOverlappingBooking) {
            $this->errorMessage = __('Cannot block this period because it overlaps an active booking.');

            return;
        }

        BlockedPeriod::query()->create([
            'bay_id' => $bayId,
            'starts_at' => $startsAtUtc,
            'ends_at' => $endsAtUtc,
            'reason' => trim((string) ($validated['blockReason'] ?? '')) ?: null,
        ]);

        foreach ($this->affectedBookingWindowDates($startsAtUtc, $endsAtUtc) as $date) {
            SlotReserved::dispatch($date);
        }

        $this->reset(['blockBayId', 'blockStartsAt', 'blockEndsAt', 'blockReason']);
        $this->statusMessage = __('Blocked period added.');
        unset($this->blockedPeriods);
    }

    public function deleteBlockedPeriod(int $periodId): void
    {
        $this->clearMessages();
        $period = BlockedPeriod::query()->findOrFail($periodId);
        $this->authorize('delete', $period);

        $affectedDates = $this->affectedBookingWindowDates($period->starts_at, $period->ends_at);

        $period->delete();

        foreach ($affectedDates as $date) {
            SlotReleased::dispatch($date);
        }

        $this->statusMessage = __('Blocked period removed.');
        unset($this->blockedPeriods);
    }

    public function formatLocal(CarbonImmutable|\Carbon\CarbonInterface $dt): string
    {
        return $dt->setTimezone($this->timezone())->format('D, j M Y g:i A');
    }

    private function loadHours(): void
    {
        $labels = [
            0 => __('Sunday'),
            1 => __('Monday'),
            2 => __('Tuesday'),
            3 => __('Wednesday'),
            4 => __('Thursday'),
            5 => __('Friday'),
            6 => __('Saturday'),
        ];

        $order = [1, 2, 3, 4, 5, 6, 0];
        $records = BusinessHour::query()->get()->keyBy('weekday');

        $this->hours = [];
        foreach ($order as $weekday) {
            $record = $records->get($weekday);

            if (! $record) {
                continue;
            }

            $this->hours[$weekday] = [
                'id' => $record->id,
                'label' => $labels[$weekday],
                'opens_at' => $record->opens_at ? substr($record->opens_at, 0, 5) : '09:00',
                'closes_at' => $record->closes_at ? substr($record->closes_at, 0, 5) : '18:00',
                'is_closed' => $record->is_closed,
            ];
        }
    }

    /**
     * @return list<string>
     */
    private function affectedBookingWindowDates(\Carbon\CarbonInterface $startsAt, \Carbon\CarbonInterface $endsAt): array
    {
        $timezone = $this->timezone();
        $windowStart = CarbonImmutable::now($timezone)->startOfDay();
        $windowEnd = $windowStart->addDays((int) config('carwash.max_days_ahead', 14));

        $startDay = CarbonImmutable::instance($startsAt)->setTimezone($timezone)->startOfDay();
        $endDay = CarbonImmutable::instance($endsAt)->setTimezone($timezone)->startOfDay();

        $cursor = $startDay->greaterThan($windowStart) ? $startDay : $windowStart;
        $limit = $endDay->lessThan($windowEnd) ? $endDay : $windowEnd;

        $dates = [];

        while ($cursor->lessThanOrEqualTo($limit)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    private function timezone(): string
    {
        return (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
    }

    private function clearMessages(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}; ?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Opening Hours') }}</flux:heading>
        <flux:text>{{ __('Configure weekly opening hours and blocked periods (MYT).') }}</flux:text>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
            {{ $errorMessage }}
        </div>
    @endif

    {{-- Weekly opening hours --}}
    <form wire:submit="saveHours" class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="lg">{{ __('Weekly schedule') }}</flux:heading>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($hours as $weekday => $row)
                <div wire:key="hour-{{ $weekday }}" class="grid grid-cols-1 items-center gap-3 py-3 sm:grid-cols-4">
                    <div class="font-medium text-zinc-900 dark:text-zinc-100">
                        {{ $row['label'] }}
                    </div>

                    <div>
                        <flux:checkbox wire:model.live="hours.{{ $weekday }}.is_closed" :label="__('Closed')" />
                    </div>

                    <flux:field>
                        <flux:input
                            type="time"
                            wire:model="hours.{{ $weekday }}.opens_at"
                            :disabled="$row['is_closed']"
                        />
                        <flux:error name="hours.{{ $weekday }}.opens_at" />
                    </flux:field>

                    <flux:field>
                        <flux:input
                            type="time"
                            wire:model="hours.{{ $weekday }}.closes_at"
                            :disabled="$row['is_closed']"
                        />
                        <flux:error name="hours.{{ $weekday }}.closes_at" />
                    </flux:field>
                </div>
            @endforeach
        </div>

        <div>
            <flux:button type="submit" variant="primary">
                {{ __('Save opening hours') }}
            </flux:button>
        </div>
    </form>

    {{-- Blocked periods --}}
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="lg">{{ __('Blocked periods') }}</flux:heading>
        <flux:text class="text-sm">{{ __('Block a single bay or all bays for maintenance, holidays, or events. Times are in MYT.') }}</flux:text>

        <form wire:submit="createBlockedPeriod" class="grid grid-cols-1 gap-4 border-b border-zinc-100 pb-5 sm:grid-cols-2 dark:border-zinc-800">
            <flux:field>
                <flux:label>{{ __('Bay') }}</flux:label>
                <select
                    wire:model="blockBayId"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                >
                    <option value="">{{ __('All bays') }}</option>
                    @foreach ($this->bays as $bay)
                        <option value="{{ $bay->id }}">{{ $bay->name }}</option>
                    @endforeach
                </select>
                <flux:error name="blockBayId" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Reason (optional)') }}</flux:label>
                <flux:input type="text" wire:model="blockReason" placeholder="Maintenance" />
                <flux:error name="blockReason" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Starts at (MYT)') }}</flux:label>
                <flux:input type="datetime-local" wire:model="blockStartsAt" />
                <flux:error name="blockStartsAt" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Ends at (MYT)') }}</flux:label>
                <flux:input type="datetime-local" wire:model="blockEndsAt" />
                <flux:error name="blockEndsAt" />
            </flux:field>

            <div class="sm:col-span-2">
                <flux:button type="submit" variant="primary">
                    {{ __('Add blocked period') }}
                </flux:button>
            </div>
        </form>

        @if ($this->blockedPeriods->isEmpty())
            <flux:text class="text-sm">{{ __('No blocked periods scheduled.') }}</flux:text>
        @else
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->blockedPeriods as $period)
                    <div wire:key="blocked-{{ $period->id }}" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="space-y-0.5 text-sm">
                            <div class="font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $period->bay?->name ?? __('All bays') }}
                                @if ($period->reason)
                                    <span class="font-normal text-zinc-500 dark:text-zinc-400">· {{ $period->reason }}</span>
                                @endif
                            </div>
                            <div class="text-zinc-600 dark:text-zinc-400">
                                {{ $this->formatLocal($period->starts_at) }} — {{ $this->formatLocal($period->ends_at) }}
                            </div>
                        </div>

                        <flux:button
                            size="xs"
                            variant="danger"
                            wire:click="deleteBlockedPeriod({{ $period->id }})"
                            wire:confirm="Remove this blocked period?"
                        >
                            {{ __('Remove') }}
                        </flux:button>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
