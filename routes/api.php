<?php

use App\Http\Controllers\Api\BillingController;
use Illuminate\Support\Facades\Route;

// Facturatie-API (TO 6.1): Bearer-token, maximaal 60 aanvragen per minuut. De limiet staat vóór het token,
// zodat ook een poging om een token te raden geteld wordt.
Route::middleware(['throttle:60,1', 'api_client'])->prefix('v1/facturatie')->name('billing.')->group(function () {
    Route::get('/pakketten', [BillingController::class, 'index'])->name('index');
    Route::post('/pakketten/{packageNumber}/uitgelezen', [BillingController::class, 'read'])->where('packageNumber', 'SP-\d{6,7}')->name('read');
    Route::post('/pakketten/{packageNumber}/betaald', [BillingController::class, 'paid'])->where('packageNumber', 'SP-\d{6,7}')->name('paid');
});
