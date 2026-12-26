<?php

namespace App\Enums;

enum VehicleType: string
{
    case Sedan = 'sedan';
    case Suv = 'suv';
    case Mpv = 'mpv';

    public function label(): string
    {
        return match ($this) {
            self::Sedan => 'Sedan',
            self::Suv => 'SUV',
            self::Mpv => 'MPV',
        };
    }
}
