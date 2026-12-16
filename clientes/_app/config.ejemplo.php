<?php
/**
 * CONFIGURACIÓN PRIVADA DEL PORTAL DE CLIENTES (comboyvid.com/clientes)
 * ----------------------------------------------------------------------
 * Copie este archivo a  /home/USUARIO/portal-clientes-comboyvid/config.php
 * (cPanel → Administrador de archivos, FUERA de public_html) y complete la clave.
 * Nunca ponga la clave en este archivo del repositorio: el repositorio es público.
 */
return [
    // Dirección del ERP COMBOY (sin barra final).
    'erp_url' => 'https://erp.comboyvid.com',

    // La misma clave que PORTAL_API_KEY en Vercel (mínimo 32 caracteres).
    'erp_api_key' => '',

    // Captcha gratuito Cloudflare Turnstile (dash.cloudflare.com → Turnstile). Vacío = desactivado.
    'turnstile' => [
        'site_key'   => '',
        'secret_key' => '',
    ],
];
