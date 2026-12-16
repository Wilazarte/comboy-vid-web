<?php
/**
 * Descarga de documentos. Los PDF NO tienen URL pública: están fuera de public_html
 * y solo salen por aquí, después de comprobar sesión, CSRF, que el documento sea
 * del DNI que inició sesión y (opcional) la placa o el VIN. Todo queda en auditoría.
 */
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
$c = exigir_cliente();
csrf_verificar();

$id = (int)($_POST['doc'] ?? 0);
$d = uno('SELECT d.*, t.codigo, t.placa, t.serie FROM documentos d JOIN tramites t ON t.id = d.tramite_id
          WHERE d.id = ? AND d.cliente_id = ? AND t.cliente_id = ? AND d.vigente = 1 AND t.archivado = 0', [$id, $c['id'], $c['id']]);
if (!$d) {
    auditar('cliente:' . $c['id'], 'descarga_denegada', 'doc ' . $id);
    http_response_code(404); exit('Documento no disponible.');
}

if (cfg('confirmar_descarga', true)) {
    $dato = placa_normalizada(post('confirmar', 20));
    $ok = true;
    if ($d['placa'])     $ok = hash_equals(placa_normalizada($d['placa']), $dato);
    elseif ($d['serie']) $ok = hash_equals(substr(placa_normalizada($d['serie']), -4), $dato);
    if (!$ok) {
        $_SESSION['fallos_desc'] = ($_SESSION['fallos_desc'] ?? 0) + 1;
        auditar('cliente:' . $c['id'], 'confirmacion_incorrecta', 'doc ' . $id . ' intento ' . $_SESSION['fallos_desc']);
        if ($_SESSION['fallos_desc'] >= 5) {
            auditar('cliente:' . $c['id'], 'ALERTA_sesion_cerrada', 'demasiados intentos de descarga');
            cerrar_sesion();
            redirigir('/clientes/');
        }
        flash($d['placa'] ? 'La placa no coincide con la registrada.' : 'Los caracteres del N.° de serie no coinciden.', 'error');
        redirigir('/clientes/tramite.php?c=' . rawurlencode($d['codigo']));
    }
}

$ruta = ruta_documento($d['archivo']);
if (!is_file($ruta) || !hash_equals($d['sha256'], hash_file('sha256', $ruta))) {
    auditar('sistema', 'ALERTA_integridad', 'doc ' . $id . ' no existe o fue alterado');
    http_response_code(500); exit('El documento no está disponible en este momento. Avísenos por WhatsApp 983 148 798.');
}
$_SESSION['fallos_desc'] = 0;
auditar('cliente:' . $c['id'], 'descarga', 'doc ' . $id . ' ' . $d['codigo'] . ' v' . $d['version']);

$nombre = preg_replace('/[^A-Za-z0-9\-_.]/', '_', ($d['placa'] ?: $d['codigo']) . '-' . $d['tipo'] . '.pdf');
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
readfile($ruta);
