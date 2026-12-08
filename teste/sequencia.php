<?php
// Teste da sequência de e-mails da calculadora: importa do CSV, manda um por vez nos dias certos,
// tira quem comprou ou se descadastrou e nunca repete.
declare(strict_types=1);
$tmp = __DIR__ . '/tmp';
@mkdir($tmp);
foreach (['seq.sqlite', 'seq-emails.jsonl', 'calculadora.csv'] as $f) { @unlink("$tmp/$f"); }
putenv('VV_CONFIG=' . "$tmp/config_seq.php");
file_put_contents("$tmp/config_seq.php", '<?php return ' . var_export([
    'db_dsn' => "sqlite:$tmp/seq.sqlite", 'db_user' => null, 'db_pass' => null, 'chave' => '', 'arquivo_chave' => "$tmp/chave.key",
    'usuarios_iniciais' => [['email' => 'dona@exemplo.com', 'nome' => 'Dona']],
    'emails_em_arquivo' => "$tmp/seq-emails.jsonl", 'fuso' => 'America/Sao_Paulo', 'url_app' => 'https://vendasview.com/app',
    'arquivo_calculadora' => "$tmp/calculadora.csv", 'produto_hotmart' => '9132944', 'hotmart_hottok' => 'h',
], true) . ';');
require __DIR__ . '/../servidor/lib.php';
$falhas = 0;
function ok(bool $c, string $m): void { global $falhas; echo ($c ? 'ok  ' : 'FALHOU  ') . $m . "\n"; if (!$c) $falhas++; }
function emails(): array { return array_map(fn($l) => json_decode($l, true), array_values(array_filter(explode("\n", (string)@file_get_contents(__DIR__ . '/tmp/seq-emails.jsonl'))))); }
function linha(string $data, string $email, string $origem = 'calculadora'): void {
    $novo = !file_exists(arquivo_calculadora());
    $fp = fopen(arquivo_calculadora(), 'a');
    if ($novo) { fwrite($fp, "\xEF\xBB\xBF"); fputcsv($fp, ['data','nome','email','whatsapp','plataforma','origem'], ';'); }
    fputcsv($fp, [$data, '', $email, '', '', $origem], ';'); fclose($fp);
}
cfg(); // fuso de São Paulo antes de montar as datas
$t0 = strtotime('2026-12-02 10:00:00');
$D = 86400;
linha(date('Y-m-d H:i:s', $t0), 'Bia@Exemplo.com');
linha(date('Y-m-d H:i:s', $t0), 'caio@exemplo.com');
linha(date('Y-m-d H:i:s', $t0), 'lista@exemplo.com', 'lista');
linha(date('Y-m-d H:i:s', $t0 - 20 * $D), 'velho@exemplo.com');
linha(date('Y-m-d H:i:s', $t0), 'dona@exemplo.com');

sequencia_rodar($t0 + 3600);
ok((int)db()->query('SELECT COUNT(*) FROM sequencia')->fetchColumn() === 4, 'importa só quem veio da calculadora');
ok(count(emails()) === 0, 'nada sai antes do dia 1');
ok(db()->query("SELECT saiu FROM sequencia WHERE email='velho@exemplo.com'")->fetchColumn() === 'antigo', 'cadastro antigo não entra na série');

linha(date('Y-m-d H:i:s', $t0 + 3600), 'bia@exemplo.com'); // repetiu o e-mail na calculadora
sequencia_rodar($t0 + $D + 60);
$e = emails();
usort($e, fn($x, $y) => strcmp($x['para'], $y['para']));
ok(count($e) === 2 && $e[0]['assunto'] === 'Seu número de ontem era uma média', 'dia 1: e-mail 1 para os dois');
ok($e[0]['para'] === 'bia@exemplo.com', 'e-mail em minúsculas e sem repetir quem preencheu duas vezes');
ok(($e[0]['op']['nome'] ?? '') === 'Óli, do VendasView' && ($e[0]['op']['de'] ?? '') === 'contato@vendasview.com', 'remetente Óli, do VendasView <contato@>');
ok(strpos($e[0]['texto'], 'https://vendasview.com/app/sair.php?e=bia%40exemplo.com&t=') !== false, 'todo e-mail tem link de descadastro');
ok(strpos(implode(' ', $e[0]['op']['cabecalhos']), 'List-Unsubscribe-Post') !== false, 'cabeçalho de descadastro em um clique');
ok(!in_array('dona@exemplo.com', array_column($e, 'para'), true), 'quem já é cliente não recebe');

sequencia_rodar($t0 + $D + 700);
ok(count(emails()) === 2, 'rodar de novo no mesmo dia não repete');
sequencia_rodar($t0 + 2 * $D + 60);
ok(count(emails()) === 2, 'dia 2: nada');

// Caio compra pela Hotmart: sai da sequência
receber_compra_hotmart(['id' => 'c1', 'event' => 'PURCHASE_APPROVED', 'data' => ['product' => ['id' => 9132944],
    'buyer' => ['email' => 'caio@exemplo.com', 'name' => 'Caio'], 'purchase' => ['transaction' => 'T1'],
    'subscription' => ['plan' => ['name' => 'Essencial mensal']]]], 'h');
$antes = count(emails()); // e-mail de acesso do Caio
sequencia_rodar($t0 + 3 * $D + 60);
$e = array_slice(emails(), $antes);
ok(count($e) === 1 && $e[0]['para'] === 'bia@exemplo.com' && $e[0]['assunto'] === 'Seu coprodutor pediu o extrato do mês', 'dia 3: e-mail 2 só para quem não comprou');
ok(db()->query("SELECT saiu FROM sequencia WHERE email='caio@exemplo.com'")->fetchColumn() === 'comprou', 'quem comprou sai da sequência');

// cron parado por dias: manda só o próximo, um por dia
sequencia_rodar($t0 + 9 * $D);
sequencia_rodar($t0 + 9 * $D + 600);
$e = array_slice(emails(), $antes);
ok(count($e) === 2 && $e[1]['assunto'] === '"Não quero dar acesso à minha conta"', 'atraso do cron: um e-mail por vez');
sequencia_rodar($t0 + 10 * $D);
$e = array_slice(emails(), $antes);
ok(count($e) === 3 && strpos($e[2]['texto'], 'só 100 vagas') !== false && strpos($e[2]['texto'], '#planos') !== false, 'e-mail 4 com Fundador enquanto há vagas');

// descadastro
ok(!descadastrar('bia@exemplo.com', 'errado'), 'link de descadastro falso não vale');
ok(descadastrar('Bia@exemplo.com', token_descadastro('bia@exemplo.com')), 'link de descadastro certo tira na hora');
sequencia_rodar($t0 + 12 * $D);
ok(count(array_slice(emails(), $antes)) === 3, 'descadastrada não recebe mais');
ok(descadastrar('nova@exemplo.com', token_descadastro('nova@exemplo.com')), 'descadastro antes de entrar na série');
linha(date('Y-m-d H:i:s', $t0 + 12 * $D), 'nova@exemplo.com');
sequencia_rodar($t0 + 14 * $D);
ok(count(array_slice(emails(), $antes)) === 3, 'quem saiu antes não entra depois');

// e-mail 5, com e sem vagas
[$a5] = sequencia_email(5, 'x@exemplo.com');
ok($a5 === 'R$ 297 por ano, para sempre (ainda tem vaga)', 'e-mail 5 com vagas');
db()->exec("UPDATE usuarios SET plano='fundador'");
for ($i = 0; $i < 100; $i++) { db()->prepare("INSERT INTO usuarios (email, nome, empresas, criado, plano) VALUES (?,?,?,?, 'fundador')")->execute(["f$i@x.com", '', '[]', 0]); }
[$a5, $t5] = sequencia_email(5, 'x@exemplo.com');
[, $t4] = sequencia_email(4, 'x@exemplo.com');
ok($a5 === 'Último e-mail desta série' && strpos($t5, 'Essencial sai por R$ 47') !== false && strpos($t4, 'As 100 vagas de Fundador já foram') !== false, 'sem vagas: textos sem Fundador');
echo $falhas ? "\n$falhas FALHA(S)\n" : "\nSEQUENCIA OK\n";
exit($falhas ? 1 : 0);
