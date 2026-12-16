<?php
/** Paso 1: el cliente escribe su DNI y le enviamos un código de un solo uso por SMS. */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';

if (cliente_actual()) redirigir('/clientes/panel.php');
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $dni = preg_replace('/\D/', '', post('dni', 20));
    $ip = ip_cliente();
    $kIp = clave_limite('ip-sms', $ip);
    $kDni = clave_limite('dni-sms', $dni);

    if (!dni_valido($dni)) {
        $error = 'Ingrese un DNI válido de 8 dígitos.';
    } elseif (!empty($_POST['web'])) {                       // campo trampa para bots
        $error = 'No se pudo procesar la solicitud.';
    } elseif (limite_excedido($kIp, 10, 3600)) {
        $error = 'Demasiadas solicitudes desde su conexión. Intente en 1 hora.';
        auditar('anonimo', 'limite_ip_sms', $ip);
    } elseif (limite_excedido($kDni, 3, 3600) || limite_excedido($kDni, 6, 86400)) {
        $error = 'Ya se enviaron varios códigos a este DNI. Espere 1 hora antes de pedir otro.';
    } elseif (!turnstile_ok()) {
        $error = 'Confirme que no es un robot e intente de nuevo.';
    } else {
        limite_sumar($kIp);
        limite_sumar($kDni);
        $cli = uno('SELECT id, celular FROM clientes WHERE dni = ? AND activo = 1', [$dni]);
        if ($cli) {
            $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            q('UPDATE otp SET usado = 1 WHERE cliente_id = ? AND usado = 0', [$cli['id']]);
            q('INSERT INTO otp (cliente_id, hash, expira, ip, creado) VALUES (?,?,?,?,?)', [
                $cli['id'], hash_hmac('sha256', $cli['id'] . '|' . $codigo, (string)cfg('pepper')), time() + 300, $ip, time()]);
            $ok = enviar_sms($cli['celular'], "COMBOY VID: su codigo de acceso es $codigo. Vence en 5 minutos. No lo comparta con nadie.");
            auditar('cliente:' . $cli['id'], $ok ? 'sms_enviado' : 'sms_fallo', 'Cel ' . celular_mascara($cli['celular']));
        } else {
            usleep(random_int(400000, 900000));               // mismo tiempo de respuesta: no revela si el DNI existe
            auditar('anonimo', 'dni_no_registrado', dni_mascara($dni));
        }
        session_regenerate_id(true);
        $_SESSION['login'] = ['cliente' => $cli ? (int)$cli['id'] : 0, 't' => time(), 'fallos' => 0, 'dni' => dni_mascara($dni)];
        redirigir('/clientes/verificar.php');
    }
}

cabecera('Ingreso de clientes', 'cliente', null, true);
?>
<section class="tarjeta login">
  <h1>Seguimiento de trámites</h1>
  <p class="sub">Consulte el estado de su <b>tarjeta de propiedad (TIVe)</b> y <b>placa</b> de su moto lineal, cuatrimoto o carguera, y descargue su tarjeta las 24 horas.</p>
  <?php if ($error): ?><div class="aviso aviso-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off" novalidate>
    <?= csrf_campo() ?>
    <label for="dni">Número de DNI</label>
    <input id="dni" name="dni" inputmode="numeric" pattern="\d{8}" maxlength="8" required autofocus class="solo-num grande" placeholder="8 dígitos">
    <input type="text" name="web" class="trampa" tabindex="-1" autocomplete="off" aria-hidden="true">
    <?php if (turnstile_activo()): ?><div class="cf-turnstile" data-sitekey="<?= e(cfg('turnstile')['site_key']) ?>" data-language="es"></div><?php endif; ?>
    <button class="btn" type="submit">Enviar código por SMS</button>
  </form>
  <p class="nota">Le enviaremos un código de 6 dígitos al celular que registró con nosotros. Si cambió de número, escríbanos al <a href="https://wa.me/51983148798" target="_blank" rel="noopener">WhatsApp 983 148 798</a>.</p>
</section>
<?php pie();
