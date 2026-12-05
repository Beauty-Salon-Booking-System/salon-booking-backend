<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('stylist_services', function (Blueprint $table) {
            $table->id('stylist_service_id');
            $table->foreignId('stylist_id')->constrained('stylists', 'stylist_id')->onDelete('cascade');
            $table->foreignId('service_id')->constrained('services', 'service_id')->onDelete('cascade');
            $table->unique(['stylist_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stylist_services');
    }
};
