<x-layouts::app :title="__('Services')">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Services') }}</flux:heading>
            <flux:text>{{ __('Manage wash packages, vehicle types, prices, and durations.') }}</flux:text>
        </div>

        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text>{{ __('Service CRUD will be implemented in Day 4.') }}</flux:text>
        </div>
    </div>
</x-layouts::app>
