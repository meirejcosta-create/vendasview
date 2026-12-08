<?php
// VendasView: quantas vagas de Fundador ainda restam (para o contador da página de vendas).
declare(strict_types=1);
require getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');
header('Access-Control-Allow-Origin: *');
try {
    $n = fundadores_vendidos();
    echo json_encode(['total' => VV_VAGAS_FUNDADOR, 'vendidas' => $n, 'restantes' => max(0, VV_VAGAS_FUNDADOR - $n)]);
} catch (Throwable $e) {
    http_response_code(500);
    echo '{"erro":true}';
}
