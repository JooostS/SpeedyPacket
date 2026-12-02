<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Verkeersmeldingen uit een externe bron, voor de koerier (TO 6.2). Een melding is uniek per bron en eigen id.
     */
    public function up(): void
    {
        Schema::create('traffic_reports', function (Blueprint $table) {
            $table->id();
            // leeg als de melding buiten de provinciegrenzen valt, bijvoorbeeld op de Noordzee of net over de grens
            $table->foreignId('province_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->string('external_id', 100);
            $table->enum('type', ['closure', 'jam', 'accident', 'obstruction', 'roadworks', 'other']);
            // de NDW-feed bevat geen wegnummers, andere bronnen mogelijk wel
            $table->string('road', 50)->nullable();
            $table->string('description', 500);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index(['province_id', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traffic_reports');
    }
};
