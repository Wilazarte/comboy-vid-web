<?php
/** Usuarios del equipo (solo administradores). Cada uno activa su 2FA en su primer ingreso. */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
$u = exigir_usuario(true);
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $accion = post('accion', 20);
    if ($accion === 'crear') {
        $usuario = strtolower(preg_replace('/[^a-z0-9._]/i', '', post('usuario', 40)));
        $pass = (string)($_POST['clave'] ?? '');
        $rol = post('rol', 10) === 'admin' ? 'admin' : 'operador';
        if (strlen($usuario) < 3) $error = 'Usuario de mínimo 3 letras.';
        elseif (strlen($pass) < 12) $error = 'Contraseña de mínimo 12 caracteres.';
        elseif (uno('SELECT id FROM usuarios WHERE usuario = ?', [$usuario])) $error = 'Ese usuario ya existe.';
        else {
            q('INSERT INTO usuarios (usuario, nombre, hash, totp_secreto, rol, creado) VALUES (?,?,?,?,?,?)',
              [$usuario, post('nombre', 80) ?: $usuario, password_hash($pass, PASSWORD_DEFAULT), base32_nuevo(), $rol, ahora()]);
            auditar(actor($u), 'usuario_creado', "$usuario ($rol)");
            flash("Usuario $usuario creado. En su primer ingreso configurará Google Authenticator.");
            redirigir('usuarios.php');
        }
    } else {
        $o = uno('SELECT * FROM usuarios WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
        if ($o && (int)$o['id'] !== (int)$u['id']) {
            if ($accion === 'activo') {
                q('UPDATE usuarios SET activo = ? WHERE id = ?', [$o['activo'] ? 0 : 1, $o['id']]);
                auditar(actor($u), $o['activo'] ? 'usuario_desactivado' : 'usuario_activado', $o['usuario']);
            } elseif ($accion === 'reset2fa') {
                q('UPDATE usuarios SET totp_secreto = ?, totp_activo = 0, totp_ultimo = 0 WHERE id = ?', [base32_nuevo(), $o['id']]);
                auditar(actor($u), 'usuario_2fa_reiniciado', $o['usuario']);
            } elseif ($accion === 'clave') {
                $pass = (string)($_POST['clave'] ?? '');
                if (strlen($pass) < 12) { flash('Contraseña de mínimo 12 caracteres.', 'error'); redirigir('usuarios.php'); }
                q('UPDATE usuarios SET hash = ?, fallos = 0, bloqueado_hasta = 0 WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $o['id']]);
                auditar(actor($u), 'usuario_clave_cambiada', $o['usuario']);
            }
            flash('Usuario actualizado.');
        }
        redirigir('usuarios.php');
    }
}
$lista = todos('SELECT * FROM usuarios ORDER BY activo DESC, usuario');
cabecera('Usuarios', 'admin', $u['nombre']);
admin_menu($u, 'usuarios.php');
?>
<?php if ($error): ?><div class="aviso aviso-error"><?= e($error) ?></div><?php endif; ?>
<section class="tarjeta">
  <h1>Usuarios del equipo</h1>
  <table class="tabla"><tr><th>Usuario</th><th>Nombre</th><th>Rol</th><th>2FA</th><th>Estado</th><th></th></tr>
  <?php foreach ($lista as $o): ?>
    <tr<?= $o['activo'] ? '' : ' class="apagado"' ?>><td><?= e($o['usuario']) ?></td><td><?= e($o['nombre']) ?></td><td><?= e($o['rol']) ?></td>
      <td><?= $o['totp_activo'] ? '✅' : 'Pendiente' ?></td><td><?= $o['activo'] ? 'Activo' : 'Desactivado' ?></td>
      <td><?php if ((int)$o['id'] !== (int)$u['id']): ?>
        <form method="post" class="inline"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="accion" value="activo"><button class="btn-link"><?= $o['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
        <form method="post" class="inline"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="accion" value="reset2fa"><button class="btn-link">Reiniciar 2FA</button></form>
        <form method="post" class="inline"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="accion" value="clave"><input type="password" name="clave" placeholder="Nueva contraseña" minlength="12" autocomplete="new-password"><button class="btn-link">Cambiar</button></form>
      <?php else: ?><small>(usted)</small><?php endif; ?></td></tr>
  <?php endforeach; ?></table>
</section>
<section class="tarjeta">
  <h2>Nuevo usuario</h2>
  <form method="post" class="form-grid" autocomplete="off">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="crear">
    <label>Nombre <input name="nombre" maxlength="80" required></label>
    <label>Usuario <input name="usuario" maxlength="40" required autocapitalize="none"></label>
    <label>Contraseña inicial (mín. 12) <input type="password" name="clave" minlength="12" required autocomplete="new-password"></label>
    <label>Rol <select name="rol"><option value="operador">Operador (trámites y documentos)</option><option value="admin">Administrador (además usuarios y auditoría)</option></select></label>
    <div class="full"><button class="btn" type="submit">Crear usuario</button></div>
  </form>
</section>
<?php pie();
