<?php

use App\Http\Controllers\Api\AdController;
use App\Http\Controllers\Api\AlbumController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatController;
use App\Http\Controllers\Api\CraftingController;
use App\Http\Controllers\Api\GameStateController;
use App\Http\Controllers\Api\GiftController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\YardController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/guest', [AuthController::class, 'guest'])->middleware('throttle:guest-signup');
    Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:google-signin');

    // AdMob server-side verification of rewarded ads (signed by Google; no player token).
    Route::get('/ads/callback', [AdController::class, 'callback'])->middleware('throttle:ads-callback');

    Route::middleware(['auth:sanctum', 'throttle:account'])->group(function () {
        Route::post('/auth/google/link', [AuthController::class, 'linkGoogle']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        // Play policy: players can delete their account and all game data from inside the app.
        Route::delete('/account', [AuthController::class, 'deleteAccount']);
    });

    Route::middleware(['auth:sanctum', 'throttle:game'])->group(function () {
        Route::get('/state', [GameStateController::class, 'show']);
        Route::post('/yard/tick', [YardController::class, 'tick']);
        Route::post('/yard/feed', [YardController::class, 'feed']);
        Route::post('/yard/collect', [YardController::class, 'collect']);
        Route::post('/yard/place', [YardController::class, 'place']);
        Route::post('/yard/remove', [YardController::class, 'remove']);
        Route::post('/yard/expand', [YardController::class, 'expand']);
        Route::post('/shop/buy', [ShopController::class, 'buy']);
        Route::patch('/cats/{cat}', [CatController::class, 'update']);
        Route::post('/cats/{cat}/release', [CatController::class, 'release']);
        Route::post('/cats/{cat}/pet', [CatController::class, 'pet']);
        Route::post('/gifts/claim', [GiftController::class, 'claim']);
        Route::get('/album', [AlbumController::class, 'show']);
        Route::get('/blueprints', [CraftingController::class, 'index']);
        Route::post('/blueprints/{item}/start', [CraftingController::class, 'choose']);
        Route::post('/minigames/start', [CraftingController::class, 'start']);
        Route::post('/minigames/result', [CraftingController::class, 'result']);
        Route::post('/ads/start', [AdController::class, 'start']);
        Route::get('/ads/{id}', [AdController::class, 'show']);
        Route::post('/ads/{id}/complete', [AdController::class, 'fakeComplete']);
    });
});
