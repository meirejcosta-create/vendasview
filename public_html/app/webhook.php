<?php
// VendasView: aviso de venda nova (webhook da Hotmart ou da Kiwify). Só marca a conta para atualizar no próximo ciclo.
declare(strict_types=1);
require getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $ok = marcar_sync_por_webhook((string)($_GET['id'] ?? ''));
    http_response_code($ok ? 200 : 404);
    echo json_encode(['ok' => $ok]);
} catch (Throwable $e) {
    error_log('VendasView webhook: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}
