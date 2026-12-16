<?php
/**
 * COMBOY VID - Portal de clientes (seguimiento de trámites vehiculares)
 * ---------------------------------------------------------------
 * Núcleo común: configuración, base de datos, sesiones seguras, CSRF,
 * límites de intentos, auditoría y utilidades.
 *
 * IMPORTANTE: este archivo es público en GitHub. Aquí NO van claves.
 * Las claves viven en la carpeta privada del hosting (fuera de public_html):
 *   /home/USUARIO/portal-clientes-comboyvid/config.php
 * Esa carpeta también guarda la base de datos y los PDF de los clientes.
 */

declare(strict_types=1);

if (!defined('PORTAL')) { http_response_code(403); exit; }

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('America/Lima');

// ------------------------------------------------------------------
// Carpeta privada
// ------------------------------------------------------------------
function carpeta_privada(): string {
    $env = getenv('PORTAL_PRIVADO');
    if ($env) return rtrim($env, '/');
    // public_html/clientes/_app -> /home/USUARIO
    return dirname(__DIR__, 3) . '/portal-clientes-comboyvid';
}

function cfg(string $clave, $defecto = null) {
    static $c = null;
    if ($c === null) {
        $f = carpeta_privada() . '/config.php';
        $c = is_file($f) ? (require $f) : [];
        if (!is_array($c)) $c = [];
    }
    return array_key_exists($clave, $c) ? $c[$clave] : $defecto;
}

function portal_configurado(): bool {
    return is_file(carpeta_privada() . '/config.php') && (string)cfg('pepper', '') !== '';
}

// ------------------------------------------------------------------
// Cabeceras de seguridad (también en .htaccess, por si el hosting no lo aplica)
// ------------------------------------------------------------------
function cabeceras_seguridad(): void {
    if (headers_sent()) return;
    $turnstile = 'https://challenges.cloudflare.com';
    header("Content-Security-Policy: default-src 'self'; script-src 'self' $turnstile; frame-src $turnstile; "
         . "style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; "
         . "connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    if (es_https()) header('Strict-Transport-Security: max-age=31536000');
}

function es_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && ip_es_cloudflare($_SERVER['REMOTE_ADDR'] ?? '')) return true;
    return false;
}

// ------------------------------------------------------------------
// IP real del visitante (solo se confía en CF-Connecting-IP si viene de Cloudflare)
// ------------------------------------------------------------------
function ip_en_rango(string $ip, string $cidr): bool {
    [$red, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip); $b = @inet_pton($red);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = (int)$bits; $bytes = intdiv($bits, 8); $resto = $bits % 8;
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) return false;
    if ($resto === 0) return true;
    $m = chr((0xFF << (8 - $resto)) & 0xFF);
    return (($a[$bytes] & $m) === ($b[$bytes] & $m));
}
function ip_es_cloudflare(string $ip): bool {
    static $r = ['173.245.48.0/20','103.21.244.0/22','103.22.200.0/22','103.31.4.0/22','141.101.64.0/18','108.162.192.0/18',
        '190.93.240.0/20','188.114.96.0/20','197.234.240.0/22','198.41.128.0/17','162.158.0.0/15','104.16.0.0/13',
        '104.24.0.0/14','172.64.0.0/13','131.0.72.0/22','2400:cb00::/32','2606:4700::/32','2803:f800::/32',
        '2405:b500::/32','2405:8100::/32','2a06:98c0::/29','2c0f:f248::/32'];
    foreach ($r as $c) if (ip_en_rango($ip, $c)) return true;
    return false;
}
function ip_cliente(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $cf = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    if ($cf !== '' && ip_es_cloudflare($ip) && filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
    return $ip;
}
function agente(): string { return substr(preg_replace('/[^\x20-\x7E]/', '', $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200); }

// ------------------------------------------------------------------
// Base de datos (SQLite en la carpeta privada)
// ------------------------------------------------------------------
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = carpeta_privada();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('No se pudo crear la carpeta privada.');
    $nuevo = !is_file("$dir/portal.sqlite");
    $pdo = new PDO("sqlite:$dir/portal.sqlite", null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    if ($nuevo) @chmod("$dir/portal.sqlite", 0640);
    require_once __DIR__ . '/esquema.php';
    crear_esquema($pdo);
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function uno(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function todos(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function ahora(): string { return date('Y-m-d H:i:s'); }

// ------------------------------------------------------------------
// Auditoría: quién hizo qué, cuándo y desde dónde
// ------------------------------------------------------------------
function auditar(string $actor, string $accion, string $detalle = ''): void {
    try {
        q('INSERT INTO auditoria (fecha, actor, accion, detalle, ip, agente) VALUES (?,?,?,?,?,?)',
          [ahora(), $actor, $accion, mb_substr($detalle, 0, 500), ip_cliente(), agente()]);
    } catch (Throwable $e) { error_log('COMBOY portal auditoria: ' . $e->getMessage()); }
}

// ------------------------------------------------------------------
// Límites de intentos (anti fuerza bruta y anti gasto de SMS)
// ------------------------------------------------------------------
function limite_contar(string $clave, int $segundos): int {
    return (int)uno('SELECT COUNT(*) n FROM limites WHERE clave = ? AND ts > ?', [$clave, time() - $segundos])['n'];
}
function limite_sumar(string $clave): void {
    q('INSERT INTO limites (clave, ts) VALUES (?, ?)', [$clave, time()]);
    if (random_int(1, 50) === 1) q('DELETE FROM limites WHERE ts < ?', [time() - 86400 * 2]);
}
function limite_excedido(string $clave, int $max, int $segundos): bool { return limite_contar($clave, $segundos) >= $max; }
function clave_limite(string $tipo, string $valor): string { return $tipo . ':' . hash_hmac('sha256', $valor, (string)cfg('pepper', 'x')); }

// ------------------------------------------------------------------
// Sesiones seguras
// ------------------------------------------------------------------
function iniciar_sesion(string $nombre, string $ruta, int $inactividad, int $maximo): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = carpeta_privada() . '/sesiones';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) session_save_path($dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    ini_set('session.gc_maxlifetime', (string)$maximo);
    session_name($nombre);
    session_set_cookie_params(['lifetime' => 0, 'path' => $ruta, 'secure' => es_https(), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $t = time();
    $huella = hash('sha256', agente());
    $vencida = (isset($_SESSION['_ultimo']) && $t - $_SESSION['_ultimo'] > $inactividad)
            || (isset($_SESSION['_inicio']) && $t - $_SESSION['_inicio'] > $maximo)
            || (isset($_SESSION['_huella']) && !hash_equals($_SESSION['_huella'], $huella));
    if ($vencida) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_aviso'] = 'Su sesión se cerró por seguridad. Ingrese nuevamente.';
    }
    $_SESSION['_inicio'] = $_SESSION['_inicio'] ?? $t;
    $_SESSION['_huella'] = $huella;
    $_SESSION['_ultimo'] = $t;
}
function renovar_sesion(): void { session_regenerate_id(true); $_SESSION['_inicio'] = time(); }
function cerrar_sesion(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
}

// ------------------------------------------------------------------
// CSRF
// ------------------------------------------------------------------
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_verificar(): void {
    $t = (string)($_POST['csrf'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $t)) {
        http_response_code(400);
        exit('Solicitud no válida. Vuelva a cargar la página.');
    }
}

// ------------------------------------------------------------------
// Utilidades
// ------------------------------------------------------------------
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function post(string $n, int $max = 200): string {
    $v = trim((string)($_POST[$n] ?? ''));
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr($v, 0, $max, 'UTF-8');
}
function redirigir(string $url): void { header('Location: ' . $url, true, 303); exit; }
function flash(string $msg, string $tipo = 'ok'): void { $_SESSION['_flash'] = [$tipo, $msg]; }
function tomar_flash(): ?array { $f = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']); return $f; }

function dni_valido(string $d): bool { return (bool)preg_match('/^\d{8}$/', $d); }
function celular_normalizado(string $c): ?string {
    $c = preg_replace('/\D/', '', $c);
    if (strlen($c) === 11 && str_starts_with($c, '51')) $c = substr($c, 2);
    return preg_match('/^9\d{8}$/', $c) ? $c : null;
}
function celular_mascara(string $c): string { return '*** *** ' . substr($c, -3); }
function dni_mascara(string $d): string { return substr($d, 0, 2) . '****' . substr($d, -2); }
function placa_normalizada(string $p): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $p)); }

function fecha_bonita(?string $f): string {
    if (!$f) return '—';
    $t = strtotime($f);
    $m = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
    return date('d', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . date('Y, g:i a', $t);
}

// ------------------------------------------------------------------
// Catálogo de trámites y estados (se puede ampliar: reclamos, pedidos...)
// ------------------------------------------------------------------
function tipos_tramite(): array {
    return [
        'tarjeta' => [
            'nombre' => 'Tarjeta de Identificación Vehicular electrónica (TIVe)',
            'corto'  => 'SEGUIMIENTO TIVE',
            'estados' => [
                'recibido'   => ['Documentos recibidos', 'Recibimos su expediente y lo estamos revisando.'],
                'presentado' => ['Presentado en SUNARP', 'El título fue presentado en SUNARP para su inscripción.'],
                'observado'  => ['Observado', 'SUNARP pidió una corrección. Nuestro equipo lo está subsanando.'],
                'inscrito'   => ['Inscrito', 'La inscripción fue aprobada por SUNARP.'],
                'listo'      => ['Tarjeta lista', 'Su tarjeta está lista. Ya puede descargarla en este portal.'],
                'entregado'  => ['Entregado', 'Trámite concluido.'],
            ],
        ],
        'placa' => [
            'nombre' => 'Placa única nacional de rodaje',
            'corto'  => 'SEGUIMIENTO PLACAS',
            'estados' => [
                'solicitada'  => ['Placa solicitada', 'Solicitamos la placa a la entidad autorizada.'],
                'fabricacion' => ['En fabricación', 'La placa se está fabricando.'],
                'observado'   => ['Observado', 'Hay una observación. Nuestro equipo la está resolviendo.'],
                'lista'       => ['Lista para recojo', 'Su placa está lista para recoger o enviar.'],
                'entregada'   => ['Entregada', 'Trámite concluido.'],
            ],
        ],
    ];
}
function estado_info(string $tipo, string $estado): array {
    $t = tipos_tramite()[$tipo] ?? null;
    return $t['estados'][$estado] ?? [$estado, ''];
}
function estado_progreso(string $tipo, string $estado): int {
    $ks = array_values(array_filter(array_keys(tipos_tramite()[$tipo]['estados'] ?? []), fn($k) => $k !== 'observado'));
    $i = array_search($estado, $ks, true);
    if ($estado === 'observado') return 40;
    return $i === false ? 0 : (int)round(($i + 1) / count($ks) * 100);
}
/** Tipos de vehículo que tramitamos (de cualquier concesionario). */
function categorias_vehiculo(): array {
    return ['lineal' => 'Moto lineal', 'cuatrimoto' => 'Cuatrimoto', 'carguera' => 'Moto carguera', 'otro' => 'Otro vehículo'];
}
/** Concesionarios / marcas sugeridos (el equipo puede escribir cualquier otro). */
function marcas_sugeridas(): array { return ['RONCO', 'ASYA', 'KATERS', 'COMBOY VID']; }
/** Descripción del vehículo: "Moto carguera RONCO · modelo 200cc roja". */
function vehiculo_texto(array $t): string {
    $cat = categorias_vehiculo()[$t['categoria'] ?? ''] ?? '';
    $a = trim($cat . ' ' . ($t['marca'] ?? ''));
    $v = trim((string)($t['vehiculo'] ?? ''));
    $r = trim($a . ($a !== '' && $v !== '' ? ' · ' : '') . $v);
    return $r !== '' ? $r : 'Vehículo';
}
function tipos_documento(): array {
    return [
        'tarjeta'    => 'Tarjeta de propiedad (TIVe)',
        'constancia' => 'Constancia / esquela SUNARP',
        'placa'      => 'Constancia de placa',
        'otro'       => 'Otro documento',
    ];
}

// ------------------------------------------------------------------
// Rutas de documentos (siempre en la carpeta privada, nunca en public_html)
// ------------------------------------------------------------------
function ruta_documento(string $archivo): string {
    if (!preg_match('/^\d{4}\/\d{2}\/[a-f0-9]{40}\.pdf$/', $archivo)) throw new RuntimeException('Ruta no válida');
    return carpeta_privada() . '/documentos/' . $archivo;
}
