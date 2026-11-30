<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ShipmentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::view('/beveiliging', 'auth.security')->middleware('password.confirm')->name('security.setup');

    Route::middleware(['twofactor', 'role:klant'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/pakketten', [ShipmentController::class, 'index'])->name('shipments.index');
        Route::get('/track-en-trace', [ShipmentController::class, 'lookup'])->middleware('throttle:30,1')->name('shipments.lookup');
        Route::get('/pakketten/nieuw', [ShipmentController::class, 'create'])->name('shipments.create');
        Route::post('/pakketten', [ShipmentController::class, 'store'])->middleware('throttle:15,1')->name('shipments.store');
        Route::get('/pakketten/{shipment}', [ShipmentController::class, 'show'])->name('shipments.show');
        Route::get('/pakketten/{shipment}/label', [ShipmentController::class, 'label'])->name('shipments.label');
    });
});
