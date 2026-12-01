<?php

namespace App\Models\Concerns;

use App\Services\CacheConsultas;

/** Detail tables hold the names and DNI the archive search filters by: a write retires the cached searches. */
trait RenuevaBusquedaArchivo
{
    protected static function bootRenuevaBusquedaArchivo(): void
    {
        $olvidar = fn () => CacheConsultas::olvidar(CacheConsultas::ARCHIVO);
        static::saved($olvidar);
        static::deleted($olvidar);
    }
}
