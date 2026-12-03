<?php
// Testes dos três pontos graves da auditoria de 03/12/2026 (parecer do ChatGPT, v1.0).
// Usa a Hotmart de mentira (teste/hotmart_falsa.php na porta 8782), com banco próprio.
declare(strict_types=1);
$tmp = __DIR__ . '/tmp';
@mkdir($tmp);
@unlink("$tmp/auditoria.sqlite");
putenv('VV_CONFIG=' . "$tmp/config_auditoria.php");
file_put_contents("$tmp/config_auditoria.php", '<?php return ' . var_export([
    'db_dsn' => "sqlite:$tmp/auditoria.sqlite", 'db_user' => null, 'db_pass' => null, 'chave' => '', 'arquivo_chave' => "$tmp/chave-auditoria.key",
    'usuarios_iniciais' => [['email' => 'dona@exemplo.com', 'nome' => 'Dona']], 'fuso' => 'America/Sao_Paulo',
    'hotmart_auth' => 'http://127.0.0.1:8782', 'hotmart_api' => 'http://127.0.0.1:8782', 'espera_429' => 0.01,
], true) . ';');
require __DIR__ . '/../servidor/lib.php';
$falhas = 0;
function ok(bool $c, string $m): void { global $falhas; echo ($c ? 'ok  ' : 'FALHOU  ') . $m . "\n"; if (!$c) $falhas++; }
function flag(string $nome, bool $ligar = true): void { $f = __DIR__ . '/tmp/' . $nome; $ligar ? touch($f) : @unlink($f); }
function con(): array { return db()->query("SELECT * FROM conexoes WHERE plataforma='hotmart'")->fetch(); }
function vendas(): array { return db()->query("SELECT transacao, voce, taxa, coprod, afiliado, bruto, conciliacao, pendente_desde FROM vendas ORDER BY transacao")->fetchAll(PDO::FETCH_UNIQUE); }
function rodada(): string { try { return 'ok ' . sincronizar_hotmart(con()); } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); return 'erro ' . $e->getMessage(); } }
foreach (glob(__DIR__ . '/tmp/429_*') as $f) unlink($f);
flag('vazio', false);
flag('sem_t2', false);

$uid = (int)db()->query("SELECT id FROM usuarios WHERE email='dona@exemplo.com'")->fetchColumn();
gravar_conexao($uid, 'hotmart', cifrar(['client_id' => 'cid-certo', 'client_secret' => 'sec-certo', 'basic' => 'Y2lkLWNlcnRvOnNlYy1jZXJ0bw==']));
ok(str_starts_with(rodada(), 'ok'), 'primeira busca completa');
$base = vendas();
ok(count($base) === 6, '6 vendas gravadas (T1 a T6)');

echo "\n# P0-1: a Hotmart pede pausa (429)\n";
flag('429_3');
ok(rodada() === 'ok 5', '429 três vezes seguidas e depois responde: a rodada termina normal (5 vendas nos últimos 45 dias)');
ok(vendas() == $base, 'nenhuma venda apagada nem alterada');
flag('429_50');
$t = microtime(true);
$r = rodada();
ok(str_starts_with($r, 'erro Hotmart pediu pausa (429) 6 vezes'), '429 sem parar: a rodada para com erro depois de 6 tentativas (' . $r . ')');
ok(microtime(true) - $t < 10, 'não fica tentando para sempre');
ok(vendas() == $base, 'o painel continua com os números de antes');
foreach (glob(__DIR__ . '/tmp/429_*') as $f) unlink($f);

echo "\n# P0-1: resposta vazia ou incompleta\n";
flag('vazio');
ok(rodada() === 'ok 0', 'Hotmart responde sem nenhuma venda');
ok(count(vendas()) === 6, 'primeira vez que somem: nada sai do painel');
ok((int)db()->query('SELECT COUNT(*) FROM sumidas')->fetchColumn() === 5, 'as 5 da janela de 45 dias ficam anotadas como "sumiram uma vez" (T3, de 200 dias atrás, nem é consultada)');
flag('vazio', false);
rodada();
ok(count(vendas()) === 6 && (int)db()->query('SELECT COUNT(*) FROM sumidas')->fetchColumn() === 0, 'voltaram na rodada seguinte: anotação apagada, nada sai');
flag('sem_t2');
rodada();
ok(isset(vendas()['T2']), 'reembolso de verdade (T2 some): fica na primeira rodada');
rodada();
ok(!isset(vendas()['T2']) && count(vendas()) === 5, 'continua sumida na segunda rodada: sai do painel');
flag('sem_t2', false);
rodada();
ok(isset(vendas()['T2']), 'se a Hotmart voltar a mostrar a venda, ela volta ao painel');

echo "\n# P0-2: venda sem o detalhe das comissões\n";
$v = vendas();
ok($v['T5']['conciliacao'] === 'pendente' && (float)$v['T5']['taxa'] === 0.0 && (float)$v['T5']['voce'] === 0.0, 'T5 sem comissões: pendente, sem virar taxa');
ok($v['T6']['conciliacao'] === 'pendente' && (float)$v['T6']['voce'] === 0.0, 'T6 com comissão em dólar sem câmbio: pendente, sem somar valor sem converter');
ok($v['T5']['pendente_desde'] !== null && $v['T1']['pendente_desde'] === null, 'guarda desde quando está pendente');
$antes = (int)$v['T5']['pendente_desde'];
db()->exec("UPDATE vendas SET pendente_desde = pendente_desde - 9 * 86400 WHERE transacao='T5'");
rodada();
ok((int)vendas()['T5']['pendente_desde'] === $antes - 9 * 86400, 'a data de quando ficou pendente não muda nas rodadas seguintes');
$u = db()->query("SELECT * FROM usuarios WHERE id=$uid")->fetch();
$d = dados_do_painel($u);
ok(count($d['pendentes']) === 2 && !in_array('T5', array_column($d['vendas'], 't'), true), 'painel: pendentes vêm à parte e ficam fora dos totais');
ok(array_column($d['pendentes'], 'dias', 't')['T5'] === 9, 'painel sabe que T5 espera há 9 dias (mostra o aviso de 7 dias)');
// Quando as comissões chegam, a venda fecha.
$h = [['product' => ['id' => 1, 'name' => 'Curso'], 'producer' => ['ucode' => 'EU'], 'purchase' => ['transaction' => 'X1', 'order_date' => 1, 'price' => ['value' => 100.0, 'currency_code' => 'BRL']]]];
$sem = montar_linhas_hotmart($h, [], 'EU')[0];
$com = montar_linhas_hotmart($h, [['transaction' => 'X1', 'exchange_rate_currency_payout' => 1, 'commissions' => [
    ['commission' => ['value' => 33.333, 'currency_code' => 'BRL'], 'user' => ['ucode' => 'EU', 'name' => 'Eu'], 'source' => 'PRODUCER'],
    ['commission' => ['value' => 33.333, 'currency_code' => 'BRL'], 'user' => ['ucode' => 'S', 'name' => 'Sócia'], 'source' => 'COPRODUCER'],
    ['commission' => ['value' => 23.333, 'currency_code' => 'BRL'], 'user' => ['ucode' => 'A', 'name' => 'Afi'], 'source' => 'AFFILIATE']]]], 'EU')[0];
ok($sem['conciliacao'] === 'pendente' && $sem['taxa'] == 0, 'R$ 100 sem comissão: pendente, taxa 0 (antes viraria R$ 100 de taxa)');
ok($com['conciliacao'] === 'ok' && $com['voce'] == 33.33 && $com['coprod'] == 33.33 && $com['afiliado'] == 23.33 && $com['taxa'] == 10.01, 'com as comissões: você 33,33 + sócia 33,33 + afiliada 23,33 + taxa 10,01');
ok(abs($com['voce'] + $com['coprod'] + $com['afiliado'] + $com['taxa'] - $com['bruto']) < 0.001, 'as partes somam exatamente o bruto (centavo do arredondamento vai para a taxa)');
gravar_linhas($uid, 'hotmart', [array_merge($sem, ['transacao' => 'X1'])]);
gravar_linhas($uid, 'hotmart', [array_merge($com, ['transacao' => 'X1'])]);
$x = db()->query("SELECT conciliacao, pendente_desde, taxa FROM vendas WHERE transacao='X1'")->fetch();
ok($x['conciliacao'] === 'ok' && $x['pendente_desde'] === null && (float)$x['taxa'] === 10.01, 'comissão chegou na rodada seguinte: a venda fecha e entra nos totais');
db()->exec("DELETE FROM vendas WHERE transacao='X1'");

echo "\n# P0-3: quem é a dona da conta\n";
$q = quem_sou_eu($uid);
ok($q !== null && !$q['confirmado'] && count($q['opcoes']) === 3, 'conta nova: pede para confirmar, com 3 nomes');
ok(!str_contains(json_encode($q), 'UCODE'), 'a lista não leva o código interno da Hotmart');
// Simula o caso do parecer: o sistema adivinhou errado (achou que a dona é o Paulo, que vende mais).
db()->exec("UPDATE conexoes SET ucode_dono='UCODE-OUTRO'");
rodada();
$v = vendas();
ok((float)$v['T4']['voce'] === 150.0, 'com o palpite errado, "você" da T4 seria do Paulo (R$ 150): por isso o painel espera a confirmação');
$marcas = array_column(quem_sou_eu($uid)['opcoes'], 'id', 'nome');
try { confirmar_dono($uid, 'nao-existe'); ok(false, 'marca inventada é recusada'); } catch (DomainException $e) { ok(true, 'marca inventada é recusada'); }
ok(confirmar_dono($uid, $marcas['Eu']) === true, 'ela escolhe "Eu": troca a pessoa e manda refazer as contas');
$c = con();
ok($c['ucode_dono'] === 'UCODE-EU' && (int)$c['dono_confirmado'] === 1 && (int)$c['inicial_ok'] === 0 && (int)$c['precisa_sync'] === 1, 'guarda a escolha e pede a busca completa de novo');
rodada();
$v = vendas();
ok((float)$v['T4']['voce'] === 120.0 && (float)$v['T4']['coprod'] === 150.0 && (float)$v['T1']['voce'] === 60.0, 'contas refeitas: T4 você R$ 120 (coprodutora) e Paulo R$ 150; T1 você R$ 60');
ok(quem_sou_eu($uid)['confirmado'] && quem_sou_eu($uid)['atual'] === 'Eu', 'confirmado: o painel abre e o rodapé mostra "Você nas vendas: Eu"');
ok(confirmar_dono($uid, $marcas['Eu']) === false, 'confirmar o mesmo nome de novo não refaz nada');
foreach (glob(__DIR__ . '/tmp/429_*') as $f) unlink($f);
flag('vazio', false);
flag('sem_t2', false);
echo $falhas ? "\nAUDITORIA: $falhas FALHAS\n" : "\nAUDITORIA OK\n";
exit($falhas ? 1 : 0);
