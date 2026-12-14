<?php
// modules/ordenes_compra/helper_ordenes_compra_pdf.php
// La tabla de Órdenes de compra en PDF: la misma que hay en pantalla, con el mismo filtro.
//
// Usa la hoja de estilos de los Consolidados (cssConsolidadoPdf) porque es del mismo juego de papeles
// que se entregan con el despacho: que se vean distintos solo haría dudar de si son del mismo pedido.
//
// Va en hoja HORIZONTAL: son diez columnas, y en vertical el valor y el nombre del vehículo no entran
// sin partir los números en dos renglones.

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../consolidados/helper_consolidado_pdf.php';   // cssConsolidadoPdf(), logoConsolidadoDataUri()
require_once __DIR__ . '/model_ordenes_compra.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Arma el PDF con el resultado de ordenesDeCompraExito() y lo manda como descarga. No devuelve:
 * termina la ejecución.
 */
function descargarOrdenesCompraPdf(array $datos, array $filtros) {
    $esc   = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $num   = fn($n) => number_format((float) $n, 0, ',', '.');
    $m3    = fn($n) => rtrim(rtrim(number_format((float) $n, 7, ',', '.'), '0'), ',') ?: '0';
    $plata = fn($n) => '$ ' . number_format((float) $n, 2, ',', '.');

    $ordenes = $datos['ordenes'];
    $t       = $datos['totales'];
    $logo    = logoConsolidadoDataUri();

    // ---------------- Encabezado ----------------
    $html = '<table class="encabezado" width="100%"><tr>';
    if ($logo !== '') {
        $html .= '<td width="60"><img src="' . $logo . '" class="logo"></td>';
    }
    $html .= '<td><div class="titulo">Órdenes de compra (Éxito, Cencosud y Olímpica)</div>'
           . '<div class="cedi">' . ($filtros['oc'] !== ''
                ? 'Órdenes que contienen "' . $esc($filtros['oc']) . '"'
                : 'Pendientes de despacho') . '</div></td>'
           . '<td class="meta">Emitido: ' . date('d/m/Y H:i') . '<br>'
           . 'Órdenes: ' . $num($t['ordenes']) . '<br>'
           . 'Cajas: ' . $num($t['cajas']) . ' · ' . $m3($t['m3']) . ' m³</td>'
           . '</tr></table>';

    // ---------------- El carro para llevarlo todo junto (2026-12-01) ----------------
    // El mismo recuadro que hay en pantalla arriba de la tabla: en qué vehículo sale el pedido entero
    // (o lo filtrado) y cuánto ocupa de su peso y su volumen.
    $html .= htmlCarroTodoJuntoPdf($t, $esc, $num, $m3);

    // ---------------- La tabla ----------------
    $html .= '<table class="datos"><thead><tr>'
           . '<th width="11%">Orden</th>'
           . '<th>CEDI</th>'
           . '<th width="6%" class="num">Cajas</th>'
           . '<th width="8%" class="num">Unidades</th>'
           . '<th width="8%" class="num">Estibas*</th>'
           . '<th width="8%" class="num">Peso (kg)</th>'
           . '<th width="8%" class="num">m³</th>'
           . '<th width="13%" class="num">Valor</th>'
           . '<th width="16%">Carro</th>'
           . '</tr></thead><tbody>';

    // Las filas se pintan alternadas desde PHP porque dompdf no soporta :nth-child.
    $i = 0;
    foreach ($ordenes as $o) {
        $clase = (++$i % 2 === 0) ? ' class="par"' : '';

        if ($o['carro'] !== null) {
            $carro = $esc($o['carro']) . ($o['carro_incompleto'] ? ' <span class="falta">(revisar)</span>' : '');
        } else {
            $carro = '<span class="falta">' . ($o['carro_excede'] ? 'No entra en un vehículo' : 'Sin vehículos') . '</span>';
        }

        // La marca "†" en la orden remite a la nota de faltantes de abajo: en papel no hay un ícono
        // que se pueda señalar con el mouse para ver qué le falta.
        $marca = ($o['sin_maestro'] + $o['sin_cubicaje'] + $o['sin_precio']) > 0 ? ' †' : '';

        $html .= '<tr' . $clase . '>'
               . '<td><strong>' . $esc($o['orden']) . '</strong>' . $marca . '</td>'
               . '<td>' . $esc($o['cedi']) . ($o['cadena'] !== '' ? ' <span style="color:#666">· ' . $esc($o['cadena']) . '</span>' : '') . '</td>'
               . '<td class="num">' . $num($o['cajas']) . '</td>'
               . '<td class="num">' . $num($o['unidades']) . '</td>'
               . '<td class="num">' . $num($o['estibas']) . '</td>'
               . '<td class="num">' . $num($o['peso_kg']) . '</td>'
               . '<td class="num">' . $m3($o['m3']) . '</td>'
               . '<td class="num">' . $plata($o['valor']) . '</td>'
               . '<td>' . $carro . '</td>'
               . '</tr>';
    }

    $html .= '</tbody><tr class="totales">'
           . '<td colspan="2">TOTAL · ' . $num($t['ordenes']) . ' órdenes</td>'
           . '<td class="num">' . $num($t['cajas']) . '</td>'
           . '<td class="num">' . $num($t['unidades']) . '</td>'
           . '<td class="num">' . $num($t['estibas']) . '</td>'
           . '<td class="num">' . $num($t['peso_kg']) . '</td>'
           . '<td class="num">' . $m3($t['m3']) . '</td>'
           . '<td class="num">' . $plata($t['valor']) . '</td>'
           . '<td></td>'
           . '</tr></table>';

    // ---------------- Notas ----------------
    // Lo mismo que avisa la pantalla. Un papel sin estas notas se leería como completo, y alguien
    // podría pedir un vehículo con un volumen al que le faltan productos.
    $html .= '<div class="nota"><strong>* Estibas:</strong> pendiente. Todavía no hay regla para calcularlas y van en 0; '
           . 'no se usan para elegir el carro. Peso = cajas × ' . ORDENES_KG_POR_CAJA . ' kg. '
           . 'Valor = unidades × precio bruto. Carro = vehículo seco más chico en el que entran el peso y el volumen de la orden.</div>';

    if (!empty($datos['sin_cubicaje']) || $t['sin_maestro'] > 0 || $t['sin_precio'] > 0) {
        $partes = [];
        if (!empty($datos['sin_cubicaje'])) {
            $partes[] = count($datos['sin_cubicaje']) . ' producto(s) sin cubicaje, que no suman m³ ('
                      . implode(', ', array_map(fn($sku) => $esc($sku), array_keys($datos['sin_cubicaje']))) . ')';
        }
        if ($t['sin_maestro'] > 0) {
            $partes[] = $num($t['sin_maestro']) . ' línea(s) sin maestro, que no suman cajas, peso ni m³';
        }
        if ($t['sin_precio'] > 0) {
            $partes[] = $num($t['sin_precio']) . ' línea(s) sin precio, que no suman valor';
        }

        $html .= '<div class="nota"><strong>† Datos incompletos:</strong> ' . implode('; ', $partes) . '. '
               . 'En las órdenes marcadas, el peso y el volumen reales son mayores que los de la tabla, y el carro '
               . 'marcado "(revisar)" podría quedar chico.</div>';
    }

    // ---------------- El PDF ----------------
    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);   // el logo va como data URI; nada sale a la red
    $opciones->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml(
        '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' . cssConsolidadoPdf()
        . '</style></head><body>' . $html . '</body></html>',
        'UTF-8'
    );
    $dompdf->setPaper('letter', 'landscape');
    $dompdf->render();

    $nombre = 'Ordenes_de_compra_'
            . ($filtros['oc'] !== '' ? trim(preg_replace('/[^A-Za-z0-9]+/', '_', $filtros['oc']), '_') . '_' : '')
            . date('Ymd') . '.pdf';

    // Se limpia cualquier salida previa: si algo ya se imprimió, se mezcla con los bytes del PDF y el
    // archivo llega corrupto.
    if (ob_get_length()) {
        ob_end_clean();
    }

    $dompdf->stream($nombre, ['Attachment' => true]);
    exit();
}

/**
 * EL CARRO PARA LLEVARLO TODO JUNTO, EN PAPEL (2026-12-01, pedido del usuario): el recuadro rojo de la
 * pantalla ("Para llevar todo junto —31 cajas, 62 kg y 2,4 m³— alcanza con un CAMIONETA", con las barras
 * de peso y volumen y las estibas). Las barras van en tablas porque dompdf no maneja bien flex ni grid.
 */
function htmlCarroTodoJuntoPdf(array $t, callable $esc, callable $num, callable $m3) {
    if (empty($t['carro'])) {
        return '';
    }
    $variosViajes = ($t['carro_viajes'] ?? 1) > 1;
    // Recortado al ancho de lo que lleva (2026-12-01): a lo ancho de la hoja quedaba medio vacío.
    $css = 'width: 62%; margin: 0 0 10px; padding: 8px 14px; border-left: 4px solid #8b1a1a; background: #f6eaea; color: #6b1414; font-size: 10.5px;';
    if ($variosViajes) {
        $texto = 'Todo junto son <strong>' . $num($t['peso_kg']) . ' kg</strong> y <strong>' . $m3($t['m3']) . ' m³</strong>, y '
               . '<strong>no entra en un solo vehículo</strong>: harían falta <strong>' . $num($t['carro_viajes']) . ' viajes</strong> en '
               . '<strong>' . $esc($t['carro']) . '</strong>, el más grande de la flota. La cuenta reparte peso y volumen sin tener '
               . 'en cuenta que una caja no se parte, así que tómela como el mínimo.';
    } else {
        $texto = 'Para llevar <strong>todo junto</strong> —' . $num($t['cajas']) . ' cajas, <strong>' . $num($t['peso_kg']) . ' kg</strong> y '
               . '<strong>' . $m3($t['m3']) . ' m³</strong>— alcanza con un <strong>' . $esc($t['carro']) . '</strong>.';
    }
    $html = '<div style="' . $css . '"><div style="font-size: 11.5px;">' . $texto . '</div>';

    $cap = $t['carro_capacidad'] ?? null;
    if ($cap) {
        $medidas = [
            ['PESO',    $num($t['peso_kg']) . ' de ' . $num($cap['peso_kg']) . ' kg', $cap['uso_peso']],
            ['VOLUMEN', $m3($t['m3']) . ' de ' . $num($cap['m3']) . ' m³',            $cap['uso_volumen']],
        ];
        $html .= '<table style="width: 100%; margin-top: 6px; border-collapse: collapse;"><tr>';
        foreach ($medidas as [$titulo, $valor, $uso]) {
            $html .= '<td style="width: 50%; padding: 0 18px 0 0; vertical-align: top; border: none;">'
                   . '<table style="width: 100%; border-collapse: collapse;"><tr>'
                   . '<td style="border: none; padding: 0; color: #777; font-size: 9.5px;">' . $titulo
                   . ' &nbsp;<strong style="color: #6b1414; font-size: 10.5px;">' . $valor . '</strong></td>'
                   . '<td style="border: none; padding: 0; text-align: right; color: #777; font-size: 9.5px;">'
                   . ($uso !== null ? number_format($uso, 0, ',', '.') . '%' : '') . '</td></tr></table>';
            if ($uso !== null) {
                // Se topa en 100 para que la barra no se salga cuando hacen falta varios viajes.
                $ancho = min(100, max(0, round($uso)));
                $html .= '<div style="margin-top: 3px; height: 5px; background: #d9cccc; border-radius: 3px;">'
                       . ($ancho > 0 ? '<div style="width: ' . $ancho . '%; height: 5px; background: #8b1a1a; border-radius: 3px;"></div>' : '')
                       . '</div>';
            }
            $html .= '</td>';
        }
        $html .= '</tr>';
        if (($cap['estibas'] ?? 0) > 0) {
            $html .= '<tr><td style="border: none; padding: 7px 18px 0 0; color: #777; font-size: 9.5px;">ESTIBAS &nbsp;'
                   . '<strong style="color: #6b1414; font-size: 10.5px;">hasta ' . $num($cap['estibas']) . '</strong></td>'
                   . '<td style="border: none; padding: 7px 18px 0 0; text-align: right; color: #777; font-size: 9.5px;">sin calcular</td></tr>';
        }
        $html .= '</table>';
    }
    if (!empty($t['carro_incompleto'])) {
        $html .= '<div style="margin-top: 6px;">Ojo: hay productos sin cubicaje o sin maestro, así que el peso y el volumen reales '
               . 'son <strong>mayores</strong> que estos y el vehículo podría quedar chico.</div>';
    }
    return $html . '</div>';
}
