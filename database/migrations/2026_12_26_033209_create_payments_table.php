<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('order_number', 30)->unique();
            $table->string('payment_intent_id')->nullable();
            $table->string('transaction_id')->nullable()->unique();
            $table->string('exchange_reference_number')->nullable();
            $table->unsignedInteger('amount_sen');
            $table->string('status');
            $table->unsignedTinyInteger('gateway_status')->nullable();
            $table->text('checkout_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
