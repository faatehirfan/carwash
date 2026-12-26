<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('vehicle_type');
            $table->unsignedInteger('price_sen');
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamps();

            $table->unique(['service_id', 'vehicle_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_options');
    }
};
