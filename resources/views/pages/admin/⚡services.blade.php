<?php

use App\Enums\VehicleType;
use App\Models\Service;
use App\Models\ServiceOption;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Services')] class extends Component {
    public ?int $editingServiceId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public int $sortOrder = 0;

    public bool $isActive = true;

    public ?int $optionServiceId = null;

    public ?int $editingOptionId = null;

    public string $optionVehicleType = '';

    public string $optionPriceRm = '';

    public string $optionDurationMinutes = '30';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Service::class);
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function services(): Collection
    {
        return Service::query()
            ->with(['options' => fn ($query) => $query->withCount('bookings')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return list<VehicleType>
     */
    #[Computed]
    public function vehicleTypes(): array
    {
        return VehicleType::cases();
    }

    public function startEditService(int $serviceId): void
    {
        $service = Service::query()->findOrFail($serviceId);
        $this->authorize('update', $service);

        $this->editingServiceId = $service->id;
        $this->name = $service->name;
        $this->slug = $service->slug;
        $this->description = $service->description ?? '';
        $this->sortOrder = $service->sort_order;
        $this->isActive = $service->is_active;
        $this->resetValidation();
        $this->clearMessages();
    }

    public function cancelServiceEdit(): void
    {
        $this->reset(['editingServiceId', 'name', 'slug', 'description', 'sortOrder', 'isActive']);
        $this->isActive = true;
        $this->sortOrder = 0;
        $this->resetValidation();
    }

    public function saveService(): void
    {
        $this->clearMessages();
        $this->name = trim($this->name);
        $this->slug = Str::slug($this->slug !== '' ? $this->slug : $this->name);

        if ($this->editingServiceId) {
            $service = Service::query()->findOrFail($this->editingServiceId);
            $this->authorize('update', $service);
        } else {
            $this->authorize('create', Service::class);
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:140',
                'alpha_dash',
                Rule::unique('services', 'slug')->ignore($this->editingServiceId),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:9999'],
            'isActive' => ['boolean'],
        ]);

        if ($this->editingServiceId) {
            $service->update([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] !== '' ? $validated['description'] : null,
                'sort_order' => $validated['sortOrder'],
                'is_active' => $validated['isActive'],
            ]);
            $this->statusMessage = __('Service updated.');
        } else {
            Service::query()->create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] !== '' ? $validated['description'] : null,
                'sort_order' => $validated['sortOrder'],
                'is_active' => $validated['isActive'],
            ]);
            $this->statusMessage = __('Service created.');
        }

        $this->cancelServiceEdit();
        unset($this->services);
    }

    public function toggleServiceActive(int $serviceId): void
    {
        $this->clearMessages();
        $service = Service::query()->findOrFail($serviceId);
        $this->authorize('update', $service);

        $service->update(['is_active' => ! $service->is_active]);
        $this->statusMessage = $service->is_active
            ? __('Service activated.')
            : __('Service deactivated.');
        unset($this->services);
    }

    public function deleteService(int $serviceId): void
    {
        $this->clearMessages();
        $service = Service::query()->with('options')->findOrFail($serviceId);
        $this->authorize('delete', $service);

        $hasBookings = $service->options()->whereHas('bookings')->exists();

        if ($hasBookings) {
            $this->errorMessage = __('This service has existing bookings and cannot be deleted. Deactivate it instead.');

            return;
        }

        $service->options()->delete();
        $service->delete();
        $this->statusMessage = __('Service deleted.');

        if ($this->editingServiceId === $serviceId) {
            $this->cancelServiceEdit();
        }
        if ($this->optionServiceId === $serviceId) {
            $this->cancelOptionEdit();
        }

        unset($this->services);
    }

    public function startAddOption(int $serviceId): void
    {
        $service = Service::query()->findOrFail($serviceId);
        $this->authorize('update', $service);

        $this->clearMessages();
        $this->optionServiceId = $service->id;
        $this->editingOptionId = null;
        $this->optionVehicleType = VehicleType::Sedan->value;
        $this->optionPriceRm = '';
        $this->optionDurationMinutes = '30';
        $this->resetValidation();
    }

    public function startEditOption(int $optionId): void
    {
        $option = ServiceOption::query()->with('service')->findOrFail($optionId);
        $this->authorize('update', $option->service);

        $this->clearMessages();
        $this->optionServiceId = $option->service_id;
        $this->editingOptionId = $option->id;
        $this->optionVehicleType = $option->vehicle_type->value;
        $this->optionPriceRm = number_format($option->price_sen / 100, 2, '.', '');
        $this->optionDurationMinutes = (string) $option->duration_minutes;
        $this->resetValidation();
    }

    public function cancelOptionEdit(): void
    {
        $this->reset(['optionServiceId', 'editingOptionId', 'optionVehicleType', 'optionPriceRm']);
        $this->optionDurationMinutes = '30';
        $this->resetValidation();
    }

    public function saveOption(): void
    {
        $this->clearMessages();

        if (! $this->optionServiceId) {
            return;
        }

        $service = Service::query()->findOrFail($this->optionServiceId);
        $this->authorize('update', $service);

        $unitMinutes = (int) config('carwash.unit_minutes', 30);

        $validated = $this->validate(
            [
                'optionVehicleType' => [
                    'required',
                    Rule::enum(VehicleType::class),
                    Rule::unique('service_options', 'vehicle_type')
                        ->where('service_id', $service->id)
                        ->ignore($this->editingOptionId),
                ],
                'optionPriceRm' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
                'optionDurationMinutes' => [
                    'required',
                    'integer',
                    'min:'.$unitMinutes,
                    'max:480',
                    function (string $attribute, mixed $value, \Closure $fail) use ($unitMinutes): void {
                        if (((int) $value) % $unitMinutes !== 0) {
                            $fail(__('Duration must be a multiple of :minutes minutes.', ['minutes' => $unitMinutes]));
                        }
                    },
                ],
            ],
            [
                'optionVehicleType.unique' => __('This vehicle type already has pricing for this service.'),
                'optionPriceRm.regex' => __('Enter a valid price in RM (e.g. 25 or 25.50).'),
            ],
        );

        $priceSen = $this->rmToSen($validated['optionPriceRm']);

        if ($this->editingOptionId) {
            $option = ServiceOption::query()
                ->where('service_id', $service->id)
                ->findOrFail($this->editingOptionId);

            $option->update([
                'vehicle_type' => $validated['optionVehicleType'],
                'price_sen' => $priceSen,
                'duration_minutes' => (int) $validated['optionDurationMinutes'],
            ]);
            $this->statusMessage = __('Pricing option updated.');
        } else {
            $service->options()->create([
                'vehicle_type' => $validated['optionVehicleType'],
                'price_sen' => $priceSen,
                'duration_minutes' => (int) $validated['optionDurationMinutes'],
            ]);
            $this->statusMessage = __('Pricing option added.');
        }

        $this->cancelOptionEdit();
        unset($this->services);
    }

    public function deleteOption(int $optionId): void
    {
        $this->clearMessages();
        $option = ServiceOption::query()->with('service')->findOrFail($optionId);
        $this->authorize('update', $option->service);

        if ($option->bookings()->exists()) {
            $this->errorMessage = __('This pricing option has existing bookings and cannot be deleted.');

            return;
        }

        $option->delete();
        $this->statusMessage = __('Pricing option deleted.');

        if ($this->editingOptionId === $optionId) {
            $this->cancelOptionEdit();
        }

        unset($this->services);
    }

    public function formatRm(int $sen): string
    {
        return 'RM '.number_format($sen / 100, 2);
    }

    private function rmToSen(string $amount): int
    {
        $parts = explode('.', trim($amount), 2);
        $ringgit = (int) $parts[0];
        $sen = isset($parts[1]) ? (int) str_pad($parts[1], 2, '0') : 0;

        return ($ringgit * 100) + $sen;
    }

    private function clearMessages(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}; ?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Services') }}</flux:heading>
        <flux:text>{{ __('Manage wash packages, vehicle types, prices, and durations.') }}</flux:text>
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

    {{-- Create / edit service form --}}
    <form wire:submit="saveService" class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="lg">
            {{ $editingServiceId ? __('Edit service') : __('Add service') }}
        </flux:heading>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <flux:field>
                <flux:label>{{ __('Name') }}</flux:label>
                <flux:input type="text" wire:model="name" placeholder="Basic Wash" />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Slug (optional)') }}</flux:label>
                <flux:input type="text" wire:model="slug" placeholder="basic-wash" />
                <flux:error name="slug" />
            </flux:field>

            <flux:field class="sm:col-span-2">
                <flux:label>{{ __('Description') }}</flux:label>
                <flux:input type="text" wire:model="description" placeholder="Exterior wash, rinse, and dry." />
                <flux:error name="description" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Sort order') }}</flux:label>
                <flux:input type="number" wire:model="sortOrder" min="0" />
                <flux:error name="sortOrder" />
            </flux:field>

            <div class="flex items-end pb-2">
                <flux:checkbox wire:model="isActive" :label="__('Active (visible to customers)')" />
            </div>
        </div>

        <div class="flex items-center gap-2">
            <flux:button type="submit" variant="primary">
                {{ $editingServiceId ? __('Save changes') : __('Create service') }}
            </flux:button>
            @if ($editingServiceId)
                <flux:button type="button" variant="ghost" wire:click="cancelServiceEdit">
                    {{ __('Cancel') }}
                </flux:button>
            @endif
        </div>
    </form>

    {{-- Service list --}}
    <div class="space-y-4">
        @forelse ($this->services as $service)
            <div
                wire:key="service-{{ $service->id }}"
                class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900"
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="lg">{{ $service->name }}</flux:heading>
                            <flux:badge :color="$service->is_active ? 'emerald' : 'zinc'" size="sm">
                                {{ $service->is_active ? __('Active') : __('Inactive') }}
                            </flux:badge>
                            <flux:text class="text-xs">/book/{{ $service->slug }}</flux:text>
                        </div>
                        @if ($service->description)
                            <flux:text class="text-sm">{{ $service->description }}</flux:text>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button size="sm" variant="ghost" wire:click="toggleServiceActive({{ $service->id }})">
                            {{ $service->is_active ? __('Deactivate') : __('Activate') }}
                        </flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="startEditService({{ $service->id }})">
                            {{ __('Edit') }}
                        </flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="startAddOption({{ $service->id }})">
                            {{ __('Add price') }}
                        </flux:button>
                        <flux:button
                            size="sm"
                            variant="danger"
                            wire:click="deleteService({{ $service->id }})"
                            wire:confirm="Delete this service?"
                        >
                            {{ __('Delete') }}
                        </flux:button>
                    </div>
                </div>

                @if ($service->options->isEmpty())
                    <flux:text class="text-sm">{{ __('No pricing options yet.') }}</flux:text>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                                <tr>
                                    <th class="py-2 pr-4 font-medium">{{ __('Vehicle') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Price') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Duration') }}</th>
                                    <th class="py-2 text-right font-medium">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach ($service->options as $option)
                                    <tr wire:key="option-{{ $option->id }}">
                                        <td class="py-2 pr-4 font-medium text-zinc-900 dark:text-zinc-100">
                                            {{ $option->vehicle_type->label() }}
                                        </td>
                                        <td class="py-2 pr-4">{{ $this->formatRm($option->price_sen) }}</td>
                                        <td class="py-2 pr-4">{{ $option->duration_minutes }} {{ __('min') }}</td>
                                        <td class="py-2 text-right">
                                            <div class="inline-flex items-center gap-1">
                                                <flux:button size="xs" variant="ghost" wire:click="startEditOption({{ $option->id }})">
                                                    {{ __('Edit') }}
                                                </flux:button>
                                                <flux:button
                                                    size="xs"
                                                    variant="danger"
                                                    wire:click="deleteOption({{ $option->id }})"
                                                    wire:confirm="Delete this pricing option?"
                                                >
                                                    {{ __('Delete') }}
                                                </flux:button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($optionServiceId === $service->id)
                    <form wire:submit="saveOption" class="space-y-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-950">
                        <flux:heading size="sm">
                            {{ $editingOptionId ? __('Edit pricing option') : __('Add pricing option') }}
                        </flux:heading>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <flux:field>
                                <flux:label>{{ __('Vehicle type') }}</flux:label>
                                <select
                                    wire:model="optionVehicleType"
                                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                                >
                                    @foreach ($this->vehicleTypes as $vehicleType)
                                        <option value="{{ $vehicleType->value }}">{{ $vehicleType->label() }}</option>
                                    @endforeach
                                </select>
                                <flux:error name="optionVehicleType" />
                            </flux:field>

                            <flux:field>
                                <flux:label>{{ __('Price (RM)') }}</flux:label>
                                <flux:input type="text" wire:model="optionPriceRm" placeholder="35.00" />
                                <flux:error name="optionPriceRm" />
                            </flux:field>

                            <flux:field>
                                <flux:label>{{ __('Duration (minutes)') }}</flux:label>
                                <flux:input type="number" wire:model="optionDurationMinutes" step="30" min="30" max="480" />
                                <flux:error name="optionDurationMinutes" />
                            </flux:field>
                        </div>

                        <div class="flex items-center gap-2">
                            <flux:button type="submit" size="sm" variant="primary">
                                {{ $editingOptionId ? __('Update option') : __('Save option') }}
                            </flux:button>
                            <flux:button type="button" size="sm" variant="ghost" wire:click="cancelOptionEdit">
                                {{ __('Cancel') }}
                            </flux:button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text>{{ __('No services yet. Add your first service above.') }}</flux:text>
            </div>
        @endforelse
    </div>
</div>
