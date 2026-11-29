<?php

return [
    'portfolio_url' => env('PACKETFLOW_PORTFOLIO_URL', 'https://mukrim.my.id'),
    'reset_password' => env('PACKETFLOW_RESET_PASSWORD', ''),
    'run_token_ttl_seconds' => (int) env('PACKETFLOW_RUN_TOKEN_TTL', 7200),
    'min_grid_size' => 5,
    'max_grid_size' => 8,
    'allowed_colors' => [
        'cyan',
        'amber',
        'rose',
        'emerald',
        'violet',
        'orange',
        'sky',
        'pink',
    ],
];
