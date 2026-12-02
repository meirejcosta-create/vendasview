<?php
// Troca a chave que protege as credenciais das plataformas (só pela linha de comando).
// Uso: php trocar_chave.php   (no servidor, na pasta vendasview-app). Guarda a chave antiga como chave.key.antiga-DATA.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/lib.php';
$n = trocar_chave();
echo date('Y-m-d H:i:s'), " chave trocada; $n conexões cifradas de novo\n";
