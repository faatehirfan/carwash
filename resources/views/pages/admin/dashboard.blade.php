<x-layouts::app :title="__('Admin Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">{{ __('Dashboard') }}</flux:heading>
            <flux:text>{{ __('Today\'s bookings and live activity will appear here.') }}</flux:text>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Today\'s Bookings') }}</flux:text>
                <flux:heading size="xl" class="mt-2">0</flux:heading>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Pending Payment') }}</flux:text>
                <flux:heading size="xl" class="mt-2">0</flux:heading>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Needs Review') }}</flux:text>
                <flux:heading size="xl" class="mt-2">0</flux:heading>
            </div>
        </div>

        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>{{ __('No bookings yet') }}</flux:heading>
            <flux:text class="mt-1">
                {{ __('The booking engine and live feed are coming in Days 5–6.') }}
            </flux:text>
        </div>
    </div>
</x-layouts::app>
