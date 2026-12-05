<?php
// Informes de mantenimiento publicados: descarga y «recibido a satisfacción» (cliente), anulación (equipo)
require_once APP_DIR . '/mant_publicados.php';
if (!pub_puede_ver()) { http_response_code(403); render_error('No tiene permiso para ver los informes de mantenimiento.'); }
$title = 'Informes de mantenimiento';
$uid = (int)user()['id'];

if (get('descargar')) {
    $r = pub_obtener((int)get('descargar'));
    if (!$r || !is_file(pub_ruta($r))) not_found();
    if (pub_es_cliente() && !$r['descargado']) update('mant_publicados', ['descargado' => now()], (int)$r['id']);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Informe_mantenimiento_' . pub_codigo($r) . '.pdf"');
    header('Content-Length: ' . filesize(pub_ruta($r)));
    header('Cache-Control: private, no-store');
    readfile(pub_ruta($r));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = pub_obtener((int)post('id'));
    if (!$r) not_found();
    if (post('accion') === 'recibir' && pub_es_cliente() && !$r['recibido'] && !$r['anulado']) {
        update('mant_publicados', ['recibido' => now(), 'recibido_por' => $uid, 'recibido_nombre' => user()['nombre']], (int)$r['id']);
        flash('Gracias. Quedó registrado el recibido a satisfacción del informe ' . pub_codigo($r) . '.');
    } elseif (post('accion') === 'anular' && pub_es_equipo() && !$r['anulado']) {
        update('mant_publicados', ['anulado' => now(), 'anulado_por' => $uid], (int)$r['id']);
        flash('Informe ' . pub_codigo($r) . ' anulado: el cliente ya no lo ve.');
    } elseif (post('accion') === 'eliminar' && is_admin() && $r['anulado']) {
        pub_eliminar($r);
        flash('Informe ' . pub_codigo($r) . ' eliminado definitivamente.');
    }
    redirect(url('mant_publicados'));
}

[$w, $params] = pub_filtro();
$rows = all("SELECT p.*, u.nombre AS publicador FROM mant_publicados p LEFT JOIN usuarios u ON u.id = p.publicado_por WHERE $w ORDER BY p.consecutivo DESC LIMIT 300", $params);
$equipo = pub_es_equipo();
?>
<div class="panel">
  <div class="panel-h"><h3>Informes publicados</h3>
    <?php if (alcance() === 'todos' && can('mantenimiento', 'ver')): ?><div class="actions"><a class="btn btn-primary" href="<?= url('mantenimiento_informe') ?>"><i class="bi bi-plus-lg me-1"></i>Nuevo informe</a></div><?php endif; ?></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>No.</th><th>Cliente</th><th>Periodo</th><th class="c">Equipos</th><th>Publicado</th><th>Recibido a satisfacción</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= $r['anulado'] ? 'muted' : '' ?>">
        <td class="nowrap"><strong><?= e(pub_codigo($r)) ?></strong><?= $r['anulado'] ? '<br>' . badge('Anulado', 'secondary') : '' ?></td>
        <td><?= e($r['empresa_nombre']) ?></td>
        <td class="small nowrap"><?= fdate($r['desde']) ?> al <?= fdate($r['hasta']) ?></td>
        <td class="c"><?= (int)$r['equipos'] ?></td>
        <td class="small"><?= fdate($r['publicado'], true) ?><br><span class="muted"><?= e($r['publicador'] ?? '—') ?></span></td>
        <td class="small">
          <?php if ($r['recibido']): ?><i class="bi bi-check2-circle text-success me-1"></i><?= e($r['recibido_nombre']) ?><br><span class="muted"><?= fdate($r['recibido'], true) ?></span>
          <?php else: ?><span class="muted">Pendiente<?= $equipo ? ($r['descargado'] ? ' · descargado ' . fdate($r['descargado'], true) : ' · sin descargar') : '' ?></span><?php endif; ?>
        </td>
        <td class="r nowrap">
          <a class="btn btn-sm btn-outline-primary" href="<?= url('mant_publicados', ['descargar' => $r['id']]) ?>"><i class="bi bi-download me-1"></i>Descargar</a>
          <?php if (pub_es_cliente() && !$r['recibido'] && !$r['anulado']): ?>
            <form method="post" class="d-inline" data-confirm="¿Confirma que recibió a satisfacción el informe <?= e(pub_codigo($r)) ?>? Quedará registrado con su nombre y la fecha."><?= csrf_field() ?><input type="hidden" name="accion" value="recibir"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>Recibido a satisfacción</button></form>
          <?php endif; ?>
          <?php if (is_admin() && $r['anulado']): ?>
            <form method="post" class="d-inline" data-confirm="¿Eliminar definitivamente el informe <?= e(pub_codigo($r)) ?> y su PDF? No se puede deshacer."><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger"><i class="bi bi-trash me-1"></i>Eliminar</button></form>
          <?php endif; ?>
          <?php if ($equipo && !$r['anulado']): ?>
            <form method="post" class="d-inline" data-confirm="¿Anular el informe <?= e(pub_codigo($r)) ?>? El cliente dejará de verlo."><?= csrf_field() ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Anular"><i class="bi bi-x-lg"></i></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="empty">Todavía no hay informes publicados.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
