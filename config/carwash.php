<?php

return [
    'timezone' => 'Asia/Kuala_Lumpur',
    'unit_minutes' => 30,
    'hold_minutes' => (int) env('CARWASH_HOLD_MINUTES', 15),
    'min_lead_minutes' => 60,
    'max_days_ahead' => 14,
];
