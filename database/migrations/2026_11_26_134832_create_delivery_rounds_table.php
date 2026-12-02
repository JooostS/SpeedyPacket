<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Een bezorgronde: één per koerier per dag, met de laatst gedeelde locatie (TO 4.2, UC-33).
     */
    public function up(): void
    {
        Schema::create('delivery_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained('users');
            $table->date('round_date');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            // Alleen de laatste positie, en alleen tijdens de ronde (BR-11)
            $table->decimal('last_latitude', 9, 6)->nullable();
            $table->decimal('last_longitude', 9, 6)->nullable();
            $table->timestamp('location_at')->nullable();
            $table->timestamps();

            $table->unique(['courier_id', 'round_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_rounds');
    }
};
