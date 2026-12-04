<?php

namespace Tests\Feature;

use App\Models\{Acta, ActaNacimiento, PagoTramite, Role, TramitePublico, User};
use App\Services\{ActaService, CacheConsultas, DashboardService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Mail};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 2 — análisis de base de datos y caché (sprint-2/03-base-de-datos-y-cache.md). */
class CacheConsultasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // With a shared store (Redis in CI) keys survive between tests while the database is rebuilt.
        Cache::flush();
    }

    private function tramitePagado(string $estado = 'PENDIENTE'): TramitePublico
    {
        $acta = Acta::factory()->create();
        ActaNacimiento::create(['acta_id' => $acta->id, 'apellido_nombre' => 'Titular Adulto', 'fecha_nacimiento' => '1990-01-01']);
        $t = TramitePublico::create(['codigo' => (string) Str::uuid(), 'acta_id' => $acta->id, 'estado' => $estado,
            'email' => 'ciudadano@example.test', 'email_verificado_at' => now(), 'identidad_estado' => 'DATOS_CONTRASTADOS',
            'datos' => ['relacion' => 'titular'], 'terminos_version' => 'test', 'aceptado_at' => now()]);
        PagoTramite::create(['tramite_publico_id' => $t->id, 'proveedor' => 'MERCADOPAGO', 'importe_centimos' => 1030,
            'estado' => 'PAGADO', 'idempotencia' => (string) Str::uuid()]);
        return $t->fresh();
    }

    private function asistente(): User
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('slug', 'asistente')->firstOrFail());
        return $u;
    }

    public function test_el_panel_se_sirve_de_cache_y_se_actualiza_al_registrar_un_acta(): void
    {
        Acta::factory()->count(2)->create();
        $panel = app(DashboardService::class);
        $this->assertSame(2, $panel->estadisticas()['total']);

        DB::enableQueryLog();
        $panel->estadisticas();
        $panel->actasPorAnio();
        $conteos = collect(DB::getQueryLog())->filter(fn ($q) => str_contains(strtolower($q['query']), 'count('));
        $this->assertCount(0, $conteos, 'La segunda visita no debe volver a contar el archivo.');

        Acta::factory()->matrimonio()->create();
        $this->assertSame(3, $panel->estadisticas()['total']);
        $this->assertSame(1, $panel->estadisticas()['matrimonios']);
    }

    public function test_con_almacen_local_el_panel_no_consulta_la_base_y_la_bandeja_sigue_compartida(): void
    {
        // Sprint 3 (ADR-032): the panel on the municipal server keeps its own keys locally.
        // Shared store in the database (as on the laptop with Azure) and a separate local one.
        config(['cache.default' => 'database', 'cache.panel_store' => 'array']);
        Cache::store('array')->flush();
        $usuario = User::factory()->create();
        Acta::factory()->count(2)->create(['usuario_id' => $usuario->id]);
        $panel = app(DashboardService::class);
        $panel->estadisticas();
        $panel->ultimasActas();
        $panel->actividadReciente();

        DB::enableQueryLog();
        $this->assertSame(2, $panel->estadisticas()['total']);
        $this->assertCount(2, $panel->ultimasActas());
        $panel->actividadReciente();
        $this->assertCount(0, DB::getQueryLog(), 'La segunda visita al panel no debe tocar la base: ni datos ni caché compartida.');
        $this->assertTrue(Cache::store('array')->has(CacheConsultas::PANEL));
        $this->assertFalse(Cache::store()->has(CacheConsultas::PANEL));

        // Registering an act on the panel still refreshes the latest acts and the counts.
        Acta::factory()->create(['usuario_id' => $usuario->id]);
        $this->assertCount(3, $panel->ultimasActas());
        $this->assertSame(3, $panel->estadisticas()['total']);

        // The inbox summary is invalidated by the cloud portal (payments), so it stays in the shared store.
        CacheConsultas::recordar(CacheConsultas::BANDEJA, fn () => ['total' => 1]);
        $this->assertTrue(Cache::store()->has(CacheConsultas::BANDEJA));
        $this->assertFalse(Cache::store('array')->has(CacheConsultas::BANDEJA));
    }

    public function test_el_resumen_de_la_bandeja_se_invalida_en_cada_cambio_de_estado(): void
    {
        Mail::fake();
        $t = $this->tramitePagado();
        $this->actingAs($this->asistente())->get(route('atencion.index'))->assertOk();
        $this->assertSame(['PENDIENTE' => 1], Cache::get(CacheConsultas::BANDEJA));

        $t->transicionar('OBSERVADA', 'Adjunte su DNI.', null);
        $this->assertFalse(Cache::has(CacheConsultas::BANDEJA));

        $this->get(route('atencion.index'))->assertOk();
        $this->assertSame(['OBSERVADA' => 1], Cache::get(CacheConsultas::BANDEJA));
    }

    public function test_la_invalidacion_espera_al_commit_y_un_rollback_no_borra_el_cache(): void
    {
        Mail::fake();
        $t = $this->tramitePagado();
        CacheConsultas::recordar(CacheConsultas::BANDEJA, fn () => ['PENDIENTE' => 1]);

        try {
            DB::transaction(function () use ($t) {
                $t->transicionar('OBSERVADA', 'Adjunte su DNI.', null);
                throw new \RuntimeException('falla simulada');
            });
        } catch (\RuntimeException) {
        }
        $this->assertTrue(Cache::has(CacheConsultas::BANDEJA), 'Nada cambió: el resumen sigue siendo válido.');

        DB::transaction(function () use ($t) {
            $t->fresh()->transicionar('OBSERVADA', 'Adjunte su DNI.', null);
            $this->assertTrue(Cache::has(CacheConsultas::BANDEJA), 'Antes del commit otro usuario aún ve el dato confirmado.');
        });
        $this->assertFalse(Cache::has(CacheConsultas::BANDEJA));
    }

    public function test_la_busqueda_del_archivo_se_sirve_de_cache_sin_guardar_datos_personales(): void
    {
        $acta = Acta::factory()->create();
        ActaNacimiento::create(['acta_id' => $acta->id, 'apellido_nombre' => 'Quispe Huaman Rosa', 'dni' => '45678912', 'fecha_nacimiento' => '1990-01-01']);
        $servicio = app(ActaService::class);
        $this->assertSame([$acta->id], collect($servicio->buscar(['nombre' => 'Quispe'])->items())->pluck('id')->all());

        DB::enableQueryLog();
        $pagina = $servicio->buscar(['nombre' => ' Quispe ']);
        $consultas = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        $this->assertSame(1, $pagina->total());
        $this->assertFalse($consultas->contains(fn ($q) => str_contains($q, 'count(') || str_contains($q, ' like ')),
            'La segunda búsqueda no debe volver a filtrar ni contar el archivo.');

        $guardado = Cache::get(CacheConsultas::claveBusqueda(['nombre' => 'Quispe'], 1));
        $this->assertSame(['total' => 1, 'ids' => [$acta->id]], $guardado, 'El caché solo guarda ids y totales, nunca nombres ni DNI.');
    }

    public function test_un_acta_nueva_o_un_nombre_corregido_aparecen_en_la_busqueda_al_instante(): void
    {
        $servicio = app(ActaService::class);
        $this->assertSame(0, $servicio->buscar(['nombre' => 'Quispe'])->total());

        $acta = Acta::factory()->create();
        $nacimiento = ActaNacimiento::create(['acta_id' => $acta->id, 'apellido_nombre' => 'Quispe Rosa', 'fecha_nacimiento' => '1990-01-01']);
        $this->assertSame(1, $servicio->buscar(['nombre' => 'Quispe'])->total(), 'El acta registrada se ve sin esperar el TTL.');

        $nacimiento->update(['apellido_nombre' => 'Mendoza Rosa']);
        $this->assertSame(0, $servicio->buscar(['nombre' => 'Quispe'])->total());
        $this->assertSame('Mendoza Rosa', $servicio->buscar(['nombre' => 'Mendoza'])->items()[0]->nacimiento->apellido_nombre);
    }

    public function test_la_busqueda_solo_se_renueva_cuando_el_cambio_se_confirma(): void
    {
        $servicio = app(ActaService::class);
        $servicio->buscar([]);
        $version = Cache::get(CacheConsultas::ARCHIVO, '0');

        try {
            DB::transaction(function () {
                Acta::factory()->create();
                throw new \RuntimeException('falla simulada');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($version, Cache::get(CacheConsultas::ARCHIVO, '0'), 'Un rollback no renueva la búsqueda.');

        DB::transaction(fn () => Acta::factory()->create());
        $this->assertNotSame($version, Cache::get(CacheConsultas::ARCHIVO, '0'));
        $this->assertSame(1, $servicio->buscar([])->total());
    }

    public function test_el_filtro_por_fechas_del_archivo_incluye_ambos_extremos(): void
    {
        foreach (['2019-12-31', '2020-01-01', '2020-12-31', '2021-01-01'] as $fecha) {
            Acta::factory()->create(['fecha_acta' => $fecha]);
        }
        $pagina = app(ActaService::class)->buscar(['fecha_desde' => '2020-01-01', 'fecha_hasta' => '2020-12-31']);
        $this->assertSame(['2020-12-31', '2020-01-01'], collect($pagina->items())->map(fn ($a) => $a->fecha_acta->toDateString())->all());
    }

    public function test_con_almacen_local_la_pagina_de_actas_no_consulta_la_base_y_un_cambio_se_ve_al_instante(): void
    {
        // Sprint 3: on the municipal server the rows of the page (with names) stay in the local store (Redis).
        config(['cache.default' => 'database', 'cache.panel_store' => 'array']);
        Cache::store('array')->flush();
        $acta = Acta::factory()->create(['observaciones' => 'Original']);
        Acta::factory()->create();
        app(ActaService::class)->buscar([]);

        DB::enableQueryLog();
        $this->assertCount(2, app(ActaService::class)->buscar([])->items());
        $this->assertCount(0, DB::getQueryLog(), 'La segunda visita a la lista de actas no debe tocar la base.');

        // Any write to an act changes the search key: the old rows are never served.
        $acta->update(['observaciones' => 'Corregida']);
        $this->assertContains('Corregida', collect(app(ActaService::class)->buscar([])->items())->pluck('observaciones')->all());
    }

    public function test_si_redis_no_responde_el_panel_usa_la_cache_en_disco(): void
    {
        // The cache is an optimization: a stopped Redis must not take the panel down.
        config(['cache.panel_store' => 'redis', 'database.redis.cache.host' => '127.0.0.1',
            'database.redis.cache.port' => 1, 'database.redis.cache.timeout' => 0.5]);
        // In the Redis CI job the store is already connected to the real server: drop it so the new port is used.
        // The Redis manager keeps the config it was built with, so it is rebuilt too.
        app('redis')->purge('cache');
        app()->forgetInstance('redis');
        Cache::forgetDriver('redis');

        $this->assertSame('file', CacheConsultas::nombreLocal());
        $this->assertSame(['ok'], CacheConsultas::recordarLocal(CacheConsultas::INCIDENCIAS, fn () => ['ok']));
        Cache::store('file')->forget(CacheConsultas::INCIDENCIAS);
    }

    public function test_sin_almacen_local_las_filas_con_nombres_no_se_guardan_en_la_cache_compartida(): void
    {
        // Cloud portal and tests: rows with names never go to the shared cache.
        config(['cache.panel_store' => null]);
        $llamadas = 0;
        $contar = function () use (&$llamadas) { return ++$llamadas; };
        CacheConsultas::recordarLocalVariante(CacheConsultas::FILAS_ARCHIVO, 'x', $contar);
        CacheConsultas::recordarLocalVariante(CacheConsultas::FILAS_ARCHIVO, 'x', $contar);
        $this->assertSame(2, $llamadas);
    }
}
