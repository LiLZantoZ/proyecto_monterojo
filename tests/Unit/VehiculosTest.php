<?php
use PHPUnit\Framework\TestCase;

// El carro de cada orden de compra: el de MENOR capacidad donde entran el peso y el volumen.
// La flota llega ordenada de menor a mayor, como la devuelve vehiculos().
class VehiculosTest extends TestCase {

    private array $flota = [
        ['nombre' => 'CARRY',              'peso_kg' => 700,  'm3' => 4],
        ['nombre' => 'NHR',                'peso_kg' => 1800, 'm3' => 14],
        ['nombre' => 'TURBO 6 SECA 2.800', 'peso_kg' => 2800, 'm3' => 25],
        ['nombre' => 'TURBO 6 SECA 7.500', 'peso_kg' => 7500, 'm3' => 20],
        ['nombre' => 'SENCILLO',           'peso_kg' => 9000, 'm3' => 40],
    ];

    public function test_elige_el_vehiculo_mas_chico_donde_entra_la_carga(): void {
        $this->assertSame('CARRY', vehiculoParaCarga(500, 3, $this->flota)['nombre']);
        $this->assertSame('NHR', vehiculoParaCarga(701, 3, $this->flota)['nombre']);
        $this->assertSame('TURBO 6 SECA 2.800', vehiculoParaCarga(2000, 22, $this->flota)['nombre']);
    }

    // Hace falta que entren LAS DOS cosas: mucho volumen con poco peso no cabe en el de 7.500 kg.
    public function test_exige_que_entren_el_peso_y_el_volumen_a_la_vez(): void {
        $this->assertSame('SENCILLO', vehiculoParaCarga(3000, 24, $this->flota)['nombre']);
        $this->assertSame('TURBO 6 SECA 7.500', vehiculoParaCarga(3000, 19, $this->flota)['nombre']);
    }

    public function test_el_limite_exacto_todavia_entra(): void {
        $this->assertSame('CARRY', vehiculoParaCarga(700, 4, $this->flota)['nombre']);
    }

    public function test_si_no_entra_en_ninguno_avisa_con_null(): void {
        $this->assertNull(vehiculoParaCarga(9001, 1, $this->flota));
        $this->assertNull(vehiculoParaCarga(100, 41, $this->flota));
        $this->assertNull(vehiculoParaCarga(100, 1, []));
    }

    public function test_para_todo_el_viaje_calcula_cuantos_viajes_harian_falta(): void {
        $this->assertSame(['vehiculo' => $this->flota[1], 'viajes' => 1], vehiculoParaTodo(1500, 10, $this->flota));
        $r = vehiculoParaTodo(20000, 30, $this->flota);
        $this->assertSame('SENCILLO', $r['vehiculo']['nombre']);
        $this->assertSame(3, $r['viajes'], '20.000 kg en un vehículo de 9.000 kg son 3 viajes');
        $this->assertNull(vehiculoParaTodo(100, 1, []));
    }
}
