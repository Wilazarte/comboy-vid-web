<?php
/** Arranque para el panel interno (equipo COMBOY VID). */
declare(strict_types=1);
define('PORTAL', true);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/sms.php';
require __DIR__ . '/totp.php';
require __DIR__ . '/plantilla.php';
set_exception_handler(function (Throwable $e) {
    error_log('COMBOY portal admin: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo 'Ocurrió un error interno. Revise el error_log del hosting.';
});
if (!defined('INSTALADOR') && !portal_configurado()) no_configurado();
// Panel: 30 min sin actividad, 10 horas como máximo.
iniciar_sesion('CVADMIN', '/clientes/admin/', 1800, 36000);

function usuario_actual(): ?array {
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if (!$id || empty($_SESSION['admin_2fa'])) return null;
    $u = uno('SELECT * FROM usuarios WHERE id = ? AND activo = 1', [$id]);
    if (!$u) { cerrar_sesion(); return null; }
    return $u;
}
function exigir_usuario(bool $soloAdmin = false): array {
    $u = usuario_actual();
    if (!$u) redirigir('/clientes/admin/');
    if ($soloAdmin && $u['rol'] !== 'admin') { http_response_code(403); exit('Solo administradores.'); }
    return $u;
}
function actor(array $u): string { return 'equipo:' . $u['usuario']; }

function admin_menu(array $u, string $activo = ''): void {
    $items = ['panel.php' => 'Trámites', 'cliente.php' => '+ Nuevo cliente'];
    if ($u['rol'] === 'admin') { $items['usuarios.php'] = 'Usuarios'; $items['auditoria.php'] = 'Auditoría'; }
    echo '<nav class="submenu">';
    foreach ($items as $f => $t) echo '<a href="/clientes/admin/' . $f . '"' . ($f === $activo ? ' class="activo"' : '') . '>' . e($t) . '</a>';
    echo '</nav>';
}
function categoria_post(): string { $c = post('categoria', 20); return isset(categorias_vehiculo()[$c]) ? $c : ''; }
/** Selector de tipo de vehículo + concesionario (con sugerencias RONCO, ASYA, KATERS...). */
function campos_vehiculo(array $t): void {
    echo '<label>Tipo de vehículo <select name="categoria" required><option value="">Elegir…</option>';
    foreach (categorias_vehiculo() as $k => $v) echo '<option value="' . e($k) . '"' . (($t['categoria'] ?? '') === $k ? ' selected' : '') . '>' . e($v) . '</option>';
    echo '</select></label>';
    echo '<label>Concesionario / marca <input name="marca" maxlength="40" list="marcas" class="mayus" placeholder="Ej. RONCO, ASYA, KATERS" value="' . e($t['marca'] ?? '') . '"></label><datalist id="marcas">';
    foreach (marcas_sugeridas() as $m) echo '<option value="' . e($m) . '">';
    echo '</datalist>';
}
function sin_tildes(string $s): string {
    $r = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    return $r === false ? $s : preg_replace('/[^\x20-\x7E]/', '', $r);
}
function nombre_usuario(?int $id): string {
    static $cache = [];
    if (!$id) return 'Sistema';
    if (!isset($cache[$id])) $cache[$id] = (uno('SELECT nombre FROM usuarios WHERE id = ?', [$id])['nombre'] ?? '—');
    return $cache[$id];
}
