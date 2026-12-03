<?php

namespace App\Services;

use App\Contracts\ContrastadorIdentidad;
use App\Support\NombrePersona;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Adapter for the Decolecta RENIEC DNI endpoint (formerly apis.net.pe), the backup source of the chain.
 * Its documented response has names and the DNI but no check digit, so a match here does not prove
 * that the applicant holds the card: the chain records it and staff see it in the review.
 */
class DecolectaService implements ContrastadorIdentidad
{
    public const URL = 'https://api.decolecta.com/v1/reniec/dni';

    public function contrastar(array $datos): string
    {
        if (! config('portal.decolecta_token')) return self::PENDIENTE_CONFIGURACION;
        try {
            // Token in the header, never in the URL or logs.
            $respuesta = Http::timeout(10)->connectTimeout(5)->withOptions(PortalHttpOptions::trusted())
                ->withToken(config('portal.decolecta_token'))->acceptJson()
                ->get(self::URL, ['numero' => $datos['dni']]);
        } catch (\Throwable $e) { throw new RuntimeException('Consulta DNI temporalmente no disponible.'); }

        // The not-found response is not documented: a 404 or 422, or a 200 without the DNI, means no result.
        if (in_array($respuesta->status(), [404, 422], true)) return self::SIN_RESULTADOS;
        if (! $respuesta->successful()) throw new RuntimeException('Consulta DNI temporalmente no disponible.');
        $persona = $respuesta->json();
        if (! is_array($persona) || ($persona['document_number'] ?? '') === '') return self::SIN_RESULTADOS;
        if ($persona['document_number'] !== $datos['dni']) throw new RuntimeException('No se pudieron contrastar los datos del DNI.');

        $nombre = trim(($persona['first_name'] ?? '').' '.($persona['first_last_name'] ?? '').' '.($persona['second_last_name'] ?? ''));
        return NombrePersona::coinciden($nombre, $datos['nombre']) ? self::DATOS_CONTRASTADOS : self::NO_COINCIDE;
    }
}
