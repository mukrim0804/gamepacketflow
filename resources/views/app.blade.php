@php
    $activeLocale = app()->getLocale() === 'en' ? 'en' : 'id';
    $pageTitle = $activeLocale === 'en'
        ? 'PacketFlow — Circuit Routing Puzzle & Anti-Cheat Verifier'
        : 'PacketFlow — Puzzle Routing Sirkuit & Verifikator Anti-Cheat';
    $pageDescription = $activeLocale === 'en'
        ? '60fps data packet routing puzzle powered by Laravel + Vue 3 with deterministic server-side anti-cheat verification, Daily Challenge, Level Builder, and Watch Replay.'
        : 'Puzzle routing paket data 60fps berbasis Laravel + Vue 3 dengan verifikasi anti-cheat deterministik di server, Daily Challenge, Level Builder, dan Watch Replay.';
    $packetFlowConfig = [
        'initialShareCode' => $initialShareCode ?? null,
        'openResetModal' => (bool) ($openResetModal ?? false),
        'portfolioUrl' => $portfolioUrl ?? 'https://mukrim.my.id',
        'appUrl' => url('/'),
        'locale' => $activeLocale,
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $activeLocale }}" data-locale="{{ $activeLocale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500,600,700" rel="stylesheet" />
    <script>
        window.__PACKETFLOW_LOCALE__ = @json($activeLocale);
        window.__PACKETFLOW_CONFIG__ = @json($packetFlowConfig);
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="antialiased selection:bg-orange-500/25 selection:text-orange-900 dark:selection:text-orange-200">
    <div id="app" data-locale="{{ $activeLocale }}"></div>
</body>
</html>
