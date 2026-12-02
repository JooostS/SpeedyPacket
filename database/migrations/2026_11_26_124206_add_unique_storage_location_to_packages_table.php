<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Een opslagplek bevat één pakket tegelijk (TO: storage_location_id is uniek).
     */
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->unique('storage_location_id');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropUnique(['storage_location_id']);
        });
    }
};
