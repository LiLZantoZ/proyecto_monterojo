<?php
use PHPUnit\Framework\TestCase;

// Lo que ve alguien desde el navegador: el login, la protección de las pantallas, el CSRF, los
// permisos por rol y las carpetas bloqueadas. Corre contra el servidor de pruebas (puerto 8092).
class AccesoHttpTest extends TestCase {
    private PDO $pdo;

    public static function setUpBeforeClass(): void {
        if (!ClienteHttp::servidorDisponible()) {
            self::markTestSkipped('No responde el servidor de pruebas en ' . TEST_BASE_URL . ' (ver tests/LEEME.md).');
        }
    }

    protected function setUp(): void {
        $this->pdo = $GLOBALS['pdo'];
        DatosDePrueba::limpiarTodo($this->pdo);
    }

    protected function tearDown(): void {
        DatosDePrueba::limpiarTodo($this->pdo);
    }

    public function test_la_portada_muestra_una_tarjeta_por_perfil(): void {
        $r = (new ClienteHttp())->get('/login');
        $this->assertSame(200, $r['codigo']);
        foreach (['administrador', 'visitante', 'facturacion'] as $perfil) {
            $this->assertStringContainsString("login?perfil={$perfil}", $r['cuerpo'], "Falta la tarjeta de {$perfil}");
        }
    }

    public function test_el_formulario_de_login_abre_y_trae_su_token_csrf(): void {
        $r = (new ClienteHttp())->get('/login?perfil=facturacion');
        $this->assertSame(200, $r['codigo']);
        $this->assertStringContainsString('name="cedula_usuario"', $r['cuerpo']);
        $this->assertNotNull((new ClienteHttp())->tokenCsrfDe($r['cuerpo']));
    }

    public function test_sin_sesion_una_pantalla_protegida_manda_al_login(): void {
        foreach (['/posiciones', '/consolidado-mr', '/usuarios', '/pedidos'] as $ruta) {
            $r = (new ClienteHttp())->get($ruta);
            $this->assertContains($r['codigo'], [301, 302, 303], "{$ruta} se abrió sin sesión");
            $this->assertStringContainsString('/login', (string) $r['ubicacion'], "{$ruta} no manda al login");
        }
    }

    public function test_una_direccion_que_no_existe_responde_404(): void {
        $this->assertSame(404, (new ClienteHttp())->get('/esta-pantalla-no-existe')['codigo']);
    }

    public function test_las_carpetas_internas_no_se_sirven(): void {
        foreach (['/vendor/autoload.php', '/logs/', '/backups/', '/composer.json'] as $ruta) {
            $this->assertSame(403, (new ClienteHttp())->get($ruta)['codigo'], "{$ruta} quedó a la vista");
        }
    }

    public function test_el_login_sin_token_csrf_se_rechaza_aunque_la_clave_sea_correcta(): void {
        $u = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin CSRF');
        $cliente = new ClienteHttp();
        $cliente->get('/login?perfil=administrador');
        $r = $cliente->post('/login/entrar', ['cedula_usuario' => $u['cedula'], 'contrasena_usuario' => $u['contrasena']]);

        $this->assertNotSame(200, $cliente->get('/posiciones')['codigo'], 'Sin token CSRF no puede abrirse la sesión');
        $this->assertContains($r['codigo'], [302, 403]);
    }

    public function test_una_clave_equivocada_no_abre_sesion(): void {
        $u = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin clave mala');
        $cliente = new ClienteHttp();
        $r = $cliente->iniciarSesion($u['cedula'], 'no-es-la-clave');

        $this->assertSame(302, $r['codigo']);
        $this->assertStringContainsString('/login', (string) $r['ubicacion']);
        $this->assertNotSame(200, $cliente->get('/posiciones')['codigo']);
    }

    public function test_una_cuenta_inactiva_no_entra_ni_con_la_clave_correcta(): void {
        $u = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin de baja', 'Inactivo');
        $r = (new ClienteHttp())->iniciarSesion($u['cedula'], $u['contrasena']);
        $this->assertStringContainsString('usuario_inactivo', (string) $r['ubicacion']);
    }

    public function test_el_administrador_entra_y_abre_sus_pantallas(): void {
        $u = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin de prueba');
        $cliente = new ClienteHttp();
        $r = $cliente->iniciarSesion($u['cedula'], $u['contrasena']);
        $this->assertSame(302, $r['codigo']);
        $this->assertStringNotContainsString('error=', (string) $r['ubicacion']);

        foreach (['/posiciones', '/consolidado-mr', '/usuarios', '/trazabilidad'] as $ruta) {
            $this->assertSame(200, $cliente->get($ruta)['codigo'], "El Administrador no pudo abrir {$ruta}");
        }
    }

    // Facturación tiene un único permiso: Enlazar facturas. Cualquier otra pantalla le queda cerrada.
    public function test_facturacion_solo_abre_enlazar_facturas(): void {
        $u = DatosDePrueba::crearUsuario($this->pdo, 3, 'Facturación de prueba');
        $cliente = new ClienteHttp();
        $cliente->iniciarSesion($u['cedula'], $u['contrasena']);

        $this->assertSame(200, $cliente->get('/enlazar-facturas')['codigo']);
        foreach (['/posiciones', '/usuarios', '/consolidado-mr', '/trazabilidad'] as $ruta) {
            $this->assertNotSame(200, $cliente->get($ruta)['codigo'], "Facturación pudo abrir {$ruta}");
        }
    }

    public function test_entrar_queda_registrado_en_trazabilidad(): void {
        $u = DatosDePrueba::crearUsuario($this->pdo, 1, 'Admin trazado');
        (new ClienteHttp())->iniciarSesion($u['cedula'], $u['contrasena']);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM historial_actividades WHERE id_usuario = ?');
        $stmt->execute([$u['id_usuario']]);
        $this->assertGreaterThan(0, (int) $stmt->fetchColumn(), 'El inicio de sesión no quedó en la trazabilidad');
    }
}
