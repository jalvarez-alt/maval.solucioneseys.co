<?php
/**
 * Planeador de mantenimiento preventivo: lógica compartida por el listado y el formulario.
 */

/** Mantenimiento con los datos del equipo, solo si el usuario puede ver ese equipo. */
function mant_obtener(int $id): ?array
{
    [$es, $ep] = equipo_scope('eq');
    return one('SELECT m.*, eq.codigo, eq.tipo, eq.marca, eq.modelo, eq.ubicacion, eq.estado AS eq_estado, eq.empresa_id, emp.nombre AS empresa
        FROM mantenimientos m JOIN equipos eq ON eq.id = m.equipo_id LEFT JOIN empresas emp ON emp.id = eq.empresa_id
        WHERE m.id = ? AND ' . $es, array_merge([$id], $ep));
}

function mant_fecha_habil(string $fecha, bool $saltarFinSemana): string
{
    if (!$saltarFinSemana) return $fecha;
    while ((int)date('N', strtotime($fecha)) >= 6) $fecha = date('Y-m-d', strtotime($fecha . ' +1 day'));
    return $fecha;
}

/** Registra el mantenimiento como realizado, anota la hoja de vida y, si es periódico, programa el siguiente. Devuelve el id del siguiente (o null). */
function mant_realizar(array $m, string $fecha, ?string $obs): ?int
{
    $uid = (int)user()['id'];
    update('mantenimientos', ['estado' => 'Realizado', 'fecha_realizada' => $fecha, 'observaciones' => $obs !== null && $obs !== '' ? $obs : $m['observaciones'], 'actualizado' => now()], (int)$m['id']);
    insert('equipo_movimientos', ['equipo_id' => $m['equipo_id'], 'usuario_id' => $uid, 'fecha' => now(),
        'descripcion' => mb_substr('Mantenimiento preventivo realizado el ' . fdate($fecha) . ($obs ? ': ' . $obs : '.'), 0, 500)]);
    $meses = (int)$m['periodicidad_meses'];
    if ($meses <= 0) return null;
    $sig = date('Y-m-d', strtotime($fecha . " +$meses months"));
    if (val("SELECT id FROM mantenimientos WHERE equipo_id = ? AND estado = 'Programado' AND fecha_programada >= ?", [$m['equipo_id'], $sig])) return null; // ya hay uno igual o posterior
    $nid = insert('mantenimientos', ['equipo_id' => $m['equipo_id'], 'fecha_programada' => mant_fecha_habil($sig, true), 'estado' => 'Programado', 'periodicidad_meses' => $meses,
        'aviso_dias' => $m['aviso_dias'], 'tecnico_id' => $m['tecnico_id'], 'actividades' => $m['actividades'], 'creado_por' => $uid, 'creado' => now()]);
    insert('equipo_movimientos', ['equipo_id' => $m['equipo_id'], 'usuario_id' => $uid, 'fecha' => now(), 'descripcion' => 'Próximo mantenimiento preventivo programado para el ' . fdate(mant_fecha_habil($sig, true)) . '.']);
    return $nid;
}

/** Texto y color de estado de una programación (Vencido / Hoy / En N días / Realizado / Cancelado). */
function mant_badge(array $m): string
{
    if ($m['estado'] === 'Realizado') return badge('Realizado', 'success');
    if ($m['estado'] === 'Cancelado') return badge('Cancelado', 'secondary');
    $d = dias_hasta($m['fecha_programada']);
    if ($d < 0) return badge('Vencido · ' . abs($d) . ($d === -1 ? ' día' : ' días'), 'danger');
    if ($d === 0) return badge('Hoy', 'warning');
    return badge($d <= 7 ? 'En ' . $d . ($d === 1 ? ' día' : ' días') : 'Programado', $d <= 7 ? 'warning' : 'info');
}

/** Mantenimientos realizados de una empresa entre dos fechas (respeta el alcance del usuario). */
function mant_informe_filas(int $empresaId, string $desde, string $hasta): array
{
    [$es, $ep] = equipo_scope('eq');
    return all("SELECT m.*, eq.codigo, eq.tipo, eq.marca, eq.modelo, eq.serial, eq.ubicacion, eq.responsable, t.nombre AS tecnico
        FROM mantenimientos m JOIN equipos eq ON eq.id = m.equipo_id LEFT JOIN usuarios t ON t.id = m.tecnico_id
        WHERE m.estado = 'Realizado' AND eq.empresa_id = ? AND m.fecha_realizada BETWEEN ? AND ? AND $es
        ORDER BY m.fecha_realizada, eq.tipo, eq.codigo", array_merge([$empresaId, $desde, $hasta], $ep));
}

/** PDF del informe de mantenimientos para el cliente (mismo encabezado, colores y pie de las cotizaciones). */
function mant_informe_pdf(array $empresa, array $filas, string $desde, string $hasta, string $obs = '', string $codigo = ''): SimplePdf
{
    require_once APP_DIR . '/cotizaciones.php';
    $em = cot_emisor();
    $pdf = new SimplePdf(false);
    $L = 40.0; $W = 532.0; $limite = 706.0; $y = 24.0;
    $pie = function () use ($pdf, $em, $L, $W, $codigo) {
        $pdf->text($L, 721, trim('Informe de mantenimiento ' . $codigo), 8, false, COT_GRIS);
        $pdf->text($L, 721, 'Página ' . $pdf->pageNo() . ' de {nb}', 8, false, COT_GRIS, 'R', $W);
        cot_pie_contacto($pdf, $em);
    };
    $nueva = function () use ($pdf, $pie, &$y) { $pie(); $pdf->addPage(); $y = 40.0; };

    $pdf->addPage();
    if ($banner = cot_banner($pdf)) { $bw = 300.0; $bh = $bw * $banner['h'] / $banner['w']; $pdf->image($banner, (612 - $bw) / 2, $y, $bw, $bh); $y += $bh + 8; }
    else { $pdf->text($L, $y + 20, (string)$em['nombre'], 20, true, COT_NAVY); $y += 40; }
    cot_acento($pdf, $L, $y, $W);
    $y += 24;
    $pdf->text($L, $y, trim('INFORME DE MANTENIMIENTO PREVENTIVO ' . $codigo), 13, true, COT_NAVY);
    $pdf->text($L, $y, $em['ciudad'] . ', ' . fecha_larga(today()), 9.5, false, COT_GRIS, 'R', $W);
    $y += 20;
    $tecnicos = array_values(array_unique(array_filter(array_column($filas, 'tecnico'))));
    $datos = [['Cliente:', $empresa['nombre']], ['NIT:', $empresa['nit'] ?? ''], ['Periodo:', $desde === $hasta ? fdate($desde) : fdate($desde) . ' al ' . fdate($hasta)], ['Técnico:', implode(', ', $tecnicos)]];
    foreach ($datos as [$k, $val]) {
        if ((string)$val === '') continue;
        $pdf->text($L, $y, $k, 9.5, false, COT_GRIS);
        $pdf->text($L + 60, $y, $pdf->fit((string)$val, $W - 60, 9.5, true), 9.5, true, COT_TEXTO);
        $y += 13.5;
    }
    // Resumen por tipo de equipo (cada equipo cuenta una vez)
    $porTipo = [];
    foreach ($filas as $r) $porTipo[$r['tipo']][$r['equipo_id']] = true;
    $resumen = [];
    foreach ($porTipo as $tipo => $ids) $resumen[] = $tipo . ': ' . count($ids);
    $y += 6;
    $total = count(array_unique(array_column($filas, 'equipo_id')));
    foreach ($pdf->wrap('Equipos atendidos: ' . $total . '  (' . implode(' · ', $resumen) . ')  ·  Mantenimientos realizados: ' . count($filas), $W - 20, 9.5, true) as $k => $ln) {
        $pdf->rect($L, $y, $W, 18, COT_TINTE);
        $pdf->text($L + 10, $y + 12.5, $ln, 9.5, true, COT_NAVY);
        $y += 18;
    }
    $y += 12;

    $cols = [['#', 22], ['Código', 58], ['Equipo', 118], ['Responsable', 90], ['Fecha', 52], ['Actividades y observaciones', 192]];
    $xs = [$L]; foreach ($cols as $c) $xs[] = end($xs) + $c[1];
    $cabecera = function () use ($pdf, $cols, $xs, $L, $W, &$y) {
        $pdf->rect($L, $y, $W, 18, COT_NAVY);
        foreach ($cols as $i => [$t, $w]) $pdf->text($xs[$i] + 4, $y + 12.5, $t, 8.5, true, '#ffffff');
        $y += 18;
    };
    $cabecera();
    foreach ($filas as $n => $r) {
        $celdas = [
            1 => $pdf->wrap((string)$r['codigo'], $cols[1][1] - 8, 8.5),
            2 => $pdf->wrap(trim($r['tipo'] . ' ' . ($r['marca'] ?? '') . ' ' . ($r['modelo'] ?? '')) . ($r['serial'] ? "\nS/N: " . $r['serial'] : ''), $cols[2][1] - 8, 8.5),
            3 => $pdf->wrap((string)($r['responsable'] ?: ($r['ubicacion'] ?: '—')), $cols[3][1] - 8, 8.5),
            4 => [fdate($r['fecha_realizada'])],
            5 => $pdf->wrap(trim((string)$r['actividades'] . ($r['observaciones'] ? "\nObservaciones: " . $r['observaciones'] : '')) ?: '—', $cols[5][1] - 8, 8.5),
        ];
        $renglones = array_slice($celdas[5], 0, 55);   // una fila nunca supera una página
        $celdas[5] = $renglones;
        $h = max(array_map('count', $celdas)) * 10.5 + 8;
        if ($y + $h > $limite) { $nueva(); $cabecera(); }
        $pdf->rect($L, $y, $W, $h, $n % 2 ? COT_TINTE : '', COT_LINEA, 0.6);
        foreach ($xs as $i => $x) if ($i > 0 && $i < count($cols)) $pdf->line($x, $y, $x, $y + $h, COT_LINEA, 0.5);
        $pdf->text($xs[0] + 4, $y + 11.5, (string)($n + 1), 8.5, false, COT_GRIS);
        foreach ($celdas as $i => $lineas) foreach ($lineas as $k => $ln) $pdf->text($xs[$i] + 4, $y + 11.5 + $k * 10.5, $ln, 8.5, $i === 1, COT_TEXTO);
        $y += $h;
    }

    if ($obs !== '') {
        $y += 20;
        if ($y + 40 > $limite) $nueva();
        $pdf->text($L, $y, 'Observaciones generales', 10.5, true, COT_NAVY);
        $y += 15;
        foreach (preg_split('/\R/u', $obs) as $parrafo) foreach ($pdf->wrap($parrafo, $W, 9.5) as $ln) {
            if ($y + 13 > $limite) $nueva();
            $pdf->text($L, $y, $ln, 9.5, false, COT_TEXTO);
            $y += 13;
        }
    }
    // Firmas
    if ($y + 90 > $limite) $nueva();
    $y += 56;
    // Firma del técnico: solo si todo el informe es de un mismo técnico y lo genera él mismo o un administrador
    // (así nadie más, como un usuario del cliente, obtiene un documento firmado en su nombre).
    // Si ningún mantenimiento tiene técnico, firma quien lo genera, siempre que sea del equipo que aprueba mantenimientos.
    $idsTec = array_values(array_unique(array_map(fn($r) => (int)$r['tecnico_id'], $filas)));
    $firmaDe = 0; $nombreFirma = (string)($tecnicos[0] ?? $em['firmante']);
    if ($idsTec === [0]) {
        if (alcance() === 'todos' && can('mantenimiento', 'aprobar')) { $firmaDe = (int)user()['id']; $nombreFirma = (string)user()['nombre']; }
    } elseif (count($idsTec) === 1 && ($idsTec[0] === (int)user()['id'] || is_admin())) $firmaDe = $idsTec[0];
    if ($firmaDe && ($ruta = usuario_firma($firmaDe)) && ($img = $pdf->addImage((string)file_get_contents($ruta)))) {
        $escala = min(200 / $img['w'], 50 / $img['h']);
        $pdf->image($img, $L, $y - 2 - $img['h'] * $escala, $img['w'] * $escala, $img['h'] * $escala);
    }
    foreach ([[$L, 'Realizado por', $nombreFirma, (string)$em['nombre']], [$L + 292, 'Recibido a satisfacción', 'Nombre y firma', (string)$empresa['nombre']]] as [$x, $rol, $nombre, $org]) {
        $pdf->line($x, $y, $x + 240, $y, COT_NAVY, 0.8);
        $pdf->text($x, $y + 13, $rol, 9.5, true, COT_NAVY);
        $pdf->text($x, $y + 25, $pdf->fit($nombre, 240, 9), 9, false, COT_TEXTO);
        $pdf->text($x, $y + 37, $pdf->fit($org, 240, 9), 9, false, COT_GRIS);
    }
    $pie();
    return $pdf;
}
