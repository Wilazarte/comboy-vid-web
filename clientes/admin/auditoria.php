<?php
/** Registro de auditoría (solo administradores). No se puede editar ni borrar. */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
$u = exigir_usuario(true);
$f = trim((string)($_GET['f'] ?? ''));
$solo = !empty($_GET['alertas']);
$w = []; $p = [];
if ($f !== '') { $w[] = '(actor LIKE ? OR accion LIKE ? OR detalle LIKE ? OR ip LIKE ?)'; $l = '%' . mb_substr($f, 0, 40) . '%'; array_push($p, $l, $l, $l, $l); }
if ($solo) $w[] = "(accion LIKE 'ALERTA%' OR accion IN ('limite_ip_sms','descarga_denegada','acceso_denegado','confirmacion_incorrecta','clave_incorrecta','codigo_2fa_incorrecto'))";
$filas = todos('SELECT * FROM auditoria' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 300', $p);
cabecera('Auditoría', 'admin', $u['nombre']);
admin_menu($u, 'auditoria.php');
?>
<section class="tarjeta">
  <h1>Auditoría</h1>
  <form class="buscador" method="get">
    <input name="f" value="<?= e($f) ?>" placeholder="Filtrar por actor, acción, detalle o IP">
    <label class="check"><input type="checkbox" name="alertas" value="1"<?= $solo ? ' checked' : '' ?>> Solo alertas e intentos fallidos</label>
    <button class="btn" type="submit">Filtrar</button>
  </form>
  <table class="tabla"><tr><th>Fecha</th><th>Quién</th><th>Acción</th><th>Detalle</th><th>IP</th></tr>
  <?php foreach ($filas as $a): ?>
    <tr<?= str_starts_with($a['accion'], 'ALERTA') ? ' class="alerta"' : '' ?>><td><small><?= e($a['fecha']) ?></small></td><td><?= e($a['actor']) ?></td><td><?= e($a['accion']) ?></td><td><small><?= e($a['detalle']) ?></small></td><td><small><?= e($a['ip']) ?></small></td></tr>
  <?php endforeach; ?></table>
</section>
<?php pie();
