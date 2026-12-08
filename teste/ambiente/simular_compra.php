<?php
// Simula um aviso (webhook 2.0) da Hotmart sobre uma compra do VendasView no ambiente de testes.
// Uso: php teste/ambiente/simular_compra.php EVENTO email [plano] [dias_ate_proxima_cobranca]
// Ex.:  php teste/ambiente/simular_compra.php PURCHASE_APPROVED ana@exemplo.com plus
declare(strict_types=1);
[$_, $evento, $email] = $argv + [null, '', ''];
if ($evento === '' || $email === '') { fwrite(STDERR, "Uso: php simular_compra.php EVENTO email [plano] [dias]\n"); exit(1); }
$plano = $argv[3] ?? 'essencial';
$dias = (int)($argv[4] ?? 20);
$corpo = json_encode(['id' => 'sim-' . bin2hex(random_bytes(6)), 'event' => $evento, 'version' => '2.0.0', 'data' => [
    'product' => ['id' => 9132944, 'name' => 'VendasView'],
    'buyer' => ['email' => $email, 'name' => 'Cliente Fictício'],
    'purchase' => ['transaction' => 'HP-SIM-' . substr(md5($email), 0, 8), 'offer' => ['code' => 'sim', 'name' => ucfirst($plano)]],
    'subscription' => ['plan' => ['name' => ucfirst($plano) . ' mensal'], 'date_next_charge' => (time() + $dias * 86400) * 1000],
]]);
$ch = curl_init('http://127.0.0.1:8781/app/compra.php');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corpo, CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Hotmart-Hottok: hottok-de-teste']]);
$r = curl_exec($ch);
echo curl_getinfo($ch, CURLINFO_HTTP_CODE), ' ', $r, "\n";
