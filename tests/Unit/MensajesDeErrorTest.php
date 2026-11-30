<?php
use PHPUnit\Framework\TestCase;

// Todo error tiene que decir QUÉ PASÓ y QUÉ HACER (config/errores.php). Las fallas del sistema,
// además, llevan un código de referencia para reclamar; los errores del usuario, no.
class MensajesDeErrorTest extends TestCase {

    private function errorDeBase(int $codigoMysql): PDOException {
        $e = new PDOException("SQLSTATE[HY000]: error {$codigoMysql}");
        $e->errorInfo = ['HY000', $codigoMysql, 'detalle'];
        return $e;
    }

    public function test_cada_error_de_la_base_tiene_mensaje_recomendacion_y_codigo_http(): void {
        $casos = [2002 => 503, 1062 => 409, 1451 => 409, 1452 => 409, 1048 => 422, 1406 => 422, 1366 => 422, 1146 => 500];
        foreach ($casos as $codigo => $http) {
            $info = explicarError($this->errorDeBase($codigo));
            $this->assertNotSame('', trim($info['mensaje']), "MySQL {$codigo} sin mensaje");
            $this->assertNotSame('', trim($info['recomendacion']), "MySQL {$codigo} sin recomendación");
            $this->assertSame($http, $info['http'], "MySQL {$codigo} con otro código HTTP");
        }
    }

    public function test_un_dato_repetido_es_un_error_del_usuario_y_no_una_falla(): void {
        $info = explicarError($this->errorDeBase(1062));
        $this->assertStringContainsString('ya existe', $info['mensaje']);
        $this->assertFalse($info['inesperado']);
    }

    public function test_la_estructura_desactualizada_es_una_falla_que_va_al_administrador(): void {
        $info = explicarError($this->errorDeBase(1146));
        $this->assertTrue($info['inesperado']);
        $this->assertStringContainsString('crear_esquema_completo.php', $info['recomendacion']);
    }

    public function test_reconoce_memoria_y_tiempo_agotados(): void {
        $this->assertSame(507, explicarError(new RuntimeException('Allowed memory size of 134217728 bytes exhausted'))['http']);
        $this->assertSame(504, explicarError(new RuntimeException('Maximum execution time of 30 seconds exceeded'))['http']);
    }

    public function test_lo_desconocido_es_inesperado_y_pide_avisar_con_el_codigo(): void {
        $info = explicarError(new LogicException('algo raro'));
        $this->assertTrue($info['inesperado']);
        $this->assertSame(500, $info['http']);
    }

    public function test_el_texto_de_una_linea_trae_la_recomendacion_y_el_codigo_solo_si_es_falla(): void {
        $falla = textoErrorConRecomendacion(explicarError(new LogicException('x')), 'E1234');
        $this->assertStringContainsString('Recomendación:', $falla);
        $this->assertStringContainsString('(Código: E1234)', $falla);

        $delUsuario = textoErrorConRecomendacion(explicarError($this->errorDeBase(1062)), 'E1234');
        $this->assertStringContainsString('Recomendación:', $delUsuario);
        $this->assertStringNotContainsString('Código:', $delUsuario, 'Un error que corrige el usuario no necesita código');
    }

    public function test_explica_por_que_no_llego_un_archivo_subido(): void {
        $this->assertSame(413, explicarErrorDeSubida(UPLOAD_ERR_INI_SIZE)['http']);
        $this->assertSame(400, explicarErrorDeSubida(UPLOAD_ERR_NO_FILE)['http']);
        $this->assertStringContainsString('cortado', explicarErrorDeSubida(UPLOAD_ERR_PARTIAL)['mensaje']);
    }
}
