<?php

namespace App\Models\Concerns;

use App\Services\CacheConsultas;

/**
 * Detail tables hold the names and DNI the archive search filters by: a write retires the cached searches,
 * and the cached notices and latest acts that show those names.
 */
trait RenuevaBusquedaArchivo
{
    protected static function bootRenuevaBusquedaArchivo(): void
    {
        $olvidar = fn () => CacheConsultas::olvidar(CacheConsultas::ARCHIVO, CacheConsultas::INCIDENCIAS, CacheConsultas::ULTIMAS);
        static::saved($olvidar);
        static::deleted($olvidar);
    }
}
