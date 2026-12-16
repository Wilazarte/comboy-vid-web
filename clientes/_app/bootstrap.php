<?php
/**
 * COMBOY VID - Portal de clientes (seguimiento TIVe y placas)
 * ---------------------------------------------------------------
 * Esta web SOLO MUESTRA. Los trámites, los PDF, el código SMS y la sesión los maneja el
 * ERP COMBOY (módulo Comercial → Trámites), por su API privada /erp/api/portal.
 * Aquí no hay base de datos ni documentos: si alguien hackeara este hosting, sin el código
 * SMS del cliente no podría leer ningún trámite.
 *
 * IMPORTANTE: este archivo es público en GitHub. Aquí NO van claves.
 * La clave del ERP vive en la carpeta privada del hosting (fuera de public_html):
 *   /home/USUARIO/portal-clientes-comboyvid/config.php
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
    return strlen((string)cfg('erp_api_key', '')) >= 32;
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

// ------------------------------------------------------------------
// API del ERP (servidor a servidor, con la clave privada de config.php)
// ------------------------------------------------------------------
/**
 * Llama a POST {erp_url}/erp/api/portal/{accion}. Devuelve [código HTTP, datos JSON o binario, content-type].
 */
function erp_api(string $accion, array $datos): array {
    $url = rtrim((string)cfg('erp_url', 'https://erp.comboyvid.com'), '/') . '/erp/api/portal/' . rawurlencode($accion);
    $datos['ip'] = ip_cliente();
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($datos),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json, application/pdf', 'Authorization: Bearer ' . cfg('erp_api_key', '')],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $cuerpo = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $tipo = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    if ($cuerpo === false) error_log('COMBOY portal ERP: ' . curl_error($ch));
    curl_close($ch);
    if ($cuerpo === false || $code === 0) return [0, ['ok' => false, 'error' => 'No pudimos conectar con el sistema. Intente en unos minutos.'], ''];
    if (str_starts_with($tipo, 'application/pdf')) return [$code, $cuerpo, $tipo];
    $j = json_decode((string)$cuerpo, true);
    if (!is_array($j)) $j = ['ok' => false, 'error' => 'Respuesta no válida del sistema. Intente en unos minutos.'];
    if ($code === 401 && empty($j['salir']) && empty($j['nuevo']) && empty($j['restantes'])) error_log('COMBOY portal: el ERP rechazó la clave (erp_api_key).');
    return [$code, $j, $tipo];
}

function dni_valido(string $d): bool { return (bool)preg_match('/^\d{8}$/', $d); }
function dni_mascara(string $d): string { return substr($d, 0, 2) . '****' . substr($d, -2); }

function fecha_bonita(?string $f): string {
    if (!$f) return '—';
    $t = strtotime($f);
    if ($t === false) return '—';
    $m = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
    return date('d', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . date('Y, g:i a', $t);
}
