<?php

namespace App\Services;

use App\Contracts\ContrastadorIdentidad;
use RuntimeException;

/**
 * Asks the identity sources in order and stops at the first one that knows the DNI.
 * The next source is tried only when the previous one has no record or is unavailable;
 * a mismatch (NO_COINCIDE) is final, so a backup source can never override a negative answer.
 */
class ContrastadorEnCadena implements ContrastadorIdentidad
{
    /** @param array<string, ContrastadorIdentidad> $proveedores name => source, in order */
    public function __construct(private readonly array $proveedores)
    {
    }

    public function contrastar(array $datos): string
    {
        $resultado = self::PENDIENTE_CONFIGURACION;
        $fallo = null;
        foreach ($this->proveedores as $proveedor) {
            try {
                $respuesta = $proveedor->contrastar($datos);
            } catch (RuntimeException $e) {
                $fallo = $e;
                continue;
            }
            if ($respuesta === self::PENDIENTE_CONFIGURACION) continue;
            if ($respuesta === self::SIN_RESULTADOS) { $resultado = self::SIN_RESULTADOS; continue; }

            return $respuesta;
        }
        // A source that was down might have known the person: "try later", never "not found".
        if ($fallo) throw $fallo;

        return $resultado;
    }
}
