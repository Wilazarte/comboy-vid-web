<?php
/** Cabecera y pie HTML comunes (mismo estilo de comboyvid.com: navy, plomo, azul, Libre Baskerville). */
declare(strict_types=1);
if (!defined('PORTAL')) { http_response_code(403); exit; }

function cabecera(string $titulo, ?string $quien = null, bool $turnstile = false): void {
    cabeceras_seguridad();
    $salir = '/clientes/salir.php';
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
<link rel="stylesheet" href="/clientes/assets/portal.css?v=5">
<script src="/clientes/assets/portal.js?v=1" defer></script>
<?php if ($turnstile && turnstile_activo()): ?><script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script><?php endif; ?>
</head>
<body<?= temporada_navidad() ? ' class="temporada"' : '' ?><?= $quien ? ' data-inactividad="900" data-salir="' . e($salir) . '"' : '' ?>>
<header class="cab">
  <a class="logo" href="<?= $quien ? '/clientes/panel.php' : '/' ?>"><span class="l1">COMBOY</span> <span class="l2">VID</span></a>
  <span class="cab-tit">Portal de clientes</span>
  <?php if ($quien): ?>
    <nav class="cab-nav">
      <span class="quien"><?= e($quien) ?></span>
      <a class="btn-salir" href="<?= e($salir) ?>">Cerrar sesión</a>
    </nav>
  <?php else: ?>
    <nav class="cab-nav"><a href="/">← Volver a la web</a></nav>
  <?php endif; ?>
</header>
<?php if (temporada_navidad()): ?>
<div class="navidad-fondo" aria-hidden="true">
  <img class="nf-logo" src="/public/images/logo-comboy-vid-portada.svg" alt="">
</div>
<div class="guirnalda" aria-hidden="true"></div>
<?php endif; ?>
<main class="contenido">
<?php if (temporada_navidad()): ?>
  <img class="nf-arbol" src="/clientes/assets/arbol-grande.svg" alt="" aria-hidden="true">
  <img class="nf-arbol nf-arbol-2" src="/clientes/assets/arbol-grande.svg" alt="" aria-hidden="true">
  <section class="navidad" aria-label="Saludo de Navidad y Año Nuevo">
    <img src="/clientes/assets/arbol.svg" alt="" width="56" height="63">
    <div>
      <h2>¡Feliz Navidad y Próspero Año Nuevo 2027!</h2>
      <p>Que estas fiestas llenen su hogar de paz, unión y alegría, y que el nuevo año le traiga salud y prosperidad. Gracias por confiar sus trámites a COMBOY VID.</p>
    </div>
  </section>
<?php endif; ?>
<?php
    if (!empty($_SESSION['_aviso'])) { echo '<div class="aviso aviso-warn">' . e($_SESSION['_aviso']) . '</div>'; unset($_SESSION['_aviso']); }
    if ($f = tomar_flash()) echo '<div class="aviso aviso-' . e($f[0]) . '">' . e($f[1]) . '</div>';
}

/** Saludo navideño temporal: se muestra hasta el 06/01/2027 (hora de Perú) y se retira solo desde el 07/01/2027. */
function temporada_navidad(): bool {
    $ahora = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
    return $ahora < new DateTimeImmutable('2027-01-07 00:00:00', new DateTimeZone('America/Lima'));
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

/** "Moto carguera RONCO · 200cc roja" */
function vehiculo(array $t): string {
    $a = trim(($t['categoria'] ?? '') . ' ' . ($t['concesionario'] ?? ''));
    $v = trim((string)($t['vehiculo'] ?? ''));
    $r = trim($a . ($a !== '' && $v !== '' ? ' · ' : '') . $v);
    return $r !== '' ? $r : 'Vehículo';
}
