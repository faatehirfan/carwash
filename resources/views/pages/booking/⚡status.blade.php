<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.customer')] #[Title('Booking Status')] class extends Component {
    #[Locked]
    public Booking $booking;

    public function mount(Booking $booking): void
    {
        $booking->load(['serviceOption.service', 'bay']);
        $this->booking = $booking;
    }

    #[On('echo:booking.{booking.ulid},BookingCancelled')]
    public function refreshBooking(): void
    {
        $this->booking->refresh();
        $this->booking->load(['serviceOption.service', 'bay']);
        unset($this->statusColor, $this->isPendingPayment, $this->expiresAtIso, $this->formattedSchedule);
    }

    #[Computed]
    public function statusColor(): string
    {
        return match ($this->booking->status) {
            BookingStatus::PendingPayment => 'amber',
            BookingStatus::Confirmed => 'green',
            BookingStatus::Completed => 'blue',
            BookingStatus::Cancelled => 'zinc',
            BookingStatus::Expired => 'red',
            BookingStatus::NeedsReview => 'orange',
        };
    }

    #[Computed]
    public function isPendingPayment(): bool
    {
        return $this->booking->status === BookingStatus::PendingPayment;
    }

    #[Computed]
    public function expiresAtIso(): ?string
    {
        return $this->booking->expires_at?->utc()->toIso8601String();
    }

    #[Computed]
    public function formattedSchedule(): string
    {
        $timezone = (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
        $start = $this->booking->starts_at->setTimezone($timezone);
        $end = $this->booking->ends_at->setTimezone($timezone);

        return $start->format('D, j M Y · g:i A').' – '.$end->format('g:i A').' (MYT)';
    }

    public function formatRm(int $sen): string
    {
        return 'RM '.number_format($sen / 100, 2);
    }
}; ?>

<div
    class="space-y-6"
    @if ($this->isPendingPayment) wire:poll.10s @endif
    x-on:echo:reconnected.window="$wire.refreshBooking()"
>
    <div>
        <flux:link
            :href="route('home')"
            wire:navigate
            class="inline-flex items-center gap-1 text-sm text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
        >
            &larr; {{ __('Back to services') }}
        </flux:link>
    </div>

    <div
        data-test="booking-status-card"
        class="space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1">
                <flux:text class="text-xs uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                    {{ __('Booking reference') }}
                </flux:text>
                <flux:heading size="xl" level="1">{{ $booking->reference }}</flux:heading>
            </div>

            <flux:badge :color="$this->statusColor" size="lg" data-test="booking-status-badge">
                {{ $booking->status->label() }}
            </flux:badge>
        </div>

        @if ($this->isPendingPayment && $this->expiresAtIso)
            <div
                x-data="{
                    expiresAt: Date.parse(@js($this->expiresAtIso)),
                    remaining: '',
                    intervalId: null,
                    init() {
                        this.tick();
                        this.intervalId = setInterval(() => this.tick(), 1000);
                    },
                    destroy() {
                        if (this.intervalId !== null) {
                            clearInterval(this.intervalId);
                        }
                    },
                    tick() {
                        const diff = Math.max(0, Math.floor((this.expiresAt - Date.now()) / 1000));
                        const mins = String(Math.floor(diff / 60)).padStart(2, '0');
                        const secs = String(diff % 60).padStart(2, '0');
                        this.remaining = `${mins}:${secs}`;
                    },
                }"
                class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-200"
                data-test="hold-countdown"
            >
                <div>
                    <span class="font-medium">{{ __('Slot held for you.') }}</span>
                    {{ __('Complete payment before the timer runs out to keep your slot.') }}
                </div>
                <div class="font-mono text-lg font-semibold tabular-nums" x-text="remaining"></div>
            </div>
        @elseif ($booking->status === BookingStatus::Expired)
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-200">
                {{ __('This reservation hold has expired and the time slot has been released.') }}
            </div>
        @elseif ($booking->status === BookingStatus::Cancelled)
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 text-sm text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-300">
                {{ __('This booking has been cancelled.') }}
                @if ($booking->cancel_reason)
                    <span class="block mt-1 text-zinc-500 dark:text-zinc-400">
                        {{ __('Reason: :reason', ['reason' => $booking->cancel_reason]) }}
                    </span>
                @endif
            </div>
        @elseif ($booking->status === BookingStatus::Confirmed)
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900 dark:border-green-900/50 dark:bg-green-950/40 dark:text-green-200">
                {{ __('Your booking is confirmed. We look forward to seeing you!') }}
            </div>
        @endif

        <dl class="grid grid-cols-1 gap-4 border-y border-zinc-100 py-5 text-sm sm:grid-cols-2 dark:border-zinc-800">
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Service') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                    {{ $booking->serviceOption->service->name }}
                </dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Vehicle type') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                    {{ $booking->vehicle_type->label() }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Date & time') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                    {{ $this->formattedSchedule }}
                </dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Bay') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $booking->bay->name }}</dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Plate number') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $booking->plate_number }}</dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Name') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $booking->customer_name }}</dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</dt>
                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $booking->customer_email }}</dd>
            </div>
        </dl>

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:text class="text-xs">{{ __('Total amount') }}</flux:text>
                <div class="text-2xl font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ $this->formatRm($booking->amount_sen) }}
                </div>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
                @if ($this->isPendingPayment)
                    <flux:button variant="primary" disabled data-test="pay-button-placeholder">
                        {{ __('Online payment coming soon') }}
                    </flux:button>
                @elseif (in_array($booking->status, [BookingStatus::Expired, BookingStatus::Cancelled], true))
                    <flux:button :href="route('home')" wire:navigate variant="primary">
                        {{ __('Book a new slot') }}
                    </flux:button>
                @endif
            </div>
        </div>
    </div>
</div>
