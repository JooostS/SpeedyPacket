<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_status_id')->constrained('statuses')->restrictOnDelete();
            $table->foreignId('to_status_id')->constrained('statuses')->restrictOnDelete();
            // null = het systeem of de facturatie-API voert de overgang uit (geen gebruikersrol)
            $table->foreignId('role_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('type', ['normal', 'correction'])->default('normal');
            $table->timestamps();

            $table->unique(['from_status_id', 'to_status_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_transitions');
    }
};
