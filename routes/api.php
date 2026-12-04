<?php

use App\Http\Controllers\Api\BillingController;
use Illuminate\Support\Facades\Route;

Route::post('/facturatie/exports', BillingController::class)
    ->middleware(['auth:sanctum', 'throttle:30,1'])->name('billing.export');

Route::post('/facturatie/exports/bevestigingen', [BillingController::class, 'bevestig'])
    ->middleware(['auth:sanctum', 'throttle:30,1'])->name('billing.confirm');
