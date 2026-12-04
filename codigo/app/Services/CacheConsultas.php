<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cache-aside for the queries the staff panel repeats on every visit.
 * Each key is forgotten where its data changes (Acta and detail model events, TramitePublico::transicionar());
 * the TTL is only a safety net for bulk loads that skip those hooks.
 * Forgetting waits for the commit, so a concurrent request cannot re-cache uncommitted data.
 *
 * Where the keys live (ADR-032): the panel runs on the municipal server and the database is in the cloud,
 * so every read of the shared cache is a round trip. Keys that only the panel reads and only the panel
 * invalidates (acts are written there) go to the local store set in cache.panel_store. BANDEJA stays in
 * the shared store because the cloud portal changes request states (payments) and must invalidate it.
 *
 * Sprint 3: the local store is Redis on the municipal server (in memory, sub-millisecond). If Redis is down
 * the panel falls back to the file store instead of failing: the cache is an optimization, never a dependency.
 */
final class CacheConsultas
{
    public const PANEL = 'consultas:panel';
    public const BANDEJA = 'consultas:bandeja-resumen';
    /** Version token of the archive search: changing it retires every cached search at once. */
    public const ARCHIVO = 'consultas:archivo-version';
    /** Latest acts on the dashboard. */
    public const ULTIMAS = 'consultas:ultimas-actas';
    /** Badge in the menu: draft acts without PDF, shown on every panel page. */
    public const PENDIENTES = 'consultas:pendientes-pdf';
    /** Latest audit entries: written by both sides and on almost every action, so only a short TTL. */
    public const ACTIVIDAD = 'consultas:actividad-reciente';

    /** Import notices and pending acts (include names: local store only, see recordarLocal). */
    public const INCIDENCIAS = 'consultas:incidencias';
    /** Module filter of the audit log: the list of modules almost never changes. */
    public const MODULOS = 'consultas:auditoria-modulos';
    /** Rows of one archive search page (acts with their detail): local store only, they carry names. */
    public const FILAS_ARCHIVO = 'consultas:archivo-filas';
    /** One page of the audit log: local store only, short TTL because both sides write it. */
    public const PAGINA_AUDITORIA = 'consultas:auditoria-pagina';

    /** Safety-net lifetimes in seconds. */
    private const TTL = [self::PANEL => 600, self::BANDEJA => 300, self::ARCHIVO => 300,
        self::ULTIMAS => 600, self::PENDIENTES => 600, self::ACTIVIDAD => 30, self::INCIDENCIAS => 600,
        self::MODULOS => 600, self::FILAS_ARCHIVO => 300, self::PAGINA_AUDITORIA => 30];

    /** Keys that must stay in the shared store: something outside the panel invalidates them. */
    private const COMPARTIDAS = [self::BANDEJA];

    /** In the local store a write made elsewhere (e.g. the cloud worker) cannot forget the key: keep it short. */
    private const TTL_MAXIMO_LOCAL = 60;

    public static function recordar(string $clave, Closure $consulta): mixed
    {
        return self::almacen($clave)->remember($clave, self::ttl($clave), $consulta);
    }

    /**
     * For results with personal data: cached only in the local store of the municipal server, where the
     * acts themselves are kept. Without a local store the query runs every time (never in the shared cache).
     */
    public static function recordarLocal(string $clave, Closure $consulta): mixed
    {
        return self::nombreLocal() ? self::recordar($clave, $consulta) : $consulta();
    }

    /**
     * Like recordarLocal() for a family of keys (one per page or search). $variante must already identify the
     * data version: archive rows use claveBusqueda(), which changes with every write to the acts.
     */
    public static function recordarLocalVariante(string $clave, string $variante, Closure $consulta): mixed
    {
        $local = self::nombreLocal();

        return $local ? Cache::store($local)->remember($clave.':'.sha1($variante), self::ttl($clave), $consulta) : $consulta();
    }

    /** Local store for derived data of local files (import lots), or the default one. */
    public static function almacenLocal(): Repository
    {
        return Cache::store(self::nombreLocal());
    }

    /**
     * Name of the local store, or null when the panel has none (cloud portal, tests). A Redis store that does
     * not answer is replaced by the file store for the rest of the request, and the outage is logged once.
     */
    public static function nombreLocal(): ?string
    {
        $nombre = config('cache.panel_store') ?: null;
        if (! $nombre || config("cache.stores.{$nombre}.driver") !== 'redis') {
            return $nombre;
        }
        $conexion = config("cache.stores.{$nombre}.connection", 'default');
        $destino = $nombre.'@'.config("database.redis.{$conexion}.host").':'.config("database.redis.{$conexion}.port");

        return self::$redisDisponible[$destino] ??= self::probarRedis($nombre, $destino);
    }

    /** @var array<string, string> Store to use per Redis destination, checked once per request. */
    private static array $redisDisponible = [];

    private static function probarRedis(string $nombre, string $destino): string
    {
        try {
            $almacen = Cache::store($nombre)->getStore();
            if (! $almacen instanceof \Illuminate\Cache\RedisStore) {
                return $nombre;
            }
            $almacen->connection()->ping();

            return $nombre;
        } catch (Throwable $e) {
            Log::warning("Redis del panel no responde ({$destino}); se usa la caché en disco.", ['error' => $e->getMessage()]);

            return 'file';
        }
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
        return self::almacen(self::ARCHIVO)->remember(self::claveBusqueda($filtros, $pagina), self::ttl(self::ARCHIVO), $consulta);
    }

    /** @param array<string, mixed> $filtros already normalized (trimmed, empty removed, sorted) */
    public static function claveBusqueda(array $filtros, int $pagina): string
    {
        return 'consultas:archivo:'.self::almacen(self::ARCHIVO)->get(self::ARCHIVO, '0').':'.sha1(json_encode($filtros).'|'.$pagina);
    }

    public static function olvidar(string ...$claves): void
    {
        DB::afterCommit(function () use ($claves) {
            foreach ($claves as $clave) {
                $clave === self::ARCHIVO
                    ? self::almacen($clave)->forever(self::ARCHIVO, Str::random(12))
                    : self::almacen($clave)->forget($clave);
            }
        });
    }

    private static function almacen(string $clave): Repository
    {
        $local = self::nombreLocal();

        return Cache::store($local && ! in_array($clave, self::COMPARTIDAS, true) ? $local : null);
    }

    private static function ttl(string $clave): int
    {
        $local = self::nombreLocal() && ! in_array($clave, self::COMPARTIDAS, true);

        return $local ? min(self::TTL[$clave], self::TTL_MAXIMO_LOCAL) : self::TTL[$clave];
    }
}
