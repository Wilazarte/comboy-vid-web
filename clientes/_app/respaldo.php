<?php
/**
 * RESPALDO CIFRADO DIARIO del portal de clientes (base de datos + PDF).
 * Solo se ejecuta desde la línea de comandos (Cron Jobs de cPanel), nunca por web.
 *
 * Cron diario (cPanel → Cron Jobs, 3:00 am):
 *   /usr/local/bin/php /home/USUARIO/public_html/clientes/_app/respaldo.php
 *
 * Qué hace:
 *  1. Copia la base de datos en caliente (VACUUM INTO) y verifica la huella SHA-256 de cada PDF
 *     (si alguno fue alterado o falta, deja una ALERTA en la auditoría).
 *  2. Empaqueta base + PDF en un ZIP y lo cifra (XChaCha20-Poly1305, libsodium) con 'clave_respaldo'.
 *  3. Guarda respaldo-AAAAMMDD-HHMMSS.cvbak en la carpeta privada respaldos/ y borra los de más de N días.
 *  4. (Opcional) Envía una copia cifrada a Google Drive mediante Apps Script ('respaldo_drive_url').
 *
 * Restaurar:  php respaldo.php --descifrar respaldo-....cvbak salida.zip
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('PORTAL', true);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/sms.php';

function clave_respaldo(): string {
    $hex = (string)cfg('clave_respaldo', '');
    if (!preg_match('/^[a-f0-9]{64}$/', $hex)) { fwrite(STDERR, "Falta clave_respaldo válida en config.php\n"); exit(1); }
    return sodium_hex2bin($hex);
}
function cifrar_archivo(string $origen, string $destino, string $clave): void {
    $in = fopen($origen, 'rb'); $out = fopen($destino, 'wb');
    [$estado, $cab] = sodium_crypto_secretstream_xchacha20poly1305_init_push($clave);
    fwrite($out, "CVBAK1" . $cab);
    while (!feof($in)) {
        $trozo = fread($in, 1 << 20);
        $tag = feof($in) ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
        fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($estado, (string)$trozo, '', $tag));
    }
    fclose($in); fclose($out);
}
function descifrar_archivo(string $origen, string $destino, string $clave): void {
    $in = fopen($origen, 'rb'); $out = fopen($destino, 'wb');
    if (fread($in, 6) !== 'CVBAK1') throw new RuntimeException('No es un respaldo COMBOY VID.');
    $estado = sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $clave);
    $fin = false;
    while (!feof($in)) {
        $c = fread($in, (1 << 20) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
        if ($c === '' || $c === false) break;
        $r = sodium_crypto_secretstream_xchacha20poly1305_pull($estado, $c);
        if ($r === false) throw new RuntimeException('Clave incorrecta o respaldo dañado.');
        fwrite($out, $r[0]);
        if ($r[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) { $fin = true; break; }
    }
    fclose($in); fclose($out);
    if (!$fin) throw new RuntimeException('Respaldo incompleto.');
}

if (($argv[1] ?? '') === '--descifrar') {
    descifrar_archivo($argv[2], $argv[3], clave_respaldo());
    echo "Listo: {$argv[3]}\n"; exit(0);
}

$priv = carpeta_privada();
$dirR = "$priv/respaldos";
if (!is_dir($dirR)) mkdir($dirR, 0750, true);
$sello = date('Ymd-His');
$tmpDb = "$dirR/tmp-$sello.sqlite";
$tmpZip = "$dirR/tmp-$sello.zip";
$final = "$dirR/respaldo-$sello.cvbak";

try {
    // 1. Copia consistente de la base de datos + verificación de integridad de los PDF
    db()->exec('VACUUM INTO ' . db()->quote($tmpDb));
    $malos = 0; $total = 0;
    foreach (todos('SELECT id, archivo, sha256 FROM documentos') as $d) {
        $total++;
        $r = ruta_documento($d['archivo']);
        if (!is_file($r) || !hash_equals($d['sha256'], hash_file('sha256', $r))) {
            $malos++;
            auditar('sistema', 'ALERTA_integridad', 'doc ' . $d['id'] . ' falta o fue alterado (respaldo)');
        }
    }

    // 2. ZIP + cifrado
    $zip = new ZipArchive();
    if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('No se pudo crear el ZIP');
    $zip->addFile($tmpDb, 'portal.sqlite');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$priv/documentos", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $zip->addFile($f->getPathname(), 'documentos/' . substr($f->getPathname(), strlen("$priv/documentos/")));
    $zip->close();
    cifrar_archivo($tmpZip, $final, clave_respaldo());
    @chmod($final, 0600);
    @unlink($tmpZip); @unlink($tmpDb);

    // 3. Rotación
    $dias = max(7, (int)cfg('respaldo_dias', 30));
    foreach (glob("$dirR/respaldo-*.cvbak") ?: [] as $v) if (filemtime($v) < time() - $dias * 86400) @unlink($v);

    // 4. Copia fuera del hosting (Google Drive vía Apps Script), si está configurado
    $drive = 'no configurado';
    $url = (string)cfg('respaldo_drive_url', '');
    if ($url !== '' && str_starts_with($url, 'https://script.google.com/')) {
        if (filesize($final) > 35 * 1024 * 1024) $drive = 'omitido (más de 35 MB, descargue a mano)';
        else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120,
                CURLOPT_POSTFIELDS => http_build_query(['nombre' => basename($final), 'datos' => base64_encode((string)file_get_contents($final))])]);
            $resp = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            $drive = ($code === 200 && str_contains($resp, '"ok":true')) ? 'subido a Drive' : "falló ($code)";
        }
    }
    $msg = "respaldo-$sello.cvbak " . round(filesize($final) / 1048576, 1) . " MB, $total PDF, $malos con problemas, Drive: $drive";
    auditar('sistema', $malos ? 'ALERTA_respaldo' : 'respaldo_ok', $msg);
    echo $msg . "\n";
    exit($malos ? 2 : 0);
} catch (Throwable $e) {
    @unlink($tmpZip); @unlink($tmpDb);
    auditar('sistema', 'ALERTA_respaldo_fallo', $e->getMessage());
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
