<?php
// Informe de mantenimientos realizados para entregar al cliente: vista previa y PDF
require_once APP_DIR . '/mant_publicados.php';
// La vista previa es interna; el cliente solo ve los informes ya aprobados y publicados
if (alcance() !== 'todos') redirect(url('mant_publicados'));
$title = 'Informe de mantenimientos';
[$es, $ep] = equipo_scope('eq');
$empresas = array_column(all("SELECT DISTINCT emp.id, emp.nombre FROM mantenimientos m JOIN equipos eq ON eq.id = m.equipo_id JOIN empresas emp ON emp.id = eq.empresa_id
    WHERE m.estado = 'Realizado' AND $es ORDER BY emp.nombre", $ep), 'nombre', 'id');

$empId = (int)($_POST['empresa'] ?? get('empresa', 0));
if (!isset($empresas[$empId])) $empId = count($empresas) === 1 ? (int)array_key_first($empresas) : 0;
$desde = valid_date($_POST['desde'] ?? get('desde')) ?: date('Y-m-01', strtotime('first day of last month'));
$hasta = valid_date($_POST['hasta'] ?? get('hasta')) ?: today();
if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
$obs = mb_substr(trim((string)($_POST['obs'] ?? get('obs', ''))), 0, 1500);
$filas = $empId ? mant_informe_filas($empId, $desde, $hasta) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('accion') === 'publicar') {
    require_perm('mantenimiento', 'aprobar');
    if (!$filas) { flash('No hay mantenimientos realizados para publicar.', 'warning'); redirect(url('mantenimiento_informe')); }
    $pid = pub_publicar(one('SELECT * FROM empresas WHERE id = ?', [$empId]), $filas, $desde, $hasta, $obs);
    $cod = pub_codigo(one('SELECT * FROM mant_publicados WHERE id = ?', [$pid]));
    if (post('avisar')) pub_notificar($pid);
    $avisados = post('avisar') && correo_activo() ? count(pub_destinatarios($empId)) : 0;
    flash('Informe ' . $cod . ' aprobado y publicado.' . ($avisados ? " Se avisa por correo a $avisados usuario(s) del cliente." : ' No se envió aviso por correo.'));
    redirect(url('mant_publicados'));
}
if (get('pdf') && $filas) {
    $empresa = one('SELECT * FROM empresas WHERE id = ?', [$empId]);
    mant_informe_pdf($empresa, $filas, $desde, $hasta, $obs)
        ->download('Informe_mantenimiento_' . trim(preg_replace('/[^A-Za-z0-9]+/', '_', $empresa['nombre']), '_') . '_' . $hasta . '.pdf', get('pdf') === 'ver');
}
$qs = ['p' => 'mantenimiento_informe', 'empresa' => $empId, 'desde' => $desde, 'hasta' => $hasta, 'obs' => $obs];
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <a class="btn btn-sm btn-outline-secondary" href="<?= url('mantenimiento') ?>"><i class="bi bi-arrow-left"></i> Planeador</a>
  <span class="muted small">Elija el cliente y las fechas; el PDF incluye los mantenimientos realizados en ese periodo.</span>
</div>
<form class="panel" method="get">
  <input type="hidden" name="p" value="mantenimiento_informe">
  <div class="form-grid">
    <div><label class="form-label req">Cliente</label><select class="form-select" name="empresa" required><option value="">— Seleccione —</option><?= options($empresas, $empId) ?></select></div>
    <div><label class="form-label">Realizados desde</label><input class="form-control" type="date" name="desde" value="<?= e($desde) ?>"></div>
    <div><label class="form-label">Hasta</label><input class="form-control" type="date" name="hasta" value="<?= e($hasta) ?>"></div>
    <div class="full"><label class="form-label">Observaciones generales para el cliente (opcional)</label><textarea class="form-control" name="obs" rows="3" maxlength="1500" placeholder="Conclusiones, equipos que requieren cambio, recomendaciones…"><?= e($obs) ?></textarea></div>
  </div>
  <div class="form-actions">
    <button class="btn btn-primary"><i class="bi bi-search me-1"></i>Consultar</button>
    <?php if ($filas): ?>
    <a class="btn btn-outline-primary" target="_blank" href="index.php?<?= e(http_build_query($qs + ['pdf' => 'ver'])) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Ver PDF</a>
    <a class="btn btn-outline-secondary" href="index.php?<?= e(http_build_query($qs + ['pdf' => 'bajar'])) ?>"><i class="bi bi-download me-1"></i>Descargar PDF</a>
    <?php endif; ?>
  </div>
  <?php if (!$empresas): ?><div class="muted small">Todavía no hay mantenimientos realizados en equipos con empresa asignada.</div><?php endif; ?>
</form>
<?php if ($filas && pub_es_equipo()): $dest = pub_destinatarios($empId); ?>
<form class="panel" method="post" data-confirm="¿Aprobar y publicar este informe? El cliente podrá descargarlo y el documento ya no cambia.">
  <?= csrf_field() ?><input type="hidden" name="accion" value="publicar"><input type="hidden" name="empresa" value="<?= $empId ?>">
  <input type="hidden" name="desde" value="<?= e($desde) ?>"><input type="hidden" name="hasta" value="<?= e($hasta) ?>"><input type="hidden" name="obs" value="<?= e($obs) ?>">
  <div class="panel-h"><h3>Aprobar y publicar para el cliente</h3></div>
  <p class="small muted mb-2">Revise primero el PDF. Al publicar se guarda tal como está, con su número, y queda en «Informes de mantenimiento».</p>
  <?php if (!$dest): ?><div class="alert alert-warning py-2 small">Esta empresa no tiene usuarios que puedan ver los informes. Cree uno (con la empresa asignada y un rol con el permiso «Informes de mantenimiento publicados») o entréguele el PDF usted.</div>
  <?php else: ?><p class="small mb-2">Podrán verlo: <?= e(implode(', ', array_map(fn($d) => $d['nombre'] . ' (' . $d['email'] . ')', $dest))) ?></p>
  <?php if (correo_activo()): ?><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="avisar" value="1" id="av" checked><label class="form-check-label small" for="av">Avisarles por correo con el enlace</label></div>
  <?php else: ?><p class="small muted mb-2">El correo no está activo: no se enviará aviso.</p><?php endif; ?><?php endif; ?>
  <button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Aprobar y publicar</button>
</form>
<?php endif; ?>
<?php if ($empId): ?>
<div class="panel">
  <div class="panel-h"><h3><?= count($filas) ?> mantenimiento(s) realizado(s)</h3><div class="actions"><span class="small muted">Si cambia las observaciones, pulse «Consultar» antes de abrir el PDF.</span></div></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Fecha</th><th>Equipo</th><th>Responsable</th><th>Técnico</th><th>Actividades y observaciones</th></tr></thead>
    <tbody>
    <?php foreach ($filas as $r): ?>
      <tr><td class="nowrap"><?= fdate($r['fecha_realizada']) ?></td>
        <td><strong><?= e($r['codigo']) ?></strong><br><small class="muted"><?= e($r['tipo'] . ' ' . trim(($r['marca'] ?? '') . ' ' . ($r['modelo'] ?? ''))) ?></small></td>
        <td><?= e($r['responsable'] ?: ($r['ubicacion'] ?: '—')) ?></td><td><?= e($r['tecnico'] ?: '—') ?></td>
        <td class="small"><?= e($r['actividades'] ?: '—') ?><?= $r['observaciones'] ? '<br><span class="muted">' . e($r['observaciones']) . '</span>' : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$filas): ?><tr><td colspan="5" class="empty">No hay mantenimientos realizados de este cliente en esas fechas.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
