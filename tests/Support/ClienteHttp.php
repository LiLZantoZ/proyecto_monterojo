<?php
// tests/Support/ClienteHttp.php
// Un navegador mínimo para las pruebas: guarda la cookie de sesión, NO sigue redirecciones (las
// pruebas comprueban adónde manda cada respuesta) y sabe leer el token CSRF de un formulario.

class ClienteHttp {
    private string $cookies;

    public function __construct() {
        $this->cookies = tempnam(sys_get_temp_dir(), 'monterojo_pruebas_');
    }

    public function __destruct() {
        @unlink($this->cookies);
    }

    public static function servidorDisponible(): bool {
        $ch = curl_init(TEST_BASE_URL . '/login');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 3]);
        curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $codigo > 0;
    }

    /** @return array{codigo:int, ubicacion:?string, cuerpo:string} */
    public function get(string $ruta): array {
        return $this->pedir('GET', $ruta);
    }

    /** @return array{codigo:int, ubicacion:?string, cuerpo:string} */
    public function post(string $ruta, array $datos): array {
        return $this->pedir('POST', $ruta, $datos);
    }

    public function tokenCsrfDe(string $html): ?string {
        return preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : null;
    }

    /**
     * Abre el formulario de login, toma su token y entra. Devuelve la respuesta del envío.
     * Desde el 2026-10-19 /login es una portada de perfiles; el formulario está en /login?perfil=…
     * (todos los perfiles usan el mismo: el acceso lo define la cédula).
     */
    public function iniciarSesion(string $cedula, string $contrasena): array {
        $token = $this->tokenCsrfDe($this->get('/login?perfil=administrador')['cuerpo']);
        return $this->post('/login/entrar', [
            'csrf_token'         => (string) $token,
            'cedula_usuario'     => $cedula,
            'contrasena_usuario' => $contrasena,
        ]);
    }

    private function pedir(string $metodo, string $ruta, array $datos = []): array {
        $ch = curl_init(TEST_BASE_URL . $ruta);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $this->cookies,
            CURLOPT_COOKIEFILE     => $this->cookies,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($datos));
        }
        $respuesta = (string) curl_exec($ch);
        $codigo    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $tamano    = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $cabeceras = substr($respuesta, 0, $tamano);
        $ubicacion = preg_match('/^Location:\s*(.+)$/mi', $cabeceras, $m) ? trim($m[1]) : null;
        return ['codigo' => $codigo, 'ubicacion' => $ubicacion, 'cuerpo' => substr($respuesta, $tamano)];
    }
}
