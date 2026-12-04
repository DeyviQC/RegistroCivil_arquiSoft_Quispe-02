<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Auditoria::class);

        $query = Auditoria::with('usuario');

        if ($request->filled('usuario_id')) {
            $query->where('usuario_id', $request->input('usuario_id'));
        }
        if ($request->filled('accion')) {
            $query->where('accion', $request->input('accion'));
        }
        if ($request->filled('modulo')) {
            $query->where('modulo', $request->input('modulo'));
        }
        if ($request->filled('fecha_desde')) {
            $query->whereDate('created_at', '>=', $request->input('fecha_desde'));
        }
        if ($request->filled('fecha_hasta')) {
            $query->whereDate('created_at', '<=', $request->input('fecha_hasta'));
        }

        // Municipal server: the page (count + 25 rows) stays a few seconds in the local store (Redis).
        $pagina = max(1, \Illuminate\Pagination\Paginator::resolveCurrentPage());
        $datos = \App\Services\CacheConsultas::recordarLocalVariante(\App\Services\CacheConsultas::PAGINA_AUDITORIA,
            json_encode([$request->only(['usuario_id', 'accion', 'modulo', 'fecha_desde', 'fecha_hasta']), $pagina]) ?: '',
            fn () => ['total' => (clone $query)->count(), 'filas' => $query->latest('created_at')->forPage($pagina, 25)->get()]);
        $registros = (new \Illuminate\Pagination\LengthAwarePaginator($datos['filas'], $datos['total'], 25, $pagina, [
            'path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(),
        ]))->withQueryString();

        return view('auditoria.index', [
            'modulos' => \App\Services\CacheConsultas::recordar(\App\Services\CacheConsultas::MODULOS,
                fn () => Auditoria::whereNotNull('modulo')->where('modulo', '!=', '')->distinct()->orderBy('modulo')->pluck('modulo')),
            'registros' => $registros,
            'filtros' => $request->only(['usuario_id', 'accion', 'modulo', 'fecha_desde', 'fecha_hasta']),
        ]);
    }
}
