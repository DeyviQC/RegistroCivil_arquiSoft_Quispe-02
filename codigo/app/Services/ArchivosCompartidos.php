<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Archivos que cruzan entre el portal ciudadano (nube) y el servidor de la municipalidad.
 *
 * El personal firma y guarda todo en su disco local; al publicar, el documento firmado
 * se copia al disco compartido (Azure Blob en el despliegue) para que el portal lo entregue.
 * Los sustentos que sube el ciudadano van directo al disco compartido y el personal los
 * lee desde ahí. En desarrollo y en las pruebas el disco compartido es el local, así que
 * publicar no copia nada (ADR-032).
 */
class ArchivosCompartidos
{
    public function nombreDisco(): string
    {
        return (string) config('filesystems.compartido', 'local');
    }

    public function disco(): Filesystem
    {
        return Storage::disk($this->nombreDisco());
    }

    /** Copia al disco compartido un archivo del disco local, con la misma ruta. */
    public function publicar(string $ruta): void
    {
        if ($this->nombreDisco() === 'local') {
            return;
        }
        $contenido = Storage::disk('local')->get($ruta);
        if ($contenido === null || ! $this->disco()->put($ruta, $contenido)) {
            throw new \RuntimeException('No se pudo publicar el documento para el portal.');
        }
    }

    /** Contenido del archivo en el disco compartido, o null si no existe. */
    public function leer(string $ruta): ?string
    {
        $disco = $this->disco();

        return $disco->exists($ruta) ? $disco->get($ruta) : null;
    }
}
