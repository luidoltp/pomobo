<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\E2eSupportController;
use Illuminate\Support\Facades\Route;

if (app()->environment('testing')) {
    Route::post('_e2e/reset', [E2eSupportController::class, 'reset']);
    Route::post('_e2e/demo', [E2eSupportController::class, 'demo']);
    Route::post('_e2e/run-recurring', [E2eSupportController::class, 'runRecurring']);
}

Route::prefix('v1')->middleware(['api.token', 'throttle:api-token'])->group(function (): void {
    Route::get('accounts', [AccountController::class, 'index']);
    Route::get('accounts/{account}', [AccountController::class, 'show']);
    Route::get('accounts/{account}/balance', [AccountController::class, 'balance']);
    Route::get('accounts/{account}/transactions', [TransactionController::class, 'index']);
    Route::post('accounts/{account}/transactions', [TransactionController::class, 'store']);
});
