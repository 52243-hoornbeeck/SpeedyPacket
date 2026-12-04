<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Courier\RouteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Depot\SortingController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\ShipmentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::view('/beveiliging', 'auth.security')->middleware('password.confirm')->name('security.setup');

    Route::middleware('twofactor')->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::middleware('role:koerier')->group(function (): void {
            Route::get('/koerier/route', [RouteController::class, 'index'])->name('courier.route');
            Route::post('/koerier/route/vernieuwen', [RouteController::class, 'refresh'])->middleware('throttle:6,1')->name('courier.route.refresh');
        });
        Route::middleware('role:klant,distributie,koerier')->group(function (): void {
            Route::get('/pakketten', [ShipmentController::class, 'index'])->name('shipments.index');
            Route::get('/track-en-trace', [ShipmentController::class, 'lookup'])->middleware('throttle:30,1')->name('shipments.lookup');
            Route::get('/scan', [ScanController::class, 'index'])->name('scans.index');
            Route::post('/scan/kiezen', [ScanController::class, 'selectShipment'])->middleware('throttle:60,1')->name('scans.select');
            Route::post('/scan', [ScanController::class, 'store'])->middleware('throttle:60,1')->name('scans.store');
            Route::middleware('role:klant,distributie')->group(function (): void {
                Route::get('/pakketten/nieuw', [ShipmentController::class, 'create'])->name('shipments.create');
                Route::post('/pakketten', [ShipmentController::class, 'store'])->middleware('throttle:15,1')->name('shipments.store');
            });
            Route::get('/pakketten/{shipment}', [ShipmentController::class, 'show'])->name('shipments.show');
            Route::get('/pakketten/{shipment}/label', [ShipmentController::class, 'label'])->name('shipments.label');
            Route::get('/pakketten/{shipment}/retourbon', [ShipmentController::class, 'returnLabel'])->name('shipments.return');
        });
        Route::middleware('role:distributie')->group(function (): void {
            Route::get('/sorteren', SortingController::class)->name('depot.sorting');
            Route::get('/pakketten/{shipment}/bewerken', [ShipmentController::class, 'edit'])->name('shipments.edit');
            Route::put('/pakketten/{shipment}', [ShipmentController::class, 'update'])->name('shipments.update');
            Route::post('/pakketten/{shipment}/chauffeur', [ShipmentController::class, 'assign'])->name('shipments.assign');
        });
        Route::middleware('role:beheerder')->group(function (): void {
            Route::get('/beheer/gebruikers', [UserController::class, 'index'])->name('admin.users');
            Route::post('/beheer/gebruikers', [UserController::class, 'store'])->name('admin.users.store');
            Route::put('/beheer/gebruikers/{user}', [UserController::class, 'update'])->name('admin.users.update');
        });
    });
});
