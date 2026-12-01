<?php

namespace Tests\Unit;

use App\Models\Acta;
use App\Models\ActaNacimiento;
use App\Services\CruceParentescoService;
use Tests\TestCase;

/** Parent DNI check of a request against the birth record (SPEC-03), with in-memory models.
 * filiacion_version is not mass assignable (only corrections raise it), hence forceFill. */
class CruceParentescoServiceTest extends TestCase
{
    private function actaNacimiento(array $detalle): Acta
    {
        $acta = new Acta(['tipo' => 'NACIMIENTO']);
        $acta->setRelation('nacimiento', (new ActaNacimiento($detalle))->forceFill(['filiacion_version' => 2]));
        return $acta;
    }

    private function resultado(Acta $acta, array $datos): string
    {
        return (new CruceParentescoService())->comparar($acta, $datos)['resultado'];
    }

    public function test_coincide_solo_si_el_dni_registrado_es_el_mismo(): void
    {
        $acta = $this->actaNacimiento(['madre_dni' => '12345678', 'madre_dni_estado' => 'REGISTRADO']);
        $this->assertSame('COINCIDE', $this->resultado($acta, ['relacion' => 'madre', 'dni' => '12345678']));
        $this->assertSame('NO_COINCIDE', $this->resultado($acta, ['relacion' => 'madre', 'dni' => '87654321']));
    }

    public function test_no_aplica_al_titular_ni_a_otras_relaciones(): void
    {
        $acta = $this->actaNacimiento([]);
        $this->assertSame('NO_APLICA', $this->resultado($acta, ['relacion' => 'titular']));
        $this->assertSame('NO_APLICA', $this->resultado($acta, ['relacion' => 'representante']));
    }

    public function test_sin_datos_cuando_no_se_puede_comparar(): void
    {
        $this->assertSame('SIN_DATOS', $this->resultado(new Acta(['tipo' => 'MATRIMONIO']), ['relacion' => 'padre', 'dni' => '12345678']));
        $noConsignado = $this->actaNacimiento(['padre_dni' => null, 'padre_dni_estado' => 'NO_CONSIGNADO']);
        $this->assertSame('SIN_DATOS', $this->resultado($noConsignado, ['relacion' => 'padre', 'dni' => '12345678']));
        $registrado = $this->actaNacimiento(['padre_dni' => '12345678', 'padre_dni_estado' => 'REGISTRADO']);
        $this->assertSame('SIN_DATOS', $this->resultado($registrado, ['relacion' => 'padre', 'dni' => '1234']));
    }

    public function test_guarda_la_version_de_filiacion_con_la_que_se_comparo(): void
    {
        $acta = $this->actaNacimiento(['madre_dni' => '12345678', 'madre_dni_estado' => 'REGISTRADO']);
        $cruce = (new CruceParentescoService())->comparar($acta, ['relacion' => 'madre', 'dni' => '12345678']);
        $this->assertSame(2, $cruce['filiacion_version']);
    }
}
