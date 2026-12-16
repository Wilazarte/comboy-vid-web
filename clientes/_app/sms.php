<?php
/**
 * Envío de SMS. Proveedor y claves en config.php (carpeta privada), nunca en el repo.
 *   'sms' => ['proveedor' => 'twilio' | 'infobip' | 'prueba', ...]
 * 'prueba' NO envía nada: escribe el mensaje en sms-prueba.log de la carpeta privada
 * (solo para probar antes de contratar el proveedor).
 */
declare(strict_types=1);
if (!defined('PORTAL')) { http_response_code(403); exit; }

function sms_modo_prueba(): bool { return (cfg('sms', [])['proveedor'] ?? 'prueba') === 'prueba'; }

function enviar_sms(string $celular9, string $texto): bool {
    $c = cfg('sms', []);
    $prov = $c['proveedor'] ?? 'prueba';
    $to = '+51' . $celular9;
    try {
        if ($prov === 'twilio') {
            $sid = $c['twilio_sid'] ?? ''; $tok = $c['twilio_token'] ?? '';
            $datos = ['To' => $to, 'Body' => $texto];
            if (!empty($c['twilio_messaging_service'])) $datos['MessagingServiceSid'] = $c['twilio_messaging_service'];
            else $datos['From'] = $c['twilio_from'] ?? '';
            [$code] = http_post("https://api.twilio.com/2010-04-01/Accounts/" . rawurlencode($sid) . "/Messages.json",
                http_build_query($datos), ['Content-Type: application/x-www-form-urlencoded'], "$sid:$tok");
            return $code >= 200 && $code < 300;
        }
        if ($prov === 'infobip') {
            $base = preg_replace('/[^a-z0-9.\-]/i', '', $c['infobip_base'] ?? '');
            $json = json_encode(['messages' => [['destinations' => [['to' => '51' . $celular9]],
                     'from' => $c['infobip_from'] ?? 'COMBOYVID', 'text' => $texto]]]);
            [$code] = http_post("https://$base/sms/2/text/advanced", $json,
                ['Content-Type: application/json', 'Accept: application/json', 'Authorization: App ' . ($c['infobip_key'] ?? '')]);
            return $code >= 200 && $code < 300;
        }
        // Modo prueba
        $f = carpeta_privada() . '/sms-prueba.log';
        file_put_contents($f, date('Y-m-d H:i:s') . " -> $to : $texto\n", FILE_APPEND | LOCK_EX);
        @chmod($f, 0600);
        return true;
    } catch (Throwable $e) {
        error_log('COMBOY portal SMS: ' . $e->getMessage());
        return false;
    }
}

function http_post(string $url, string $cuerpo, array $cabeceras, string $userpwd = ''): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_HTTPHEADER => $cabeceras,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($userpwd !== '') curl_setopt($ch, CURLOPT_USERPWD, $userpwd);
    $resp = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code < 200 || $code >= 300) error_log("COMBOY portal SMS HTTP $code: " . substr($resp, 0, 300));
    curl_close($ch);
    return [$code, $resp];
}

/** Captcha Cloudflare Turnstile (gratis). Si no hay claves en config, se omite. */
function turnstile_activo(): bool { return (string)(cfg('turnstile', [])['site_key'] ?? '') !== ''; }
function turnstile_ok(): bool {
    if (!turnstile_activo()) return true;
    $tok = (string)($_POST['cf-turnstile-response'] ?? '');
    if ($tok === '') return false;
    [$code, $resp] = http_post('https://challenges.cloudflare.com/turnstile/v0/siteverify',
        http_build_query(['secret' => cfg('turnstile')['secret_key'] ?? '', 'response' => $tok, 'remoteip' => ip_cliente()]),
        ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($resp, true);
    return $code === 200 && !empty($j['success']);
}
