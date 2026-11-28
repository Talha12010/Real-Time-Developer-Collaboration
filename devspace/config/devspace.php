<?php

return [
    'workspace' => [
        'driver' => env('WORKSPACE_DRIVER', 'local'),
        'root' => env('WORKSPACE_ROOT', storage_path('app/workspaces')),
        'quota_mb' => (int) env('WORKSPACE_QUOTA_MB', 2048),
        'cpu' => env('WORKSPACE_CPU', '1'),
        'memory_mb' => (int) env('WORKSPACE_MEMORY_MB', 1024),
        'pids' => (int) env('WORKSPACE_PIDS', 256),
        'idle_timeout' => (int) env('TERMINAL_IDLE_TIMEOUT', 1800),
        'max_terminals' => (int) env('WORKSPACE_MAX_TERMINALS', 4),
        'default_port' => (int) env('WORKSPACE_DEFAULT_PORT', 3000),
        'network' => env('WORKSPACE_NETWORK', 'devspace-workspaces'),
        'volume_prefix' => env('WORKSPACE_VOLUME_PREFIX', 'devspace-ws'),
    ],

    'terminal' => [
        'gateway_url' => env('TERMINAL_GATEWAY_URL', 'ws://localhost:8090'),
        'secret' => env('TERMINAL_GATEWAY_SECRET', env('APP_KEY')),
        'token_ttl' => (int) env('TERMINAL_TOKEN_TTL', 120),
    ],

    'collab' => [
        'url' => env('COLLAB_SERVER_URL', 'ws://localhost:1234'),
        'secret' => env('COLLAB_SHARED_SECRET', env('APP_KEY')),
        'token_ttl' => (int) env('COLLAB_TOKEN_TTL', 300),
    ],

    'internal' => [
        'secret' => env('INTERNAL_API_SECRET', env('COLLAB_SHARED_SECRET', env('APP_KEY'))),
        'tolerance_seconds' => 300,
    ],

    'webrtc' => [
        'stun_url' => env('WEBRTC_STUN_URL', 'stun:stun.l.google.com:19302'),
        'turn_url' => env('WEBRTC_TURN_URL'),
        'turn_username' => env('WEBRTC_TURN_USERNAME'),
        'turn_credential' => env('WEBRTC_TURN_CREDENTIAL'),
    ],

    'runtimes' => [
        'php-8.4' => [
            'label' => 'PHP 8.4 · Laravel',
            'image' => 'devspace/php:8.4',
            'default_port' => 8000,
            'build_command' => 'composer install --no-interaction --no-scripts',
            'dev_command' => 'php -S 0.0.0.0:{port} -t public',
        ],
        'node-22' => [
            'label' => 'Node.js 22 · React',
            'image' => 'devspace/node:22',
            'default_port' => 5173,
            'build_command' => 'npm ci && npm run build',
            'dev_command' => 'npm run dev -- --host 0.0.0.0 --port {port}',
        ],
        'python-3.12' => [
            'label' => 'Python 3.12',
            'image' => 'devspace/python:3.12',
            'default_port' => 8000,
            'build_command' => 'pip install -r requirements.txt',
            'dev_command' => 'python -m http.server {port}',
        ],
        'java-21' => [
            'label' => 'Java 21',
            'image' => 'devspace/java:21',
            'default_port' => 8080,
            'build_command' => 'mvn -q package',
            'dev_command' => 'java -jar target/app.jar --server.port={port}',
        ],
        'dotnet-8' => [
            'label' => '.NET 8 · C#',
            'image' => 'devspace/dotnet:8',
            'default_port' => 5000,
            'build_command' => 'dotnet build',
            'dev_command' => 'dotnet run --urls http://0.0.0.0:{port}',
        ],
        'static' => [
            'label' => 'HTML / CSS / JavaScript',
            'image' => 'devspace/static:latest',
            'default_port' => 3000,
            'build_command' => 'npm install && npm run build',
            'dev_command' => 'npx serve -l {port} .',
        ],
    ],

    'languages' => [
        'php' => ['label' => 'PHP / Laravel', 'runtime' => 'php-8.4'],
        'javascript' => ['label' => 'JavaScript / React', 'runtime' => 'node-22'],
        'typescript' => ['label' => 'TypeScript / React', 'runtime' => 'node-22'],
        'python' => ['label' => 'Python', 'runtime' => 'python-3.12'],
        'java' => ['label' => 'Java', 'runtime' => 'java-21'],
        'csharp' => ['label' => 'C# / .NET', 'runtime' => 'dotnet-8'],
        'html' => ['label' => 'HTML / CSS / JS', 'runtime' => 'static'],
    ],
];
