<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->unsignedInteger('max_weight_g')->unique();
            $table->unsignedSmallInteger('max_dimension_cm');
            $table->decimal('price', 8, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_classes');
    }
};
