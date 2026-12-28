<?php

use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.customer')] #[Title('Car Wash Services')] class extends Component {
    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function services(): Collection
    {
        return Service::query()
            ->where('is_active', true)
            ->with('options')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function formatRm(int $sen): string
    {
        return 'RM '.number_format($sen / 100, 2);
    }

    public function formatDurationRange(Service $service): string
    {
        if ($service->options->isEmpty()) {
            return '—';
        }

        $min = (int) $service->options->min('duration_minutes');
        $max = (int) $service->options->max('duration_minutes');

        return $min === $max ? "{$min} min" : "{$min}–{$max} min";
    }
}; ?>

<div class="space-y-8">
    <div class="space-y-2">
        <flux:heading size="xl" level="1">{{ __('Book a Car Wash') }}</flux:heading>
        <flux:text class="text-sm sm:text-base">
            {{ __('Choose a service below to pick your vehicle type, date, and preferred time slot.') }}
        </flux:text>
    </div>

    @if ($this->services->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg">{{ __('No services available yet') }}</flux:heading>
            <flux:text class="mt-2">
                {{ __('Please check back shortly while we update our wash menu.') }}
            </flux:text>
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->services as $service)
                @php
                    $startingPriceSen = $service->options->min('price_sen');
                @endphp

                <div
                    wire:key="service-{{ $service->id }}"
                    class="flex flex-col justify-between gap-6 rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <flux:heading size="lg" level="2">{{ $service->name }}</flux:heading>
                            <flux:badge size="sm" color="zinc">
                                {{ $this->formatDurationRange($service) }}
                            </flux:badge>
                        </div>

                        @if ($service->description)
                            <flux:text class="text-sm leading-relaxed">
                                {{ $service->description }}
                            </flux:text>
                        @endif

                        @if ($service->options->isNotEmpty())
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @foreach ($service->options as $option)
                                    <flux:badge wire:key="option-{{ $option->id }}" size="sm" variant="pill">
                                        {{ $option->vehicle_type->label() }}
                                    </flux:badge>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="space-y-4 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                        <div class="flex items-baseline justify-between gap-2">
                            <flux:text class="text-xs">{{ __('From') }}</flux:text>
                            <span class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $startingPriceSen !== null ? $this->formatRm((int) $startingPriceSen) : '—' }}
                            </span>
                        </div>

                        <flux:button
                            variant="primary"
                            class="w-full"
                            :href="route('booking.create', $service)"
                            wire:navigate
                            data-test="select-service-{{ $service->slug }}"
                        >
                            {{ __('Select service') }}
                        </flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
