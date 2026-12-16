<?php
/**
 * Descarga de documentos: el PDF viene del ERP, que comprueba el token del cliente, que el
 * documento sea de su DNI y la placa (o VIN). Esta web no guarda ninguna copia.
 */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
$c = exigir_cliente();
csrf_verificar();

$codigo = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', post('c', 30)));
[$code, $r, $tipo] = erp_api('descargar', ['token' => $c['token'], 'documentoId' => post('doc', 40), 'confirmar' => post('confirmar', 20)]);

if ($code === 200 && str_starts_with($tipo, 'application/pdf') && is_string($r) && str_starts_with($r, '%PDF-')) {
    $nombre = preg_replace('/[^A-Za-z0-9\-_.]/', '_', ($codigo ?: 'documento') . '.pdf');
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . strlen($r));
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    echo $r;
    exit;
}
if (is_array($r) && !empty($r['salir'])) { cerrar_sesion(); redirigir('/clientes/?vencida=1'); }
flash(is_array($r) ? ($r['error'] ?? 'No se pudo descargar.') : 'No se pudo descargar.', 'error');
redirigir('/clientes/tramite.php?c=' . rawurlencode($codigo));
