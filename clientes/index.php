<?php
/** Paso 1: el cliente escribe su DNI y el ERP le envía un código de un solo uso por SMS. */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';

if (cliente_actual()) redirigir('/clientes/panel.php');
$error = '';
if (!empty($_GET['vencida'])) $error = 'Su sesión se cerró por seguridad. Ingrese nuevamente.';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $dni = preg_replace('/\D/', '', post('dni', 20));
    if (!dni_valido($dni)) {
        $error = 'Ingrese un DNI válido de 8 dígitos.';
    } elseif (!empty($_POST['web'])) {                       // campo trampa para bots
        $error = 'No se pudo procesar la solicitud.';
    } elseif (!turnstile_ok()) {
        $error = 'Confirme que no es un robot e intente de nuevo.';
    } else {
        [$code, $r] = erp_api('codigo', ['dni' => $dni]);
        if (!empty($r['ok'])) {
            session_regenerate_id(true);
            $_SESSION['login'] = ['dni' => $dni, 't' => time()];
            redirigir('/clientes/verificar.php');
        }
        $error = $r['error'] ?? 'No se pudo enviar el código. Intente en unos minutos.';
    }
}

cabecera('Ingreso de clientes', null, true);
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
