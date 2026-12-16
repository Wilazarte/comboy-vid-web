<?php
/** Captcha Cloudflare Turnstile (gratis). Si no hay claves en config.php, se omite. */
declare(strict_types=1);
if (!defined('PORTAL')) { http_response_code(403); exit; }

function turnstile_activo(): bool { return (string)(cfg('turnstile', [])['site_key'] ?? '') !== ''; }
function turnstile_ok(): bool {
    if (!turnstile_activo()) return true;
    $tok = (string)($_POST['cf-turnstile-response'] ?? '');
    if ($tok === '') return false;
    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => cfg('turnstile')['secret_key'] ?? '', 'response' => $tok, 'remoteip' => ip_cliente()]),
    ]);
    $j = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    return !empty($j['success']);
}
