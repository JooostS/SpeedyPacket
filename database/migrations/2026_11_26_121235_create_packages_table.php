<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            // wordt direct na het aanmaken gevuld met "SP-" en het id; tot die tijd leeg (unique laat meerdere lege toe)
            $table->string('package_number', 10)->nullable()->unique();
            // onraadbare token in de QR-code (BR-01)
            $table->char('qr_token', 32)->unique();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->string('recipient_name', 100);
            $table->string('recipient_email');
            $table->string('recipient_phone', 20)->nullable();
            $table->string('delivery_street', 100);
            $table->string('delivery_house_number', 10);
            $table->char('delivery_postcode', 6);
            $table->string('delivery_city', 60);
            // rayon = provincie van het afleveradres (BR-05)
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->date('delivery_date');
            $table->unsignedInteger('weight_g');
            $table->unsignedSmallInteger('length_cm');
            $table->unsignedSmallInteger('width_cm');
            $table->unsignedSmallInteger('height_cm');
            $table->foreignId('price_class_id')->constrained()->restrictOnDelete();
            $table->decimal('price', 8, 2);
            $table->foreignId('status_id')->constrained()->restrictOnDelete();
            $table->foreignId('storage_location_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['sender_id', 'delivery_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
