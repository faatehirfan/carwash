<x-layouts::app :title="__('Payments')">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Payments') }}</flux:heading>
            <flux:text>{{ __('Monitor BayarCash transactions, re-query status, and review mismatches.') }}</flux:text>
        </div>

        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text>{{ __('Payment monitoring will be implemented in Week 2.') }}</flux:text>
        </div>
    </div>
</x-layouts::app>
