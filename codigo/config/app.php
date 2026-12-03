<?php

return [
    'name' => env('APP_NAME', 'Laravel'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    /*
    | "completo": todo el sistema (servidor de la municipalidad y desarrollo).
    | "portal": solo las rutas públicas del ciudadano; es lo que se despliega en la nube,
    | sin inicio de sesión ni panel del personal (ADR-032).
    */
    'modo' => env('APP_MODO', 'completo') === 'portal' ? 'portal' : 'completo',    'timezone' => 'America/Lima',
    'locale' => env('APP_LOCALE', 'es'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),
    'faker_locale' => env('APP_FAKER_LOCALE', 'es_PE'),
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => [
        ...array_filter(explode(',', (string) env('APP_PREVIOUS_KEYS', ''))),
    ],
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],
];
