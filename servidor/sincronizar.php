<?php
// VendasView: roda pelo cron da Hostinger a cada 10 minutos.
// Ex.: /usr/bin/php /home/USUARIO/domains/vendasview.com/vendasview-app/sincronizar.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/lib.php';
$trava = fopen(sys_get_temp_dir() . '/vendasview-sync.lock', 'c');
if (!flock($trava, LOCK_EX | LOCK_NB)) {
    echo "Outra sincronização ainda está rodando.\n";
    exit(0);
}
set_time_limit(0);
foreach (rodar_sincronizacoes() as $linha) {
    echo date('Y-m-d H:i:s'), ' ', $linha, "\n";
}
// Assinaturas canceladas que venceram: plano e acesso refeitos.
try {
    recalcular_vencidas();
} catch (Throwable $e) {
    echo date('Y-m-d H:i:s'), ' assinaturas: erro ', $e->getMessage(), "\n";
}
// Sequência de e-mails de quem deixou o e-mail na calculadora do site.
try {
    foreach (sequencia_rodar() as $linha) {
        echo date('Y-m-d H:i:s'), ' ', $linha, "\n";
    }
} catch (Throwable $e) {
    echo date('Y-m-d H:i:s'), ' sequencia: erro ', $e->getMessage(), "\n";
}
