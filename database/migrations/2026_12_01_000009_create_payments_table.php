<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id('payment_id');
            $table->foreignId('appointment_id')->unique()->constrained('appointments', 'appointment_id')->onDelete('restrict');
            $table->decimal('amount', 10, 2);
            $table->enum('payment_method', ['cash', 'card', 'qr']);
            $table->enum('payment_status', ['pending', 'paid', 'refunded'])->default('paid');
            $table->dateTime('payment_date')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users', 'user_id')->onDelete('restrict');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
