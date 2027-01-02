<?php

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

new #[Layout('layouts.app')] #[Title('Admin Dashboard')] class extends Component {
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
        $this->refreshFeed();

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
        $this->refreshFeed();

        Flux::toast(
            heading: __('Booking cancelled'),
            text: __('A booking was cancelled and its slot was released.'),
            variant: 'warning',
        );
    }

    public function refreshFeed(): void
    {
        unset($this->stats, $this->todayBookings, $this->recentBookings);
    }

    /**
     * @return array{today: int, pendingPayment: int, needsReview: int}
     */
    #[Computed]
    public function stats(): array
    {
        [$startUtc, $endUtc] = $this->todayUtcRange();

        return [
            'today' => Booking::query()
                ->whereBetween('starts_at', [$startUtc, $endUtc])
                ->count(),
            'pendingPayment' => Booking::query()
                ->where('status', BookingStatus::PendingPayment)
                ->count(),
            'needsReview' => Booking::query()
                ->where('status', BookingStatus::NeedsReview)
                ->count(),
        ];
    }

    /**
     * @return Collection<int, Booking>
     */
    #[Computed]
    public function todayBookings(): Collection
    {
        [$startUtc, $endUtc] = $this->todayUtcRange();

        return Booking::query()
            ->with(['serviceOption.service', 'bay'])
            ->whereBetween('starts_at', [$startUtc, $endUtc])
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @return Collection<int, Booking>
     */
    #[Computed]
    public function recentBookings(): Collection
    {
        return Booking::query()
            ->with(['serviceOption.service', 'bay'])
            ->latest()
            ->limit(10)
            ->get();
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

    public function formatLocalTime(CarbonImmutable|\Carbon\CarbonInterface $dt): string
    {
        return $dt->setTimezone($this->timezone())->format('g:i A');
    }

    public function formatLocalSchedule(CarbonImmutable|\Carbon\CarbonInterface $dt): string
    {
        return $dt->setTimezone($this->timezone())->format('D, j M · g:i A');
    }

    public function formatRm(int $sen): string
    {
        return 'RM '.number_format($sen / 100, 2);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function todayUtcRange(): array
    {
        $nowLocal = CarbonImmutable::now($this->timezone());

        return [
            $nowLocal->startOfDay()->utc(),
            $nowLocal->endOfDay()->utc(),
        ];
    }

    private function timezone(): string
    {
        return (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
    }
}; ?>

<div
    class="flex h-full w-full flex-1 flex-col gap-6"
    x-on:echo:reconnected.window="$wire.refreshFeed()"
>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">{{ __('Dashboard') }}</flux:heading>
            <flux:text>{{ __('Today\'s schedule and live booking activity (MYT).') }}</flux:text>
        </div>

        <flux:button :href="route('admin.bookings.index')" wire:navigate variant="primary" size="sm">
            {{ __('Manage bookings') }}
        </flux:button>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="stat-today">
            <flux:text class="text-sm">{{ __('Today\'s Bookings') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->stats['today'] }}</flux:heading>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="stat-pending">
            <flux:text class="text-sm">{{ __('Pending Payment') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->stats['pendingPayment'] }}</flux:heading>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="stat-review">
            <flux:text class="text-sm">{{ __('Needs Review') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->stats['needsReview'] }}</flux:heading>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Today's schedule --}}
        <section class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">{{ __('Today\'s Schedule') }}</flux:heading>
                <flux:text class="text-xs">{{ __('MYT') }}</flux:text>
            </div>

            @if ($this->todayBookings->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                    <flux:text>{{ __('No bookings scheduled for today.') }}</flux:text>
                </div>
            @else
                <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->todayBookings as $booking)
                        <div wire:key="today-{{ $booking->id }}" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="space-y-0.5 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $this->formatLocalTime($booking->starts_at) }}
                                    </span>
                                    <span class="text-zinc-400">·</span>
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $booking->plate_number }}
                                    </span>
                                    <span class="text-zinc-500 dark:text-zinc-400">
                                        ({{ $booking->customer_name }})
                                    </span>
                                </div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $booking->serviceOption->service->name }} · {{ $booking->vehicle_type->label() }} · {{ $booking->bay->name }}
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:badge :color="$this->statusColor($booking->status)" size="sm">
                                    {{ $booking->status->label() }}
                                </flux:badge>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Live activity feed --}}
        <section class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="live-bookings-feed">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">{{ __('Recent Activity') }}</flux:heading>
                <span class="inline-flex items-center gap-1.5 text-xs text-emerald-600 dark:text-emerald-400">
                    <span class="size-2 rounded-full bg-emerald-500"></span>
                    {{ __('Live') }}
                </span>
            </div>

            @if ($this->recentBookings->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                    <flux:text>{{ __('No bookings yet.') }}</flux:text>
                </div>
            @else
                <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->recentBookings as $booking)
                        <div wire:key="recent-{{ $booking->id }}" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="space-y-0.5 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $booking->reference }}
                                    </span>
                                    <span class="text-zinc-700 dark:text-zinc-300">
                                        {{ $booking->customer_name }}
                                    </span>
                                    <span class="text-zinc-500 dark:text-zinc-400">
                                        {{ $booking->plate_number }}
                                    </span>
                                </div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $booking->serviceOption->service->name }} · {{ $this->formatLocalSchedule($booking->starts_at) }} · {{ $this->formatRm($booking->amount_sen) }}
                                </div>
                            </div>

                            <flux:badge :color="$this->statusColor($booking->status)" size="sm">
                                {{ $booking->status->label() }}
                            </flux:badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
