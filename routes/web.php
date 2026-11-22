<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('app', [
        'initialShareCode' => null,
        'portfolioUrl' => config('packetflow.portfolio_url', 'https://mukrim.my.id'),
    ]);
});

Route::get('/play/{shareCode}', function (string $shareCode) {
    return view('app', [
        'initialShareCode' => strtoupper(trim($shareCode)),
        'portfolioUrl' => config('packetflow.portfolio_url', 'https://mukrim.my.id'),
    ]);
})->where('shareCode', '[A-Za-z0-9\-]{4,16}');
