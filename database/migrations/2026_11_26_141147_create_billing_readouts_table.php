<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * De uitlezing van een pakket door het facturatiesysteem (UC-40). De unieke sleutel op package_id
     * maakt een tweede uitlezing technisch onmogelijk, ook als twee aanvragen tegelijk binnenkomen (BR-02).
     */
    public function up(): void
    {
        Schema::create('billing_readouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->unique()->constrained();
            $table->foreignId('api_client_id')->constrained();
            $table->timestamp('read_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_readouts');
    }
};
