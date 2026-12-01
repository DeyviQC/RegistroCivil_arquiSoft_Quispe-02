<?php

namespace Tests\Unit;

use App\Models\TramitePublico;
use Tests\TestCase;

/** Blind index of the DNI (SPEC-04): exact lookups without storing the DNI in clear text. */
class IndiceCiegoDniTest extends TestCase
{
    public function test_un_dni_valido_produce_siempre_la_misma_huella_y_no_contiene_el_dni(): void
    {
        $huella = TramitePublico::hashDni('45678912');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $huella);
        $this->assertSame($huella, TramitePublico::hashDni('45678912'));
        $this->assertStringNotContainsString('45678912', (string) $huella);
        $this->assertNotSame($huella, TramitePublico::hashDni('45678913'));
    }

    public function test_la_huella_depende_de_la_clave_de_la_aplicacion(): void
    {
        $antes = TramitePublico::hashDni('45678912');
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertNotSame($antes, TramitePublico::hashDni('45678912'), 'Sin la clave no se puede reconstruir el índice.');
    }

    public function test_un_dni_mal_formado_no_genera_huella(): void
    {
        foreach ([null, '', '1234567', '123456789', '4567891a', "45678912\n", ' 45678912'] as $dni) {
            $this->assertNull(TramitePublico::hashDni($dni), 'DNI inválido: '.var_export($dni, true));
        }
    }
}
