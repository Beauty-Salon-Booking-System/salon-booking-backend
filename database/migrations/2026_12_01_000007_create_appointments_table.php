<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id('appointment_id');
            $table->foreignId('customer_id')->constrained('customers', 'customer_id')->onDelete('restrict');
            $table->foreignId('stylist_id')->constrained('stylists', 'stylist_id')->onDelete('restrict');
            $table->foreignId('service_id')->constrained('services', 'service_id')->onDelete('restrict');
            $table->foreignId('created_by')->constrained('users', 'user_id')->onDelete('restrict');
            $table->date('appointment_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->enum('status', ['pending', 'confirmed', 'checked_in', 'in_service', 'completed', 'cancelled', 'no_show'])->default('pending');
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['stylist_id', 'appointment_date', 'status'], 'idx_appointments_availability');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
