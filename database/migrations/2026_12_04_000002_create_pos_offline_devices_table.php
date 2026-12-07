<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_offline_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->uuid('terminal_id');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['cash_register_id', 'terminal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_offline_devices');
    }
};
