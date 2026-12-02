<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postcode_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('postcode_from');
            $table->unsignedSmallInteger('postcode_to');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('postcode_ranges');
    }
};
