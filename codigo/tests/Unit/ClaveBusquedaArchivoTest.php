<?php

namespace Tests\Unit;

use App\Services\CacheConsultas;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Cache keys of the archive search (SPEC-14). */
class ClaveBusquedaArchivoTest extends TestCase
{
    public function test_la_misma_busqueda_y_pagina_usa_la_misma_clave(): void
    {
        $this->assertSame(CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 1), CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 1));
        $this->assertNotSame(CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 1), CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 2));
        $this->assertNotSame(CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 1), CacheConsultas::claveBusqueda(['nombre' => 'ROJAS'], 1));
    }

    public function test_la_clave_no_contiene_lo_que_se_busco(): void
    {
        $this->assertStringNotContainsString('45678912', CacheConsultas::claveBusqueda(['dni' => '45678912'], 1));
    }

    public function test_un_cambio_de_version_retira_todas_las_claves(): void
    {
        $antes = CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 1);
        CacheConsultas::olvidar(CacheConsultas::ARCHIVO); // no open transaction: runs at once
        $this->assertNotSame($antes, CacheConsultas::claveBusqueda(['nombre' => 'QUISPE'], 1));
        $this->assertTrue(Cache::has(CacheConsultas::ARCHIVO));
    }
}
