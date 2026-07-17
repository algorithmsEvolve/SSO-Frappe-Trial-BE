<?php

use App\Http\Controllers\IarpiAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'sso-frappe-react-backend',
        'status' => 'ok',
    ]);
});

Route::middleware(['web'])->group(function () {
    Route::prefix('auth/iarpi')->group(function () {
        Route::get('/redirect', [IarpiAuthController::class, 'redirect']);
        Route::get('/callback', [IarpiAuthController::class, 'callback']);
    });

    Route::prefix('api/auth')->group(function () {
        Route::get('/me', [IarpiAuthController::class, 'me']);
        Route::get('/logout', [IarpiAuthController::class, 'logout']);
    });
});
