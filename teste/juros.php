<?php
// Juros do parcelamento separados da taxa e "Club" da Hotmart contado como taxa (pedido da Meire, 04/12/2026).
declare(strict_types=1);
require __DIR__ . '/../servidor/lib.php';
$falhas = 0;
function ok(bool $c, string $m): void { global $falhas; echo ($c ? 'ok  ' : 'FALHOU  ') . $m . "\n"; if (!$c) $falhas++; }
$hist = [
  // parcelada: comprador pagou 1.968,96 (preço 1.497 + juros); tarifa 149,20; Club 2,49
  ['product' => ['id' => 1, 'name' => 'Curso'], 'producer' => ['ucode' => 'EU'],
   'purchase' => ['transaction' => 'P1', 'order_date' => 1, 'price' => ['value' => 1968.96, 'currency_code' => 'BRL'],
     'hotmart_fee' => ['total' => 149.20, 'currency_code' => 'BRL'], 'offer' => ['code' => 'x']]],
  // à vista, sem tarifa na resposta: tudo continua como taxa
  ['product' => ['id' => 1, 'name' => 'Curso'], 'producer' => ['ucode' => 'EU'],
   'purchase' => ['transaction' => 'P2', 'order_date' => 1, 'price' => ['value' => 79.0, 'currency_code' => 'BRL'], 'offer' => ['code' => 'x']]],
  // à vista com tarifa: sem juros
  ['product' => ['id' => 1, 'name' => 'Curso'], 'producer' => ['ucode' => 'EU'],
   'purchase' => ['transaction' => 'P3', 'order_date' => 1, 'price' => ['value' => 79.0, 'currency_code' => 'BRL'],
     'hotmart_fee' => ['total' => 8.03, 'currency_code' => 'BRL'], 'offer' => ['code' => 'x']]],
];
$c = fn($t, $l) => ['transaction' => $t, 'commissions' => array_map(fn($x) => ['commission' => ['value' => $x[2], 'currency_code' => 'BRL'],
    'user' => ['ucode' => $x[0], 'name' => $x[1]], 'source' => $x[3]], $l)];
$com = [
  $c('P1', [['EU', 'Eu', 1000.0, 'PRODUCER'], ['CO', 'Ana', 345.31, 'COPRODUCER'], ['HM', 'Club', 2.49, 'COPRODUCER']]),
  $c('P2', [['EU', 'Eu', 70.97, 'PRODUCER']]),
  $c('P3', [['EU', 'Eu', 70.47, 'PRODUCER'], ['HM', 'Club', 0.50, 'COPRODUCER']]),
];
$L = array_column(montar_linhas_hotmart($hist, $com, 'EU'), null, 'transacao');
ok($L['P1']['coprod'] == 345.31 && !str_contains($L['P1']['coprodutores'], 'Club'), 'Club não aparece como coprodutor');
ok($L['P1']['taxa'] == 623.65, 'taxa da parcelada inclui tarifa, Club e juros (623,65): ' . $L['P1']['taxa']);
ok($L['P1']['juros'] == 471.96, 'juros da parcelada = 471,96: ' . $L['P1']['juros']);
ok($L['P2']['juros'] == 0 && $L['P2']['taxa'] == 8.03, 'sem tarifa na resposta: tudo fica como taxa, sem juros');
ok($L['P3']['juros'] == 0 && $L['P3']['taxa'] == 8.53 && $L['P3']['coprod'] == 0, 'à vista: Club vai para a taxa, sem juros');
// Venda em dólar com comissão paga em reais: guarda o câmbio (reais por dólar) para o total em reais.
$hd = [['product' => ['id' => 2, 'name' => 'Mentoria'], 'producer' => ['ucode' => 'EU'],
  'purchase' => ['transaction' => 'U1', 'order_date' => 1, 'price' => ['value' => 50.0, 'currency_code' => 'USD'], 'offer' => ['code' => 'y']]]];
$cd = [['transaction' => 'U1', 'exchange_rate_currency_payout' => 5.4, 'commissions' => [['commission' => ['value' => 216.0, 'currency_code' => 'BRL'], 'user' => ['ucode' => 'EU', 'name' => 'Eu'], 'source' => 'PRODUCER']]]];
$U = montar_linhas_hotmart($hd, $cd, 'EU')[0];
ok($U['cambio'] == 5.4 && $U['voce'] == 40.0, 'venda em dólar guarda câmbio 5,4 e você = US$ 40');
ok($L['P1']['cambio'] == 1.0, 'venda em reais tem câmbio 1');
echo $falhas ? "\n$falhas FALHA(S)\n" : "\njuros: tudo ok\n";
exit($falhas ? 1 : 0);
