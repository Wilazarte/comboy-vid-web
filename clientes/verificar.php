<?php
/** Paso 2: el cliente escribe el código SMS. 3 intentos por código, vence a los 5 minutos. */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';

if (cliente_actual()) redirigir('/clientes/panel.php');
$L = $_SESSION['login'] ?? null;
if (!$L || time() - $L['t'] > 600) { unset($_SESSION['login']); redirigir('/clientes/'); }
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $codigo = preg_replace('/\D/', '', post('codigo', 10));
    $kIp = clave_limite('ip-otp', ip_cliente());
    if (limite_excedido($kIp, 20, 3600)) {
        $error = 'Demasiados intentos desde su conexión. Intente en 1 hora.';
    } elseif (!preg_match('/^\d{6}$/', $codigo)) {
        $error = 'El código tiene 6 dígitos.';
    } else {
        limite_sumar($kIp);
        $ok = false;
        $otp = $L['cliente'] ? uno('SELECT * FROM otp WHERE cliente_id = ? AND usado = 0 ORDER BY id DESC LIMIT 1', [$L['cliente']]) : null;
        if ($otp && $otp['expira'] >= time() && $otp['intentos'] < 3) {
            $esperado = hash_hmac('sha256', $L['cliente'] . '|' . $codigo, (string)cfg('pepper'));
            if (hash_equals($otp['hash'], $esperado)) {
                $ok = true;
                q('UPDATE otp SET usado = 1 WHERE id = ?', [$otp['id']]);
            } else {
                q('UPDATE otp SET intentos = intentos + 1, usado = CASE WHEN intentos + 1 >= 3 THEN 1 ELSE 0 END WHERE id = ?', [$otp['id']]);
            }
        }
        if ($ok) {
            unset($_SESSION['login']);
            renovar_sesion();
            $_SESSION['cliente_id'] = (int)$L['cliente'];
            auditar('cliente:' . $L['cliente'], 'ingreso', '');
            redirigir('/clientes/panel.php');
        }
        $_SESSION['login']['fallos'] = ++$L['fallos'];
        if ($L['cliente']) auditar('cliente:' . $L['cliente'], 'codigo_incorrecto', 'intento ' . $L['fallos']);
        if ($L['fallos'] >= 3 || ($otp && $otp['expira'] < time())) {
            unset($_SESSION['login']);
            flash('El código venció o se agotaron los intentos. Solicite un código nuevo.', 'error');
            redirigir('/clientes/');
        }
        $error = 'Código incorrecto. Le quedan ' . (3 - $L['fallos']) . ' intento(s).';
    }
}

cabecera('Código de acceso');
?>
<section class="tarjeta login">
  <h1>Ingrese su código</h1>
  <p class="sub">Si el DNI <b><?= e($L['dni']) ?></b> está registrado, enviamos un código de 6 dígitos por SMS a su celular. Vence en 5 minutos.</p>
  <?php if ($error): ?><div class="aviso aviso-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off" novalidate>
    <?= csrf_campo() ?>
    <label for="codigo">Código SMS</label>
    <input id="codigo" name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required autofocus class="solo-num grande codigo" placeholder="••••••">
    <button class="btn" type="submit">Ingresar</button>
  </form>
  <p class="nota"><a href="/clientes/">¿No le llegó? Solicitar un código nuevo</a> (máximo 3 por hora).</p>
  <p class="nota">Nunca comparta este código. Nuestro personal jamás se lo pedirá.</p>
</section>
<?php pie();
