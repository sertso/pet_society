<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatController;
use App\Http\Controllers\Api\GameStateController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\YardController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/guest', [AuthController::class, 'guest'])->middleware('throttle:10,1');
    Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::post('/auth/google/link', [AuthController::class, 'linkGoogle'])->middleware('throttle:10,1');
        Route::get('/state', [GameStateController::class, 'show']);
        Route::post('/yard/tick', [YardController::class, 'tick']);
        Route::post('/yard/feed', [YardController::class, 'feed']);
        Route::post('/yard/collect', [YardController::class, 'collect']);
        Route::post('/yard/place', [YardController::class, 'place']);
        Route::post('/yard/remove', [YardController::class, 'remove']);
        Route::post('/shop/buy', [ShopController::class, 'buy']);
        Route::patch('/cats/{cat}', [CatController::class, 'update']);
    });
});
