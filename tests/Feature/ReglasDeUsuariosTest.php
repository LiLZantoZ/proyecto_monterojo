<?php
use PHPUnit\Framework\TestCase;

// Las reglas de Administrar usuarios que no se pueden perder:
//   · nadie elimina su propia cuenta;
//   · nunca queda el sistema sin una cuenta activa que administre usuarios.
class ReglasDeUsuariosTest extends TestCase {
    private PDO $pdo;

    protected function setUp(): void {
        $this->pdo = $GLOBALS['pdo'];
        DatosDePrueba::limpiarTodo($this->pdo);
    }

    protected function tearDown(): void {
        DatosDePrueba::limpiarTodo($this->pdo);
    }

    public function test_nadie_puede_eliminar_su_propia_cuenta(): void {
        $admin = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin que se borra');
        DatosDePrueba::crearUsuario($this->pdo, 1, 'Otro admin');

        $r = eliminarUsuario($this->pdo, $admin['id_usuario'], $admin['id_usuario']);

        $this->assertFalse($r['exito']);
        $this->assertStringContainsString('propia cuenta', $r['mensaje']);
        $this->assertNotEmpty(obtenerUsuario($this->pdo, $admin['id_usuario']), 'La cuenta tiene que seguir existiendo');
    }

    public function test_no_se_puede_eliminar_la_unica_cuenta_que_administra_usuarios(): void {
        // Si hubiera otros administradores en la base de pruebas, la regla no se dispararía:
        // se comprueba que la cuenta de la prueba sea la única.
        $unico = DatosDePrueba::crearUsuario($this->pdo, 1, 'Único admin');
        $facturacion = DatosDePrueba::crearUsuario($this->pdo, 3, 'Facturación');
        $this->assertSame([$unico['id_usuario']], idsAdministradoresActivos($this->pdo));

        $r = eliminarUsuario($this->pdo, $unico['id_usuario'], $facturacion['id_usuario']);

        $this->assertFalse($r['exito']);
        $this->assertStringContainsString('única cuenta activa', $r['mensaje']);
    }

    public function test_un_administrador_si_puede_eliminar_otra_cuenta(): void {
        $admin = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin');
        $otra  = DatosDePrueba::crearUsuario($this->pdo, 3, 'Cuenta que sobra');

        $r = eliminarUsuario($this->pdo, $otra['id_usuario'], $admin['id_usuario']);

        $this->assertTrue($r['exito'], $r['mensaje']);
        $this->assertEmpty(obtenerUsuario($this->pdo, $otra['id_usuario']), 'La cuenta tenía que desaparecer');
    }

    public function test_una_cuenta_inactiva_no_cuenta_como_administrador(): void {
        $activo   = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin activo');
        DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin dado de baja', 'Inactivo');

        $this->assertSame([$activo['id_usuario']], idsAdministradoresActivos($this->pdo));
    }
}
