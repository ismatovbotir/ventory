<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

/*
| JSON API for the mobile app (React Native). Versioned: breaking changes go
| to /api/v2 while /api/v1 keeps working for app versions already installed.
| Send "Accept: application/json" and "Accept-Language: uz|ru|en|kk|tg".
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('logout');

        // System directories, readable by every signed-in user.
        Route::get('/directories/{type}', [DirectoryController::class, 'index'])->name('directories.index');

        // Tenant endpoints go here: only for approved companies.
        Route::middleware('approved')->group(function () {
            //
        });
    });
});

// Telegram calls this; checked by its secret header. Register it with: php artisan telegram:webhook
Route::post('/telegram/webhook', [TelegramController::class, 'webhook'])->name('telegram.webhook');
