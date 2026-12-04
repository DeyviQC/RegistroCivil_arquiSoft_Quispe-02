<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 3 — the municipal shield is the tab icon on the portal and on the login page, as on the panel. */
class IconoPestanaTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_portal_y_el_login_muestran_el_escudo_en_la_pestana(): void
    {
        foreach (['/tramite', '/login'] as $ruta) {
            $this->get($ruta)->assertOk()->assertSee('<link rel="icon" type="image/jpeg" href="'.asset('img/logo.jpg').'">', false);
        }
    }
}
