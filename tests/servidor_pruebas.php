<?php
// tests/servidor_pruebas.php
// Enrutador para el servidor web de PHP (php -S), que no lee el .htaccess. Reproduce sus reglas
// para que las pruebas HTTP vean lo mismo que ve un usuario con Apache:
//   · vendor, logs, backups, cumplidos y .git → 403
//   · todo modules/*.php y toda dirección que no sea un archivo → index.php (el enrutador)
//   · los demás archivos (CSS, JS, imágenes, public/) se sirven tal cual
//
// Uso:  DB_NAME=proyecto_monterojo_pruebas php -S localhost:8092 -t C:\xampp\htdocs tests/servidor_pruebas.php

$raizProyecto = dirname(__DIR__);
$baseUrl      = '/' . basename($raizProyecto);
$camino       = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

if (stripos($camino, $baseUrl) !== 0) {
    return false;   // otra carpeta de htdocs: no es asunto de este enrutador
}
$relativo = substr($camino, strlen($baseUrl));

if (preg_match('#^/(vendor|logs|backups|cumplidos|\.vscode|\.git)(/|$)#i', $relativo)
    || preg_match('#(^|/)(composer\.(json|lock)|\.env|README\.md)$#i', $relativo)) {
    http_response_code(403);
    echo 'Prohibido';
    return true;
}

$archivo = $raizProyecto . $relativo;
if ($relativo !== '' && $relativo !== '/' && is_file($archivo) && !preg_match('#^/modules/.*\.php$#i', $relativo)) {
    return false;   // archivo real: lo sirve el servidor
}

chdir($raizProyecto);
$_SERVER['SCRIPT_NAME'] = $baseUrl . '/index.php';
require $raizProyecto . '/index.php';
