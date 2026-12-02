<?php
// Hotmart de mentira para os testes (imita token, histórico e comissões).
$u = parse_url($_SERVER['REQUEST_URI']);
parse_str($u['query'] ?? '', $q);
header('Content-Type: application/json');
$EU = 'UCODE-EU'; $SOCIA = 'UCODE-SOCIA'; $OUTRO = 'UCODE-OUTRO';
if (preg_match('#^/api/v1/mailboxes/([^/]+)/send$#', $u['path'], $m)) { // Mail API falsa
    $j = json_decode(file_get_contents('php://input'), true);
    $ok = ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Bearer mt-1' && $m[1] === 'ACteste' && !empty($j['to']);
    if ($ok) {
        file_put_contents(__DIR__ . '/tmp/emails.jsonl', json_encode(['para' => $j['to'][0], 'assunto' => $j['subject'], 'texto' => $j['text']]) . "\n", FILE_APPEND);
    }
    http_response_code($ok ? 204 : 401);
    exit;
}
if ($u['path'] === '/security/oauth/token') {
    $ok = ($q['client_id'] ?? '') === 'cid-certo' && ($q['client_secret'] ?? '') === 'sec-certo'
        && ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Basic YmFzaWMtY2VydG8=';
    http_response_code($ok ? 200 : 401);
    echo json_encode($ok ? ['access_token' => 'tok-1', 'expires_in' => 3600] : ['error' => 'invalid_client']);
    exit;
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer tok-1') { http_response_code(401); echo '{}'; exit; }
$agora = (int)(getenv('AGORA_MS') ?: time() * 1000);
$dia = 86400000;
$vendas = [
  // transação, dias atrás, produto, valor, moeda, produtor, comissões [ucode, nome, fonte, valor, moeda]
  ['T1', 5, [1, 'Curso Leve'], 100.0, 'BRL', $EU, [[$EU, 'Eu', 'PRODUCER', 60.0, 'BRL'], [$SOCIA, 'Sócia Ana', 'COPRODUCER', 30.0, 'BRL']]],
  ['T2', 40, [1, 'Curso Leve'], 200.0, 'BRL', $EU, [[$EU, 'Eu', 'PRODUCER', 80.0, 'BRL'], [$SOCIA, 'Sócia Ana', 'COPRODUCER', 40.0, 'BRL'], ['UCODE-AF', 'Afiliada Bia', 'AFFILIATE', 60.0, 'BRL']]],
  ['T3', 200, [2, 'Mentoria'], 50.0, 'USD', $EU, [[$EU, 'Eu', 'PRODUCER', 225.0, 'BRL']]],
  ['T4', 10, [9, 'Curso do Outro'], 300.0, 'BRL', $OUTRO, [[$OUTRO, 'Paulo Outro', 'PRODUCER', 150.0, 'BRL'], [$EU, 'Eu', 'COPRODUCER', 120.0, 'BRL']]],
];
if (file_exists(__DIR__ . '/tmp/sem_t2')) { $vendas = array_values(array_filter($vendas, fn($v) => $v[0] !== 'T2')); }
$ini = (int)($q['start_date'] ?? 0); $fim = (int)($q['end_date'] ?? PHP_INT_MAX);
$sel = array_values(array_filter($vendas, function ($v) use ($agora, $dia, $ini, $fim) { $t = $agora - $v[1] * $dia; return $t >= $ini && $t < $fim; }));
// paginação de 1 em 1 para testar page_token
$pos = (int)($q['page_token'] ?? 0);
$pag = array_slice($sel, $pos, 1);
$next = $pos + 1 < count($sel) ? (string)($pos + 1) : null;
$items = [];
foreach ($pag as $v) {
    $t = $agora - $v[1] * $dia;
    if (str_ends_with($u['path'], '/sales/history')) {
        $items[] = ['product' => ['id' => $v[2][0], 'name' => $v[2][1]], 'producer' => ['ucode' => $v[5], 'name' => $v[5] === $EU ? 'Eu' : 'Paulo Outro'],
            'purchase' => ['transaction' => $v[0], 'order_date' => $t, 'approved_date' => $t + 1000, 'status' => 'APPROVED',
                'price' => ['value' => $v[3], 'currency_code' => $v[4]], 'offer' => ['code' => 'of' . $v[2][0]]]];
    } else {
        $items[] = ['transaction' => $v[0], 'product' => ['id' => $v[2][0]], 'exchange_rate_currency_payout' => $v[4] === 'USD' ? 5.0 : 1.0,
            'commissions' => array_map(fn($c) => ['commission' => ['value' => $c[3], 'currency_code' => $c[4]], 'user' => ['ucode' => $c[0], 'name' => $c[1]], 'source' => $c[2]], $v[6])];
    }
}
echo json_encode(['items' => $items, 'page_info' => ['next_page_token' => $next, 'results_per_page' => 1]]);
