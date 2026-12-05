<?php
/**
 * Informes de mantenimiento publicados: el técnico aprueba el informe, se guarda el PDF tal cual y el cliente lo descarga y confirma el recibido.
 */
require_once APP_DIR . '/mantenimiento.php';

/** Personal que publica y anula: ve todos los datos y puede aprobar mantenimientos. */
function pub_es_equipo(): bool { return alcance() === 'todos' && can('mantenimiento', 'aprobar'); }
function pub_puede_ver(): bool { return pub_es_equipo() || can('infmant', 'ver'); }
/** Usuario del lado del cliente: solo ve (y confirma) los de su empresa. */
function pub_es_cliente(): bool { return alcance() !== 'todos'; }
function pub_codigo(array $r): string { return 'IM-' . str_pad((string)$r['consecutivo'], 4, '0', STR_PAD_LEFT); }
function pub_ruta(array $r): string { return UPLOAD_DIR . '/informes_mant/' . basename((string)$r['archivo']); }

/** Filtro de lo que puede ver el usuario actual: [condición, parámetros]. Los anulados solo los ve el equipo. */
function pub_filtro(): array
{
    if (!pub_puede_ver()) return ['1=0', []];
    if (pub_es_equipo()) return ['1=1', []];
    if (!pub_es_cliente()) return ['p.anulado IS NULL', []];
    $emp = (int)(user()['empresa_id'] ?? 0);
    return $emp ? ['p.anulado IS NULL AND p.empresa_id = ?', [$emp]] : ['1=0', []];
}

function pub_obtener(int $id): ?array
{
    [$w, $p] = pub_filtro();
    return one("SELECT p.* FROM mant_publicados p WHERE p.id = ? AND $w", array_merge([$id], $p));
}

/** Usuarios activos de la empresa cuyo rol permite ver los informes publicados (a ellos se les avisa). */
function pub_destinatarios(int $empresaId): array
{
    return all("SELECT DISTINCT u.nombre, u.email FROM usuarios u JOIN rol_permisos rp ON rp.rol_id = u.rol_id AND rp.modulo = 'infmant' AND rp.accion = 'ver'
        WHERE u.activo = 1 AND u.empresa_id = ? ORDER BY u.nombre", [$empresaId]);
}

/** Genera el PDF, lo guarda y registra la publicación. Devuelve el id. */
function pub_publicar(array $empresa, array $filas, string $desde, string $hasta, string $obs): int
{
    $dir = UPLOAD_DIR . '/informes_mant';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('No se pudo crear la carpeta de informes.');
    $n = max((int)val('SELECT COALESCE(MAX(consecutivo), 0) FROM mant_publicados'), (int)ajuste('mant_pub_ultimo', 0)) + 1;
    $pdf = mant_informe_pdf($empresa, $filas, $desde, $hasta, $obs, pub_codigo(['consecutivo' => $n]));
    $archivo = bin2hex(random_bytes(16)) . '.pdf';
    if (!file_put_contents("$dir/$archivo", $pdf->output())) throw new RuntimeException('No se pudo guardar el PDF.');
    return (int)insert('mant_publicados', ['consecutivo' => $n, 'empresa_id' => (int)$empresa['id'], 'empresa_nombre' => $empresa['nombre'], 'desde' => $desde, 'hasta' => $hasta,
        'equipos' => count(array_unique(array_column($filas, 'equipo_id'))), 'archivo' => $archivo, 'publicado_por' => (int)user()['id'], 'publicado' => now()]);
}

/** Borra definitivamente un informe ya anulado (registro y PDF). Se recuerda su número para no volver a usarlo. */
function pub_eliminar(array $r): void
{
    ajuste_set('mant_pub_ultimo', (string)max((int)ajuste('mant_pub_ultimo', 0), (int)$r['consecutivo']));
    q('DELETE FROM mant_publicados WHERE id = ? AND anulado IS NOT NULL', [(int)$r['id']]);
    if (is_file(pub_ruta($r))) @unlink(pub_ruta($r));
}

/** Aviso a los usuarios del cliente con el enlace para descargar (el PDF no va adjunto). */
function pub_notificar(int $id): void
{
    $r = one('SELECT * FROM mant_publicados WHERE id = ?', [$id]);
    if (!$r || !correo_activo()) return;
    $para = array_column(pub_destinatarios((int)$r['empresa_id']), 'email');
    if (!$para) return;
    $enlace = app_link('mant_publicados');
    despues(function () use ($r, $para, $enlace) {
        $cuerpo = '<p>Ya está disponible el informe de mantenimiento de sus equipos. Ingrese para descargarlo y confirmar el recibido.</p>'
            . correo_ficha(['Informe' => '<strong>' . e(pub_codigo($r)) . '</strong>', 'Cliente' => e($r['empresa_nombre']), 'Periodo' => e(fdate($r['desde']) . ' al ' . fdate($r['hasta'])), 'Equipos atendidos' => (string)(int)$r['equipos']]);
        foreach ($para as $correo) enviar_correo($correo, 'Informe de mantenimiento ' . pub_codigo($r), correo_plantilla('Informe de mantenimiento disponible', $cuerpo, $enlace, 'Ver informe'), ['motivo' => 'informe_mantenimiento']);
    });
}
