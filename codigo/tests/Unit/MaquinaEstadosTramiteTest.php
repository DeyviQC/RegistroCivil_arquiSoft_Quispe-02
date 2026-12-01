<?php

namespace Tests\Unit;

use App\Models\TramitePublico;
use PHPUnit\Framework\TestCase;

/** Pure rules of the request state machine (SPEC-07): no database, no framework. */
class MaquinaEstadosTramiteTest extends TestCase
{
    /** @return array<string, list<string>> */
    private function todas(): array
    {
        $todas = TramitePublico::TRANSICIONES;
        foreach (TramitePublico::TRANSICIONES_AUTOMATICAS as $desde => $hacia) {
            $todas[$desde] = array_merge($todas[$desde] ?? [], $hacia);
        }
        return $todas;
    }

    public function test_cada_transicion_parte_y_llega_a_un_estado_conocido(): void
    {
        foreach ($this->todas() as $desde => $destinos) {
            $this->assertArrayHasKey($desde, TramitePublico::ESTADOS, "Estado de origen desconocido: $desde");
            foreach ($destinos as $hacia) {
                $this->assertArrayHasKey($hacia, TramitePublico::ESTADOS, "Estado de destino desconocido: $hacia");
                $this->assertNotSame($desde, $hacia, "Un estado no debe transitar a sí mismo: $desde");
            }
        }
    }

    public function test_los_estados_finales_no_tienen_salida(): void
    {
        $todas = $this->todas();
        foreach (['LISTA', 'RECHAZADA', 'VENCIDA'] as $final) {
            $this->assertEmpty($todas[$final] ?? [], "$final es final y no debe cambiar.");
        }
    }

    public function test_el_personal_no_puede_publicar_ni_cobrar_solo_decidir(): void
    {
        foreach (TramitePublico::TRANSICIONES as $desde => $destinos) {
            $this->assertNotContains('LISTA', $destinos, 'Publicar el documento lo hace la firma, no una decisión.');
            $this->assertNotContains('PENDIENTE', $destinos, 'Confirmar el pago lo hace la pasarela, no el personal.');
        }
        $this->assertSame(['LISTA'], TramitePublico::TRANSICIONES_AUTOMATICAS['APROBADA']);
    }

    public function test_una_solicitud_sin_pagar_solo_puede_pagarse_o_vencer(): void
    {
        $this->assertSame(['PENDIENTE', 'VENCIDA'], $this->todas()['PENDIENTE_PAGO']);
    }
}
