<?php

use App\Http\Controllers\Api\LevelController;
use Illuminate\Support\Facades\Route;

Route::prefix('levels')->group(function (): void {
    Route::get('/', [LevelController::class, 'index']);
    Route::get('/daily', [LevelController::class, 'daily']);
    Route::get('/{shareCode}', [LevelController::class, 'show']);

    Route::post('/{shareCode}/start', [LevelController::class, 'start'])
        ->middleware('throttle:60,1');

    Route::post('/{shareCode}/submit', [LevelController::class, 'submit'])
        ->middleware('throttle:20,1');

    Route::post('/{shareCode}/hint', [LevelController::class, 'hint'])
        ->middleware('throttle:30,1');

    Route::post('/', [LevelController::class, 'store'])
        ->middleware('throttle:10,1');
});

Route::get('/runs/{id}/replay', [LevelController::class, 'replay'])
    ->whereNumber('id');
