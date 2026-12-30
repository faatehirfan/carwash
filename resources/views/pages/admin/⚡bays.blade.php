<?php

use App\Models\Bay;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Bays')] class extends Component {
    public ?int $editingBayId = null;

    public string $name = '';

    public bool $isActive = true;

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Bay::class);
    }

    /**
     * @return Collection<int, Bay>
     */
    #[Computed]
    public function bays(): Collection
    {
        return Bay::query()
            ->withCount('bookings')
            ->orderBy('name')
            ->get();
    }

    public function startEdit(int $bayId): void
    {
        $bay = Bay::query()->findOrFail($bayId);
        $this->authorize('update', $bay);

        $this->editingBayId = $bay->id;
        $this->name = $bay->name;
        $this->isActive = $bay->is_active;
        $this->resetValidation();
        $this->clearMessages();
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingBayId', 'name']);
        $this->isActive = true;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->clearMessages();
        $this->name = trim($this->name);

        if ($this->editingBayId) {
            $bay = Bay::query()->findOrFail($this->editingBayId);
            $this->authorize('update', $bay);
        } else {
            $this->authorize('create', Bay::class);
        }

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('bays', 'name')->ignore($this->editingBayId),
            ],
            'isActive' => ['boolean'],
        ]);

        if ($this->editingBayId) {
            $bay->update([
                'name' => $validated['name'],
                'is_active' => $validated['isActive'],
            ]);
            $this->statusMessage = __('Bay updated.');
        } else {
            Bay::query()->create([
                'name' => $validated['name'],
                'is_active' => $validated['isActive'],
            ]);
            $this->statusMessage = __('Bay created.');
        }

        $this->cancelEdit();
        unset($this->bays);
    }

    public function toggleActive(int $bayId): void
    {
        $this->clearMessages();
        $bay = Bay::query()->findOrFail($bayId);
        $this->authorize('update', $bay);

        $bay->update(['is_active' => ! $bay->is_active]);
        $this->statusMessage = $bay->is_active ? __('Bay activated.') : __('Bay deactivated.');
        unset($this->bays);
    }

    public function delete(int $bayId): void
    {
        $this->clearMessages();
        $bay = Bay::query()->findOrFail($bayId);
        $this->authorize('delete', $bay);

        if ($bay->bookings()->exists()) {
            $this->errorMessage = __('This bay has existing bookings and cannot be deleted. Deactivate it instead.');

            return;
        }

        $bay->blockedPeriods()->delete();
        $bay->delete();
        $this->statusMessage = __('Bay deleted.');

        if ($this->editingBayId === $bayId) {
            $this->cancelEdit();
        }

        unset($this->bays);
    }

    private function clearMessages(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}; ?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Bays') }}</flux:heading>
        <flux:text>{{ __('Manage wash bays and active status.') }}</flux:text>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
            {{ $errorMessage }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="lg">
            {{ $editingBayId ? __('Edit bay') : __('Add bay') }}
        </flux:heading>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <flux:field>
                <flux:label>{{ __('Bay name') }}</flux:label>
                <flux:input type="text" wire:model="name" placeholder="Bay 1" />
                <flux:error name="name" />
            </flux:field>

            <div class="flex items-end pb-2">
                <flux:checkbox wire:model="isActive" :label="__('Active (accepting bookings)')" />
            </div>
        </div>

        <div class="flex items-center gap-2">
            <flux:button type="submit" variant="primary">
                {{ $editingBayId ? __('Save changes') : __('Create bay') }}
            </flux:button>
            @if ($editingBayId)
                <flux:button type="button" variant="ghost" wire:click="cancelEdit">
                    {{ __('Cancel') }}
                </flux:button>
            @endif
        </div>
    </form>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        @if ($this->bays->isEmpty())
            <div class="p-8 text-center">
                <flux:text>{{ __('No bays configured yet.') }}</flux:text>
            </div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                    <tr>
                        <th class="px-5 py-3 font-medium">{{ __('Name') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('Status') }}</th>
                        <th class="px-5 py-3 text-right font-medium">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->bays as $bay)
                        <tr wire:key="bay-{{ $bay->id }}">
                            <td class="px-5 py-3 font-medium text-zinc-900 dark:text-zinc-100">{{ $bay->name }}</td>
                            <td class="px-5 py-3">
                                <flux:badge :color="$bay->is_active ? 'emerald' : 'zinc'" size="sm">
                                    {{ $bay->is_active ? __('Active') : __('Inactive') }}
                                </flux:badge>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                    <flux:button size="xs" variant="ghost" wire:click="toggleActive({{ $bay->id }})">
                                        {{ $bay->is_active ? __('Deactivate') : __('Activate') }}
                                    </flux:button>
                                    <flux:button size="xs" variant="ghost" wire:click="startEdit({{ $bay->id }})">
                                        {{ __('Edit') }}
                                    </flux:button>
                                    <flux:button
                                        size="xs"
                                        variant="danger"
                                        wire:click="delete({{ $bay->id }})"
                                        wire:confirm="Delete this bay?"
                                    >
                                        {{ __('Delete') }}
                                    </flux:button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
