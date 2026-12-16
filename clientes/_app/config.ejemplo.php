<?php
/**
 * CONFIGURACIÓN PRIVADA DEL PORTAL DE CLIENTES
 * ---------------------------------------------
 * El instalador copia este archivo a /home/USUARIO/portal-clientes-comboyvid/config.php
 * y genera las claves aleatorias. Edite AQUELLA copia (cPanel → Administrador de archivos),
 * nunca este archivo del repositorio: el repositorio es público.
 */
return [
    // Clave secreta para cifrar códigos SMS e identificadores. NO cambiarla después de instalar.
    'pepper' => '__PEPPER__',

    // Clave para cifrar los respaldos (AES-256). Guárdela también en un lugar seguro fuera del hosting:
    // sin ella no se pueden abrir los respaldos.
    'clave_respaldo' => '__CLAVE_RESPALDO__',

    // Proveedor de SMS: 'prueba' (no envía, escribe en sms-prueba.log), 'twilio' o 'infobip'.
    'sms' => [
        'proveedor' => 'prueba',
        // Twilio (https://console.twilio.com)
        'twilio_sid'   => '',
        'twilio_token' => '',
        'twilio_from'  => '',               // número Twilio, ej. +1XXXXXXXXXX
        'twilio_messaging_service' => '',   // opcional (MGxxxx), reemplaza a twilio_from
        // Infobip (https://portal.infobip.com)
        'infobip_base' => '',               // ej. xxxxx.api.infobip.com
        'infobip_key'  => '',
        'infobip_from' => 'COMBOYVID',
    ],

    // Captcha gratuito Cloudflare Turnstile (dash.cloudflare.com → Turnstile). Vacío = desactivado.
    'turnstile' => [
        'site_key'   => '',
        'secret_key' => '',
    ],

    // Pedir la placa (o los 4 últimos del VIN) antes de descargar un documento.
    'confirmar_descarga' => true,

    // Avisar por SMS al cliente cuando cambia el estado de su trámite (se puede desmarcar en cada cambio).
    'avisar_cambios_sms' => true,

    // Respaldos: cuántos días conservar y (opcional) URL de Apps Script para copiar el respaldo cifrado a Google Drive.
    'respaldo_dias' => 30,
    'respaldo_drive_url' => '',
];
