<?php
// tests/Support/DatosDePrueba.php
// Todo lo que crean las pruebas lleva el prefijo 'test_auto_' en la cédula, así se barre sin
// riesgo al terminar (y al arrancar, por si una corrida anterior se cortó).

class DatosDePrueba {
    public const PREFIJO = 'test_auto_';

    /** Crea una cuenta activa con el rol dado y devuelve id, cédula y contraseña en claro. */
    public static function crearUsuario(PDO $pdo, int $idRol, string $nombre, string $estado = 'Activo'): array {
        $cedula     = self::PREFIJO . bin2hex(random_bytes(4));
        $contrasena = 'Prueba-' . bin2hex(random_bytes(4));
        $pdo->prepare("INSERT INTO usuarios (nombre_usuario, cedula_usuario, contrasena_usuario, estado, id_rol)
                       VALUES (?, ?, ?, ?, ?)")
            ->execute([$nombre, $cedula, password_hash($contrasena, PASSWORD_DEFAULT), $estado, $idRol]);
        return ['id_usuario' => (int) $pdo->lastInsertId(), 'cedula' => $cedula, 'contrasena' => $contrasena, 'nombre' => $nombre];
    }

    public static function limpiarTodo(PDO $pdo): void {
        $prefijo = self::PREFIJO . '%';
        $pdo->prepare("DELETE FROM historial_actividades WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE cedula_usuario LIKE ?)")
            ->execute([$prefijo]);
        $pdo->prepare("DELETE FROM usuarios WHERE cedula_usuario LIKE ?")->execute([$prefijo]);
        foreach (['intentos_login_cuenta' => 'cedula_usuario'] as $tabla => $columna) {
            if ($pdo->query("SHOW TABLES LIKE '{$tabla}'")->fetchColumn() !== false) {
                $pdo->prepare("DELETE FROM {$tabla} WHERE {$columna} LIKE ?")->execute([$prefijo]);
            }
        }
    }
}
