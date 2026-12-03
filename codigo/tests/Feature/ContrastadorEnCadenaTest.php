<?php

namespace Tests\Feature;

use App\Contracts\ContrastadorIdentidad;
use App\Services\ContrastadorEnCadena;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 3 — Decolecta as backup DNI source behind APIsPerú (ContrastadorIdentidad). */
class ContrastadorEnCadenaTest extends TestCase
{
    private const DATOS = ['dni' => '12345678', 'nombre' => 'Persona Ficticia Prueba', 'verificador' => '5'];

    private const SIN_RESULTADOS_APISPERU = ['success' => false, 'message' => 'No se encontraron resultados.'];

    private const PERSONA_APISPERU = ['success' => true, 'dni' => '12345678', 'nombres' => 'PERSONA',
        'apellidoPaterno' => 'FICTICIA', 'apellidoMaterno' => 'PRUEBA', 'codVerifica' => 5];

    private const PERSONA_DECOLECTA = ['first_name' => 'PERSONA', 'first_last_name' => 'FICTICIA',
        'second_last_name' => 'PRUEBA', 'full_name' => 'FICTICIA PRUEBA PERSONA', 'document_number' => '12345678'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.apisperu_token' => 'token-solo-prueba', 'portal.decolecta_token' => 'token-solo-prueba']);
    }

    private function cadena(): ContrastadorEnCadena
    {
        $cadena = app(ContrastadorIdentidad::class);
        $this->assertInstanceOf(ContrastadorEnCadena::class, $cadena);

        return $cadena;
    }

    public function test_si_apisperu_encuentra_a_la_persona_no_se_consulta_decolecta(): void
    {
        Http::fake(['dniruc.apisperu.com/*' => Http::response(self::PERSONA_APISPERU), 'api.decolecta.com/*' => Http::response([], 500)]);
        $cadena = $this->cadena();

        $this->assertSame(ContrastadorIdentidad::DATOS_CONTRASTADOS, $cadena->contrastar(self::DATOS));
        $this->assertSame(['proveedor' => 'APISPERU', 'verificador' => true], $cadena->fuente());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'decolecta'));
    }

    public function test_si_apisperu_no_tiene_el_dni_decolecta_lo_contrasta_sin_digito_verificador(): void
    {
        Http::fake(['dniruc.apisperu.com/*' => Http::response(self::SIN_RESULTADOS_APISPERU), 'api.decolecta.com/*' => Http::response(self::PERSONA_DECOLECTA)]);
        $cadena = $this->cadena();

        $this->assertSame(ContrastadorIdentidad::DATOS_CONTRASTADOS, $cadena->contrastar(self::DATOS));
        $this->assertSame(['proveedor' => 'DECOLECTA', 'verificador' => false], $cadena->fuente());
        // Token in the header and the DNI as the documented query parameter.
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.decolecta.com/v1/reniec/dni?numero=12345678')
            && $r->hasHeader('Authorization', 'Bearer token-solo-prueba'));
    }

    public function test_un_nombre_distinto_en_apisperu_es_definitivo_y_no_se_pregunta_al_respaldo(): void
    {
        Http::fake(['dniruc.apisperu.com/*' => Http::response(['nombres' => 'OTRA'] + self::PERSONA_APISPERU), 'api.decolecta.com/*' => Http::response(self::PERSONA_DECOLECTA)]);

        $this->assertSame(ContrastadorIdentidad::NO_COINCIDE, $this->cadena()->contrastar(self::DATOS));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'decolecta'));
    }

    public function test_si_ninguno_encuentra_a_la_persona_se_bloquea(): void
    {
        Http::fake(['dniruc.apisperu.com/*' => Http::response(self::SIN_RESULTADOS_APISPERU), 'api.decolecta.com/*' => Http::response(['message' => 'not found'], 404)]);
        $cadena = $this->cadena();

        $this->assertSame(ContrastadorIdentidad::SIN_RESULTADOS, $cadena->contrastar(self::DATOS));
        $this->assertNull($cadena->fuente());
    }

    public function test_un_nombre_distinto_en_decolecta_no_coincide(): void
    {
        Http::fake(['dniruc.apisperu.com/*' => Http::response(self::SIN_RESULTADOS_APISPERU), 'api.decolecta.com/*' => Http::response(['first_name' => 'OTRA'] + self::PERSONA_DECOLECTA)]);

        $this->assertSame(ContrastadorIdentidad::NO_COINCIDE, $this->cadena()->contrastar(self::DATOS));
    }

    public function test_si_apisperu_esta_caido_decolecta_lo_reemplaza(): void
    {
        Http::fake(['dniruc.apisperu.com/*' => Http::response(['message' => 'Error'], 503), 'api.decolecta.com/*' => Http::response(self::PERSONA_DECOLECTA)]);

        $this->assertSame(ContrastadorIdentidad::DATOS_CONTRASTADOS, $this->cadena()->contrastar(self::DATOS));
    }

    public function test_si_una_fuente_esta_caida_y_la_otra_no_lo_encuentra_se_pide_reintentar(): void
    {
        // The source that was down might know the person: never report "not found" in that case.
        Http::fake(['dniruc.apisperu.com/*' => Http::response(['message' => 'Error'], 503), 'api.decolecta.com/*' => Http::response(['message' => 'not found'], 404)]);

        $this->expectException(\RuntimeException::class);
        $this->cadena()->contrastar(self::DATOS);
    }

    public function test_sin_token_de_decolecta_la_cadena_se_comporta_como_antes(): void
    {
        config(['portal.decolecta_token' => null]);
        Http::fake(['dniruc.apisperu.com/*' => Http::response(self::SIN_RESULTADOS_APISPERU)]);

        $this->assertSame(ContrastadorIdentidad::SIN_RESULTADOS, $this->cadena()->contrastar(self::DATOS));
        Http::assertSentCount(1);
    }
}
