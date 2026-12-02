<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Het retourdossier (UC-15 en UC-16): precies één per pakket.
     */
    public function up(): void
    {
        Schema::create('package_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->unique()->constrained();
            $table->foreignId('reported_by_id')->constrained('users');
            // De token in de QR-code op de retourbon; hoort bij precies één retour (BR-01)
            $table->char('qr_token', 32)->unique();
            $table->enum('reason', ['not_wanted', 'damaged', 'other']);
            $table->string('remarks', 255)->nullable();
            // "te bepalen" als het PvE de kostendrager niet bepaalt (UC-16 2a)
            $table->enum('cost_bearer', ['customer', 'to_be_determined']);
            $table->decimal('amount', 8, 2)->nullable();
            $table->date('return_deadline');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_returns');
    }
};
