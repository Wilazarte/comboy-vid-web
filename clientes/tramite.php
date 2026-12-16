<?php
/** Detalle de un trámite + historial + descarga de documentos. */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
$c = exigir_cliente();

$codigo = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_GET['c'] ?? '')));
// El ERP solo devuelve los trámites del cliente de esta sesión: cambiar el código en la URL no muestra trámites ajenos.
$t = null;
foreach (tramites_del_cliente($c) as $x) if ($x['codigo'] === $codigo) $t = $x;
if (!$t) {
    http_response_code(404);
    cabecera('No encontrado', $_SESSION['nombre'] ?: 'Cliente');
    echo '<section class="tarjeta"><h1>Trámite no encontrado</h1><p><a href="/clientes/panel.php">← Volver a mis trámites</a></p></section>';
    pie(); exit;
}

cabecera($t['codigo'], $_SESSION['nombre'] ?: 'Cliente');
?>
<p class="migas"><a href="/clientes/panel.php">← Mis trámites</a></p>
<section class="tarjeta">
  <h1 class="tit-seg tipo-<?= e(strtolower((string)$t['tipo'])) ?>"><?= e($t['titulo']) ?></h1>
  <p class="vehiculo"><?= e(vehiculo($t)) ?></p>
  <p class="codigo-tr"><?= e($t['codigo']) ?> · <?= e($t['tipoNombre']) ?></p>
  <dl class="datos">
    <?php if ($t['placa']): ?><dt>Placa</dt><dd><?= e($t['placa']) ?></dd><?php endif; ?>
    <?php if ($t['serieFinal']): ?><dt>N.° de serie / VIN</dt><dd>•••••<?= e($t['serieFinal']) ?></dd><?php endif; ?>
    <dt>Iniciado</dt><dd><?= e(fecha_bonita($t['creado'])) ?></dd>
  </dl>
  <div class="estado est-<?= e(strtolower((string)$t['estado'])) ?> grande"><?= e($t['estadoLabel']) ?></div>
  <div class="barra"><span data-pct="<?= (int)$t['progreso'] ?>"></span></div>
  <p class="desc"><?= e($t['estadoDesc']) ?></p>
  <?php if ($t['nota']): ?><div class="aviso aviso-info"><b>Nota de COMBOY VID:</b> <?= nl2br(e($t['nota'])) ?></div><?php endif; ?>
</section>

<section class="tarjeta">
  <h2>Documentos</h2>
  <?php if (!$t['documentos']): ?>
    <p class="nota">Aún no hay documentos disponibles. Le avisaremos por SMS cuando su tarjeta esté lista.</p>
  <?php else: foreach ($t['documentos'] as $d): ?>
    <form class="doc" method="post" action="/clientes/descargar.php">
      <?= csrf_campo() ?>
      <input type="hidden" name="doc" value="<?= e($d['id']) ?>">
      <input type="hidden" name="c" value="<?= e($t['codigo']) ?>">
      <div class="doc-info">
        <b>📄 <?= e($d['nombre']) ?></b>
        <span class="meta"><?= e($d['tipo']) ?> · <?= number_format(((int)$d['bytes']) / 1024, 0) ?> KB · <?= e(fecha_bonita($d['fecha'])) ?></span>
      </div>
      <?php if ($t['confirmar'] === 'placa'): ?>
        <label>Por seguridad, escriba la placa del vehículo
          <input name="confirmar" required maxlength="10" autocomplete="off" placeholder="Ej. 1234-AB" class="mayus"></label>
      <?php elseif ($t['confirmar'] === 'serie'): ?>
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
  <?php foreach ($t['historial'] as $h): ?>
    <li><span class="fecha"><?= e(fecha_bonita($h['fecha'])) ?></span><b><?= e($h['estado']) ?></b><?php if ($h['nota']): ?><span class="nota-h"><?= e($h['nota']) ?></span><?php endif; ?></li>
  <?php endforeach; ?>
  </ol>
  <p class="nota">¿Dudas sobre este trámite? <a href="https://wa.me/51983148798?text=<?= rawurlencode('Hola COMBOY VID, consulto por mi trámite ' . $t['codigo']) ?>" target="_blank" rel="noopener">Escríbanos por WhatsApp</a>.</p>
</section>
<?php pie();
