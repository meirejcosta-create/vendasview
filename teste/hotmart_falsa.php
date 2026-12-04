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
        file_put_contents((getenv('VV_CAIXA') ?: __DIR__ . '/tmp/emails.jsonl'), json_encode(['para' => $j['to'][0], 'assunto' => $j['subject'], 'texto' => $j['text']]) . "\n", FILE_APPEND);
    }
    http_response_code($ok ? 204 : 401);
    exit;
}
if ($u['path'] === '/eduzz-accounts/oauth/authorize') { // Eduzz de mentira: tela de login que autoriza na hora
    if (($q['client_id'] ?? '') !== 'ecid' || empty($q['redirectTo'])) { http_response_code(400); echo '{"erro":"app"}'; exit; }
    header('Location: ' . $q['redirectTo'] . '?code=ecode-1', true, 302);
    exit;
}
if ($u['path'] === '/eduzz-accounts/oauth/token') {
    $f = json_decode(file_get_contents('php://input'), true) ?: [];
    $ok = ($f['client_id'] ?? '') === 'ecid' && ($f['client_secret'] ?? '') === 'esec' && ($f['code'] ?? '') === 'ecode-1'
        && ($f['grant_type'] ?? '') === 'authorization_code' && ($f['redirect_uri'] ?? '') === 'http://127.0.0.1:8781/app/eduzz.php';
    http_response_code($ok ? 200 : 404);
    echo json_encode($ok ? ['access_token' => 'etok-1', 'token_type' => 'bearer', 'expires_in' => 0, 'refresh_token' => null,
        'user' => ['id' => 'u-uuid ', 'eduzzId' => 777, 'name' => 'Eu', 'email' => 'dona@exemplo.com']] : ['message' => 'Token não encontrado']);
    exit;
}
if ($u['path'] === '/eduzz-api/myeduzz/v1/sales') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer etok-1') { http_response_code(401); echo '{}'; exit; }
    if (($q['referenceDate'] ?? '') !== 'paidAt' || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $q['startDate'] ?? '')) { http_response_code(400); echo '{}'; exit; }
    $ini = strtotime($q['startDate']); $fim = strtotime($q['endDate']);
    $agora = (int)(getenv('AGORA_MS') ?: time() * 1000) / 1000;
    $m = fn($v) => ['currency' => 'BRL', 'value' => $v];
    $v = [ // id, dias atrás, status, produto, bruto, líquido, parceiros, afiliados, afiliado
      ['9001', 3, 'paid', [55, 'Mentoria Edu'], 200, 120, 40, 20, 'Afi Edu'],
      ['9002', 15, 'paid', [56, 'Ebook Edu'], 100, 90, 0, 0, null],
      ['9003', 25, 'refunded', [56, 'Ebook Edu'], 100, 90, 0, 0, null],
    ];
    $sel = array_values(array_filter($v, function ($x) use ($agora, $ini, $fim) { $t = $agora - $x[1] * 86400; return $t >= $ini && $t < $fim; }));
    $pg = max(1, (int)($q['page'] ?? 1));
    $items = [];
    foreach (array_slice($sel, $pg - 1, 1) as $x) {
        $t = $agora - $x[1] * 86400;
        $items[] = ['id' => $x[0], 'status' => $x[2], 'grossGain' => $m($x[4]), 'total' => $m($x[4]), 'netGain' => $m($x[5]),
            'partnersGain' => $m($x[6]), 'affiliatesGain' => $m($x[7]), 'fee' => $m($x[4] - $x[5] - $x[6] - $x[7]), 'currency' => 'BRL',
            'paidAt' => gmdate('Y-m-d\TH:i:s\Z', (int)$t), 'createdAt' => gmdate('Y-m-d\TH:i:s\Z', (int)$t - 60),
            'affiliate' => $x[8] ? ['id' => '5', 'name' => $x[8]] : null, 'producer' => ['id' => 777, 'name' => 'Eu'],
            'product' => ['id' => $x[3][0], 'name' => $x[3][1]], 'offer' => ['name' => 'Oferta 1']];
    }
    echo json_encode(['pages' => max(1, count($sel)), 'page' => $pg, 'itemsPerPage' => 1, 'totalItems' => count($sel), 'items' => $items]);
    exit;
}
if (strpos($u['path'], '/kiwify/v1/') === 0) { // Kiwify de mentira (valores em centavos, como a API real)
    if ($u['path'] === '/kiwify/v1/oauth/token') {
        parse_str(file_get_contents('php://input'), $f);
        $ok = ($f['client_id'] ?? '') === 'kid-certo' && ($f['client_secret'] ?? '') === 'ksec-certo';
        http_response_code($ok ? 200 : 400);
        echo json_encode($ok ? ['access_token' => 'ktok-1', 'token_type' => 'Bearer', 'expires_in' => 86400] : ['error' => 'auth_error', 'message' => 'Invalid client: client is invalid']);
        exit;
    }
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer ktok-1') { http_response_code(400); echo json_encode(['error' => 'auth_error']); exit; }
    if (($_SERVER['HTTP_X_KIWIFY_ACCOUNT_ID'] ?? '') !== 'ACC-EU') { http_response_code(403); echo '{}'; exit; }
    $ini = strtotime($q['start_date'] . ' 00:00:00'); $fim = strtotime($q['end_date'] . ' 23:59:59');
    if (($fim - $ini) > 91 * 86400) { http_response_code(400); echo json_encode(['error' => 'periodo maior que 90 dias']); exit; }
    $agora = (int)(getenv('AGORA_MS') ?: time() * 1000) / 1000;
    $iso = fn($t) => gmdate('Y-m-d\TH:i:s.000\Z', (int)$t);
    $v = [
      // id, dias atrás, status, tipo, produto, cobrado, taxa, imposto, líquido, parceiros, afiliado
      ['K1', 3, 'paid', 'producer', ['kp1', 'Curso Kiwi'], 10000, 900, 100, 9000, [['ACC-SOCIA', 'Sócia Kiwi', 30, 2700]], ['Afiliado Caio', 1000]],
      ['K2', 50, 'refunded', 'producer', ['kp1', 'Curso Kiwi'], 10000, 900, 100, 9000, [], null],
      ['K3', 20, 'paid', 'producer', ['kp2', 'Ebook Kiwi'], 5000, 500, 0, 4500, [['ACC-EU', 'Eu mesma', 100, 4500]], null],
      ['K4', 10, 'paid', 'coproducer', ['kp9', 'Curso da Outra'], 20000, 1500, 0, 9250, [], null],
    ];
    $sel = array_values(array_filter($v, function ($x) use ($agora, $ini, $fim) { $t = $agora - $x[1] * 86400; return $t >= $ini && $t <= $fim; }));
    $tam = min(2, (int)($q['page_size'] ?? 10)); // a Kiwify de mentira devolve no máximo 2 por página
    $pg = max(1, (int)($q['page_number'] ?? 1));
    $data = [];
    foreach (array_slice($sel, ($pg - 1) * $tam, $tam) as $x) {
        $t = $agora - $x[1] * 86400;
        $data[] = ['id' => $x[0], 'status' => $x[2], 'sale_type' => $x[3], 'created_at' => $iso($t), 'approved_date' => $iso($t + 60),
            'product' => ['id' => $x[4][0], 'name' => $x[4][1]], 'net_amount' => $x[8], 'currency' => 'BRL',
            'payment' => ['charge_amount' => $x[5], 'charge_currency' => 'BRL', 'net_amount' => $x[8], 'fee' => $x[6], 'fee_currency' => 'BRL', 'sale_tax_amount' => $x[7]],
            'revenue_partners' => array_map(fn($r) => ['account_id' => $r[0], 'legal_name' => $r[1], 'percentage' => $r[2], 'net_amount_split' => $r[3]], $x[9]),
            'affiliate_commission' => $x[10] ? ['name' => $x[10][0], 'amount' => $x[10][1]] : null];
    }
    echo json_encode(['pagination' => ['count' => count($sel), 'page_number' => $pg, 'page_size' => $tam], 'data' => $data]);
    exit;
}
if ($u['path'] === '/security/oauth/token') {
    $ok = ($q['client_id'] ?? '') === 'cid-certo' && ($q['client_secret'] ?? '') === 'sec-certo'
        && ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Basic Y2lkLWNlcnRvOnNlYy1jZXJ0bw==';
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
  // Auditoria P0-2: venda sem o detalhe das comissões e venda com comissão em outra moeda sem câmbio ficam pendentes.
  ['T5', 2, [1, 'Curso Leve'], 100.0, 'BRL', $EU, null],
  ['T6', 3, [1, 'Curso Leve'], 50.0, 'BRL', $EU, [[$EU, 'Eu', 'PRODUCER', 9.0, 'USD']], 0.0],
];
// Auditoria P0-1: tmp/429_<n> faz a Hotmart pedir pausa nas próximas n consultas; tmp/vazio devolve tudo vazio.
foreach (glob(__DIR__ . '/tmp/429_*') as $f) {
    $n = (int)substr(basename($f), 4);
    unlink($f);
    if ($n > 1) { touch(__DIR__ . '/tmp/429_' . ($n - 1)); }
    http_response_code(429); echo '{"error":"too many requests"}'; exit;
}
if (file_exists(__DIR__ . '/tmp/vazio')) { $vendas = []; }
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
        if ($v[6] === null) { continue; } // a Hotmart ainda não mandou as comissões desta venda
        $items[] = ['transaction' => $v[0], 'product' => ['id' => $v[2][0]], 'exchange_rate_currency_payout' => $v[7] ?? ($v[4] === 'USD' ? 5.0 : 1.0),
            'commissions' => array_map(fn($c) => ['commission' => ['value' => $c[3], 'currency_code' => $c[4]], 'user' => ['ucode' => $c[0], 'name' => $c[1]], 'source' => $c[2]], $v[6])];
    }
}
echo json_encode(['items' => $items, 'page_info' => ['next_page_token' => $next, 'results_per_page' => 1]]);
