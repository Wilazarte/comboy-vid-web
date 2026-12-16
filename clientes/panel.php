<?php
/** Panel del cliente: solo ve los trámites vinculados a SU DNI. */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
$c = exigir_cliente();

$tramites = todos('SELECT t.*, (SELECT COUNT(*) FROM documentos d WHERE d.tramite_id = t.id AND d.vigente = 1) AS docs
                   FROM tramites t WHERE t.cliente_id = ? AND t.archivado = 0 ORDER BY t.actualizado DESC', [$c['id']]);
$tipos = tipos_tramite();
$nombre = explode(' ', trim($c['nombres']))[0];

cabecera('Mis trámites', 'cliente', $c['nombres']);
?>
<section class="tarjeta">
  <h1>Hola, <?= e($nombre) ?></h1>
  <p class="sub">Estos son sus trámites con COMBOY VID. Toque uno para ver el detalle y descargar sus documentos.</p>
</section>

<?php if (!$tramites): ?>
<section class="tarjeta vacio">
  <p>Todavía no tiene trámites registrados en el portal.</p>
  <p>Si compró un equipo y está esperando su tarjeta de propiedad o su placa, escríbanos al
     <a href="https://wa.me/51983148798?text=<?= rawurlencode('Hola COMBOY VID, quiero consultar mi trámite de tarjeta de propiedad / placa') ?>" target="_blank" rel="noopener">WhatsApp 983 148 798</a>.</p>
</section>
<?php endif; ?>

<div class="grid-tramites">
<?php foreach ($tramites as $t):
    [$est, $desc] = estado_info($t['tipo'], $t['estado']);
    $pct = estado_progreso($t['tipo'], $t['estado']); ?>
  <a class="tarjeta tramite" href="/clientes/tramite.php?c=<?= e($t['codigo']) ?>">
    <div class="tramite-top">
      <span class="badge tipo-<?= e($t['tipo']) ?>"><?= e($tipos[$t['tipo']]['corto'] ?? $t['tipo']) ?></span>
      <span class="codigo-tr"><?= e($t['codigo']) ?></span>
    </div>
    <h2><?= e($t['vehiculo'] ?: 'Vehículo') ?></h2>
    <p class="meta"><?= $t['placa'] ? 'Placa <b>' . e($t['placa']) . '</b> · ' : '' ?>Actualizado <?= e(fecha_bonita($t['actualizado'])) ?></p>
    <div class="estado est-<?= e($t['estado']) ?>"><?= e($est) ?></div>
    <div class="barra"><span data-pct="<?= $pct ?>"></span></div>
    <p class="desc"><?= e($desc) ?></p>
    <?php if ($t['docs']): ?><p class="docs-ok">📄 <?= (int)$t['docs'] ?> documento(s) disponible(s)</p><?php endif; ?>
  </a>
<?php endforeach; ?>
</div>
<?php pie();
