<x-layouts::app :title="__('Bookings')">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Bookings') }}</flux:heading>
            <flux:text>{{ __('Filter, inspect, complete, or cancel customer bookings.') }}</flux:text>
        </div>

        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text>{{ __('Booking management will be implemented in Day 5.') }}</flux:text>
        </div>
    </div>
</x-layouts::app>
