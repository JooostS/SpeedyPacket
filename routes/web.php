<?php

use App\Http\Controllers\Admin\PriceClassController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\CourierMapController;
use App\Http\Controllers\DcPackageController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryRoundController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PackageReturnController;
use App\Http\Controllers\RecipientPackageController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\StartController;
use App\Http\Controllers\TrafficController;
use App\Models\DeliveryStop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;

// Parameters in de URL zijn altijd getallen; iets anders geeft een 404
foreach (['package', 'stop', 'user', 'priceClass'] as $parameter) {
    Route::pattern($parameter, '[0-9]+');
}

Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->group(function () {
    Route::view('/inloggen', 'auth.login')->name('login');
    Route::post('/inloggen', [LoginController::class, 'store'])->name('login.store');

    Route::view('/registreren', 'auth.register')->name('register');
    Route::post('/registreren', [RegisterController::class, 'store'])->name('register.store');
});

Route::get('/start', StartController::class)->middleware(['auth', 'two_factor'])->name('start');

// Verzender (S-04, S-05, S-06)
Route::middleware(['auth', 'two_factor', 'role:sender'])->group(function () {
    Route::get('/pakketten', [PackageController::class, 'index'])->name('packages.index');
    Route::get('/pakketten/aanmelden', [PackageController::class, 'create'])->name('packages.create');
    Route::post('/pakketten', [PackageController::class, 'store'])->name('packages.store');
    Route::get('/pakketten/{package}', [PackageController::class, 'show'])->name('packages.show');
    Route::post('/pakketten/{package}/status', [PackageController::class, 'updateStatus'])->name('packages.status');
    Route::get('/labels', [PackageController::class, 'labels'])->name('packages.labels');
});

// Scannen (S-11): het DC voor de verwerking, de koerier voor het ophalen bij de verzender (UC-29)
Route::middleware(['auth', 'two_factor', 'role:dc_employee,dc_coordinator,courier'])->group(function () {
    Route::get('/scan', [ScanController::class, 'index'])->name('scan');
    Route::post('/scan', [ScanController::class, 'scan'])->name('scan.store');
});

// DC-medewerker en DC-coördinator (S-12 t/m S-14); de beheerder mag overal bij
Route::middleware(['auth', 'two_factor', 'role:dc_employee,dc_coordinator'])->group(function () {
    Route::get('/handmatig', [ScanController::class, 'manual'])->name('manual');
    Route::post('/handmatig', [ScanController::class, 'storeManual'])->name('manual.store');
    Route::get('/dc/pakketten', [DcPackageController::class, 'index'])->name('dc.packages.index');
    Route::get('/dc/pakketten/{package}', [DcPackageController::class, 'show'])->name('dc.packages.show');
});

// Bewerken is alleen voor de DC-coördinator
Route::middleware(['auth', 'two_factor', 'role:dc_coordinator'])->group(function () {
    Route::get('/dc/pakketten/{package}/bewerken', [DcPackageController::class, 'edit'])->name('dc.packages.edit');
    Route::put('/dc/pakketten/{package}', [DcPackageController::class, 'update'])->name('dc.packages.update');
});

// Ontvanger (S-07): zijn eigen pakketten volgen
Route::middleware(['auth', 'two_factor', 'role:recipient'])->group(function () {
    Route::get('/mijn-pakketten', [RecipientPackageController::class, 'index'])->name('my-packages.index');
    Route::post('/mijn-pakketten/code', [RecipientPackageController::class, 'trackingCode'])->name('my-packages.code');
    Route::get('/mijn-pakketten/{package}', [RecipientPackageController::class, 'show'])->name('my-packages.show');
    Route::get('/mijn-pakketten/{package}/wijzigen', [RecipientPackageController::class, 'edit'])->name('my-packages.edit');
    Route::put('/mijn-pakketten/{package}', [RecipientPackageController::class, 'update'])->name('my-packages.update');
    Route::get('/mijn-pakketten/{package}/retour', [PackageReturnController::class, 'create'])->name('my-packages.return');
    Route::post('/mijn-pakketten/{package}/retour', [PackageReturnController::class, 'store'])->name('my-packages.return.store');
    Route::get('/mijn-pakketten/{package}/retourbon', [PackageReturnController::class, 'show'])->name('my-packages.return-slip');
});

// Een koerier ziet alleen zijn eigen stops; een stop van een ander geeft een 404 (TO 2.2)
Route::bind('stop', fn (string $id) => DeliveryStop::query()
    ->whereHas('round', fn (Builder $round) => $round->where('courier_id', auth()->id()))
    ->findOrFail($id));

// Koerier (S-15 t/m S-19), alleen mobiel
Route::middleware(['auth', 'two_factor', 'role:courier'])->prefix('koerier')->name('courier.')->group(function () {
    Route::get('/', [DeliveryRoundController::class, 'index'])->name('index');
    Route::get('/kaart', CourierMapController::class)->name('map');
    Route::get('/volgorde', [DeliveryRoundController::class, 'order'])->name('order');
    Route::put('/volgorde', [DeliveryRoundController::class, 'updateOrder'])->name('order.update');
    Route::post('/locatie', [DeliveryRoundController::class, 'updateLocation'])->name('location');
    Route::post('/afronden', [DeliveryRoundController::class, 'finish'])->name('finish');
    Route::post('/hervatten', [DeliveryRoundController::class, 'resume'])->name('resume');

    Route::get('/stops/{stop}', [DeliveryRoundController::class, 'show'])->name('stops.show');
    Route::get('/stops/{stop}/afleveren', [DeliveryController::class, 'create'])->name('deliver');
    Route::post('/stops/{stop}/afleveren', [DeliveryController::class, 'store'])->name('deliver.store');
    Route::get('/stops/{stop}/niet-thuis', [DeliveryController::class, 'notHome'])->name('not-home');
    Route::post('/stops/{stop}/niet-thuis', [DeliveryController::class, 'storeNotHome'])->name('not-home.store');
});

// Beheer (S-21): alleen de beheerder
Route::middleware(['auth', 'two_factor', 'role:admin'])->prefix('beheer')->name('admin.')->group(function () {
    Route::get('/gebruikers', [UserController::class, 'index'])->name('users.index');
    Route::get('/gebruikers/nieuw', [UserController::class, 'create'])->name('users.create');
    Route::post('/gebruikers', [UserController::class, 'store'])->name('users.store');
    Route::get('/gebruikers/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/gebruikers/{user}/bewerken', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/gebruikers/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/gebruikers/{user}/2fa-reset', [UserController::class, 'resetTwoFactor'])->name('users.two-factor-reset');
    Route::get('/gebruikers/{user}/deactiveren', [UserController::class, 'confirmDeactivate'])->name('users.deactivate');
    Route::post('/gebruikers/{user}/deactiveren', [UserController::class, 'deactivate'])->name('users.deactivate.store');

    Route::get('/prijsklassen', [PriceClassController::class, 'index'])->name('price-classes.index');
    Route::get('/prijsklassen/nieuw', [PriceClassController::class, 'create'])->name('price-classes.create');
    Route::post('/prijsklassen', [PriceClassController::class, 'store'])->name('price-classes.store');
    Route::get('/prijsklassen/{priceClass}/bewerken', [PriceClassController::class, 'edit'])->name('price-classes.edit');
    Route::put('/prijsklassen/{priceClass}', [PriceClassController::class, 'update'])->name('price-classes.update');
    Route::delete('/prijsklassen/{priceClass}', [PriceClassController::class, 'destroy'])->name('price-classes.destroy');
});

// Verkeersinfo voor de koerier (S-17): een eigen tabblad, dus buiten de koerier.-routes
Route::get('/koerier/verkeer', [TrafficController::class, 'index'])->middleware(['auth', 'two_factor', 'role:courier'])->name('traffic');

Route::middleware('auth')->group(function () {
    Route::get('/2fa', [TwoFactorController::class, 'show'])->name('two-factor');
    // 5 pogingen per minuut, anders is een code van 6 cijfers te raden
    Route::post('/2fa', [TwoFactorController::class, 'store'])->middleware('throttle:5,1')->name('two-factor.store');

    Route::post('/uitloggen', [LoginController::class, 'destroy'])->name('logout');

    // Het tijdelijke wachtwoord uit de uitnodiging vervangen (UC-35); pas bereikbaar na de 2FA
    Route::middleware('two_factor')->group(function () {
        Route::get('/wachtwoord-wijzigen', [PasswordController::class, 'edit'])->name('password.change');
        Route::put('/wachtwoord-wijzigen', [PasswordController::class, 'update'])->name('password.update');
    });
});
