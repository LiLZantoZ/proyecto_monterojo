<?php
use PHPUnit\Framework\TestCase;

// Unidades → cajas y saldos, y las unidades por caja sacadas del nombre del material de SAP.
// Si cualquiera de las dos cuentas se corre, el elevador baja de más o de menos y los rótulos
// salen con otra numeración.
class CajasYEmpaqueTest extends TestCase {

    public function test_parte_las_unidades_en_cajas_completas_y_saldo(): void {
        $this->assertSame(['unidades' => 50, 'cajas' => 2, 'saldos' => 10, 'sin_maestro' => false], desglosarCajas(50, 20));
        $this->assertSame(['unidades' => 8, 'cajas' => 0, 'saldos' => 8, 'sin_maestro' => false], desglosarCajas(8, 12));
        $this->assertSame(['unidades' => 96, 'cajas' => 1, 'saldos' => 0, 'sin_maestro' => false], desglosarCajas(96, 96));
    }

    // Sin maestro no hay cajas que calcular: tiene que decir "no sé" (null), nunca un cero, que
    // se leería como "no lleva ninguna caja".
    public function test_sin_unidades_por_caja_devuelve_null_y_no_cero(): void {
        foreach ([null, 0, '', -5] as $sinDato) {
            $r = desglosarCajas(40, $sinDato);
            $this->assertTrue($r['sin_maestro']);
            $this->assertNull($r['cajas']);
            $this->assertNull($r['saldos']);
            $this->assertSame(40, $r['unidades']);
        }
    }

    public function test_lee_el_empaque_px_y_bx_de_la_denominacion(): void {
        $this->assertSame(['presentacion' => 'PX20', 'unidades_por_caja' => 20], empaqueDelNombre('PAPAS SAL ROSADA MR 100G PX20'));
        // BX6x16: displays de 16, la caja que se mueve es la de 16.
        $this->assertSame(['presentacion' => 'BX6x16', 'unidades_por_caja' => 16], empaqueDelNombre('PAPAS LIMA LIMÓN MR 25G BX6x16'));
        $this->assertSame(['presentacion' => 'PX96', 'unidades_por_caja' => 96], empaqueDelNombre('papas crema y cebolla 25g px96'));
    }

    public function test_lee_el_empaque_del_texto_breve_caj_y_bol(): void {
        $this->assertSame(['presentacion' => 'PX20', 'unidades_por_caja' => 20], empaqueDelNombre('PAPAS SAL 100G CAJ X20'));
        $this->assertSame(['presentacion' => 'BX6x18', 'unidades_por_caja' => 18], empaqueDelNombre('MINI GALLETAS 30G BOL X6X18'));
    }

    // El texto breve abreviado "CAJ X1108" (en realidad PX108) no puede convertirse en 1.108 por caja.
    public function test_no_inventa_empaques_de_cuatro_cifras_ni_lee_nombres_sin_empaque(): void {
        $this->assertNull(empaqueDelNombre('MINI GALL FRUT ROJO UAU 30G BT CAJ X1108'));
        $this->assertNull(empaqueDelNombre('PRODUCTO SIN EMPAQUE AL FINAL'));
        $this->assertNull(empaqueDelNombre(''));
    }
}
