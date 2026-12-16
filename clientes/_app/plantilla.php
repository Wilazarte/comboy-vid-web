<?php
/** Cabecera y pie HTML comunes (mismo estilo de comboyvid.com: navy, plomo, azul, Libre Baskerville). */
declare(strict_types=1);
if (!defined('PORTAL')) { http_response_code(403); exit; }

function cabecera(string $titulo, string $zona = 'cliente', ?string $quien = null, bool $turnstile = false): void {
    cabeceras_seguridad();
    $base = $zona === 'admin' ? '/clientes/admin/' : '/clientes/';
    $salir = $base . 'salir.php';
    ?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titulo) ?> | COMBOY VID</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Libre+Baskerville:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/clientes/assets/portal.css?v=1">
<script src="/clientes/assets/portal.js?v=1" defer></script>
<?php if ($turnstile && turnstile_activo()): ?><script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script><?php endif; ?>
</head>
<body class="zona-<?= e($zona) ?>"<?= $quien ? ' data-inactividad="' . ($zona === 'admin' ? 1800 : 900) . '" data-salir="' . e($salir) . '"' : '' ?>>
<header class="cab">
  <a class="logo" href="<?= $quien ? e($base . ($zona === 'admin' ? 'panel.php' : 'panel.php')) : '/' ?>"><span class="l1">COMBOY</span> <span class="l2">VID</span></a>
  <span class="cab-tit"><?= $zona === 'admin' ? 'Panel interno' : 'Portal de clientes' ?></span>
  <?php if ($quien): ?>
    <nav class="cab-nav">
      <span class="quien"><?= e($quien) ?></span>
      <a class="btn-salir" href="<?= e($salir) ?>">Cerrar sesión</a>
    </nav>
  <?php else: ?>
    <nav class="cab-nav"><a href="/">← Volver a la web</a></nav>
  <?php endif; ?>
</header>
<main class="contenido">
<?php
    if (sms_modo_prueba() && $zona === 'admin') echo '<div class="aviso aviso-warn">SMS en <b>modo prueba</b>: los códigos NO se envían, se guardan en <code>sms-prueba.log</code> de la carpeta privada. Configure Twilio o Infobip en config.php antes de abrir el portal a clientes.</div>';
    if (!empty($_SESSION['_aviso'])) { echo '<div class="aviso aviso-warn">' . e($_SESSION['_aviso']) . '</div>'; unset($_SESSION['_aviso']); }
    if ($f = tomar_flash()) echo '<div class="aviso aviso-' . e($f[0]) . '">' . e($f[1]) . '</div>';
}

function pie(): void {
    ?>
</main>
<footer class="pie">
  <p>INVERSIONES GLOBAL COMPANY ROUSVID S.A.C. · RUC 20613238566 · Arequipa, Perú</p>
  <p><a href="/politica-de-privacidad/">Política de privacidad</a> · <a href="/libro-de-reclamaciones/">Libro de Reclamaciones</a> · <a href="https://wa.me/51983148798" target="_blank" rel="noopener">WhatsApp 983 148 798</a></p>
  <p class="pie-seg">🔒 Conexión cifrada. COMBOY VID nunca le pedirá su código SMS por teléfono ni WhatsApp.</p>
</footer>
</body>
</html>
<?php
}

function no_configurado(): void {
    http_response_code(503);
    cabeceras_seguridad();
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Portal en configuración</title><p>El portal de clientes se está configurando. Vuelva pronto o escríbanos al <a href="https://wa.me/51983148798">WhatsApp 983 148 798</a>.</p>';
    exit;
}
