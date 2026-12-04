<?php

use App\Http\Middleware\SetAppLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

Route::get('/lang/{locale}', function (Request $request, string $locale) {
    $validLocale = SetAppLocale::persistLocale($request, $locale);
    App::setLocale($validLocale);

    if ($request->expectsJson()) {
        return response()->json([
            'ok' => true,
            'locale' => $validLocale,
        ]);
    }

    $previous = (string) ($request->headers->get('referer') ?: url()->previous());
    $target = url('/');

    if ($previous !== '') {
        $parsed = parse_url($previous);
        $path = $parsed['path'] ?? '/';

        if (! str_starts_with($path, '/lang/')) {
            $queryParams = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $queryParams);
                unset($queryParams['lang']);
            }

            $base = (! empty($parsed['scheme']) && ! empty($parsed['host']))
                ? $parsed['scheme'].'://'.$parsed['host'].(! empty($parsed['port']) ? ':'.$parsed['port'] : '')
                : '';

            $queryString = http_build_query($queryParams);
            $target = $base.$path.($queryString !== '' ? '?'.$queryString : '');
        }
    }

    return redirect()->to($target);
})->whereIn('locale', SetAppLocale::SUPPORTED_LOCALES)->name('lang.switch');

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
