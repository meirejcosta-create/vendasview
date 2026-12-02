<?php
// VendasView: aviso da Hotmart (webhook 2.0) das compras do próprio VendasView.
// Cadastre na Hotmart: Ferramentas > Webhook > o endereço que o painel da dona mostra (compra.php?k=...), produto VendasView,
// eventos de compra aprovada, completa, reembolso, chargeback, cancelamento e cancelamento de assinatura.
declare(strict_types=1);
$lib = getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
require $lib;
ini_set('log_errors', '1');
ini_set('error_log', dirname($lib) . '/erros.log');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo '{"ok":false}';
    exit;
}
try {
    $j = json_decode((string)file_get_contents('php://input', false, null, 0, 500000), true);
    if (!is_array($j)) {
        http_response_code(400);
        echo '{"ok":false}';
        exit;
    }
    $hottok = (string)($_SERVER['HTTP_X_HOTMART_HOTTOK'] ?? ($j['hottok'] ?? ''));
    $r = receber_compra_hotmart($j, $hottok, (string)($_GET['k'] ?? ''));
    error_log('VendasView compra: ' . ($j['event'] ?? '?') . ' -> ' . $r);
    echo json_encode(['ok' => true, 'resultado' => $r], JSON_UNESCAPED_UNICODE);
} catch (DomainException $e) {
    http_response_code(401);
    echo '{"ok":false}';
} catch (Throwable $e) {
    error_log('VendasView compra: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500); // a Hotmart tenta de novo
    echo '{"ok":false}';
}
