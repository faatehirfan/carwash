<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bay_id')->constrained()->restrictOnDelete();
            $table->timestamp('unit_starts_at');

            $table->unique(['bay_id', 'unit_starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_units');
    }
};
