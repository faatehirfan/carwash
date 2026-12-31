<?php

use App\Enums\VehicleType;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

afterEach(function (): void {
    Schema::disableForeignKeyConstraints();
    BookingUnit::query()->truncate();
    Booking::query()->truncate();
    ServiceOption::query()->truncate();
    Service::query()->truncate();
    BusinessHour::query()->truncate();
    Bay::query()->truncate();
    Schema::enableForeignKeyConstraints();
});

test('only one of two concurrent processes can reserve the last available bay', function () {
    $startsAt = CarbonImmutable::now('Asia/Kuala_Lumpur')->addDays(2)->setTime(10, 0, 0);

    Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $startsAt->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['is_active' => true]);
    $option = ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 60,
    ]);

    $script = sprintf(
        <<<'PHP'
        require %s;
        $app = require %s;
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        try {
            $booking = $app->make(App\Actions\Booking\CreateReservation::class)->handle([
                'service_option_id' => %d,
                'starts_at' => Carbon\CarbonImmutable::parse(%s, 'Asia/Kuala_Lumpur'),
                'customer_name' => 'Concurrent Tester',
                'customer_email' => 'race@example.com',
                'customer_phone' => '012-3456789',
                'plate_number' => 'RACE 123',
            ]);
            echo 'RESERVED:' . $booking->id;
        } catch (App\Exceptions\SlotUnavailableException) {
            echo 'UNAVAILABLE';
        }
        PHP,
        var_export(base_path('vendor/autoload.php'), true),
        var_export(base_path('bootstrap/app.php'), true),
        $option->id,
        var_export($startsAt->toDateTimeString(), true),
    );

    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => config('database.default'),
        'DB_HOST' => config('database.connections.mysql.host'),
        'DB_PORT' => (string) config('database.connections.mysql.port'),
        'DB_DATABASE' => config('database.connections.mysql.database'),
        'DB_USERNAME' => config('database.connections.mysql.username'),
        'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
    ];

    $processA = new Process([PHP_BINARY, '-r', $script], base_path(), $env);
    $processB = new Process([PHP_BINARY, '-r', $script], base_path(), $env);

    $processA->start();
    $processB->start();

    $processA->wait();
    $processB->wait();

    $outputs = [trim($processA->getOutput()), trim($processB->getOutput())];

    expect($processA->isSuccessful())->toBeTrue($processA->getErrorOutput())
        ->and($processB->isSuccessful())->toBeTrue($processB->getErrorOutput());

    $reservedCount = count(array_filter($outputs, fn (string $out): bool => str_starts_with($out, 'RESERVED:')));
    $unavailableCount = count(array_filter($outputs, fn (string $out): bool => $out === 'UNAVAILABLE'));

    expect($reservedCount)->toBe(1)
        ->and($unavailableCount)->toBe(1)
        ->and(Booking::query()->count())->toBe(1)
        ->and(BookingUnit::query()->count())->toBe(2);
});
