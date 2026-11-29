<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>PacketFlow — Circuit Routing Puzzle &amp; Anti-Cheat Verifier</title>
    <meta name="description" content="Puzzle routing paket data 60fps berbasis Laravel + Vue 3 dengan verifikasi anti-cheat deterministik di server, Daily Challenge, Level Builder, dan Watch Replay.">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500,600,700" rel="stylesheet" />
    @php
        $packetFlowConfig = [
            'initialShareCode' => $initialShareCode ?? null,
            'openResetModal' => (bool) ($openResetModal ?? false),
            'portfolioUrl' => $portfolioUrl ?? 'https://mukrim.my.id',
            'appUrl' => url('/'),
        ];
    @endphp
    <script>
        window.__PACKETFLOW_CONFIG__ = @json($packetFlowConfig);
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased selection:bg-orange-500/25 selection:text-orange-900 dark:selection:text-orange-200">
    <div id="app"></div>
</body>
</html>
