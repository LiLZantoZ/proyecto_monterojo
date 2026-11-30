<?php
use PHPUnit\Framework\TestCase;

// El semáforo de vencimiento y la campana: vencido, 30 días o menos, 31 a 90 y más de 90.
// Los bordes son los que importan: un día de diferencia cambia el color y el aviso.
class SemaforoVencimientoTest extends TestCase {

    public function test_los_bordes_de_cada_color(): void {
        $this->assertSame('vencido', semaforoVencimiento(-30));
        $this->assertSame('vencido', semaforoVencimiento(-1));
        $this->assertSame('por_vencer', semaforoVencimiento(0), 'Vence hoy: todavía no está vencido');
        $this->assertSame('por_vencer', semaforoVencimiento(30));
        $this->assertSame('proximo', semaforoVencimiento(31));
        $this->assertSame('proximo', semaforoVencimiento(90), 'Los 90 días del aviso de la campana');
        $this->assertSame('vigente', semaforoVencimiento(91));
        $this->assertSame('vigente', semaforoVencimiento(3650));
    }

    public function test_sin_fecha_no_tiene_color(): void {
        $this->assertNull(semaforoVencimiento(null));
        $this->assertNull(semaforoVencimiento(''));
    }

    public function test_acepta_los_dias_como_texto_como_llegan_de_la_base(): void {
        $this->assertSame('por_vencer', semaforoVencimiento('15'));
        $this->assertSame('vencido', semaforoVencimiento('-2'));
    }
}
