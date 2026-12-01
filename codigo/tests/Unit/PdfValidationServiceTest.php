<?php

namespace Tests\Unit;

use App\Services\PdfValidationService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** File checks before an act PDF is stored (SPEC-01), without touching storage or the database. */
class PdfValidationServiceTest extends TestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    public function test_acepta_un_pdf_real(): void
    {
        $resultado = (new PdfValidationService())->validar(UploadedFile::fake()->createWithContent('acta.pdf', self::PDF));
        $this->assertTrue($resultado['valido'], implode(' ', $resultado['errores']));
    }

    public function test_rechaza_un_archivo_que_solo_se_llama_pdf(): void
    {
        $resultado = (new PdfValidationService())->validar(UploadedFile::fake()->createWithContent('acta.pdf', 'MZ ejecutable disfrazado'));
        $this->assertFalse($resultado['valido']);
        $this->assertContains('El archivo está dañado o no es un PDF real.', $resultado['errores']);
    }

    public function test_rechaza_otra_extension_y_un_tamano_excesivo(): void
    {
        config(['actas.pdf_max_kb' => 1]);
        $resultado = (new PdfValidationService())->validar(UploadedFile::fake()->createWithContent('acta.png', self::PDF.str_repeat('x', 2048)));
        $this->assertFalse($resultado['valido']);
        $this->assertCount(2, array_filter($resultado['errores'], fn ($e) => str_contains($e, 'extensión') || str_contains($e, 'tamaño')));
    }

    public function test_la_huella_es_sha256_del_contenido(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('acta.pdf', self::PDF);
        $this->assertSame(hash('sha256', self::PDF), (new PdfValidationService())->calcularHash($archivo));
    }
}
