<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * De plek van het afleveradres op de kaart van de koerier. De coördinaten worden de eerste keer dat een koerier
     * de kaart opent opgezocht (PDOK) en hier bewaard. geocoded_at is het moment van het zoeken, ook als er niets
     * gevonden is, zodat een onbekend adres niet bij elke kaart opnieuw wordt gezocht.
     */
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->decimal('latitude', 9, 6)->nullable()->after('delivery_city');
            $table->decimal('longitude', 9, 6)->nullable()->after('latitude');
            $table->timestamp('geocoded_at')->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'geocoded_at']);
        });
    }
};
