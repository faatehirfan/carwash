<x-layouts::app :title="__('Opening Hours')">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Opening Hours') }}</flux:heading>
            <flux:text>{{ __('Configure weekly opening hours and blocked periods.') }}</flux:text>
        </div>

        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text>{{ __('Opening hours and blocked periods will be implemented in Day 4.') }}</flux:text>
        </div>
    </div>
</x-layouts::app>
