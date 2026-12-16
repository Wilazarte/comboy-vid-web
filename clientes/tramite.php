<?php
/** Detalle de un trámite + historial + descarga de documentos. */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
$c = exigir_cliente();

$codigo = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string)($_GET['c'] ?? '')));
// La consulta SIEMPRE filtra por el cliente de la sesión: cambiar el código en la URL no muestra trámites ajenos.
$t = uno('SELECT * FROM tramites WHERE codigo = ? AND cliente_id = ? AND archivado = 0', [$codigo, $c['id']]);
if (!$t) {
    if ($codigo !== '') auditar('cliente:' . $c['id'], 'acceso_denegado', 'tramite ' . $codigo);
    http_response_code(404);
    cabecera('No encontrado', 'cliente', $c['nombres']);
    echo '<section class="tarjeta"><h1>Trámite no encontrado</h1><p><a href="/clientes/panel.php">← Volver a mis trámites</a></p></section>';
    pie(); exit;
}
$hist = todos('SELECT * FROM tramite_historial WHERE tramite_id = ? ORDER BY id DESC', [$t['id']]);
$docs = todos('SELECT id, tipo, nombre, bytes, fecha, version FROM documentos WHERE tramite_id = ? AND cliente_id = ? AND vigente = 1 ORDER BY id DESC', [$t['id'], $c['id']]);
$tipos = tipos_tramite();
[$est, $desc] = estado_info($t['tipo'], $t['estado']);
$confirmar = cfg('confirmar_descarga', true) ? ($t['placa'] ? 'placa' : ($t['serie'] ? 'serie' : '')) : '';

cabecera($t['codigo'], 'cliente', $c['nombres']);
?>
<p class="migas"><a href="/clientes/panel.php">← Mis trámites</a></p>
<section class="tarjeta">
  <h1 class="tit-seg tipo-<?= e($t['tipo']) ?>"><?= e($tipos[$t['tipo']]['corto'] ?? $t['tipo']) ?></h1>
  <p class="vehiculo"><?= e(vehiculo_texto($t)) ?></p>
  <p class="codigo-tr"><?= e($t['codigo']) ?> · <?= e($tipos[$t['tipo']]['nombre'] ?? '') ?></p>
  <dl class="datos">
    <?php if ($t['placa']): ?><dt>Placa</dt><dd><?= e($t['placa']) ?></dd><?php endif; ?>
    <?php if ($t['serie']): ?><dt>N.° de serie / VIN</dt><dd>•••••<?= e(substr($t['serie'], -4)) ?></dd><?php endif; ?>
    <dt>Iniciado</dt><dd><?= e(fecha_bonita($t['creado'])) ?></dd>
  </dl>
  <div class="estado est-<?= e($t['estado']) ?> grande"><?= e($est) ?></div>
  <div class="barra"><span data-pct="<?= estado_progreso($t['tipo'], $t['estado']) ?>"></span></div>
  <p class="desc"><?= e($desc) ?></p>
  <?php if ($t['nota']): ?><div class="aviso aviso-info"><b>Nota de COMBOY VID:</b> <?= nl2br(e($t['nota'])) ?></div><?php endif; ?>
</section>

<section class="tarjeta">
  <h2>Documentos</h2>
  <?php if (!$docs): ?>
    <p class="nota">Aún no hay documentos disponibles. Le avisaremos cuando su tarjeta esté lista.</p>
  <?php else: foreach ($docs as $d): ?>
    <form class="doc" method="post" action="/clientes/descargar.php">
      <?= csrf_campo() ?>
      <input type="hidden" name="doc" value="<?= (int)$d['id'] ?>">
      <div class="doc-info">
        <b>📄 <?= e($d['nombre']) ?></b>
        <span class="meta"><?= e(tipos_documento()[$d['tipo']] ?? '') ?> · <?= number_format($d['bytes'] / 1024, 0) ?> KB · <?= e(fecha_bonita($d['fecha'])) ?></span>
      </div>
      <?php if ($confirmar === 'placa'): ?>
        <label>Por seguridad, escriba la placa del vehículo
          <input name="confirmar" required maxlength="10" autocomplete="off" placeholder="Ej. 1234-AB" class="mayus"></label>
      <?php elseif ($confirmar === 'serie'): ?>
        <label>Por seguridad, escriba los 4 últimos caracteres del N.° de serie / VIN
          <input name="confirmar" required maxlength="4" autocomplete="off" class="mayus"></label>
      <?php endif; ?>
      <button class="btn" type="submit">Descargar PDF</button>
    </form>
  <?php endforeach; endif; ?>
</section>

<section class="tarjeta">
  <h2>Historial</h2>
  <ol class="linea">
  <?php foreach ($hist as $h): [$he] = estado_info($t['tipo'], $h['estado']); ?>
    <li><span class="fecha"><?= e(fecha_bonita($h['fecha'])) ?></span><b><?= e($he) ?></b><?php if ($h['nota']): ?><span class="nota-h"><?= e($h['nota']) ?></span><?php endif; ?></li>
  <?php endforeach; ?>
  </ol>
  <p class="nota">¿Dudas sobre este trámite? <a href="https://wa.me/51983148798?text=<?= rawurlencode('Hola COMBOY VID, consulto por mi trámite ' . $t['codigo']) ?>" target="_blank" rel="noopener">Escríbanos por WhatsApp</a>.</p>
</section>
<?php pie();
