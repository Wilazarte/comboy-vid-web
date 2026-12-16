<?php
/** Panel del cliente: solo ve los trámites del DNI con el que ingresó (lo garantiza el ERP). */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
$c = exigir_cliente();
$tramites = tramites_del_cliente($c);
$nombre = explode(' ', trim($_SESSION['nombre'] ?? ''))[0] ?? '';

cabecera('Mis trámites', $_SESSION['nombre'] ?: 'Cliente');
?>
<section class="tarjeta">
  <h1>Hola<?= $nombre !== '' ? ', ' . e($nombre) : '' ?></h1>
  <p class="sub">Estos son sus trámites con COMBOY VID. Toque uno para ver el detalle y descargar sus documentos.</p>
</section>

<?php if (!$tramites): ?>
<section class="tarjeta vacio">
  <p>Todavía no tiene trámites registrados en el portal.</p>
  <p>Si compró su moto y está esperando su tarjeta de propiedad o su placa, escríbanos al
     <a href="https://wa.me/51983148798?text=<?= rawurlencode('Hola COMBOY VID, quiero consultar mi trámite de tarjeta de propiedad / placa') ?>" target="_blank" rel="noopener">WhatsApp 983 148 798</a>.</p>
</section>
<?php endif; ?>

<div class="grid-tramites">
<?php foreach ($tramites as $t): ?>
  <a class="tarjeta tramite" href="/clientes/tramite.php?c=<?= e(rawurlencode((string)$t['codigo'])) ?>">
    <h2 class="tit-seg tipo-<?= e(strtolower((string)$t['tipo'])) ?>"><?= e($t['titulo']) ?></h2>
    <p class="vehiculo"><?= e(vehiculo($t)) ?></p>
    <p class="codigo-tr"><?= e($t['codigo']) ?></p>
    <p class="meta"><?= $t['placa'] ? 'Placa <b>' . e($t['placa']) . '</b> · ' : '' ?>Actualizado <?= e(fecha_bonita($t['actualizado'])) ?></p>
    <div class="estado est-<?= e(strtolower((string)$t['estado'])) ?>"><?= e($t['estadoLabel']) ?></div>
    <div class="barra"><span data-pct="<?= (int)$t['progreso'] ?>"></span></div>
    <p class="desc"><?= e($t['estadoDesc']) ?></p>
    <?php if ($t['documentos']): ?><p class="docs-ok">📄 <?= count($t['documentos']) ?> documento(s) disponible(s)</p><?php endif; ?>
  </a>
<?php endforeach; ?>
</div>
<?php pie();
