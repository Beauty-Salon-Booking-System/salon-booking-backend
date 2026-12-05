<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('appointment_status_history', function (Blueprint $table) {
            $table->id('history_id');
            $table->foreignId('appointment_id')->constrained('appointments', 'appointment_id')->onDelete('cascade');
            $table->enum('old_status', ['pending', 'confirmed', 'checked_in', 'in_service', 'completed', 'cancelled', 'no_show'])->nullable();
            $table->enum('new_status', ['pending', 'confirmed', 'checked_in', 'in_service', 'completed', 'cancelled', 'no_show']);
            $table->foreignId('changed_by')->constrained('users', 'user_id')->onDelete('restrict');
            $table->text('reason')->nullable();
            $table->timestamp('changed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_status_history');
    }
};
