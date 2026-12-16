<?php
/** Lista y búsqueda de trámites (DNI, nombre, código, placa). */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
$u = exigir_usuario();

$b = trim((string)($_GET['b'] ?? ''));
$tipo = (string)($_GET['tipo'] ?? '');
$tipos = tipos_tramite();
$where = ['t.archivado = 0']; $p = [];
if ($b !== '') {
    $where[] = '(c.dni LIKE ? OR c.nombres LIKE ? OR t.codigo LIKE ? OR t.placa LIKE ? OR t.serie LIKE ?)';
    $like = '%' . mb_substr($b, 0, 40) . '%';
    array_push($p, $like, $like, $like, $like, $like);
}
if (isset($tipos[$tipo])) { $where[] = 't.tipo = ?'; $p[] = $tipo; }
$filas = todos('SELECT t.*, c.dni, c.nombres FROM tramites t JOIN clientes c ON c.id = t.cliente_id WHERE ' . implode(' AND ', $where) . ' ORDER BY t.actualizado DESC LIMIT 200', $p);
$clientes = $b !== '' ? todos('SELECT * FROM clientes WHERE dni LIKE ? OR nombres LIKE ? ORDER BY nombres LIMIT 20', ['%' . $b . '%', '%' . $b . '%']) : [];

cabecera('Trámites', 'admin', $u['nombre']);
admin_menu($u, 'panel.php');
?>
<section class="tarjeta">
  <form class="buscador" method="get">
    <input name="b" value="<?= e($b) ?>" placeholder="Buscar por DNI, nombre, código, placa o VIN">
    <select name="tipo"><option value="">Todos</option><?php foreach ($tipos as $k => $t): ?><option value="<?= e($k) ?>"<?= $k === $tipo ? ' selected' : '' ?>><?= e($t['corto']) ?></option><?php endforeach; ?></select>
    <button class="btn" type="submit">Buscar</button>
  </form>
</section>

<?php if ($clientes): ?>
<section class="tarjeta">
  <h2>Clientes</h2>
  <table class="tabla"><tr><th>DNI</th><th>Nombre</th><th>Celular</th><th></th></tr>
  <?php foreach ($clientes as $c): ?>
    <tr><td><?= e($c['dni']) ?></td><td><?= e($c['nombres']) ?><?= $c['activo'] ? '' : ' <span class="badge gris">inactivo</span>' ?></td><td><?= e($c['celular']) ?></td>
        <td><a href="cliente.php?id=<?= (int)$c['id'] ?>">Abrir</a></td></tr>
  <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<section class="tarjeta">
  <h2>Trámites <?= $b !== '' ? 'encontrados' : 'recientes' ?> (<?= count($filas) ?>)</h2>
  <?php if (!$filas): ?><p class="nota">No hay trámites. Empiece creando un cliente con “+ Nuevo cliente”.</p><?php else: ?>
  <table class="tabla">
    <tr><th>Código</th><th>Tipo</th><th>Cliente</th><th>Vehículo / placa</th><th>Estado</th><th>Actualizado</th></tr>
    <?php foreach ($filas as $t): ?>
    <tr>
      <td><a href="tramite.php?id=<?= (int)$t['id'] ?>"><b><?= e($t['codigo']) ?></b></a></td>
      <td><?= e($tipos[$t['tipo']]['corto'] ?? $t['tipo']) ?></td>
      <td><?= e($t['nombres']) ?><br><small><?= e($t['dni']) ?></small></td>
      <td><?= e(vehiculo_texto($t)) ?><br><small><?= e($t['placa'] ?: '—') ?></small></td>
      <td><span class="estado est-<?= e($t['estado']) ?>"><?= e(estado_info($t['tipo'], $t['estado'])[0]) ?></span></td>
      <td><small><?= e(fecha_bonita($t['actualizado'])) ?></small></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<?php pie();
