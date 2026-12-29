<x-layouts::app :title="__('Bays')">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Bays') }}</flux:heading>
            <flux:text>{{ __('Manage wash bays and active status.') }}</flux:text>
        </div>

        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text>{{ __('Bay management will be implemented in Day 4.') }}</flux:text>
        </div>
    </div>
</x-layouts::app>
