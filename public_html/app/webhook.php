<?php
// VendasView: aviso de venda nova (webhook da Hotmart, da Kiwify ou da Eduzz). Marca a conta para atualizar
// no próximo ciclo; da Eduzz, guarda também os nomes dos coprodutores do aviso "comissão processada".
declare(strict_types=1);
require getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $id = (string)($_GET['id'] ?? '');
    $ok = marcar_sync_por_webhook($id);
    if ($ok && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $j = json_decode((string)file_get_contents('php://input', false, null, 0, 200000), true);
        if (is_array($j)) {
            guardar_comissao_eduzz($id, $j);
        }
    }
    http_response_code($ok ? 200 : 404);
    echo json_encode(['ok' => $ok]);
} catch (Throwable $e) {
    error_log('VendasView webhook: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}
