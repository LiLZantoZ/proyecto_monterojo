<?php
use PHPUnit\Framework\TestCase;

// Una instalación desde cero (scripts/crear_esquema_completo.php sobre una base vacía) tiene que
// quedar igual que producción en lo que no son datos: tablas, posiciones, roles y permisos.
// Antes del 2026-10-19 la instalación desde cero se cortaba en posiciones_estibas: esta prueba
// existe para que no vuelva a pasar sin que nadie se entere.
class EsquemaYPermisosTest extends TestCase {
    private PDO $pdo;

    protected function setUp(): void {
        $this->pdo = $GLOBALS['pdo'];
    }

    public function test_la_instalacion_desde_cero_crea_todas_las_tablas_del_sistema(): void {
        $tablas = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $esenciales = ['usuarios', 'roles', 'permisos', 'rolespermisos', 'historial_actividades',
            'maestro_productos', 'maestro_exito', 'consolidado_lineas', 'consolidado_mr', 'vehiculos',
            'posiciones', 'posiciones_estibas', 'productos', 'movimientos', 'pedidos_lineas',
            'pedidos_inventario', 'formato_conciliador', 'notificaciones'];
        foreach ($esenciales as $tabla) {
            $this->assertContains($tabla, $tablas, "Falta la tabla {$tabla} después de crear el esquema");
        }
        $this->assertGreaterThanOrEqual(43, count($tablas));
    }

    public function test_crea_las_1856_posiciones_y_volver_a_correrlo_no_duplica(): void {
        $antes = (int) $this->pdo->query('SELECT COUNT(*) FROM posiciones')->fetchColumn();
        $this->assertSame(1856, $antes);

        generarPosicionesBodega($this->pdo);

        $this->assertSame(1856, (int) $this->pdo->query('SELECT COUNT(*) FROM posiciones')->fetchColumn(),
            'Generar las posiciones de nuevo no puede crear repetidas');
        $ubicaciones = $this->pdo->query('SELECT ubicacion FROM posiciones')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(estructuraPosiciones()[0][4], 'R1M1N1A1');
        $this->assertEqualsCanonicalizing(array_column(estructuraPosiciones(), 4), $ubicaciones);
    }

    // Los mismos números que tiene producción el 2026-10-19: 37 permisos; Administrador con todos,
    // Visitante con Inicio y Consolidado MR, y Facturación solo con Enlazar facturas.
    public function test_los_roles_quedan_con_los_permisos_de_produccion(): void {
        $this->assertSame(37, (int) $this->pdo->query('SELECT COUNT(*) FROM permisos')->fetchColumn());

        $porRol = function (int $idRol): array {
            $stmt = $this->pdo->prepare('SELECT p.nombre_permiso FROM rolespermisos rp JOIN permisos p USING (id_permiso) WHERE rp.id_rol = ?');
            $stmt->execute([$idRol]);
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        };

        $this->assertCount(37, $porRol(1), 'El Administrador tiene todos los permisos');
        $this->assertEqualsCanonicalizing(['modulo_consolidado_mr', 'modulo_inicio'], $porRol(2));
        $this->assertSame(['modulo_enlazar_facturas'], $porRol(3),
            'Facturación solo enlaza facturas: no ve el Inicio ni puede cambiar ni quitar enlaces');
    }
}
