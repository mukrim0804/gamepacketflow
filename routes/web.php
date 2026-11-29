<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('app', [
        'initialShareCode' => null,
        'openResetModal' => false,
        'portfolioUrl' => config('packetflow.portfolio_url', 'https://mukrim.my.id'),
    ]);
});

Route::get('/reset', function () {
    return view('app', [
        'initialShareCode' => null,
        'openResetModal' => true,
        'portfolioUrl' => config('packetflow.portfolio_url', 'https://mukrim.my.id'),
    ]);
});

Route::get('/play/{shareCode}', function (string $shareCode) {
    return view('app', [
        'initialShareCode' => strtoupper(trim($shareCode)),
        'openResetModal' => false,
        'portfolioUrl' => config('packetflow.portfolio_url', 'https://mukrim.my.id'),
    ]);
})->where('shareCode', '[A-Za-z0-9\-]{4,16}');
