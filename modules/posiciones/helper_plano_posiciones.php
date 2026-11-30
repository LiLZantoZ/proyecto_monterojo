<?php
// modules/posiciones/helper_plano_posiciones.php
// EL PLANO DEL RACK (2026-10-13, pedido del usuario): las posiciones de un rack dibujadas en 2D,
// como el "Plano" de Posiciones del sistema de bodega, adaptado a los racks de Monterojo.
//
// CÓMO SE DIBUJA: un rack por vez. La posición A1/A2/B1/B2 se lee como LADO (la letra) y PUESTO
// (el número), así que cada rack son dos rejillas, "Lado A" y "Lado B": una fila por nivel (el
// N5 arriba, como se ve el rack parado enfrente) y una columna por módulo·puesto (M1.1, M1.2 …
// M12.2). El módulo 12 no tiene N1 ni N2: ahí se dibuja el hueco punteado en vez de correr las
// celdas, que es lo que haría perder la forma del rack.
//
// Comparte todo con las tarjetas: los mismos datos (POSICIONES_SQL_CAMPOS), el mismo estado, los
// mismos colores y el mismo modal de detalles (cada celda lleva el mismo data-posicion que su
// tarjeta). Los filtros no quitan celdas: ATENÚAN las que no coinciden, para no deformar el rack.
//
// La usan las dos pantallas (views/posiciones.php y la de Laravel), así que el dibujo vive acá una
// sola vez.

require_once __DIR__ . '/model_posiciones.php';

/** Cuántas posiciones tiene cada rack y cuántas están ocupadas: [rack => ['total', 'ocupadas']]. */
function resumenRacksPosiciones($pdo) {
    $salida = [];
    for ($r = 1; $r <= POSICIONES_RACKS; $r++) {
        $salida[$r] = ['total' => 0, 'ocupadas' => 0];
    }
    // Con la vista temporal del Reporte de Ubicaciones (2026-10-27), los conteos son los del Excel.
    $st = reporteTemporalPosiciones($pdo)
        ? $pdo->query("SELECT rack, COUNT(*) AS total, SUM(ocupada) AS ocupadas FROM posiciones_reporte_temporal GROUP BY rack")
        : $pdo->query("SELECT pos.rack, COUNT(*) AS total, COUNT(e.id_estiba) AS ocupadas
                         FROM posiciones pos LEFT JOIN posiciones_estibas e ON e.id_posicion = pos.id_posicion
                        GROUP BY pos.rack");
    foreach ($st as $f) {
        $salida[(int) $f['rack']] = ['total' => (int) $f['total'], 'ocupadas' => (int) $f['ocupadas']];
    }
    return $salida;
}

/**
 * Un rack listo para dibujar: ['rack', 'niveles', 'columnas', 'lados', 'celdas', 'coinciden',
 * 'hay_filtro', 'total', 'ocupadas'].
 *  · celdas:    [nivel|lado|modulo|puesto => la fila de la posición, con sus datos y su estado]
 *  · coinciden: [id_posicion => true] las que cumplen los filtros de módulo, nivel, búsqueda y
 *               estado (las demás se atenúan). Sin esos filtros, todas.
 */
function planoPosiciones($pdo, $rack, array $filtros) {
    $rack = max(1, min(POSICIONES_RACKS, (int) $rack));

    // La vista temporal del Reporte de Ubicaciones (2026-10-27): las celdas salen del Excel.
    $temporal = reporteTemporalPosiciones($pdo) !== null;
    if ($temporal) {
        [$celdas, $coinciden, $hayFiltro, $ocupadas] = planoReporteTemporal($pdo, $rack, $filtros);
    } else {
        $st = $pdo->prepare("SELECT " . POSICIONES_SQL_CAMPOS . ", " . POSICIONES_SQL_ESTADO . " AS estado_producto "
            . POSICIONES_SQL_BASE . " WHERE pos.rack = ? ORDER BY pos.modulo, pos.nivel, pos.lugar");
        $st->execute([$rack]);

        $celdas = [];
        $ocupadas = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $lugar = strtoupper((string) $p['lugar']);
            $celdas[(int) $p['nivel'] . '|' . substr($lugar, 0, 1) . '|' . (int) $p['modulo'] . '|' . (int) substr($lugar, 1)] = $p;
            if ($p['id_estiba']) {
                $ocupadas++;
            }
        }

        // Las que cumplen los demás filtros, con la misma condición que las tarjetas.
        $hayFiltro = ($filtros['modulo'] ?? '') !== '' || ($filtros['nivel'] ?? '') !== ''
                  || ($filtros['buscar'] ?? '') !== '' || ($filtros['estado'] ?? '') !== '';
        $coinciden = [];
        if ($hayFiltro) {
            [$where, $params] = condicionesPosiciones(['rack' => (string) $rack] + $filtros);
            $st = $pdo->prepare("SELECT pos.id_posicion " . POSICIONES_SQL_BASE . " {$where}");
            $st->execute($params);
            $coinciden = array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
        }
    }

    // Los ejes salen de la estructura de la bodega, no de las filas: así el hueco del módulo 12
    // (sin N1 ni N2) se dibuja aunque no haya ninguna posición ahí.
    $lados = $puestos = [];
    foreach (POSICIONES_LUGARES as $l) {
        $lados[substr($l, 0, 1)] = true;
        $puestos[(int) substr($l, 1)] = true;
    }
    $columnas = [];
    for ($m = 1; $m <= POSICIONES_MODULOS; $m++) {
        foreach (array_keys($puestos) as $pu) {
            $columnas[] = ['modulo' => $m, 'puesto' => $pu];
        }
    }

    return [
        'rack'       => $rack,
        'niveles'    => range(POSICIONES_NIVELES, 1),
        'columnas'   => $columnas,
        'lados'      => array_keys($lados),
        'celdas'     => $celdas,
        'coinciden'  => $coinciden,
        'hay_filtro' => $hayFiltro,
        'total'      => count($celdas),
        'ocupadas'   => $ocupadas,
        'temporal'   => $temporal,
    ];
}

/**
 * El HTML del plano de un rack. $datosTarjeta es la misma función con la que la pantalla arma el
 * data-posicion de cada tarjeta: la celda abre el mismo modal con los mismos datos.
 */
function htmlPlanoPosiciones(array $plano, callable $datosTarjeta) {
    $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $html = '';

    foreach ($plano['lados'] as $lado) {
        $html .= '<div class="plano-lado"><h5 class="plano-lado-titulo">Lado ' . $esc($lado) . '</h5>'
               . '<div class="plano-rejilla-scroll"><div class="plano-rejilla" style="grid-template-columns: 34px repeat('
               . count($plano['columnas']) . ', minmax(34px, 1fr));">';

        // Encabezado: el número de módulo sobre sus dos puestos.
        $html .= '<span class="plano-eje-esquina"></span>';
        foreach ($plano['columnas'] as $c) {
            $html .= '<span class="plano-eje-columna' . ($c['puesto'] === 1 ? ' inicio-modulo' : '') . '">'
                   . 'M' . $c['modulo'] . '<small>.' . $c['puesto'] . '</small></span>';
        }

        foreach ($plano['niveles'] as $nivel) {
            $html .= '<span class="plano-eje-nivel">N' . $nivel . '</span>';
            foreach ($plano['columnas'] as $c) {
                $p = $plano['celdas'][$nivel . '|' . $lado . '|' . $c['modulo'] . '|' . $c['puesto']] ?? null;
                $inicio = $c['puesto'] === 1 ? ' inicio-modulo' : '';
                if ($p === null) {
                    $html .= '<span class="plano-celda plano-celda-inexistente' . $inicio . '" aria-hidden="true"></span>';
                    continue;
                }
                if (!empty($p['temporal'])) {
                    // VISTA TEMPORAL (2026-10-27): Libre o Disponible, y la empresa en vez del SKU.
                    $ocupada = (int) $p['ocupada'] === 1;
                    $clases = 'plano-celda plano-celda-reporte' . $inicio . ($ocupada ? ' plano-celda-ocupada plano-estado-disponible' : ' plano-celda-libre');
                    if ($plano['hay_filtro'] && !isset($plano['coinciden'][$p['ubicacion']])) {
                        $clases .= ' plano-celda-atenuada';
                    }
                    $html .= '<span class="' . $clases . '" title="' . $esc(implode(' · ', array_filter([$p['ubicacion'], $ocupada ? 'Disponible (ocupada)' : 'Libre', $p['empresa']]))) . '">'
                           . '<span class="plano-celda-texto">' . $esc(empresaPartidaPlano($p['empresa'])) . '</span></span>';
                    continue;
                }
                $tiene  = (bool) $p['id_estiba'];
                $estado = $tiene ? (string) ($p['estado_producto'] ?: 'Disponible') : '';
                $clases = 'plano-celda' . $inicio . ($tiene ? ' plano-celda-ocupada plano-estado-' . slugEstadoPosicion($estado) : ' plano-celda-libre');
                if ($plano['hay_filtro'] && !isset($plano['coinciden'][(int) $p['id_posicion']])) {
                    $clases .= ' plano-celda-atenuada';
                }
                $ayuda = [$p['ubicacion']];
                if ($tiene) {
                    $ayuda[] = $estado;
                    $ayuda[] = 'SKU ' . $p['sku'] . ($p['producto'] ? ' · ' . $p['producto'] : '');
                    $ayuda[] = $p['estiba_completa'] ? 'estiba completa' : ($p['cantidad_cajas'] ? $p['cantidad_cajas'] . ' cajas' : '');
                    if ($p['lote']) { $ayuda[] = 'lote ' . $p['lote']; }
                    if ($p['fecha_vencimiento']) { $ayuda[] = 'vence ' . date('d/m/Y', strtotime($p['fecha_vencimiento'])); }
                } else {
                    $ayuda[] = 'Libre';
                }
                $html .= '<button type="button" class="' . $clases . '" data-posicion="' . $esc($datosTarjeta($p)) . '"'
                       . ' title="' . $esc(implode(' · ', array_filter($ayuda))) . '">'
                       . '<span class="plano-celda-texto">' . ($tiene ? $esc($p['sku']) : '') . '</span></button>';
            }
        }
        $html .= '</div></div></div>';
    }

    return '<article class="plano-rack" id="plano-rack-' . (int) $plano['rack'] . '" data-rack="' . (int) $plano['rack'] . '">'
         . '<header class="plano-rack-header"><h4><i class="fa-solid fa-warehouse"></i> Rack ' . (int) $plano['rack'] . '</h4>'
         . '<span class="plano-rack-conteo">' . number_format($plano['total'], 0, ',', '.') . ' posiciones · '
         . number_format($plano['ocupadas'], 0, ',', '.') . ' ocupadas · '
         . number_format($plano['total'] - $plano['ocupadas'], 0, ',', '.') . ' libres</span></header>'
         . $html . '</article>';
}

/**
 * EL PLANO ENTERO (2026-10-14): la barra de racks, la leyenda y los racks. Con el filtro de rack en
 * "Todos" (lo predeterminado) se dibujan los 8 uno debajo del otro, y la barra queda fija arriba al
 * bajar: marca en qué rack se va y cada botón salta a su rack (scripts_posiciones.js). Con un rack
 * elegido se dibuja solo ese, y los botones cambian de rack. Lo usan las dos pantallas.
 * $urlRack($r): la dirección con ese rack en el filtro ('' = Todos).
 */
function htmlSeccionPlanoPosiciones($pdo, array $filtros, callable $datosTarjeta, callable $urlRack, array $formReporte = []) {
    $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $mil = fn($n) => number_format((float) $n, 0, ',', '.');
    $racks = resumenRacksPosiciones($pdo);
    $uno = ($filtros['rack'] ?? '') !== '';
    $elegido = $uno ? (int) $filtros['rack'] : 0;

    $nav = '<nav class="plano-racks' . ($uno ? '' : ' plano-racks-todos') . '" id="plano-racks" aria-label="Racks">'
         . '<a class="btn-rack-plano btn-rack-todos' . ($uno ? '' : ' activo') . '" href="' . $esc($urlRack('')) . '">'
         . '<i class="fa-solid fa-layer-group"></i> Todos <small>' . $mil(array_sum(array_column($racks, 'ocupadas'))) . '/'
         . $mil(array_sum(array_column($racks, 'total'))) . '</small></a>';
    foreach ($racks as $r => $c) {
        // Con Todos, el botón salta al rack (ancla); con un rack elegido, cambia de rack (filtro).
        $nav .= '<a class="btn-rack-plano' . ($elegido === $r ? ' activo' : '') . '" data-rack="' . $r . '" href="'
              . $esc($uno ? $urlRack($r) : '#plano-rack-' . $r) . '" title="' . $mil($c['ocupadas']) . ' de ' . $mil($c['total']) . ' posiciones ocupadas">'
              . 'Rack ' . $r . ' <small>' . $mil($c['ocupadas']) . '/' . $mil($c['total']) . '</small></a>';
    }
    $nav .= '</nav>';

    $cuerpo = '';
    foreach ($uno ? [$elegido] : array_keys($racks) as $r) {
        $plano = planoPosiciones($pdo, $r, $filtros);
        $cuerpo .= $plano['total'] === 0
            ? '<div class="aviso aviso-atencion plano-rack" id="plano-rack-' . $r . '" data-rack="' . $r . '"><i class="fa-solid fa-inbox"></i><div>El rack ' . $r . ' todavía no tiene posiciones creadas.</div></div>'
            : htmlPlanoPosiciones($plano, $datosTarjeta);
    }
    // La vista temporal del Reporte de Ubicaciones (2026-10-27): el aviso con el botón para quitarla.
    $reporte = reporteTemporalPosiciones($pdo);
    return ($reporte ? htmlAvisoReporteTemporal($reporte, $formReporte) : '')
         . $nav . htmlLeyendaPlanoPosiciones($reporte !== null) . '<div class="plano-lista-racks">' . $cuerpo . '</div>';
}

/** La leyenda: los mismos nombres y colores que las pastillas y las tarjetas. */
function htmlLeyendaPlanoPosiciones($temporal = false) {
    $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $html = '<div class="plano-leyenda"><span class="plano-leyenda-item"><span class="plano-muestra plano-muestra-libre"></span> Libre</span>';
    // Con la vista temporal solo hay dos colores: Libre y Disponible (lo Ocupado del Excel).
    foreach ($temporal ? ['disponible' => 'Disponible'] : estadosGrillaPosiciones() as $slug => $etiqueta) {
        $html .= '<span class="plano-leyenda-item"><span class="plano-muestra plano-estado-' . $slug . '"></span> ' . $esc($etiqueta) . '</span>';
    }
    return $html . '<span class="plano-leyenda-item"><span class="plano-muestra plano-muestra-inexistente"></span> No existe en el rack</span></div>';
}

// =================================================================================================
// LA VISTA TEMPORAL DEL "REPORTE DE UBICACIONES" (2026-10-27, pedido del usuario)
//
// El usuario sube un Excel "Rack | Ubicación | Estado | Empresa" (Estado: Libre u Ocupado) y, MIENTRAS
// esté cargado, el Plano muestra eso en vez de las estibas del sistema:
//   · solo dos colores: Libre y Disponible (lo Ocupado del Excel);
//   · en cada celda, en vez del SKU, la EMPRESA a la que pertenece esa posición (Monterojo, Bary…);
//   · la forma de los racks sale de las ubicaciones del Excel (así el rack 8 queda con el módulo 12 del
//     N1 al N5 y el módulo 3 sin N1, como está en la bodega).
//
// Es TEMPORAL a propósito: vive en su propia tabla (posiciones_reporte_temporal) y no toca las
// posiciones, las estibas ni los productos. Con "Volver a los datos del sistema" se vacía la tabla y el
// plano queda exactamente como estaba. Las Tarjetas y el detalle de cada posición siguen siempre con los
// datos reales.
// =================================================================================================

/** Lo cargado: ['total', 'ocupadas', 'archivo', 'cargado_el'], o null si no hay vista temporal. */
function reporteTemporalPosiciones($pdo, $refrescar = false) {
    static $cache = [];   // el plano la pregunta una vez por rack
    $clave = spl_object_id($pdo);
    if (!$refrescar && array_key_exists($clave, $cache)) {
        return $cache[$clave];
    }
    try {
        $f = $pdo->query("SELECT COUNT(*) AS total, SUM(ocupada) AS ocupadas, MAX(archivo) AS archivo, MAX(cargado_el) AS cargado_el
                            FROM posiciones_reporte_temporal")->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return $cache[$clave] = null;   // una base sin la tabla: no hay vista temporal
    }
    return $cache[$clave] = $f && (int) $f['total'] > 0
        ? ['total' => (int) $f['total'], 'ocupadas' => (int) $f['ocupadas'], 'archivo' => $f['archivo'], 'cargado_el' => $f['cargado_el']]
        : null;
}

/** Los filtros del plano sobre la tabla temporal (rack, módulo, nivel, búsqueda y Libre/Disponible). */
function condicionesReporteTemporal(array $f, $conEstado = true) {
    $w = []; $p = [];
    foreach (['rack', 'modulo', 'nivel'] as $c) {
        if (($f[$c] ?? '') !== '') {
            $w[] = "{$c} = ?";
            $p[] = (int) $f[$c];
        }
    }
    if (($f['buscar'] ?? '') !== '') {
        $o = [];
        foreach (array_filter(array_map('trim', explode(',', $f['buscar']))) as $t) {
            $o[] = '(ubicacion LIKE ? OR empresa LIKE ?)';
            array_push($p, "%{$t}%", "%{$t}%");
        }
        if ($o) {
            $w[] = '(' . implode(' OR ', $o) . ')';
        }
    }
    $estado = $conEstado ? ($f['estado'] ?? '') : '';
    if ($estado === 'libre') {
        $w[] = 'ocupada = 0';
    } elseif ($estado === 'ocupada' || $estado === 'disponible') {
        $w[] = 'ocupada = 1';
    } elseif ($estado !== '') {
        $w[] = '0 = 1';   // el reporte no trae Bloqueado, Defectuoso…
    }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p];
}

/** Las pastillas con lo del reporte (mismas claves que estadisticasPosiciones). */
function estadisticasReporteTemporal($pdo, array $filtros = []) {
    [$where, $p] = condicionesReporteTemporal($filtros, false);
    $st = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(ocupada), 0) AS ocupadas FROM posiciones_reporte_temporal {$where}");
    $st->execute($p);
    $f = $st->fetch(PDO::FETCH_ASSOC);
    $r = ['total' => (int) $f['total'], 'ocupadas' => (int) $f['ocupadas'], 'cajas' => 0, 'estibas_completas' => 0,
          'por_estado' => array_fill_keys(array_keys(estadosGrillaPosiciones()), 0)];
    $r['libres'] = $r['total'] - $r['ocupadas'];
    $r['por_estado']['disponible'] = $r['ocupadas'];
    $r['pct_libres']   = $r['total'] ? $r['libres'] / $r['total'] * 100 : 0;
    $r['pct_ocupadas'] = $r['total'] ? $r['ocupadas'] / $r['total'] * 100 : 0;
    return $r;
}

/** Un rack del reporte, con la misma forma que planoPosiciones(). */
function planoReporteTemporal($pdo, $rack, array $filtros) {
    $st = $pdo->prepare("SELECT * FROM posiciones_reporte_temporal WHERE rack = ? ORDER BY modulo, nivel, lugar");
    $st->execute([(int) $rack]);
    $celdas = [];
    $ocupadas = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $p['temporal'] = true;
        $celdas[(int) $p['nivel'] . '|' . substr($p['lugar'], 0, 1) . '|' . (int) $p['modulo'] . '|' . (int) substr($p['lugar'], 1)] = $p;
        $ocupadas += (int) $p['ocupada'];
    }
    $hayFiltro = ($filtros['modulo'] ?? '') !== '' || ($filtros['nivel'] ?? '') !== ''
              || ($filtros['buscar'] ?? '') !== '' || ($filtros['estado'] ?? '') !== '';
    $coinciden = [];
    if ($hayFiltro) {
        [$where, $params] = condicionesReporteTemporal(['rack' => (string) $rack] + $filtros);
        $st = $pdo->prepare("SELECT ubicacion FROM posiciones_reporte_temporal {$where}");
        $st->execute($params);
        $coinciden = array_fill_keys($st->fetchAll(PDO::FETCH_COLUMN), true);
    }
    return [$celdas, $coinciden, $hayFiltro, $ocupadas];
}

/**
 * Carga el Excel del reporte (reemplaza lo que hubiera). Columnas por su título: Ubicación, Estado y
 * Empresa (Rack es opcional: sale de la ubicación). Devuelve ['exito', 'mensaje'].
 */
function cargarReporteTemporalPosiciones($pdo, $rutaArchivo, $nombreArchivo) {
    try {
        $lector = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($rutaArchivo);
        $lector->setReadDataOnly(true);
        $filas = $lector->load($rutaArchivo)->getSheet(0)->toArray(null, true, false, false);
    } catch (Throwable $e) {
        return ['exito' => false, 'mensaje' => conDetalleDeError('No se pudo leer el Excel del reporte de ubicaciones.', $e)];
    }
    $sinTilde = fn($t) => strtolower(trim(strtr((string) $t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u'])));
    $col = [];
    foreach (array_shift($filas) ?? [] as $i => $titulo) {
        $col[$sinTilde($titulo)] = $i;
    }
    if (!isset($col['ubicacion'], $col['estado'], $col['empresa'])) {
        return ['exito' => false, 'mensaje' => 'El Excel no trae las columnas Ubicación, Estado y Empresa en la primera fila. '
            . 'Recomendación: use el formato del "Reporte De Ubicaciones": Rack | Ubicación | Estado | Empresa.'];
    }

    $filasBuenas = [];
    $malas = [];
    foreach ($filas as $n => $f) {
        $ubicacion = strtoupper(preg_replace('/\s+/', '', (string) ($f[$col['ubicacion']] ?? '')));
        if ($ubicacion === '') {
            continue;
        }
        if (!preg_match('/^R(\d{1,2})M(\d{1,2})N(\d)([AB][12])$/', $ubicacion, $m)
            || (int) $m[1] < 1 || (int) $m[1] > POSICIONES_RACKS || (int) $m[2] < 1 || (int) $m[2] > POSICIONES_MODULOS
            || (int) $m[3] < 1 || (int) $m[3] > POSICIONES_NIVELES) {
            $malas[] = $ubicacion;
            continue;
        }
        $estado = $sinTilde($f[$col['estado']] ?? '');
        $filasBuenas[$ubicacion] = [$ubicacion, (int) $m[1], (int) $m[2], (int) $m[3], $m[4],
            $estado === 'libre' || $estado === '' ? 0 : 1, mb_substr(trim((string) ($f[$col['empresa']] ?? '')), 0, 60)];
    }
    if (!$filasBuenas) {
        return ['exito' => false, 'mensaje' => 'El Excel no trae ninguna ubicación como R1M1N1A1. Recomendación: revise la columna Ubicación.'];
    }

    try {
        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM posiciones_reporte_temporal");
        $ins = $pdo->prepare("INSERT INTO posiciones_reporte_temporal (ubicacion, rack, modulo, nivel, lugar, ocupada, empresa, archivo)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($filasBuenas as $f) {
            $ins->execute(array_merge($f, [mb_substr((string) $nombreArchivo, 0, 200)]));
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['exito' => false, 'mensaje' => conDetalleDeError('No se pudo guardar el reporte de ubicaciones.', $e)];
    }
    $ocupadas = count(array_filter($filasBuenas, fn($f) => $f[5] === 1));
    return ['exito' => true, 'mensaje' => 'Vista temporal cargada: ' . number_format(count($filasBuenas), 0, ',', '.') . ' ubicaciones ('
        . number_format($ocupadas, 0, ',', '.') . ' ocupadas y ' . number_format(count($filasBuenas) - $ocupadas, 0, ',', '.') . ' libres). '
        . 'El plano muestra lo del Excel; las posiciones y estibas del sistema no se tocaron.'
        . ($malas ? ' Se saltaron ' . count($malas) . ' ubicación(es) que no se entienden: ' . implode(', ', array_slice($malas, 0, 5)) . (count($malas) > 5 ? '…' : '') . '.' : '')];
}

/**
 * La empresa en la celda, en dos renglones si hace falta: un guion opcional (&shy;) a la mitad de los
 * nombres largos ("Monte-rojo"), así entra en la celda angosta sin cortarse con puntos suspensivos.
 */
function empresaPartidaPlano($empresa) {
    $empresa = trim((string) $empresa);
    $largo = mb_strlen($empresa);
    if ($largo <= 6 || str_contains($empresa, ' ')) {
        return $empresa;
    }
    $mitad = (int) ceil($largo / 2);
    return mb_substr($empresa, 0, $mitad) . "­" . mb_substr($empresa, $mitad);
}

/** Quita la vista temporal: el plano vuelve a las estibas del sistema. */
function quitarReporteTemporalPosiciones($pdo) {
    try {
        $pdo->exec("DELETE FROM posiciones_reporte_temporal");
    } catch (Throwable $e) {
        return ['exito' => false, 'mensaje' => conDetalleDeError('No se pudo quitar la vista temporal.', $e)];
    }
    return ['exito' => true, 'mensaje' => 'Se quitó la vista temporal: el plano vuelve a mostrar las estibas del sistema.'];
}

/**
 * El aviso de arriba del plano mientras está la vista temporal, con el botón para quitarla.
 * $form: ['url' => a dónde va el POST, 'csrf' => el campo oculto del token, 'volver' => los filtros, 'puede' => bool].
 */
function htmlAvisoReporteTemporal(array $info, array $form) {
    $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $boton = '';
    if (!empty($form['puede'])) {
        $boton = '<form method="POST" action="' . $esc($form['url']) . '" class="aviso-reporte-form"'
               . ' data-confirmar="El plano vuelve a mostrar las estibas del sistema. Para ver otra vez el reporte hay que volver a subir el Excel."'
               . ' data-titulo="¿Quitar la vista temporal?" data-aceptar="Sí, quitarla">'
               . $form['csrf'] . '<input type="hidden" name="accion" value="quitar_reporte_temporal">'
               . '<input type="hidden" name="volver" value="' . $esc($form['volver']) . '">'
               . '<button type="submit" class="btn"><i class="fa-solid fa-rotate-left"></i> Volver a los datos del sistema</button></form>';
    }
    return '<div class="aviso aviso-info aviso-reporte-temporal"><i class="fa-solid fa-clock-rotate-left"></i><div>'
         . '<strong>Vista temporal: ' . $esc($info['archivo'] ?: 'Reporte de ubicaciones') . '</strong>'
         . ' (cargada el ' . $esc(date('d/m/Y H:i', strtotime($info['cargado_el']))) . '). '
         . 'El plano muestra lo del Excel: Libre o Disponible y la empresa de cada posición. '
         . 'Las posiciones y estibas del sistema no se cambiaron; las Tarjetas siguen con los datos reales.</div>'
         . $boton . '</div>';
}
