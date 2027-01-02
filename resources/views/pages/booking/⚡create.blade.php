<?php

use App\Actions\Booking\CreateReservation;
use App\Exceptions\SlotUnavailableException;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.customer')] #[Title('Book a Wash')] class extends Component {
    #[Locked]
    public Service $service;

    public string $vehicleType = '';

    public string $date = '';

    public string $time = '';

    public string $customerName = '';

    public string $customerEmail = '';

    public string $customerPhone = '';

    public string $plateNumber = '';

    public bool $reviewing = false;

    public function mount(Service $service): void
    {
        abort_unless($service->is_active, 404);

        $service->load('options');

        $this->service = $service;
        $this->vehicleType = $service->options->first()?->vehicle_type->value ?? '';
        $this->date = Date::now($this->timezone())->toDateString();
    }

    public function updatedVehicleType(): void
    {
        $this->time = '';
        $this->reviewing = false;
        $this->resetValidation(['vehicleType', 'time']);
    }

    public function updatedDate(): void
    {
        $this->time = '';
        $this->reviewing = false;
        $this->resetValidation(['date', 'time']);
    }

    public function selectVehicleType(string $vehicleType): void
    {
        $this->vehicleType = $vehicleType;
        $this->updatedVehicleType();
    }

    public function selectTime(string $time): void
    {
        $this->time = $time;
        $this->reviewing = false;
        $this->resetValidation('time');
    }

    public function editDetails(): void
    {
        $this->reviewing = false;
    }

    #[On('echo:availability.{date},SlotReserved')]
    #[On('echo:availability.{date},SlotReleased')]
    public function refreshSlots(): void
    {
        unset($this->availableSlots);

        if ($this->time !== '' && ! in_array($this->time, array_column($this->availableSlots, 'value'), true)) {
            $this->time = '';
            $this->reviewing = false;
            $this->addError('time', __('Sorry, that slot was just taken. Please pick another time.'));
        }
    }

    public function submit(): void
    {
        $this->plateNumber = $this->normalizePlateNumber($this->plateNumber);
        $this->customerPhone = trim($this->customerPhone);
        $this->customerName = trim($this->customerName);
        $this->customerEmail = strtolower(trim($this->customerEmail));

        $validVehicleTypes = $this->service->options
            ->map(fn (ServiceOption $option): string => $option->vehicle_type->value)
            ->all();

        $validTimes = array_column($this->availableSlots, 'value');

        $this->validate(
            [
                'vehicleType' => ['required', 'string', Rule::in($validVehicleTypes)],
                'date' => [
                    'required',
                    'date_format:Y-m-d',
                    'after_or_equal:'.$this->minDate,
                    'before_or_equal:'.$this->maxDate,
                ],
                'time' => ['required', 'string', Rule::in($validTimes)],
                'customerName' => ['required', 'string', 'max:120'],
                'customerEmail' => ['required', 'email', 'max:150'],
                'customerPhone' => ['required', 'string', 'regex:/^(\+?60|0)1[0-9][\s\-]?[0-9]{7,8}$/'],
                'plateNumber' => ['required', 'string', 'regex:/^[A-Z0-9\s]{2,15}$/'],
            ],
            [
                'vehicleType.required' => __('Please choose a vehicle type.'),
                'vehicleType.in' => __('Please choose a valid vehicle type for this service.'),
                'date.after_or_equal' => __('Please choose today or a later date.'),
                'date.before_or_equal' => __('Bookings can only be made up to :days days ahead.', ['days' => config('carwash.max_days_ahead')]),
                'time.required' => __('Please pick an available time slot.'),
                'time.in' => __('The selected time slot is no longer available. Please choose another.'),
                'customerPhone.regex' => __('Enter a valid Malaysian mobile number (e.g. 012-3456789).'),
                'plateNumber.regex' => __('Enter a valid plate number using letters and numbers only.'),
            ],
        );

        $this->reviewing = true;
    }

    public function confirmBooking(CreateReservation $createReservation): void
    {
        $option = $this->selectedOption;

        if (! $option || $this->date === '' || $this->time === '') {
            $this->reviewing = false;
            $this->addError('time', __('Please choose a valid date and time slot.'));

            return;
        }

        $startsAt = CarbonImmutable::parse("{$this->date} {$this->time}", $this->timezone());

        try {
            $booking = $createReservation->handle([
                'service_option_id' => $option->id,
                'starts_at' => $startsAt,
                'customer_name' => $this->customerName,
                'customer_email' => $this->customerEmail,
                'customer_phone' => $this->customerPhone,
                'plate_number' => $this->plateNumber,
            ]);
        } catch (SlotUnavailableException $exception) {
            $this->reviewing = false;
            $this->time = '';
            unset($this->availableSlots);
            $this->addError('time', __('Sorry, that slot was just taken. Please pick another time.'));

            return;
        }

        $this->redirect(route('booking.status', $booking), navigate: true);
    }

    #[Computed]
    public function selectedOption(): ?ServiceOption
    {
        return $this->service->options
            ->first(fn (ServiceOption $option): bool => $option->vehicle_type->value === $this->vehicleType);
    }

    #[Computed]
    public function minDate(): string
    {
        return Date::now($this->timezone())->toDateString();
    }

    #[Computed]
    public function maxDate(): string
    {
        return Date::now($this->timezone())
            ->addDays((int) config('carwash.max_days_ahead', 14))
            ->toDateString();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function availableSlots(): array
    {
        $option = $this->selectedOption;

        if (! $option || $this->date === '') {
            return [];
        }

        try {
            $selectedDate = CarbonImmutable::createFromFormat('!Y-m-d', $this->date, $this->timezone());
        } catch (\Throwable) {
            return [];
        }

        if (! $selectedDate || $selectedDate->toDateString() !== $this->date) {
            return [];
        }

        return app(AvailabilityService::class)->availableSlots($selectedDate, $option);
    }

    #[Computed]
    public function formattedDate(): string
    {
        if ($this->date === '') {
            return '—';
        }

        return CarbonImmutable::parse($this->date, $this->timezone())->format('D, j M Y');
    }

    #[Computed]
    public function formattedTime(): string
    {
        if ($this->time === '' || $this->date === '') {
            return '—';
        }

        return CarbonImmutable::parse("{$this->date} {$this->time}", $this->timezone())->format('g:i A');
    }

    public function formatRm(int $sen): string
    {
        return 'RM '.number_format($sen / 100, 2);
    }

    private function normalizePlateNumber(string $plate): string
    {
        return strtoupper(trim((string) preg_replace('/\s+/', ' ', $plate)));
    }

    private function timezone(): string
    {
        return (string) config('carwash.timezone', 'Asia/Kuala_Lumpur');
    }
}; ?>

<div
    class="space-y-6"
    x-data="{
        initialDate: @js($date),
        subscribedDate: null,
        init() {
            this.$watch('$wire.date', (nextDate) => this.syncChannel(nextDate));
        },
        destroy() {
            if (window.Echo && this.subscribedDate) {
                window.Echo.leaveChannel(`availability.${this.subscribedDate}`);
            }
        },
        syncChannel(nextDate) {
            if (! window.Echo) {
                return;
            }
            if (this.subscribedDate && this.subscribedDate !== nextDate) {
                window.Echo.leaveChannel(`availability.${this.subscribedDate}`);
                this.subscribedDate = null;
            }
            if (nextDate && nextDate !== this.initialDate && this.subscribedDate !== nextDate) {
                window.Echo.channel(`availability.${nextDate}`)
                    .listen('SlotReserved', () => $wire.refreshSlots())
                    .listen('SlotReleased', () => $wire.refreshSlots());
                this.subscribedDate = nextDate;
            }
        },
    }"
    x-on:echo:reconnected.window="$wire.refreshSlots()"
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

    <div class="space-y-1">
        <flux:heading size="xl" level="1">{{ $service->name }}</flux:heading>
        @if ($service->description)
            <flux:text>{{ $service->description }}</flux:text>
        @endif
    </div>

    @if ($reviewing && $this->selectedOption)
        <div
            data-test="booking-review-summary"
            class="space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
        >
            <div class="space-y-1">
                <flux:heading size="lg" level="2">{{ __('Review your booking') }}</flux:heading>
                <flux:text class="text-sm">
                    {{ __('Check your details below. Confirming will hold your slot for :minutes minutes.', ['minutes' => config('carwash.hold_minutes', 15)]) }}
                </flux:text>
            </div>

            <dl class="grid grid-cols-1 gap-4 border-y border-zinc-100 py-5 text-sm sm:grid-cols-2 dark:border-zinc-800">
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Service') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $service->name }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Vehicle type') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                        {{ $this->selectedOption->vehicle_type->label() }}
                    </dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Date & time (MYT)') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                        {{ $this->formattedDate }}, {{ $this->formattedTime }}
                    </dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Duration') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                        {{ $this->selectedOption->duration_minutes }} {{ __('minutes') }}
                    </dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Name') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $customerName }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Plate number') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $plateNumber }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $customerEmail }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Phone') }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $customerPhone }}</dd>
                </div>
            </dl>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <flux:text class="text-xs">{{ __('Total amount') }}</flux:text>
                    <div class="text-2xl font-semibold text-zinc-900 dark:text-zinc-100">
                        {{ $this->formatRm($this->selectedOption->price_sen) }}
                    </div>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row">
                    <flux:button type="button" variant="ghost" wire:click="editDetails" wire:loading.attr="disabled" wire:target="confirmBooking">
                        {{ __('Edit details') }}
                    </flux:button>
                    <flux:button
                        type="button"
                        variant="primary"
                        wire:click="confirmBooking"
                        wire:loading.attr="disabled"
                        wire:target="confirmBooking"
                        data-test="confirm-booking-button"
                    >
                        <span wire:loading.remove wire:target="confirmBooking">{{ __('Confirm & hold slot') }}</span>
                        <span wire:loading wire:target="confirmBooking">{{ __('Reserving slot...') }}</span>
                    </flux:button>
                </div>
            </div>
        </div>
    @else
        <form wire:submit="submit" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                {{-- Step 1: Vehicle type --}}
                <section class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2">{{ __('1. Vehicle type') }}</flux:heading>

                    @if ($service->options->isEmpty())
                        <flux:text>{{ __('No pricing options are configured for this service yet.') }}</flux:text>
                    @else
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            @foreach ($service->options as $option)
                                @php
                                    $isSelected = $vehicleType === $option->vehicle_type->value;
                                @endphp
                                <button
                                    wire:key="vehicle-{{ $option->id }}"
                                    type="button"
                                    wire:click="selectVehicleType('{{ $option->vehicle_type->value }}')"
                                    data-test="vehicle-option-{{ $option->vehicle_type->value }}"
                                    @class([
                                        'flex flex-col items-start gap-1 rounded-lg border p-3.5 text-left transition',
                                        'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $isSelected,
                                        'border-zinc-200 bg-white text-zinc-900 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100 dark:hover:border-zinc-500' => ! $isSelected,
                                    ])
                                >
                                    <span class="font-medium">{{ $option->vehicle_type->label() }}</span>
                                    <span @class([
                                        'text-sm font-semibold',
                                        'text-zinc-100 dark:text-zinc-800' => $isSelected,
                                        'text-zinc-900 dark:text-zinc-100' => ! $isSelected,
                                    ])>
                                        {{ $this->formatRm($option->price_sen) }}
                                    </span>
                                    <span @class([
                                        'text-xs',
                                        'text-zinc-300 dark:text-zinc-600' => $isSelected,
                                        'text-zinc-500 dark:text-zinc-400' => ! $isSelected,
                                    ])>
                                        {{ $option->duration_minutes }} {{ __('min') }}
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <flux:error name="vehicleType" />
                </section>

                {{-- Step 2: Date & time --}}
                <section class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2">{{ __('2. Date & time') }}</flux:heading>

                    <flux:field class="max-w-xs">
                        <flux:label>{{ __('Preferred date') }}</flux:label>
                        <flux:input
                            type="date"
                            wire:model.live="date"
                            :min="$this->minDate"
                            :max="$this->maxDate"
                            data-test="booking-date"
                        />
                        <flux:error name="date" />
                    </flux:field>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <flux:label>{{ __('Available start times (MYT)') }}</flux:label>
                            <span wire:loading wire:target="date,vehicleType,selectVehicleType" class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Updating...') }}
                            </span>
                        </div>

                        @if (count($this->availableSlots) === 0)
                            <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                                {{ __('No available times for this date. Please choose another day.') }}
                            </div>
                        @else
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5">
                                @foreach ($this->availableSlots as $slot)
                                    @php
                                        $isSlotSelected = $time === $slot['value'];
                                    @endphp
                                    <button
                                        wire:key="slot-{{ $date }}-{{ $slot['value'] }}"
                                        type="button"
                                        wire:click="selectTime('{{ $slot['value'] }}')"
                                        data-test="time-slot-{{ $slot['value'] }}"
                                        @class([
                                            'rounded-lg border px-2 py-2.5 text-center text-sm font-medium transition',
                                            'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $isSlotSelected,
                                            'border-zinc-200 bg-white text-zinc-900 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100 dark:hover:border-zinc-500' => ! $isSlotSelected,
                                        ])
                                    >
                                        {{ $slot['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        <flux:error name="time" />
                    </div>
                </section>

                {{-- Step 3: Customer details --}}
                <section class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2">{{ __('3. Your details') }}</flux:heading>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:field>
                            <flux:label>{{ __('Full name') }}</flux:label>
                            <flux:input type="text" wire:model="customerName" autocomplete="name" placeholder="Ali bin Ahmad" />
                            <flux:error name="customerName" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Plate number') }}</flux:label>
                            <flux:input type="text" wire:model="plateNumber" placeholder="WXY 1234" class="uppercase" />
                            <flux:error name="plateNumber" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Email address') }}</flux:label>
                            <flux:input type="email" wire:model="customerEmail" autocomplete="email" placeholder="ali@example.com" />
                            <flux:error name="customerEmail" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Mobile number') }}</flux:label>
                            <flux:input type="tel" wire:model="customerPhone" autocomplete="tel" placeholder="012-3456789" />
                            <flux:error name="customerPhone" />
                        </flux:field>
                    </div>
                </section>
            </div>

            {{-- Summary sidebar --}}
            <aside class="lg:col-span-1">
                <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 lg:sticky lg:top-6 dark:border-zinc-800 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2">{{ __('Summary') }}</flux:heading>

                    <dl class="space-y-3 border-y border-zinc-100 py-4 text-sm dark:border-zinc-800">
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Service') }}</dt>
                            <dd class="font-medium text-right text-zinc-900 dark:text-zinc-100">{{ $service->name }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Vehicle') }}</dt>
                            <dd class="font-medium text-right text-zinc-900 dark:text-zinc-100">
                                {{ $this->selectedOption?->vehicle_type->label() ?? '—' }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Duration') }}</dt>
                            <dd class="font-medium text-right text-zinc-900 dark:text-zinc-100">
                                {{ $this->selectedOption ? $this->selectedOption->duration_minutes.' min' : '—' }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Date') }}</dt>
                            <dd class="font-medium text-right text-zinc-900 dark:text-zinc-100">{{ $this->formattedDate }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Time') }}</dt>
                            <dd class="font-medium text-right text-zinc-900 dark:text-zinc-100">{{ $this->formattedTime }}</dd>
                        </div>
                    </dl>

                    <div class="flex items-baseline justify-between gap-2">
                        <flux:text class="text-sm">{{ __('Total') }}</flux:text>
                        <span class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $this->selectedOption ? $this->formatRm($this->selectedOption->price_sen) : '—' }}
                        </span>
                    </div>

                    <flux:button
                        type="submit"
                        variant="primary"
                        class="w-full"
                        wire:loading.attr="disabled"
                        data-test="review-booking-button"
                    >
                        <span wire:loading.remove wire:target="submit">{{ __('Review booking') }}</span>
                        <span wire:loading wire:target="submit">{{ __('Checking details...') }}</span>
                    </flux:button>
                </div>
            </aside>
        </form>
    @endif
</div>
