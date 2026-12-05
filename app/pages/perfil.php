<?php
$title = 'Mi perfil';
$u = user();
$errors = [];
$firma = usuario_firma((int)$u['id']);   // cada quien solo ve y cambia la suya

if (get('firma') && $firma) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . (str_ends_with($firma, '.png') ? 'image/png' : 'image/jpeg'));
    header('Cache-Control: no-store');
    readfile($firma);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(post('accion'), ['firma', 'firma_quitar'], true)) {
    if (post('accion') === 'firma_quitar') {
        if ($firma) @unlink($firma);
        flash('Firma eliminada.');
    } else {
        require_once APP_DIR . '/lib/pdf.php';
        $f = $_FILES['firma'] ?? null;
        $datos = $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 2 * 1024 * 1024 ? (string)file_get_contents($f['tmp_name']) : '';
        $info = $datos !== '' ? @getimagesizefromstring($datos) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $info[0] > 3000 || $info[1] > 3000 || !(new SimplePdf(false))->addImage($datos)) {
            flash('No se pudo usar la imagen. Suba un JPG o PNG (de 8 bits, sin entrelazado) de máximo 2 MB y 3000 píxeles.', 'danger');
        } else {
            if ($firma) @unlink($firma);
            $ok = file_put_contents(UPLOAD_DIR . '/firma_' . (int)$u['id'] . ($info[2] === IMAGETYPE_PNG ? '.png' : '.jpg'), $datos);
            flash($ok ? 'Firma guardada.' : 'No se pudo guardar la firma.', $ok ? 'success' : 'danger');
        }
    }
    redirect(url('perfil'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = (string)post('nombre', '');
    $tel = post('telefono');
    $actual = (string)($_POST['actual'] ?? '');
    $nueva = (string)($_POST['nueva'] ?? '');
    $nueva2 = (string)($_POST['nueva2'] ?? '');
    if ($nombre === '') $errors[] = 'El nombre es obligatorio.';
    $d = ['nombre' => $nombre, 'telefono' => $tel];
    if ($nueva !== '') {
        if (!password_verify($actual, $u['password'])) $errors[] = 'La contraseña actual no es correcta.';
        elseif (strlen($nueva) < 8) $errors[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
        elseif ($nueva !== $nueva2) $errors[] = 'Las contraseñas nuevas no coinciden.';
        else $d['password'] = password_hash($nueva, PASSWORD_DEFAULT);
    }
    if (!$errors) {
        update('usuarios', $d, (int)$u['id']);
        flash(isset($d['password']) ? 'Perfil y contraseña actualizados.' : 'Perfil actualizado.');
        redirect(url('perfil'));
    }
}
?>
<div class="panel" style="max-width:680px">
  <?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div><label class="form-label">Nombre</label><input class="form-control" name="nombre" value="<?= e($u['nombre']) ?>" required></div>
      <div><label class="form-label">Teléfono</label><input class="form-control" name="telefono" value="<?= e($u['telefono']) ?>"></div>
      <div><label class="form-label">Correo</label><input class="form-control" value="<?= e($u['email']) ?>" disabled></div>
      <div><label class="form-label">Rol</label><input class="form-control" value="<?= e(nombre_rol($u)) ?><?= $u['empresa_nombre'] ? ' · ' . e($u['empresa_nombre']) : '' ?>" disabled></div>
    </div>
    <h6 class="sec">Cambiar contraseña</h6>
    <div class="form-grid">
      <div><label class="form-label">Contraseña actual</label><input class="form-control" type="password" name="actual"></div>
      <div><label class="form-label">Nueva contraseña</label><input class="form-control" type="password" name="nueva" minlength="8" autocomplete="new-password"></div>
      <div><label class="form-label">Repetir nueva</label><input class="form-control" type="password" name="nueva2" autocomplete="new-password"></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Guardar cambios</button></div>
  </form>
</div>
<?php if (can('mantenimiento', 'aprobar')): ?>
<div class="panel" style="max-width:680px">
  <div class="panel-h"><h3>Mi firma</h3></div>
  <p class="small muted">Aparece sobre «Realizado por» en el informe de mantenimiento cuando usted es el técnico. Use una imagen recortada de su firma, ojalá PNG con fondo transparente (o JPG con fondo blanco), máx. 2 MB.</p>
  <?php if ($firma): ?><p><img src="<?= url('perfil', ['firma' => 1, 'v' => filemtime($firma)]) ?>" alt="Mi firma" class="border rounded" style="max-width:260px;max-height:110px;background:#fff"></p><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
    <?= csrf_field() ?><input type="hidden" name="accion" value="firma">
    <input class="form-control form-control-sm" style="max-width:320px" type="file" name="firma" accept=".png,.jpg,.jpeg" required>
    <button class="btn btn-sm btn-outline-primary"><?= $firma ? 'Cambiar firma' : 'Subir firma' ?></button>
  </form>
  <?php if ($firma): ?><form method="post" class="mt-2" data-confirm="¿Quitar su firma?"><?= csrf_field() ?><input type="hidden" name="accion" value="firma_quitar"><button class="btn btn-sm btn-outline-danger">Quitar</button></form><?php endif; ?>
</div>
<?php endif; ?>
