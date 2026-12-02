<?php
// Diagnóstico do servidor (roda só pela linha de comando / cron). Não mostra segredos.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$out = [];
$out[] = 'php ' . PHP_VERSION;
$out[] = 'openssl gcm ' . (in_array('aes-256-gcm', openssl_get_cipher_methods(), true) ? 'sim' : 'NAO');
$out[] = 'curl ' . (function_exists('curl_init') ? 'sim' : 'NAO');
$out[] = 'pasta gravavel ' . (is_writable(__DIR__) ? 'sim' : 'NAO');
try {
    require __DIR__ . '/lib.php';
    db();
    $out[] = 'banco ok';
    $c = cifrar(['t' => 1]);
    $out[] = 'cripto ' . (decifrar($c)['t'] === 1 ? 'ok' : 'falhou');
    $out[] = 'chave.key ' . (is_file(__DIR__ . '/chave.key') ? 'existe' : 'nao existe');
} catch (Throwable $e) {
    $out[] = 'ERRO ' . get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine();
}
try {
    [$code, $j] = http_json('POST', 'https://api-sec-vlc.hotmart.com/security/oauth/token?grant_type=client_credentials&client_id=x&client_secret=y', ['Authorization: Basic eA==']);
    $out[] = 'hotmart token responde ' . $code . ' ' . substr(json_encode($j), 0, 120);
} catch (Throwable $e) {
    $out[] = 'hotmart ERRO ' . $e->getMessage();
}
file_put_contents(__DIR__ . '/diagnostico.txt', date('c') . "\n" . implode("\n", $out) . "\n");
