<?php

use App\Actions\Booking\CancelBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Bookings')] class extends Component {
    public string $statusFilter = '';

    public string $dateFilter = '';

    public string $search = '';

    public ?int $cancellingBookingId = null;

    public string $cancelReason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Booking::class);
    }

    /**
     * @param  array{ulid?: string, reference?: string}  $event
     */
    #[On('echo-private:admin.bookings,BookingCreated')]
    public function handleBookingCreated(array $event = []): void
    {
        $this->refreshBookings();

        $reference = $event['reference'] ?? null;

        Flux::toast(
            heading: __('New booking'),
            text: is_string($reference) && $reference !== ''
                ? __('Booking :reference was just created.', ['reference' => $reference])
                : __('A new booking was just created.'),
            variant: 'success',
        );
    }

    #[On('echo-private:admin.bookings,BookingCancelled')]
    public function handleBookingCancelled(): void
    {
        $this->refreshBookings();
    }

    public function refreshBookings(): void
    {
        unset($this->bookings);
    }

    public function clearFilters(): void
    {
        $this->reset(['statusFilter', 'dateFilter', 'search']);
        unset($this->bookings);
    }

    public function startCancel(int $bookingId): void
    {
        $booking = Booking::query()->findOrFail($bookingId);
        $this->authorize('cancel', $booking);

        $this->cancellingBookingId = $booking->id;
        $this->cancelReason = '';
        $this->resetValidation('cancelReason');
    }

    public function closeCancel(): void
    {
        $this->cancellingBookingId = null;
        $this->cancelReason = '';
        $this->resetValidation('cancelReason');
    }

    public function confirmCancel(CancelBooking $cancelBooking): void
    {
        if ($this->cancellingBookingId === null) {
            return;
        }

        $validated = $this->validate([
            'cancelReason' => ['nullable', 'string', 'max:255'],
        ]);

        $booking = Booking::query()->findOrFail($this->cancellingBookingId);
        $this->authorize('cancel', $booking);

        $reason = trim((string) ($validated['cancelReason'] ?? ''));

        try {
            $cancelBooking->handle($booking, $reason !== '' ? $reason : null);
        } catch (DomainException $exception) {
            Flux::toast(
                heading: __('Cannot cancel booking'),
                text: $exception->getMessage(),
                variant: 'danger',
            );
            $this->closeCancel();

            return;
        }

        $this->closeCancel();
        unset($this->bookings);

        Flux::toast(
            heading: __('Booking cancelled'),
            text: __('Booking :reference was cancelled and its slot was released.', ['reference' => $booking->reference]),
            variant: 'success',
        );
    }

    public function completeBooking(int $bookingId): void
    {
        $booking = Booking::query()->findOrFail($bookingId);
        $this->authorize('complete', $booking);

        if ($booking->status !== BookingStatus::Confirmed) {
            Flux::toast(
                heading: __('Cannot complete booking'),
                text: __('Only confirmed bookings can be marked as completed.'),
                variant: 'danger',
            );

            return;
        }

        $booking->update([
            'status' => BookingStatus::Completed,
        ]);

        unset($this->bookings);

        Flux::toast(
            heading: __('Booking completed'),
            text: __('Booking :reference has been marked as completed.', ['reference' => $booking->reference]),
            variant: 'success',
        );
    }

    /**
     * @return Collection<int, Booking>
     */
    #[Computed]
    public function bookings(): Collection
    {
        $query = Booking::query()
            ->with(['serviceOption.service', 'bay'])
            ->orderByDesc('starts_at');

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->dateFilter !== '') {
            try {
                $localDate = CarbonImmutable::createFromFormat('!Y-m-d', $this->dateFilter, $this->timezone());

                if ($localDate && $localDate->toDateString() === $this->dateFilter) {
                    $query->whereBetween('starts_at', [
                        $localDate->startOfDay()->utc(),
                        $localDate->endOfDay()->utc(),
                    ]);
                }
            } catch (Throwable) {
                // Ignore invalid date filter input.
            }
        }

        $term = trim($this->search);

        if ($term !== '') {
            $query->where(function ($subQuery) use ($term): void {
                $subQuery
                    ->where('reference', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('plate_number', 'like', "%{$term}%")
                    ->orWhere('customer_phone', 'like', "%{$term}%");
            });
        }

        return $query->limit(50)->get();
    }

    public function canCancel(Booking $booking): bool
    {
        return in_array($booking->status, [BookingStatus::PendingPayment, BookingStatus::Confirmed], true);
    }

    public function canComplete(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Confirmed;
    }

    public function statusColor(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::PendingPayment => 'amber',
            BookingStatus::Confirmed => 'green',
            BookingStatus::Completed => 'blue',
            BookingStatus::Cancelled => 'zinc',
            BookingStatus::Expired => 'red',
            BookingStatus::NeedsReview => 'orange',
        };
    }

    public function formatLocalSchedule(CarbonImmutable|\Carbon\CarbonInterface $dt): string
    {
        return $dt->setTimezone($this->timezone())->format('D, j M Y · g:i A');
    }

    public function formatRm(int $sen): string
    {
        return 'RM '.number_format($sen / 100, 2);
    }

    private function timezone(): string
    {
        return (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
    }
}; ?>

<div
    class="flex flex-col gap-6"
    x-on:echo:reconnected.window="$wire.refreshBookings()"
>
    <div class="flex flex-col gap-1">
        <flux:heading size="xl">{{ __('Bookings') }}</flux:heading>
        <flux:text>{{ __('Filter, inspect, complete, or cancel customer bookings (MYT).') }}</flux:text>
    </div>

    {{-- Filters --}}
    <div class="grid grid-cols-1 gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:field>
            <flux:label>{{ __('Search') }}</flux:label>
            <flux:input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Reference, name, plate..."
                data-test="bookings-search"
            />
        </flux:field>

        <flux:field>
            <flux:label>{{ __('Status') }}</flux:label>
            <select
                wire:model.live="statusFilter"
                data-test="bookings-status-filter"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
            >
                <option value="">{{ __('All statuses') }}</option>
                @foreach (BookingStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>
        </flux:field>

        <flux:field>
            <flux:label>{{ __('Date (MYT)') }}</flux:label>
            <flux:input type="date" wire:model.live="dateFilter" data-test="bookings-date-filter" />
        </flux:field>

        <div class="flex items-end">
            <flux:button type="button" variant="ghost" wire:click="clearFilters" class="w-full sm:w-auto">
                {{ __('Clear filters') }}
            </flux:button>
        </div>
    </div>

    {{-- Inline cancel confirmation panel --}}
    @if ($cancellingBookingId !== null)
        <form
            wire:submit="confirmCancel"
            data-test="cancel-booking-form"
            class="space-y-4 rounded-xl border border-red-200 bg-red-50/70 p-5 dark:border-red-900/60 dark:bg-red-950/30"
        >
            <div class="space-y-1">
                <flux:heading size="lg">{{ __('Cancel booking') }}</flux:heading>
                <flux:text class="text-sm">
                    {{ __('Cancelling immediately releases the reserved bay slot for other customers.') }}
                </flux:text>
            </div>

            <flux:field>
                <flux:label>{{ __('Reason (optional)') }}</flux:label>
                <flux:input
                    type="text"
                    wire:model="cancelReason"
                    placeholder="Customer requested cancellation"
                    data-test="cancel-reason-input"
                />
                <flux:error name="cancelReason" />
            </flux:field>

            <div class="flex flex-wrap gap-2">
                <flux:button type="submit" variant="danger" data-test="confirm-cancel-button">
                    {{ __('Confirm cancellation') }}
                </flux:button>
                <flux:button type="button" variant="ghost" wire:click="closeCancel">
                    {{ __('Keep booking') }}
                </flux:button>
            </div>
        </form>
    @endif

    {{-- Bookings list --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        @if ($this->bookings->isEmpty())
            <div class="p-8 text-center">
                <flux:text>{{ __('No bookings match the current filters.') }}</flux:text>
            </div>
        @else
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->bookings as $booking)
                    <div
                        wire:key="booking-{{ $booking->id }}"
                        data-test="booking-row-{{ $booking->id }}"
                        class="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between"
                    >
                        <div class="space-y-1 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $booking->reference }}
                                </span>
                                <flux:badge :color="$this->statusColor($booking->status)" size="sm">
                                    {{ $booking->status->label() }}
                                </flux:badge>
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $booking->plate_number }}
                                </span>
                                <span class="text-zinc-500 dark:text-zinc-400">
                                    {{ $booking->customer_name }} · {{ $booking->customer_phone }}
                                </span>
                            </div>

                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $booking->serviceOption->service->name }} ({{ $booking->vehicle_type->label() }})
                                · {{ $booking->bay->name }}
                                · {{ $this->formatLocalSchedule($booking->starts_at) }}
                                · {{ $this->formatRm($booking->amount_sen) }}
                            </div>

                            @if ($booking->cancel_reason)
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ __('Cancel reason: :reason', ['reason' => $booking->cancel_reason]) }}
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <flux:button
                                size="xs"
                                variant="ghost"
                                :href="route('booking.status', $booking)"
                                target="_blank"
                            >
                                {{ __('Status page') }}
                            </flux:button>

                            @if ($this->canComplete($booking))
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    wire:click="completeBooking({{ $booking->id }})"
                                    data-test="complete-booking-{{ $booking->id }}"
                                >
                                    {{ __('Complete') }}
                                </flux:button>
                            @endif

                            @if ($this->canCancel($booking))
                                <flux:button
                                    size="xs"
                                    variant="danger"
                                    wire:click="startCancel({{ $booking->id }})"
                                    data-test="cancel-booking-{{ $booking->id }}"
                                >
                                    {{ __('Cancel') }}
                                </flux:button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
