<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cache-aside for the queries the staff panel repeats on every visit.
 * Each key is forgotten where its data changes (Acta and detail model events, TramitePublico::transicionar());
 * the TTL is only a safety net for bulk loads that skip those hooks.
 * Forgetting waits for the commit, so a concurrent request cannot re-cache uncommitted data.
 */
final class CacheConsultas
{
    public const PANEL = 'consultas:panel';
    public const BANDEJA = 'consultas:bandeja-resumen';
    /** Version token of the archive search: changing it retires every cached search at once. */
    public const ARCHIVO = 'consultas:archivo-version';

    /** Safety-net lifetimes in seconds. */
    private const TTL = [self::PANEL => 600, self::BANDEJA => 300, self::ARCHIVO => 300];

    public static function recordar(string $clave, Closure $consulta): mixed
    {
        return Cache::remember($clave, self::TTL[$clave], $consulta);
    }

    /**
     * Archive search page: only act ids and the total are cached, never names or DNI.
     * The key carries the current version, so a search cached before a write is never served after it.
     *
     * @param  array<string, mixed>  $filtros
     * @param  Closure(): array{ids: list<int>, total: int}  $consulta
     * @return array{ids: list<int>, total: int}
     */
    public static function busquedaArchivo(array $filtros, int $pagina, Closure $consulta): array
    {
        return Cache::remember(self::claveBusqueda($filtros, $pagina), self::TTL[self::ARCHIVO], $consulta);
    }

    /** @param array<string, mixed> $filtros already normalized (trimmed, empty removed, sorted) */
    public static function claveBusqueda(array $filtros, int $pagina): string
    {
        return 'consultas:archivo:'.Cache::get(self::ARCHIVO, '0').':'.sha1(json_encode($filtros).'|'.$pagina);
    }

    public static function olvidar(string ...$claves): void
    {
        DB::afterCommit(function () use ($claves) {
            foreach ($claves as $clave) {
                $clave === self::ARCHIVO ? Cache::forever(self::ARCHIVO, Str::random(12)) : Cache::forget($clave);
            }
        });
    }
}
