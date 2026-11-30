<?php
// modules/inicio/dashboard.php
// El panel de inicio: lo primero que se ve después de entrar.
//
// Es UNO solo para todos los roles. El sistema de bodega tiene tres paneles casi idénticos, y esa
// lista de "qué rol va a qué panel" está copiada en cuatro archivos: cuando se desincronizan, el
// panel devuelve al usuario al login y el login lo devuelve al panel, en bucle. Acá lo que cambia
// entre un rol y otro son los módulos que le aparecen en el menú, no la pantalla de inicio; si
// algún día un rol necesita la suya, el desvío se agrega en urlPanelDelRol() (config/config.php)
// y en ningún otro lado.

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../consolidados/model_consolidados.php';

// Sin el Inicio (2026-10-19, rol Facturación), a su módulo. Si no tiene ningún otro, se queda acá.
if (!tienePermiso('modulo_inicio') && urlPanelDelRol() !== BASE_URL . '/inicio') {
    header('Location: ' . urlPanelDelRol());
    exit();
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';

// El estado real del sistema. Sin esto el panel es una tarjeta con un nombre y nada más, y hay
// que entrar módulo por módulo para saber si hay algo pendiente.
//
// Ya no depende de "la carga vigente": los archivos se acumulan (ver importarConsolidado en
// model_consolidados_import.php) y esto resume TODO lo pendiente, sea de una carga o de diez.
$porCedi = consolidadoPorCedi($pdo);
$estado  = null;

if ($porCedi) {
    $totales = ['unidades' => 0, 'cajas' => 0];
    foreach ($porCedi as $filas) {
        $t = totalesDelGrupo($filas);
        $totales['unidades'] += $t['unidades'];
        $totales['cajas']    += $t['cajas'];
    }

    $estado = [
        'cedis'       => count($porCedi),
        'unidades'    => $totales['unidades'],
        'cajas'       => $totales['cajas'],
        'sin_maestro' => pluSinMaestro($pdo),
    ];
}

// La foto de campaña de la cabecera. Si todavía no está en disco, la tarjeta muestra el logo
// sobre negro en su lugar (ver imagenDeMarca en config/config.php).
$hero = imagenDeMarca('bienvenida.jpg');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicio · <?php echo htmlspecialchars(NOMBRE_SISTEMA); ?></title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
</head>
<body<?php atributosDelCuerpo(); ?>>

<div class="app-shell">

    <?php
    // El sidebar va DESPUÉS del <!DOCTYPE html> a propósito: incluirlo antes hace que el
    // navegador reciba HTML por delante de la declaración de tipo de documento y entre en Quirks
    // Mode, donde buena parte de la hoja de estilos se comporta distinto sin avisar.
    include __DIR__ . '/layout/sidebar.php';
    ?>

    <div class="content-area">
        <div class="panel-inicio">

            <div class="welcome-box">
                <?php if ($hero): ?>
                    <img src="<?php echo $hero; ?>" alt="Monterojo Gourmet" class="welcome-hero">
                <?php else: ?>
                    <div class="welcome-hero-marca">
                        <img src="<?php echo BASE_URL; ?>/assets/img/monterojo.png" alt="Monterojo Gourmet">
                    </div>
                <?php endif; ?>

                <div class="welcome-texto">
                    <h1>Bienvenido: <?php echo htmlspecialchars($nombreUsuario); ?></h1>
                    <p>Tu rol en el sistema es: <strong><?php echo htmlspecialchars($rolUsuario); ?></strong></p>
                </div>
            </div>

            <?php if (!$estado): ?>
                <div class="estado-sistema">
                    <?php if (tienePermiso('modulo_consolidados')): ?>
                        <a class="estado-dato estado-dato-alerta"
                           href="<?php echo BASE_URL; ?>/consolidados"
                           style="grid-column: 1 / -1;">
                            <span class="estado-dato-valor">Sin pendientes</span>
                            <span class="estado-dato-etiqueta">
                                No hay ningún pedido pendiente ahora mismo. Entra a Consolidados para subir un archivo.
                            </span>
                        </a>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <div class="estado-sistema">
                    <div class="estado-dato">
                        <span class="estado-dato-valor"><?php echo $estado['cedis']; ?></span>
                        <span class="estado-dato-etiqueta">CEDI con pedidos pendientes</span>
                    </div>

                    <div class="estado-dato">
                        <span class="estado-dato-valor"><?php echo number_format($estado['unidades'], 0, ',', '.'); ?></span>
                        <span class="estado-dato-etiqueta">Unidades pedidas</span>
                    </div>

                    <div class="estado-dato">
                        <span class="estado-dato-valor"><?php echo number_format($estado['cajas'], 0, ',', '.'); ?></span>
                        <span class="estado-dato-etiqueta">Cajas por alistar</span>
                    </div>

                    <?php if ($estado['sin_maestro'] > 0 && tienePermiso('modulo_maestro')): ?>
                        <a class="estado-dato estado-dato-alerta"
                           href="<?php echo BASE_URL; ?>/maestro?ver=faltantes">
                            <span class="estado-dato-valor"><?php echo $estado['sin_maestro']; ?></span>
                            <span class="estado-dato-etiqueta">
                                PLU sin unidades por caja. Hasta cargarlos, esas líneas no suman cajas.
                            </span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php
            // NUESTRA OPERACIÓN (2026-10-07): tres fotos de la bodega. Una que no esté en disco
            // simplemente no aparece (imagenDeMarca devuelve null); sin ninguna, no hay galería.
            $fotosOperacion = array_filter([
                ['bodega_racks.jpg',  'fa-solid fa-warehouse',       'Almacenamiento en racks'],
                ['bodega_cedi.jpg',   'fa-solid fa-boxes-stacked',   'Estibas listas por CEDI'],
                ['bodega_muelle.jpg', 'fa-solid fa-truck-ramp-box',  'Despacho en el muelle'],
            ], fn($f) => imagenDeMarca($f[0]) !== null);
            ?>
            <?php if ($fotosOperacion): ?>
                <section class="galeria-operacion" aria-label="Nuestra operación">
                    <h2 class="galeria-operacion-titulo">Nuestra operación</h2>
                    <div class="galeria-operacion-fotos">
                        <?php foreach ($fotosOperacion as [$archivo, $icono, $texto]): ?>
                            <figure class="galeria-foto">
                                <img src="<?php echo imagenDeMarca($archivo); ?>" alt="<?php echo htmlspecialchars($texto); ?>" loading="lazy">
                                <figcaption><i class="<?php echo $icono; ?>"></i> <?php echo htmlspecialchars($texto); ?></figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php
            // La galería de sabores está OCULTA por pedido del usuario (2026-09-05), no borrada.
            // Los archivos siguen ahí —layout/portafolio_sabores.php y layout/sabores_lista.php—
            // así que para volver a mostrarla basta con descomentar la línea de abajo.
            //
            // include __DIR__ . '/layout/portafolio_sabores.php';
            ?>

        </div>
    </div>

</div>

</body>
</html>
