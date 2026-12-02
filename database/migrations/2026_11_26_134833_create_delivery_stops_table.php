<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Een bezorgstop: een pakket in een ronde met de volgorde die de koerier zelf kiest (UC-26).
     */
    public function up(): void
    {
        Schema::create('delivery_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->constrained();
            $table->unsignedSmallInteger('sequence');
            // Wordt gevuld door "Bezorgtijd en koerierlocatie bekijken" (UC-12)
            $table->timestamp('expected_arrival_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['delivery_round_id', 'package_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_stops');
    }
};
