<?php
/** Ver un PDF desde el panel interno (queda en auditoría). */
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
$u = exigir_usuario();
$d = uno('SELECT * FROM documentos WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$d) { http_response_code(404); exit('No encontrado'); }
$ruta = ruta_documento($d['archivo']);
if (!is_file($ruta)) { http_response_code(404); exit('Archivo no encontrado en el servidor.'); }
$integro = hash_equals($d['sha256'], hash_file('sha256', $ruta));
auditar(actor($u), $integro ? 'documento_visto' : 'ALERTA_integridad', 'doc ' . $d['id']);
if (!$integro) { http_response_code(500); exit('ALERTA: el archivo fue modificado fuera del portal. Restaure desde el respaldo.'); }
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="documento-' . (int)$d['id'] . '.pdf"');
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
readfile($ruta);
