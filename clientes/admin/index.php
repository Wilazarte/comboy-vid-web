<?php
/** Ingreso del equipo: usuario + contraseña + código Google Authenticator (2FA obligatorio). */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';

if (usuario_actual()) redirigir('/clientes/admin/panel.php');
if (!uno('SELECT id FROM usuarios LIMIT 1')) redirigir('/clientes/admin/instalar.php');

$error = '';
$paso = !empty($_SESSION['pre_admin']) && time() - $_SESSION['pre_admin']['t'] < 300 ? 2 : 1;
$kIp = clave_limite('ip-admin', ip_cliente());

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    if (limite_excedido($kIp, 10, 900)) {
        $error = 'Demasiados intentos fallidos. Espere 15 minutos.';
    } elseif ($paso === 1) {
        $u = uno('SELECT * FROM usuarios WHERE usuario = ? AND activo = 1', [strtolower(post('usuario', 40))]);
        $pass = (string)($_POST['clave'] ?? '');
        if ($u && $u['bloqueado_hasta'] > time()) {
            $error = 'Usuario bloqueado temporalmente por intentos fallidos. Espere 15 minutos.';
        } elseif ($u && password_verify($pass, $u['hash'])) {
            if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) q('UPDATE usuarios SET hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            $_SESSION['pre_admin'] = ['id' => (int)$u['id'], 't' => time()];
            redirigir('/clientes/admin/');
        } else {
            if (!$u) password_verify($pass, '$2y$10$aJSTBpF40EfF1KGQHmNUX.u9tAlr/cyjbIF6Jgy8vIDoZQYpDRYUK'); // mismo tiempo
            limite_sumar($kIp);
            if ($u) {
                $f = $u['fallos'] + 1;
                q('UPDATE usuarios SET fallos = ?, bloqueado_hasta = ? WHERE id = ?', [$f >= 5 ? 0 : $f, $f >= 5 ? time() + 900 : 0, $u['id']]);
                auditar('equipo:' . $u['usuario'], $f >= 5 ? 'ALERTA_usuario_bloqueado' : 'clave_incorrecta', '');
            }
            $error = 'Usuario o contraseña incorrectos.';
        }
    } else {
        $u = uno('SELECT * FROM usuarios WHERE id = ? AND activo = 1', [$_SESSION['pre_admin']['id']]);
        $paso_ok = $u ? totp_verificar($u['totp_secreto'], preg_replace('/\D/', '', post('codigo', 10)), (int)$u['totp_ultimo']) : 0;
        if ($paso_ok) {
            q('UPDATE usuarios SET totp_ultimo = ?, totp_activo = 1, fallos = 0, bloqueado_hasta = 0 WHERE id = ?', [$paso_ok, $u['id']]);
            unset($_SESSION['pre_admin']);
            renovar_sesion();
            $_SESSION['admin_id'] = (int)$u['id'];
            $_SESSION['admin_2fa'] = true;
            auditar(actor($u), $u['totp_activo'] ? 'ingreso_panel' : '2fa_activado', '');
            redirigir('/clientes/admin/panel.php');
        }
        limite_sumar($kIp);
        if ($u) auditar('equipo:' . $u['usuario'], 'codigo_2fa_incorrecto', '');
        $error = 'Código incorrecto o ya usado. Espere el siguiente código de la app.';
    }
}

$pre = $paso === 2 ? uno('SELECT * FROM usuarios WHERE id = ?', [$_SESSION['pre_admin']['id']]) : null;
cabecera('Ingreso del equipo', 'admin');
?>
<section class="tarjeta login">
  <h1>Panel interno</h1>
  <?php if ($error): ?><div class="aviso aviso-error"><?= e($error) ?></div><?php endif; ?>
  <?php if ($paso === 1): ?>
    <form method="post" autocomplete="off">
      <?= csrf_campo() ?>
      <label>Usuario <input name="usuario" required autocapitalize="none" autofocus></label>
      <label>Contraseña <input type="password" name="clave" required autocomplete="current-password"></label>
      <button class="btn" type="submit">Continuar</button>
    </form>
  <?php else: ?>
    <?php if ($pre && !$pre['totp_activo']): ?>
      <div class="aviso aviso-info">
        <b>Primera vez: active la verificación en 2 pasos.</b><br>
        1) Instale <b>Google Authenticator</b> o <b>Microsoft Authenticator</b> en su celular.<br>
        2) Toque “+” → “Ingresar clave de configuración”. Cuenta: <code>COMBOY VID Portal</code>. Clave:<br>
        <code class="secreto"><?= e(trim(chunk_split($pre['totp_secreto'], 4, ' '))) ?></code><br>
        En el celular también puede tocar este enlace: <a href="<?= e(totp_uri($pre['usuario'], $pre['totp_secreto'])) ?>">agregar a la app</a>.<br>
        3) Escriba abajo el código de 6 dígitos que muestra la app.
      </div>
    <?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_campo() ?>
      <label>Código de 6 dígitos de su app autenticadora
        <input name="codigo" inputmode="numeric" maxlength="6" required autofocus class="solo-num grande codigo" autocomplete="one-time-code"></label>
      <button class="btn" type="submit">Ingresar</button>
    </form>
    <p class="nota"><a href="salir.php">Cancelar</a></p>
  <?php endif; ?>
</section>
<?php pie();
