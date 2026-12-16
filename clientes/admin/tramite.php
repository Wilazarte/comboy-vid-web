<?php
/** Gestión de un trámite: estado, datos del vehículo, subida de PDF (con versiones) y archivo. */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
$u = exigir_usuario();

$id = (int)($_GET['id'] ?? 0);
$t = uno('SELECT * FROM tramites WHERE id = ?', [$id]);
if (!$t) { http_response_code(404); exit('Trámite no encontrado'); }
$c = uno('SELECT * FROM clientes WHERE id = ?', [$t['cliente_id']]);
$tipos = tipos_tramite();
$estados = $tipos[$t['tipo']]['estados'] ?? [];
$error = '';
const MAX_PDF = 10 * 1024 * 1024;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $accion = post('accion', 20);

    if ($accion === 'estado') {
        $estado = post('estado', 20);
        $nota = post('nota', 300);
        if (!isset($estados[$estado])) $error = 'Estado no válido.';
        else {
            q('UPDATE tramites SET estado = ?, actualizado = ? WHERE id = ?', [$estado, ahora(), $id]);
            q('INSERT INTO tramite_historial (tramite_id, estado, nota, usuario_id, fecha) VALUES (?,?,?,?,?)', [$id, $estado, $nota, $u['id'], ahora()]);
            auditar(actor($u), 'estado_cambiado', "{$t['codigo']}: {$t['estado']} -> $estado");
            $msg = 'Estado actualizado.';
            if (!empty($_POST['avisar']) && $c['activo']) {
                $txt = sin_tildes("COMBOY VID: su tramite {$t['codigo']} ahora esta: {$estados[$estado][0]}. Detalles en comboyvid.com/clientes");
                $msg .= enviar_sms($c['celular'], $txt) ? ' Se avisó al cliente por SMS.' : ' No se pudo enviar el SMS.';
                auditar(actor($u), 'sms_aviso_estado', $t['codigo']);
            }
            flash($msg);
            redirigir('tramite.php?id=' . $id);
        }
    } elseif ($accion === 'datos') {
        q('UPDATE tramites SET categoria=?, marca=?, vehiculo=?, serie=?, motor=?, placa=?, nota=?, actualizado=? WHERE id=?', [
            categoria_post(), mb_strtoupper(post('marca', 40), 'UTF-8'), post('vehiculo', 120), strtoupper(post('serie', 40)), strtoupper(post('motor', 40)),
            strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', post('placa', 12))), post('nota', 500), ahora(), $id]);
        auditar(actor($u), 'tramite_editado', $t['codigo']);
        flash('Datos guardados.');
        redirigir('tramite.php?id=' . $id);
    } elseif ($accion === 'subir') {
        $f = $_FILES['pdf'] ?? null;
        $tipoDoc = post('tipo_doc', 20);
        $nombre = post('nombre', 100) ?: (tipos_documento()[$tipoDoc] ?? 'Documento');
        $cab = ($f && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) ? (string)file_get_contents($f['tmp_name'], false, null, 0, 5) : '';
        $mime = $cab !== '' ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
        if (!isset(tipos_documento()[$tipoDoc])) $error = 'Elija el tipo de documento.';
        elseif (!$f || $f['error'] !== UPLOAD_ERR_OK) $error = 'No se recibió el archivo (máximo 10 MB).';
        elseif ($f['size'] > MAX_PDF) $error = 'El PDF pesa más de 10 MB.';
        elseif ($cab !== '%PDF-' || $mime !== 'application/pdf') $error = 'Solo se aceptan archivos PDF reales.';
        else {
            $rel = date('Y') . '/' . date('m') . '/' . bin2hex(random_bytes(20)) . '.pdf';
            $dest = ruta_documento($rel);
            if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0750, true);
            if (!move_uploaded_file($f['tmp_name'], $dest)) $error = 'No se pudo guardar el archivo.';
            else {
                @chmod($dest, 0640);
                $ver = (int)(uno('SELECT MAX(version) v FROM documentos WHERE tramite_id = ? AND tipo = ?', [$id, $tipoDoc])['v'] ?? 0) + 1;
                // La versión anterior NO se borra: queda archivada (vigente = 0) y se puede recuperar.
                q('UPDATE documentos SET vigente = 0 WHERE tramite_id = ? AND tipo = ? AND vigente = 1', [$id, $tipoDoc]);
                q('INSERT INTO documentos (tramite_id, cliente_id, tipo, nombre, archivo, sha256, bytes, version, subido_por, fecha) VALUES (?,?,?,?,?,?,?,?,?,?)',
                  [$id, $t['cliente_id'], $tipoDoc, $nombre, $rel, hash_file('sha256', $dest), filesize($dest), $ver, $u['id'], ahora()]);
                q('UPDATE tramites SET actualizado = ? WHERE id = ?', [ahora(), $id]);
                auditar(actor($u), 'documento_subido', "{$t['codigo']} $tipoDoc v$ver");
                flash("Documento subido (versión $ver). El cliente ya puede descargarlo.");
                redirigir('tramite.php?id=' . $id);
            }
        }
    } elseif ($accion === 'doc_vigente') {
        $did = (int)($_POST['doc'] ?? 0);
        $v = !empty($_POST['vigente']) ? 1 : 0;
        $d = uno('SELECT * FROM documentos WHERE id = ? AND tramite_id = ?', [$did, $id]);
        if ($d) {
            if ($v) q('UPDATE documentos SET vigente = 0 WHERE tramite_id = ? AND tipo = ?', [$id, $d['tipo']]);
            q('UPDATE documentos SET vigente = ? WHERE id = ?', [$v, $did]);
            auditar(actor($u), $v ? 'documento_restaurado' : 'documento_archivado', "{$t['codigo']} doc $did");
            flash($v ? 'Documento restaurado: el cliente vuelve a verlo.' : 'Documento archivado: el cliente ya no lo ve (no se borró).');
        }
        redirigir('tramite.php?id=' . $id);
    } elseif ($accion === 'archivar') {
        $a = $t['archivado'] ? 0 : 1;
        q('UPDATE tramites SET archivado = ?, actualizado = ? WHERE id = ?', [$a, ahora(), $id]);
        auditar(actor($u), $a ? 'tramite_archivado' : 'tramite_restaurado', $t['codigo']);
        flash($a ? 'Trámite archivado (oculto para el cliente).' : 'Trámite restaurado.');
        redirigir('tramite.php?id=' . $id);
    }
}

$hist = todos('SELECT * FROM tramite_historial WHERE tramite_id = ? ORDER BY id DESC', [$id]);
$docs = todos('SELECT * FROM documentos WHERE tramite_id = ? ORDER BY vigente DESC, id DESC', [$id]);
$descargas = todos("SELECT fecha, accion, detalle, ip FROM auditoria WHERE actor = ? AND accion IN ('descarga','confirmacion_incorrecta','descarga_denegada') ORDER BY id DESC LIMIT 30", ['cliente:' . $t['cliente_id']]);

cabecera($t['codigo'], 'admin', $u['nombre']);
admin_menu($u);
?>
<p class="migas"><a href="cliente.php?id=<?= (int)$c['id'] ?>">← <?= e($c['nombres']) ?> (DNI <?= e($c['dni']) ?>)</a></p>
<?php if ($error): ?><div class="aviso aviso-error"><?= e($error) ?></div><?php endif; ?>

<section class="tarjeta">
  <div class="tramite-top"><span class="badge tipo-<?= e($t['tipo']) ?>"><?= e($tipos[$t['tipo']]['nombre'] ?? '') ?></span><span class="codigo-tr"><?= e($t['codigo']) ?></span></div>
  <h1><?= e(vehiculo_texto($t)) ?> <?= $t['archivado'] ? '<span class="badge gris">archivado</span>' : '' ?></h1>
  <div class="estado est-<?= e($t['estado']) ?> grande"><?= e($estados[$t['estado']][0] ?? $t['estado']) ?></div>
  <form method="post" class="form-grid">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="estado">
    <label>Nuevo estado <select name="estado"><?php foreach ($estados as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $t['estado'] ? ' selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></label>
    <label>Nota para el cliente (opcional) <input name="nota" maxlength="300" placeholder="Ej. N.° de título SUNARP 2026-01234567"></label>
    <label class="check"><input type="checkbox" name="avisar" value="1"<?= cfg('avisar_cambios_sms', true) ? ' checked' : '' ?>> Avisar al cliente por SMS (<?= e(celular_mascara($c['celular'])) ?>)</label>
    <div class="full"><button class="btn" type="submit">Actualizar estado</button></div>
  </form>
</section>

<section class="tarjeta">
  <h2>Documentos</h2>
  <form method="post" enctype="multipart/form-data" class="form-grid">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="subir">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_PDF ?>">
    <label>Tipo <select name="tipo_doc"><?php foreach (tipos_documento() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
    <label>Nombre que verá el cliente <input name="nombre" maxlength="100" placeholder="Ej. Tarjeta de propiedad electrónica"></label>
    <label class="full">Archivo PDF (máx. 10 MB) <input type="file" name="pdf" accept="application/pdf,.pdf" required></label>
    <div class="full"><button class="btn" type="submit">Subir PDF</button> <span class="nota">Si sube otro del mismo tipo, el anterior queda archivado como versión antigua (no se borra).</span></div>
  </form>
  <?php if ($docs): ?>
  <table class="tabla">
    <tr><th>Documento</th><th>Versión</th><th>Subido</th><th>Estado</th><th></th></tr>
    <?php foreach ($docs as $d): ?>
    <tr<?= $d['vigente'] ? '' : ' class="apagado"' ?>>
      <td><a href="documento.php?id=<?= (int)$d['id'] ?>"><?= e($d['nombre']) ?></a><br><small><?= e(tipos_documento()[$d['tipo']] ?? '') ?> · <?= number_format($d['bytes'] / 1024) ?> KB</small></td>
      <td>v<?= (int)$d['version'] ?></td>
      <td><small><?= e(fecha_bonita($d['fecha'])) ?><br><?= e(nombre_usuario((int)$d['subido_por'])) ?></small></td>
      <td><?= $d['vigente'] ? '<span class="badge verde">Visible al cliente</span>' : '<span class="badge gris">Archivado</span>' ?></td>
      <td><form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="doc_vigente"><input type="hidden" name="doc" value="<?= (int)$d['id'] ?>"><input type="hidden" name="vigente" value="<?= $d['vigente'] ? '' : '1' ?>">
          <button class="btn-link" type="submit"><?= $d['vigente'] ? 'Archivar' : 'Restaurar' ?></button></form></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>

<section class="tarjeta">
  <h2>Datos del vehículo</h2>
  <form method="post" class="form-grid" autocomplete="off">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="datos">
    <?php campos_vehiculo($t); ?>
    <label>Modelo, cilindrada y color <input name="vehiculo" maxlength="120" value="<?= e($t['vehiculo']) ?>"></label>
    <label>N.° de serie / VIN <input name="serie" maxlength="40" class="mayus" value="<?= e($t['serie']) ?>"></label>
    <label>N.° de motor <input name="motor" maxlength="40" class="mayus" value="<?= e($t['motor']) ?>"></label>
    <label>Placa <input name="placa" maxlength="12" class="mayus" value="<?= e($t['placa']) ?>"></label>
    <label class="full">Nota fija para el cliente <textarea name="nota" maxlength="500" rows="2"><?= e($t['nota']) ?></textarea></label>
    <div class="full"><button class="btn" type="submit">Guardar datos</button>
      <span class="nota">El cliente debe escribir esta placa (o los 4 últimos del VIN si aún no hay placa) para descargar.</span></div>
  </form>
</section>

<section class="tarjeta">
  <h2>Historial</h2>
  <ol class="linea"><?php foreach ($hist as $h): ?>
    <li><span class="fecha"><?= e(fecha_bonita($h['fecha'])) ?> · <?= e(nombre_usuario((int)$h['usuario_id'])) ?></span><b><?= e($estados[$h['estado']][0] ?? $h['estado']) ?></b><?php if ($h['nota']): ?><span class="nota-h"><?= e($h['nota']) ?></span><?php endif; ?></li>
  <?php endforeach; ?></ol>
</section>

<section class="tarjeta">
  <h2>Descargas del cliente</h2>
  <?php if (!$descargas): ?><p class="nota">El cliente aún no descargó documentos.</p><?php else: ?>
  <table class="tabla"><tr><th>Fecha</th><th>Acción</th><th>Detalle</th><th>IP</th></tr>
  <?php foreach ($descargas as $a): ?><tr><td><small><?= e($a['fecha']) ?></small></td><td><?= e($a['accion']) ?></td><td><small><?= e($a['detalle']) ?></small></td><td><small><?= e($a['ip']) ?></small></td></tr><?php endforeach; ?>
  </table><?php endif; ?>
</section>

<section class="tarjeta">
  <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="archivar">
    <button class="btn btn-gris" type="submit"><?= $t['archivado'] ? 'Restaurar trámite' : 'Archivar trámite (ocultar al cliente)' ?></button></form>
</section>
<?php pie();
