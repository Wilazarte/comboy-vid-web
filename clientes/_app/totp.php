<?php
/** Códigos de 6 dígitos tipo Google Authenticator (RFC 6238) para el panel interno. */
declare(strict_types=1);
if (!defined('PORTAL')) { http_response_code(403); exit; }

function base32_nuevo(int $bytes = 20): string { return base32_codificar(random_bytes($bytes)); }
function base32_codificar(string $b): string {
    $alf = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $g) $out .= $alf[bindec(str_pad($g, 5, '0'))];
    return $out;
}
function base32_decodificar(string $s): string {
    $alf = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($alf, $c)), 5, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 8) as $g) if (strlen($g) === 8) $out .= chr(bindec($g));
    return $out;
}
function totp_codigo(string $secreto, int $paso): string {
    $h = hash_hmac('sha1', pack('N*', 0, $paso), base32_decodificar($secreto), true);
    $o = ord($h[19]) & 0xF;
    $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Devuelve el paso usado si el código es válido (±30 s), o 0. Rechaza reutilizar un código. */
function totp_verificar(string $secreto, string $codigo, int $ultimo): int {
    if (!preg_match('/^\d{6}$/', $codigo)) return 0;
    $p = intdiv(time(), 30);
    foreach ([$p - 1, $p, $p + 1] as $paso) {
        if ($paso > $ultimo && hash_equals(totp_codigo($secreto, $paso), $codigo)) return $paso;
    }
    return 0;
}
function totp_uri(string $usuario, string $secreto): string {
    return 'otpauth://totp/' . rawurlencode('COMBOY VID Portal:' . $usuario) . '?secret=' . $secreto . '&issuer=' . rawurlencode('COMBOY VID Portal');
}
