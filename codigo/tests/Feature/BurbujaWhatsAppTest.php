<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 3 — floating WhatsApp help button on the public portal. */
class BurbujaWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_con_numero_configurado_el_portal_muestra_la_burbuja(): void
    {
        config(['portal.whatsapp_contacto' => '+51 999 888 777']);

        $this->get('/tramite')->assertOk()
            ->assertSee('class="burbuja-whatsapp"', false)
            ->assertSee('https://wa.me/51999888777?text=', false);
        $this->get('/tramite/seguimiento')->assertOk()->assertSee('class="burbuja-whatsapp"', false);
    }

    public function test_sin_numero_o_con_un_valor_invalido_no_se_muestra(): void
    {
        config(['portal.whatsapp_contacto' => null]);
        $this->get('/tramite')->assertOk()->assertDontSee('burbuja-whatsapp', false);

        config(['portal.whatsapp_contacto' => 'javascript:alert(1)']);
        $this->get('/tramite')->assertOk()->assertDontSee('burbuja-whatsapp', false);
    }
}
