<?php
/** Paso 2: el cliente escribe el código SMS. Lo valida el ERP (3 intentos, vence a los 5 minutos). */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';

if (cliente_actual()) redirigir('/clientes/panel.php');
$L = $_SESSION['login'] ?? null;
if (!$L || time() - $L['t'] > 600) { unset($_SESSION['login']); redirigir('/clientes/'); }
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verificar();
    $codigo = preg_replace('/\D/', '', post('codigo', 10));
    if (!preg_match('/^\d{6}$/', $codigo)) {
        $error = 'El código tiene 6 dígitos.';
    } else {
        [$code, $r] = erp_api('verificar', ['dni' => $L['dni'], 'codigo' => $codigo]);
        if (!empty($r['ok']) && !empty($r['token'])) {
            unset($_SESSION['login']);
            renovar_sesion();
            $_SESSION['token'] = (string)$r['token'];
            $_SESSION['nombre'] = (string)($r['nombre'] ?? '');
            redirigir('/clientes/panel.php');
        }
        if (!empty($r['nuevo'])) {
            unset($_SESSION['login']);
            flash($r['error'] ?? 'Solicite un código nuevo.', 'error');
            redirigir('/clientes/');
        }
        $error = $r['error'] ?? 'No se pudo verificar el código.';
    }
}

cabecera('Código de acceso');
?>
<section class="tarjeta login">
  <h1>Ingrese su código</h1>
  <p class="sub">Si el DNI <b><?= e(dni_mascara($L['dni'])) ?></b> está registrado, enviamos un código de 6 dígitos por SMS a su celular. Vence en 5 minutos.</p>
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
