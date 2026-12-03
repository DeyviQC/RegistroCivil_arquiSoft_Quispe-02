<?php

namespace App\Console\Commands;

use App\Models\TramitePublico;
use App\Services\ArchivosCompartidos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Copia al disco compartido (Azure Blob) los archivos que el portal necesita y que se
 * crearon antes del despliegue: documentos firmados ya publicados y sustentos de los
 * ciudadanos. Se ejecuta una vez en el servidor de la municipalidad (ADR-032).
 */
class SincronizarArchivosCompartidos extends Command
{
    protected $signature = 'archivos:sincronizar';

    protected $description = 'Copia al disco compartido los documentos publicados y sustentos existentes';

    public function handle(ArchivosCompartidos $compartidos): int
    {
        if ($compartidos->nombreDisco() === 'local') {
            $this->info('El disco compartido es el local: no hay nada que copiar.');

            return self::SUCCESS;
        }

        $local = Storage::disk('local');
        $copiados = $faltan = 0;
        TramitePublico::query()->orderBy('id')->chunkById(200, function ($tramites) use ($local, $compartidos, &$copiados, &$faltan) {
            foreach ($tramites as $t) {
                $rutas = array_filter([
                    isset($t->datos['entrega']['revision']) ? ($t->datos['entrega']['firmado_ruta'] ?? null) : null,
                    ...array_map(fn ($s) => $s['adjunto'] ?? null, $t->datos['subsanaciones'] ?? []),
                ]);
                foreach ($rutas as $ruta) {
                    if ($compartidos->disco()->exists($ruta)) {
                        continue;
                    }
                    if (! $local->exists($ruta)) {
                        $faltan++;
                        $this->warn("Solicitud {$t->id}: no está en este equipo ({$ruta}).");

                        continue;
                    }
                    $compartidos->publicar($ruta);
                    $copiados++;
                }
            }
        });

        $this->info("Copiados: {$copiados}. No encontrados: {$faltan}.");

        return $faltan === 0 ? self::SUCCESS : self::FAILURE;
    }
}
