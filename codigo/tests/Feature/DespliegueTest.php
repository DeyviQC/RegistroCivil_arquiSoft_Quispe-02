<?php

namespace Tests\Feature;

use App\Mail\EstadoTramiteMail;
use App\Models\{Acta, PagoTramite, Role, TramitePublico, User};
use App\Services\{ArchivosCompartidos, FirmaDocumentoService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Sprint 3 — despliegue híbrido (ADR-032): portal ciudadano en la nube y panel del
 * personal en el servidor de la municipalidad, con base y archivos compartidos.
 */
class DespliegueTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        foreach (['APP_MODO'] as $variable) {
            putenv($variable);
            unset($_ENV[$variable], $_SERVER[$variable]);
        }
        parent::tearDown();
    }

    /** Levanta de nuevo la aplicación con APP_MODO=portal: las rutas se registran al arrancar. */
    private function modoPortal(): void
    {
        putenv('APP_MODO=portal');
        $_ENV['APP_MODO'] = $_SERVER['APP_MODO'] = 'portal';
        $this->refreshApplication();
        $this->assertSame('portal', config('app.modo'));
    }

    public function test_el_modo_completo_es_el_predeterminado_y_conserva_el_panel(): void
    {
        $this->assertSame('completo', config('app.modo'));
        $this->get('/login')->assertOk();
        $this->get('/tramite')->assertOk();
    }

    public function test_el_modo_portal_solo_expone_las_rutas_publicas(): void
    {
        $this->modoPortal();

        $this->get('/')->assertRedirect('/tramite');
        $this->get('/tramite')->assertOk();
        $this->get('/tramite/seguimiento')->assertOk();
        $this->getJson('/api/v1/salud')->assertOk();
        $this->get('/api/documentacion')->assertOk();
        $this->get('/up')->assertOk();

        // Nada del personal existe en la nube: ni inicio de sesión, ni panel, ni API con token, ni firma.
        foreach (['/login', '/dashboard', '/actas', '/atencion-ciudadana', '/usuarios', '/auditoria', '/reportes', '/recuperar-contrasena'] as $ruta) {
            $this->get($ruta)->assertNotFound();
        }
        $this->postJson('/api/v1/auth/token', [])->assertNotFound();
        $this->getJson('/api/v1/actas')->assertNotFound();
        $this->getJson('/api/actas')->assertNotFound();
        $this->post('/firma-peru/1/1/parametros')->assertNotFound();

        $nombres = collect(app('router')->getRoutes()->getRoutesByName())->keys();
        $this->assertTrue($nombres->contains('portal.inicio'));
        $this->assertFalse($nombres->contains('login'));
        $this->assertFalse($nombres->contains('atencion.index'));
    }

    public function test_publicar_copia_el_firmado_al_disco_compartido_y_el_portal_lo_entrega_desde_ahi(): void
    {
        Storage::fake('local');
        Storage::fake('nube');
        config(['filesystems.compartido' => 'nube']);
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('slug', 'asistente')->firstOrFail());
        $this->actingAs($staff);
        $t = TramitePublico::create(['codigo' => (string) Str::uuid(), 'acta_id' => Acta::factory()->create()->id,
            'estado' => 'APROBADA', 'email' => 'prueba@example.test', 'email_verificado_at' => now(),
            'datos' => ['busqueda' => ['tipo' => 'NACIMIENTO', 'titular' => 'Persona de prueba']],
            'terminos_version' => 'test', 'aceptado_at' => now()]);
        PagoTramite::create(['tramite_publico_id' => $t->id, 'importe_centimos' => 1030, 'estado' => 'PAGADO', 'idempotencia' => (string) Str::uuid()]);

        Storage::disk('local')->put('private/preparado.pdf', '%PDF-1.4 preparado');
        $mock = $this->mock(FirmaDocumentoService::class);
        $mock->shouldReceive('preparar')->once()->andReturn(['preparado_ruta' => 'private/preparado.pdf', 'preparado_sha256' => hash('sha256', '%PDF-1.4 preparado')]);
        $mock->shouldReceive('verificar')->once()->andReturn(['integridad' => 'VERIFICADA', 'firmante' => 'Persona de prueba', 'confianza' => 'PENDIENTE_REVISION']);
        $this->post(route('entrega.preparar', $t), ['version' => 1, 'pagina' => 1, 'posicion' => 'inferior_derecha'])->assertSessionHasNoErrors();
        $this->post(route('entrega.cargar', $t), ['version' => 2, 'archivo' => UploadedFile::fake()->createWithContent('firmado.pdf', "%PDF-1.4 preparado\nfirmado\n%%EOF")])->assertSessionHasNoErrors();

        $ruta = $t->fresh()->datos['entrega']['firmado_ruta'];
        Storage::disk('nube')->assertMissing($ruta);
        $this->post(route('entrega.publicar', $t), ['version' => 3, 'revision_firma' => 1, 'sustento_firma' => 'Revisión de confianza y contenido en herramienta autorizada.'])->assertSessionHasNoErrors();
        Storage::disk('nube')->assertExists($ruta);

        // El portal lee solo del disco compartido: aunque el original local desaparezca, entrega la copia publicada.
        Storage::disk('local')->delete($ruta);
        $sesion = ['portal_acceso' => ['codigo' => $t->codigo, 'expira' => now()->addMinutes(30)->timestamp]];
        $respuesta = $this->withSession($sesion)->get(route('portal.documento'));
        $respuesta->assertOk()->assertDownload('mi-acta-firmada.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame("%PDF-1.4 preparado\nfirmado\n%%EOF", $respuesta->streamedContent());

        // Una copia alterada en la nube no se entrega.
        Storage::disk('nube')->put($ruta, '%PDF alterado');
        $this->withSession($sesion)->get(route('portal.documento'))->assertStatus(409);
    }

    public function test_con_disco_local_publicar_no_copia_nada(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/x.pdf', '%PDF');
        app(ArchivosCompartidos::class)->publicar('private/x.pdf');
        $this->assertSame('%PDF', app(ArchivosCompartidos::class)->leer('private/x.pdf'));
        $this->assertNull(app(ArchivosCompartidos::class)->leer('private/no-existe.pdf'));
    }

    public function test_publicar_falla_si_el_archivo_local_no_existe(): void
    {
        Storage::fake('local');
        Storage::fake('nube');
        config(['filesystems.compartido' => 'nube']);
        $this->expectException(\RuntimeException::class);
        app(ArchivosCompartidos::class)->publicar('private/no-existe.pdf');
    }

    public function test_sincronizar_copia_a_la_nube_los_archivos_previos_al_despliegue(): void
    {
        Storage::fake('local');
        Storage::fake('nube');
        Storage::disk('local')->put('private/entregas/1/firmado.pdf', '%PDF firmado');
        Storage::disk('local')->put('private/subsanaciones/1/dni.png', 'png');
        TramitePublico::create(['codigo' => (string) Str::uuid(), 'acta_id' => Acta::factory()->create()->id,
            'estado' => 'LISTA', 'email' => 'prueba@example.test', 'email_verificado_at' => now(),
            'datos' => ['entrega' => ['firmado_ruta' => 'private/entregas/1/firmado.pdf', 'revision' => ['usuario_id' => 1]],
                'subsanaciones' => [['texto' => 'Adjunto mi DNI', 'adjunto' => 'private/subsanaciones/1/dni.png'], ['texto' => 'Sin adjunto', 'adjunto' => null]]],
            'terminos_version' => 'test', 'aceptado_at' => now()]);

        $this->artisan('archivos:sincronizar')->expectsOutputToContain('no hay nada que copiar')->assertSuccessful();

        config(['filesystems.compartido' => 'nube']);
        $this->artisan('archivos:sincronizar')->expectsOutputToContain('Copiados: 2. No encontrados: 0.')->assertSuccessful();
        Storage::disk('nube')->assertExists(['private/entregas/1/firmado.pdf', 'private/subsanaciones/1/dni.png']);
        // Es idempotente.
        $this->artisan('archivos:sincronizar')->expectsOutputToContain('Copiados: 0.')->assertSuccessful();
    }

    public function test_los_enlaces_de_los_correos_apuntan_al_portal_publico(): void
    {
        config(['app.url' => 'http://laptop-municipal.local', 'portal.url_publica' => 'https://portal.example.test/']);
        $t = TramitePublico::create(['codigo' => (string) Str::uuid(), 'acta_id' => Acta::factory()->create()->id,
            'estado' => 'PENDIENTE', 'email' => 'prueba@example.test', 'email_verificado_at' => now(),
            'datos' => [], 'terminos_version' => 'test', 'aceptado_at' => now()]);

        $enlace = EstadoTramiteMail::enlaceDirecto($t);
        $this->assertStringStartsWith('https://portal.example.test/tramite/acceso/'.$t->codigo.'?expires=', $enlace);
        $this->assertSame('https://portal.example.test/tramite/seguimiento', \App\Support\UrlPortal::ruta('portal.seguimiento'));

        // El enlace firmado sigue siendo válido en el portal.
        $this->get(substr($enlace, strlen('https://portal.example.test')))->assertRedirect(route('portal.estado'));

        config(['portal.url_publica' => null]);
        $this->assertSame('http://laptop-municipal.local/tramite/seguimiento', \App\Support\UrlPortal::ruta('portal.seguimiento'));
    }
}
