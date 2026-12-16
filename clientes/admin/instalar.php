<?php
/**
 * Instalación inicial (se usa UNA sola vez).
 * 1) Crea la carpeta privada /home/USUARIO/portal-clientes-comboyvid con config.php y claves aleatorias.
 * 2) Crea el primer administrador. Para eso pide el código que está en
 *    portal-clientes-comboyvid/instalar-token.txt (solo visible desde el Administrador de archivos de cPanel),
 *    así nadie de afuera puede adelantarse a crear el administrador.
 * Cuando ya existe un usuario, esta página queda desactivada.
 */
declare(strict_types=1);
define('INSTALADOR', true);
require __DIR__ . '/../_app/admin.php';

$dir = carpeta_privada();
$fToken = "$dir/instalar-token.txt";
$msg = '';

if (!portal_configurado()) {
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) exit('No se pudo crear la carpeta privada ' . e($dir));
    foreach (['documentos', 'respaldos', 'sesiones'] as $s) @mkdir("$dir/$s", 0750, true);
    file_put_contents("$dir/.htaccess", "Require all denied\n");
    $plantilla = file_get_contents(__DIR__ . '/../_app/config.ejemplo.php');
    $plantilla = str_replace(['__PEPPER__', '__CLAVE_RESPALDO__'], [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))], $plantilla);
    file_put_contents("$dir/config.php", $plantilla, LOCK_EX);
    @chmod("$dir/config.php", 0600);
    file_put_contents($fToken, strtoupper(bin2hex(random_bytes(6))) . "\n", LOCK_EX);
    @chmod($fToken, 0600);
    header('Location: instalar.php', true, 303); exit;
}

if (uno('SELECT id FROM usuarios LIMIT 1')) { http_response_code(404); exit('No disponible.'); }

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $kIp = clave_limite('ip-instalar', ip_cliente());
    $token = strtoupper(post('token', 40));
    $usuario = strtolower(preg_replace('/[^a-z0-9._]/i', '', post('usuario', 40)));
    $pass = (string)($_POST['clave'] ?? '');
    if (limite_excedido($kIp, 5, 3600)) $msg = 'Demasiados intentos. Espere 1 hora.';
    elseif (!is_file($fToken) || !hash_equals(trim((string)file_get_contents($fToken)), $token)) { limite_sumar($kIp); $msg = 'Código de instalación incorrecto.'; }
    elseif (strlen($usuario) < 3) $msg = 'Usuario de mínimo 3 letras.';
    elseif (strlen($pass) < 12) $msg = 'La contraseña debe tener mínimo 12 caracteres.';
    elseif ($pass !== (string)($_POST['clave2'] ?? '')) $msg = 'Las contraseñas no coinciden.';
    else {
        q('INSERT INTO usuarios (usuario, nombre, hash, totp_secreto, rol, creado) VALUES (?,?,?,?,?,?)',
          [$usuario, post('nombre', 80) ?: $usuario, password_hash($pass, PASSWORD_DEFAULT), base32_nuevo(), 'admin', ahora()]);
        @unlink($fToken);
        auditar('equipo:' . $usuario, 'instalacion', 'primer administrador creado');
        flash('Administrador creado. Ingrese y configure su código de Google Authenticator.');
        redirigir('/clientes/admin/');
    }
}

cabecera('Instalación', 'admin');
?>
<section class="tarjeta login">
  <h1>Instalar portal de clientes</h1>
  <p class="sub">La carpeta privada ya está creada en <code><?= e($dir) ?></code>. Abra cPanel → <b>Administrador de archivos</b> → <code>portal-clientes-comboyvid/instalar-token.txt</code> y copie el código.</p>
  <?php if ($msg): ?><div class="aviso aviso-error"><?= e($msg) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_campo() ?>
    <label>Código de instalación <input name="token" required class="mayus"></label>
    <label>Su nombre <input name="nombre" required maxlength="80"></label>
    <label>Usuario <input name="usuario" required maxlength="40" autocapitalize="none"></label>
    <label>Contraseña (mínimo 12 caracteres) <input type="password" name="clave" required minlength="12" autocomplete="new-password"></label>
    <label>Repita la contraseña <input type="password" name="clave2" required minlength="12" autocomplete="new-password"></label>
    <button class="btn" type="submit">Crear administrador</button>
  </form>
</section>
<?php pie();
