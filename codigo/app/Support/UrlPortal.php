<?php

namespace App\Support;

/**
 * Enlaces del portal ciudadano en los correos.
 *
 * Los correos pueden salir del servidor de la municipalidad, que no es público:
 * los enlaces se arman con la dirección pública del portal (portal.url_publica)
 * y, si no está configurada, con APP_URL.
 */
final class UrlPortal
{
    /** @param string $relativa ruta con o sin firma, generada con absolute=false */
    public static function a(string $relativa): string
    {
        $base = rtrim((string) (config('portal.url_publica') ?: config('app.url')), '/');

        return $base.'/'.ltrim($relativa, '/');
    }

    public static function ruta(string $nombre, array $parametros = []): string
    {
        return self::a(route($nombre, $parametros, false));
    }
}
