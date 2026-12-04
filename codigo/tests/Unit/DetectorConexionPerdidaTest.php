<?php

namespace Tests\Unit;

use App\Support\DetectorConexionPerdida;
use Illuminate\Contracts\Database\LostConnectionDetector;
use PDOException;
use Tests\TestCase;

/** Sprint 3 — the panel reconnects when Windows reports the dropped Azure connection in Spanish. */
class DetectorConexionPerdidaTest extends TestCase
{
    public function test_el_contenedor_usa_el_detector_del_sistema(): void
    {
        $this->assertInstanceOf(DetectorConexionPerdida::class, app(LostConnectionDetector::class));
    }

    public function test_un_corte_reportado_por_windows_en_espanol_se_reconoce(): void
    {
        $detector = new DetectorConexionPerdida;
        $this->assertTrue($detector->causedByLostConnection(new PDOException('PDO::connect(): SSL: Se ha forzado la interrupción de una conexión existente por el host remoto')));
        $this->assertTrue($detector->causedByLostConnection(new PDOException('SSL: Se ha anulado una conexión establecida por el software en su equipo host')));
        // Laravel's own English messages still work.
        $this->assertTrue($detector->causedByLostConnection(new PDOException('SSL connection has been closed unexpectedly')));
    }

    public function test_un_tiempo_de_espera_o_un_error_de_sql_no_se_reintenta(): void
    {
        $detector = new DetectorConexionPerdida;
        // Firewall block: retrying only doubles the wait.
        $this->assertFalse($detector->causedByLostConnection(new PDOException('SQLSTATE[HY000] [2002] Se produjo un error durante el intento de conexión ya que la parte conectada no respondió adecuadamente tras un periodo de tiempo')));
        $this->assertFalse($detector->causedByLostConnection(new PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'x'")));
    }
}
