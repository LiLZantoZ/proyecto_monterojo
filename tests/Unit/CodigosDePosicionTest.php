<?php
use PHPUnit\Framework\TestCase;

// La bodega: 8 racks × 12 módulos; los módulos 1 a 11 tienen 5 niveles y el 12 solo los de arriba
// (N3, N4 y N5); cada nivel tiene A1, A2, B1 y B2. En total (11×5+3)×4×8 = 1.856 posiciones.
class CodigosDePosicionTest extends TestCase {

    public function test_arma_el_codigo_r_m_n_lugar(): void {
        $this->assertSame('R1M1N1A1', codigoPosicion(1, 1, 1, 'A1'));
        $this->assertSame('R8M12N5B2', codigoPosicion(8, 12, 5, 'b2'));
    }

    public function test_el_modulo_12_solo_tiene_los_niveles_3_4_y_5(): void {
        $this->assertSame([3, 4, 5], nivelesDelModuloPosiciones(12));
        $this->assertSame([1, 2, 3, 4, 5], nivelesDelModuloPosiciones(1));
    }

    public function test_lee_el_codigo_como_venia_escrito_a_mano(): void {
        $this->assertSame([1, 1, 1, 'A1'], leerCodigoPosicion('R1M1N1A1'));
        $this->assertSame([1, 1, 1, 'A1'], leerCodigoPosicion('r1 m1 n1 a1'));
        $this->assertSame([3, 7, 2, 'B1'], leerCodigoPosicion('3M7N2B1'), 'En la hoja escrita a mano faltaba la R');
        $this->assertSame([8, 12, 5, 'B2'], leerCodigoPosicion('R8-M12-N5-B2'));
    }

    public function test_rechaza_posiciones_que_no_existen(): void {
        $this->assertNull(leerCodigoPosicion('R9M1N1A1'), 'No hay rack 9');
        $this->assertNull(leerCodigoPosicion('R1M13N1A1'), 'No hay módulo 13');
        $this->assertNull(leerCodigoPosicion('R1M12N1A1'), 'El módulo 12 no tiene nivel 1');
        $this->assertNull(leerCodigoPosicion('R1M1N6A1'), 'No hay nivel 6');
        $this->assertNull(leerCodigoPosicion('R1M1N1C1'), 'Solo existen A1, A2, B1 y B2');
        $this->assertNull(leerCodigoPosicion('cualquier texto'));
    }

    public function test_la_estructura_tiene_las_1856_posiciones_sin_repetir(): void {
        $todas   = estructuraPosiciones();
        $codigos = array_column($todas, 4);
        $this->assertCount(1856, $todas);
        $this->assertCount(1856, array_unique($codigos));
        $this->assertSame('R1M1N1A1', $codigos[0]);
        $this->assertSame('R8M12N5B2', end($codigos));
        foreach ($codigos as $codigo) {
            $this->assertNotNull(leerCodigoPosicion($codigo), "{$codigo} tiene que poder leerse de vuelta");
        }
    }
}
