<?php

return [
    'default' => env('CACHE_STORE', 'database'),

    // Panel en la laptop contra la base en Azure (ADR-032): las consultas que solo usa el panel se guardan
    // en un almacén local (p. ej. "file") para no viajar a la nube en cada página. Vacío = el predeterminado.
    'panel_store' => env('CACHE_PANEL_STORE'),

    'stores' => [
        'array' => [
            'driver' => 'array',
            'serialize' => false,
        ],
        'database' => [
            'driver' => 'database',
            'connection' => env('DB_CACHE_CONNECTION'),
            'table' => env('DB_CACHE_TABLE', 'cache'),
            'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),
            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
        ],
        'file' => [
            'driver' => 'file',
            'path' => storage_path('framework/cache/data'),
            'lock_path' => storage_path('framework/cache/data'),
        ],
        // In memory, shared by several servers: CACHE_STORE=redis (SPEC-14).
        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_CACHE_CONNECTION', 'cache'),
            'lock_connection' => env('REDIS_CACHE_LOCK_CONNECTION', 'default'),
        ],
    ],

    'prefix' => env('CACHE_PREFIX', str_replace(' ', '_', env('APP_NAME', 'laravel')).'_cache_'),
];
