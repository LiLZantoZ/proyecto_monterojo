<?php
use PHPUnit\Framework\TestCase;

// Lo que llega del navegador antes de imprimir rótulos, y la regla de contraseñas de Usuarios.
class RotulosYContrasenasTest extends TestCase {

    public function test_un_rotulo_sin_ningun_dato_se_salta(): void {
        $lista = normalizarListaDeRotulos([
            ['pv' => '', 'oc' => '', 'producto' => ''],
            ['oc' => '4500123', 'numero' => 1, 'total' => 1],
            'no soy un rótulo',
        ]);
        $this->assertCount(1, $lista);
        $this->assertSame('4500123', $lista[0]['oc']);
    }

    // "CAJ 5 DE 3" no existe: el total nunca queda por debajo del número de la caja.
    public function test_el_total_nunca_es_menor_que_el_numero_de_caja(): void {
        $r = normalizarListaDeRotulos([['pv' => 'TIENDA 1', 'numero' => 5, 'total' => 3]])[0];
        $this->assertSame(5, $r['numero']);
        $this->assertSame(5, $r['total']);
    }

    public function test_acota_numeros_y_cantidad_de_rotulos(): void {
        $r = normalizarListaDeRotulos([['pv' => 'T', 'numero' => 0, 'total' => 5000]])[0];
        $this->assertSame(1, $r['numero']);
        $this->assertSame(999, $r['total']);

        $muchos = array_fill(0, 1100, ['pv' => 'T', 'numero' => 1, 'total' => 1]);
        $this->assertCount(ROTULOS_MAXIMO_POR_TRABAJO, normalizarListaDeRotulos($muchos),
            'Un POST armado por fuera no puede pedir más de 500 etiquetas');
    }

    public function test_el_codigo_de_barras_de_la_caja_queda_limpio(): void {
        $this->assertSame('4500123-7701234567890-3', identificadorDeCajaRotulo('45-00 123', '770-1234567890', '3'));
        $this->assertSame('OC1-EXITOCOLINA-12', identificadorDeCajaRotulo('OC.1', 'EXITO COLINA', 12));
    }

    public function test_la_contrasena_pide_ocho_caracteres_y_confirmacion_igual(): void {
        $this->assertNull(validarContrasenaUsuario('Segura123', 'Segura123', true));
        $this->assertNotNull(validarContrasenaUsuario('corta', 'corta', true));
        $this->assertNotNull(validarContrasenaUsuario('Segura123', 'Segura124', true));
        $this->assertNotNull(validarContrasenaUsuario('', '', true), 'Al crear, la contraseña es obligatoria');
        $this->assertNull(validarContrasenaUsuario('', '', false), 'Al editar, vacía = no se cambia');
    }
}
