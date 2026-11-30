# Pruebas del Sistema Monterojo

48 pruebas automáticas con PHPUnit 11. Corren **siempre contra una base de pruebas**
(`proyecto_monterojo_pruebas`): `tests/bootstrap.php` revisa con `SELECT DATABASE()` a qué base quedó
conectado y se niega a arrancar si no es una de pruebas. La base de producción nunca se toca.

| Carpeta | Qué prueba | Necesita |
|---|---|---|
| `tests/Unit` | Cálculos puros: cajas y saldos, empaque desde el nombre de SAP, vehículo por orden, códigos de posición, semáforo de vencimiento, mensajes de error, rótulos y contraseñas | Nada (ni base ni servidor) |
| `tests/Feature` (base) | Que la instalación desde cero quede como producción (tablas, 1.856 posiciones, roles y permisos) y las reglas de Administrar usuarios | La base de pruebas |
| `tests/Feature/AccesoHttpTest.php` | Lo que ve el navegador: portada y login, CSRF, pantallas protegidas, permisos por rol, carpetas bloqueadas y trazabilidad del ingreso | El servidor de pruebas (si no responde, se omiten) |

## Cómo correrlas

1. Crear la base de pruebas (una vez; es idempotente):

```bash
DB_NAME=proyecto_monterojo_pruebas php scripts/crear_esquema_completo.php
```

2. Levantar el servidor de pruebas, en otra terminal, desde `C:\xampp\htdocs`:

```bash
DB_NAME=proyecto_monterojo_pruebas php -S localhost:8092 -t C:\xampp\htdocs proyecto_monterojo/tests/servidor_pruebas.php
```

3. Correr la suite desde la carpeta del proyecto:

```bash
php vendor/bin/phpunit
```

Solo las unitarias: `php vendor/bin/phpunit --testsuite Unit`. Informe legible: `--testdox`.

## Reglas

- Todo lo que crea una prueba lleva el prefijo `test_auto_` en la cédula y se borra al terminar
  (y al arrancar, por si una corrida anterior se cortó).
- `tests/servidor_pruebas.php` reproduce las reglas del `.htaccess` para el servidor de PHP,
  que no lo lee: carpetas internas bloqueadas y todo lo demás por `index.php`.
- PHPUnit es dependencia de desarrollo: en el servidor se instala con `composer install --no-dev`.
