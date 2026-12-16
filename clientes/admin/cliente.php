<?php
/** Crear / editar cliente y abrirle trámites. */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
$u = exigir_usuario();

$id = (int)($_GET['id'] ?? 0);
$c = $id ? uno('SELECT * FROM clientes WHERE id = ?', [$id]) : null;
if ($id && !$c) { http_response_code(404); exit('Cliente no encontrado'); }
$tipos = tipos_tramite();
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $accion = post('accion', 20);
    if ($accion === 'guardar') {
        $dni = preg_replace('/\D/', '', post('dni', 12));
        $nombres = mb_strtoupper(post('nombres', 120), 'UTF-8');
        $cel = celular_normalizado(post('celular', 20));
        $email = post('email', 120);
        $activo = !empty($_POST['activo']) || !$c ? 1 : 0;
        if (!dni_valido($dni)) $error = 'DNI no válido (8 dígitos).';
        elseif (mb_strlen($nombres) < 3) $error = 'Escriba los nombres y apellidos.';
        elseif (!$cel) $error = 'Celular no válido (9 dígitos, empieza con 9).';
        elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Correo no válido.';
        elseif (($o = uno('SELECT id FROM clientes WHERE dni = ?', [$dni])) && (int)$o['id'] !== $id) $error = 'Ya existe un cliente con ese DNI.';
        else {
            if ($c) {
                $cambios = [];
                foreach (['dni' => $dni, 'nombres' => $nombres, 'celular' => $cel, 'email' => $email, 'activo' => $activo] as $k => $v) if ((string)$c[$k] !== (string)$v) $cambios[] = $k;
                q('UPDATE clientes SET dni=?, nombres=?, celular=?, email=?, activo=?, actualizado=? WHERE id=?', [$dni, $nombres, $cel, $email, $activo, ahora(), $id]);
                if (in_array('celular', $cambios, true)) q('UPDATE otp SET usado = 1 WHERE cliente_id = ?', [$id]);
                auditar(actor($u), 'cliente_editado', "cliente $id: " . implode(',', $cambios));
                flash('Cliente actualizado.');
            } else {
                q('INSERT INTO clientes (dni, nombres, celular, email, creado, actualizado) VALUES (?,?,?,?,?,?)', [$dni, $nombres, $cel, $email, ahora(), ahora()]);
                $id = (int)db()->lastInsertId();
                auditar(actor($u), 'cliente_creado', "cliente $id " . dni_mascara($dni));
                flash('Cliente creado. Ahora ábrale un trámite.');
            }
            redirigir('cliente.php?id=' . $id);
        }
    } elseif ($accion === 'tramite' && $c) {
        $tipo = post('tipo', 20);
        if (!isset($tipos[$tipo])) $error = 'Elija el tipo de trámite.';
        else {
            $estado = array_key_first($tipos[$tipo]['estados']);
            db()->beginTransaction();
            q('INSERT INTO tramites (codigo, cliente_id, tipo, estado, categoria, marca, vehiculo, serie, motor, placa, creado, actualizado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
              ['TMP-' . bin2hex(random_bytes(6)), $id, $tipo, $estado, categoria_post(), mb_strtoupper(post('marca', 40), 'UTF-8'), post('vehiculo', 120), strtoupper(post('serie', 40)), strtoupper(post('motor', 40)), placa_formato(post('placa', 12)), ahora(), ahora()]);
            $tid = (int)db()->lastInsertId();
            $codigo = ($tipo === 'tarjeta' ? 'TP' : 'PL') . '-' . date('Y') . '-' . str_pad((string)$tid, 5, '0', STR_PAD_LEFT);
            q('UPDATE tramites SET codigo = ? WHERE id = ?', [$codigo, $tid]);
            q('INSERT INTO tramite_historial (tramite_id, estado, nota, usuario_id, fecha) VALUES (?,?,?,?,?)', [$tid, $estado, post('nota', 300), $u['id'], ahora()]);
            db()->commit();
            auditar(actor($u), 'tramite_creado', "$codigo cliente $id");
            flash("Trámite $codigo creado.");
            redirigir('tramite.php?id=' . $tid);
        }
    }
}
function placa_formato(string $p): string { return strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $p)); }

$tramites = $c ? todos('SELECT * FROM tramites WHERE cliente_id = ? ORDER BY id DESC', [$id]) : [];
cabecera($c ? $c['nombres'] : 'Nuevo cliente', 'admin', $u['nombre']);
admin_menu($u, $c ? '' : 'cliente.php');
?>
<?php if ($error): ?><div class="aviso aviso-error"><?= e($error) ?></div><?php endif; ?>
<section class="tarjeta">
  <h1><?= $c ? 'Cliente' : 'Nuevo cliente' ?></h1>
  <form method="post" class="form-grid" autocomplete="off">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="guardar">
    <label>DNI <input name="dni" required maxlength="8" inputmode="numeric" class="solo-num" value="<?= e($c['dni'] ?? post('dni')) ?>"></label>
    <label>Nombres y apellidos <input name="nombres" required maxlength="120" value="<?= e($c['nombres'] ?? post('nombres')) ?>"></label>
    <label>Celular (recibe el código SMS) <input name="celular" required maxlength="15" inputmode="tel" value="<?= e($c['celular'] ?? post('celular')) ?>"></label>
    <label>Correo (opcional) <input name="email" type="email" maxlength="120" value="<?= e($c['email'] ?? post('email')) ?>"></label>
    <?php if ($c): ?><label class="check"><input type="checkbox" name="activo" value="1"<?= $c['activo'] ? ' checked' : '' ?>> Acceso activo al portal</label><?php endif; ?>
    <div class="full"><button class="btn" type="submit">Guardar cliente</button>
    <?php if ($c): ?><span class="nota">Antes de cambiar el celular, confirme la identidad del cliente con su DNI físico (evita el robo de cuenta por duplicado de chip).</span><?php endif; ?></div>
  </form>
</section>

<?php if ($c): ?>
<section class="tarjeta">
  <h2>Trámites de este cliente</h2>
  <?php if (!$tramites): ?><p class="nota">Sin trámites todavía.</p><?php else: ?>
  <table class="tabla"><tr><th>Código</th><th>Tipo</th><th>Vehículo</th><th>Estado</th></tr>
  <?php foreach ($tramites as $t): ?>
    <tr><td><a href="tramite.php?id=<?= (int)$t['id'] ?>"><b><?= e($t['codigo']) ?></b></a><?= $t['archivado'] ? ' <span class="badge gris">archivado</span>' : '' ?></td>
        <td><?= e($tipos[$t['tipo']]['corto'] ?? '') ?></td><td><?= e(vehiculo_texto($t)) ?> <?= e($t['placa']) ?></td>
        <td><?= e(estado_info($t['tipo'], $t['estado'])[0]) ?></td></tr>
  <?php endforeach; ?></table>
  <?php endif; ?>
</section>
<section class="tarjeta">
  <h2>Abrir nuevo trámite</h2>
  <form method="post" class="form-grid" autocomplete="off">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="tramite">
    <label>Tipo <select name="tipo" required><?php foreach ($tipos as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t['nombre']) ?></option><?php endforeach; ?></select></label>
    <?php campos_vehiculo([]); ?>
    <label>Modelo, cilindrada y color <input name="vehiculo" maxlength="120" placeholder="Ej. 200cc roja"></label>
    <label>N.° de serie / VIN <input name="serie" maxlength="40" class="mayus"></label>
    <label>N.° de motor <input name="motor" maxlength="40" class="mayus"></label>
    <label>Placa (si ya tiene) <input name="placa" maxlength="12" class="mayus" placeholder="Ej. 1234-AB"></label>
    <label>Nota inicial (la ve el cliente) <input name="nota" maxlength="300"></label>
    <div class="full"><button class="btn" type="submit">Crear trámite</button></div>
  </form>
</section>
<?php endif; ?>
<?php pie();
