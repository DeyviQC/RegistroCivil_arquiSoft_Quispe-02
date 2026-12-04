<?php

namespace App\Support;

use Illuminate\Database\LostConnectionDetector;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sprint 3 — the laptop panel keeps a persistent TLS connection to MySQL in Azure (ADR-032).
 * When Azure or the network drops it, Windows reports the reset in the system language
 * (WSAECONNRESET / WSAECONNABORTED). Laravel only knows the English texts, so it raised a 500
 * instead of reconnecting once. Connection timeouts are NOT added: retrying them only doubles the wait.
 */
class DetectorConexionPerdida extends LostConnectionDetector
{
    private const MENSAJES_WINDOWS = [
        'forzado la interrupción de una conexión existente',
        'anulado una conexión establecida',
        'An existing connection was forcibly closed by the remote host',
        'An established connection was aborted by the software in your host machine',
    ];

    public function causedByLostConnection(Throwable $e): bool
    {
        return parent::causedByLostConnection($e) || Str::contains($e->getMessage(), self::MENSAJES_WINDOWS);
    }
}
