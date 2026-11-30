<?php
// tests/bootstrap.php
// Arranque de la suite. Regla número uno: NUNCA contra la base de producción.
//
// La base sale de DB_NAME, igual que en la aplicación; si no está definida, se usa la de pruebas.
// Se fija ANTES de cargar config.php, porque config.php abre la conexión al cargarse y todos los
// modelos la reutilizan. Después se comprueba con SELECT DATABASE() a qué base quedó conectada:
// si no es una de pruebas, la suite se corta sin tocar nada.

if (getenv('DB_NAME') === false || getenv('DB_NAME') === '') {
    putenv('DB_NAME=proyecto_monterojo_pruebas');
}

require_once __DIR__ . '/../config/config.php';

$baseConectada = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if (stripos($baseConectada, 'pruebas') === false) {
    fwrite(STDERR, "\nLa suite solo corre contra una base de pruebas y está conectada a '{$baseConectada}'.\n"
        . "Creála con: DB_NAME=proyecto_monterojo_pruebas php scripts/crear_esquema_completo.php\n\n");
    exit(1);
}

// PHPUnit incluye este archivo dentro de un método suyo: $pdo no queda global sin esto.
$GLOBALS['pdo'] = $pdo;

// Los modelos que prueban las pruebas unitarias. Cada uno carga a su vez lo que necesita.
require_once __DIR__ . '/../modules/consolidados/model_consolidados_import.php';
require_once __DIR__ . '/../modules/ordenes_compra/model_ordenes_compra.php';
require_once __DIR__ . '/../modules/posiciones/model_posiciones.php';
require_once __DIR__ . '/../modules/productos/model_productos.php';
require_once __DIR__ . '/../modules/usuarios/model_usuarios.php';
require_once __DIR__ . '/../modules/historial/helper_rotulos_lista.php';

// Las pruebas HTTP hablan con un servidor aparte, levantado con la misma base de pruebas:
//   DB_NAME=proyecto_monterojo_pruebas php -S localhost:8092 -t C:\xampp\htdocs tests/servidor_pruebas.php
define('TEST_BASE_URL', rtrim(getenv('TEST_SERVIDOR') ?: 'http://localhost:8092', '/') . BASE_URL);

require_once __DIR__ . '/Support/ClienteHttp.php';
require_once __DIR__ . '/Support/DatosDePrueba.php';

// Si una corrida anterior se cortó a la mitad, sus datos 'test_auto_' siguen en la base.
DatosDePrueba::limpiarTodo($pdo);
