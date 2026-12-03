<?php

namespace App\Services;

use App\Models\Acta;
use App\Models\Auditoria;

class DashboardService
{
    public function estadisticas(): array
    {
        return $this->resumen()['estadisticas'];
    }

    public function actasPorAnio(): array
    {
        return $this->resumen()['por_anio'];
    }

    /** Five aggregate queries over the whole archive, served from cache until an act changes. */
    private function resumen(): array
    {
        return CacheConsultas::recordar(CacheConsultas::PANEL, fn () => [
            'estadisticas' => [
                'nacimientos' => Acta::where('tipo', Acta::TIPO_NACIMIENTO)->count(),
                'matrimonios' => Acta::where('tipo', Acta::TIPO_MATRIMONIO)->count(),
                'defunciones' => Acta::where('tipo', Acta::TIPO_DEFUNCION)->count(),
                'total' => Acta::count(),
            ],
            'por_anio' => Acta::selectRaw('anio, COUNT(*) as total')
                ->groupBy('anio')
                ->orderBy('anio', 'desc')
                ->limit(6)
                ->pluck('total', 'anio')
                ->toArray(),
        ]);
    }

    // Cheap indexed reads, but each one is a round trip to the cloud database from the municipal server.
    // Latest acts are forgotten whenever an act changes; activity only lives a few seconds.
    public function ultimasActas(int $cantidad = 8)
    {
        return CacheConsultas::recordar(CacheConsultas::ULTIMAS, fn () => Acta::with('usuario')
            ->latest('created_at')
            ->limit($cantidad)
            ->get());
    }

    public function actividadReciente(int $cantidad = 10)
    {
        return CacheConsultas::recordar(CacheConsultas::ACTIVIDAD, fn () => Auditoria::with('usuario')
            ->latest('created_at')
            ->limit($cantidad)
            ->get());
    }
}
