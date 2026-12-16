<?php
/** Arranque de las páginas del portal. */
declare(strict_types=1);
define('PORTAL', true);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/turnstile.php';
require __DIR__ . '/plantilla.php';
set_exception_handler(function (Throwable $e) {
    error_log('COMBOY portal: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo 'Ocurrió un error. Intente nuevamente en unos minutos.';
});
if (!portal_configurado()) no_configurado();
// Sesión: 15 min sin actividad, 2 horas como máximo (el ERP aplica lo mismo a su token).
iniciar_sesion('CVCLIENTE', '/clientes/', 900, 7200);

/** Datos de la sesión del cliente: token del ERP y nombre. */
function cliente_actual(): ?array {
    return !empty($_SESSION['token']) ? ['token' => $_SESSION['token'], 'nombre' => $_SESSION['nombre'] ?? ''] : null;
}
function exigir_cliente(): array {
    $c = cliente_actual();
    if (!$c) redirigir('/clientes/');
    return $c;
}
/** Trámites del cliente desde el ERP. Si el token venció, cierra la sesión. */
function tramites_del_cliente(array $c): array {
    [$code, $r] = erp_api('tramites', ['token' => $c['token']]);
    if (!empty($r['salir'])) { cerrar_sesion(); redirigir('/clientes/?vencida=1'); }
    if ($code !== 200 || empty($r['ok'])) throw new RuntimeException('ERP tramites ' . $code . ': ' . ($r['error'] ?? ''));
    if (!empty($r['nombre'])) $_SESSION['nombre'] = $r['nombre'];
    return $r['tramites'] ?? [];
}
