<?php
/** Arranque para las páginas del cliente. */
declare(strict_types=1);
define('PORTAL', true);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/sms.php';
require __DIR__ . '/plantilla.php';
set_exception_handler(function (Throwable $e) {
    error_log('COMBOY portal: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo 'Ocurrió un error. Intente nuevamente en unos minutos.';
});
if (!portal_configurado()) no_configurado();
// Sesión del cliente: se cierra a los 15 min sin actividad y a las 2 horas como máximo.
iniciar_sesion('CVCLIENTE', '/clientes/', 900, 7200);

function cliente_actual(): ?array {
    $id = (int)($_SESSION['cliente_id'] ?? 0);
    if (!$id) return null;
    $c = uno('SELECT * FROM clientes WHERE id = ? AND activo = 1', [$id]);
    if (!$c) { cerrar_sesion(); return null; }
    return $c;
}
function exigir_cliente(): array {
    $c = cliente_actual();
    if (!$c) redirigir('/clientes/');
    return $c;
}
