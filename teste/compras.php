<?php
// Teste das compras do VendasView: aviso da Hotmart libera, renova, sobe de plano e tira o acesso.
declare(strict_types=1);
$tmp = __DIR__ . '/tmp';
@mkdir($tmp);
@unlink("$tmp/compras.sqlite");
@unlink("$tmp/compras-emails.jsonl");
putenv('VV_CONFIG=' . "$tmp/config_compras.php");
file_put_contents("$tmp/config_compras.php", '<?php return ' . var_export([
    'db_dsn' => "sqlite:$tmp/compras.sqlite", 'db_user' => null, 'db_pass' => null, 'chave' => '', 'arquivo_chave' => "$tmp/chave.key",
    'usuarios_iniciais' => [['email' => 'dona@exemplo.com', 'nome' => 'Dona']],
    'emails_em_arquivo' => "$tmp/compras-emails.jsonl", 'fuso' => 'America/Sao_Paulo',
    'produto_hotmart' => '9132944', 'hotmart_hottok' => 'segredo-1', 'email_avisos' => 'dona@exemplo.com',
    'planos_por_oferta' => ['ofPlusA' => 'plus'],
], true) . ';');
require __DIR__ . '/../servidor/lib.php';
$falhas = 0;
function ok(bool $c, string $m): void { global $falhas; echo ($c ? 'ok  ' : 'FALHOU  ') . $m . "\n"; if (!$c) $falhas++; }
function aviso(string $ev, string $email, array $extra = [], string $id = ''): string {
    static $n = 0; $n++;
    $d = array_replace_recursive(['product' => ['id' => 9132944], 'buyer' => ['email' => $email, 'name' => 'Ana Exemplo Silva'],
        'purchase' => ['transaction' => 'HP' . $n, 'offer' => ['code' => 'x']], 'subscription' => ['plan' => ['name' => 'Essencial mensal']]], $extra);
    return receber_compra_hotmart(['id' => $id ?: "ev$n", 'event' => $ev, 'data' => $d], 'segredo-1');
}
function u(string $e): array { $s = db()->prepare('SELECT * FROM usuarios WHERE email=?'); $s->execute([$e]); return $s->fetch() ?: []; }
function emails(): array { return array_map('json_decode', array_filter(explode("\n", (string)@file_get_contents(__DIR__ . '/tmp/compras-emails.jsonl')))); }

try { receber_compra_hotmart(['event' => 'PURCHASE_APPROVED', 'data' => []], 'errado'); ok(false, 'hottok errado recusado'); }
catch (DomainException $e) { ok(true, 'hottok errado recusado'); }
try { receber_compra_hotmart(['event' => 'PURCHASE_APPROVED', 'data' => []], '', 'chave-errada'); ok(false, 'chave errada recusada'); }
catch (DomainException $e) { ok(true, 'chave errada recusada'); }
$k = segredo_compras();
ok(strlen($k) === 40 && $k === segredo_compras() && strpos(url_compras(), 'compra.php?k=' . $k) !== false, 'chave do endereço criada uma vez e guardada');
ok(receber_compra_hotmart(['id' => 'pk', 'event' => 'PURCHASE_APPROVED', 'data' => ['product' => ['id' => 9132944], 'buyer' => ['email' => 'pk@ex.com']]], '', $k) === 'novo essencial', 'aviso com a chave do endereço também vale');
@unlink(__DIR__ . '/tmp/compras-emails.jsonl');
ok(aviso('PURCHASE_APPROVED', 'x@y.com', ['product' => ['id' => 111]]) === 'outro produto', 'compra de outro produto não libera nada');
ok(!u('x@y.com'), 'ninguém criado por outro produto');

ok(aviso('PURCHASE_APPROVED', 'Ana@Exemplo.com', [], 'fixo-1') === 'novo essencial', 'compra aprovada cria cliente Essencial');
ok(aviso('PURCHASE_APPROVED', 'ana@exemplo.com', [], 'fixo-1') === 'repetido', 'mesmo aviso repetido conta uma vez só');
$a = u('ana@exemplo.com');
ok($a && $a['plano'] === 'essencial' && $a['situacao'] === 'ativo' && $a['nome'] === 'Ana', 'cliente ativo, e-mail em minúsculas, primeiro nome');
$e = emails();
ok(count($e) === 1 && $e[0]->para === 'ana@exemplo.com' && $e[0]->assunto === 'Seu acesso ao VendasView está liberado'
    && strpos($e[0]->texto, 'vendasview.com/app') !== false && strpos($e[0]->texto, 'contato@vendasview.com') !== false, 'e-mail de acesso enviado com link e suporte');
ok(acesso_ativo($a), 'cliente pode entrar');
pedir_codigo('ana@exemplo.com', '1.1.1.1');
ok(count(emails()) === 2 && strpos(emails()[1]->assunto, 'código') !== false, 'cliente recebe código para entrar');
ok(dias_iniciais((int)$a['id']) === 400, 'Essencial busca ~13 meses');

// conexão fictícia para ver a nova busca ao subir de plano
db()->prepare("INSERT INTO conexoes (usuario_id, plataforma, segredo, webhook_id, criado, inicial_ok, precisa_sync) VALUES (?, 'hotmart', 'x', ?, ?, 1, 0)")
    ->execute([$a['id'], str_repeat('a', 32), time()]);
ok(aviso('PURCHASE_APPROVED', 'ana@exemplo.com', ['purchase' => ['offer' => ['code' => 'ofPlusA']]]) === 'renovado plus', 'oferta Plus (mapa de ofertas) sobe o plano');
$c = db()->query('SELECT inicial_ok, precisa_sync FROM conexoes')->fetch();
ok((int)$c['inicial_ok'] === 0 && (int)$c['precisa_sync'] === 1, 'subir de plano manda buscar o histórico de novo');
ok(dias_iniciais((int)$a['id']) === 1130, 'Plus busca ~3 anos');
ok(count(emails()) === 2, 'renovação não manda e-mail de novo');

// painel: Plus mostra 36 meses, Essencial 12
$ins = db()->prepare("INSERT INTO vendas (usuario_id, plataforma, transacao, pedido_ms, data, produto_id, produto_nome, moeda, bruto, voce, taxa, coprod, afiliado, coprodutores, atualizado) VALUES (?, 'hotmart', ?, 0, ?, '1', 'P', 'BRL', 10, 8, 2, 0, 0, '[]', 0)");
foreach (['v1' => '-2 months', 'v2' => '-20 months', 'v3' => '-50 months'] as $t => $q) { $ins->execute([$a['id'], $t, date('Y-m-d', strtotime($q))]); }
$p = dados_do_painel(u('ana@exemplo.com'));
ok(count($p['vendas']) === 2 && $p['meta']['plano'] === 'Plus' && $p['meta']['historico'] === 'últimos 3 anos', 'Plus vê 3 anos (2 de 3 vendas)');
db()->prepare("UPDATE usuarios SET plano='essencial' WHERE id=?")->execute([$a['id']]);
$p = dados_do_painel(u('ana@exemplo.com'));
ok(count($p['vendas']) === 1 && $p['meta']['historico'] === 'últimos 12 meses' && $p['meta']['upgrade'] !== '', 'Essencial vê 12 meses e o convite para mais histórico');
db()->prepare("UPDATE usuarios SET plano='premium' WHERE id=?")->execute([$a['id']]);
ok(count(dados_do_painel(u('ana@exemplo.com'))['vendas']) === 3 && dados_do_painel(u('ana@exemplo.com'))['meta']['upgrade'] === '', 'Premium vê tudo, sem convite');

// cancelamento de assinatura: vale até a próxima cobrança
db()->prepare('INSERT INTO sessoes (hash, usuario_id, expira) VALUES (?,?,?)')->execute([hash('sha256', str_repeat('b', 64)), $a['id'], time() + 999]);
$prox = (time() + 10 * 86400) * 1000;
ok(strpos(aviso('SUBSCRIPTION_CANCELLATION', 'ana@exemplo.com', ['date_next_charge' => $prox]), 'cancelado até') === 0, 'cancelar assinatura marca fim do acesso');
ok(acesso_ativo(u('ana@exemplo.com')) && usuario_da_sessao(str_repeat('b', 64)), 'continua entrando até o fim do período pago');
db()->prepare('UPDATE usuarios SET acesso_ate=? WHERE email=?')->execute([time() - 1, 'ana@exemplo.com']);
ok(!acesso_ativo(u('ana@exemplo.com')) && !usuario_da_sessao(str_repeat('b', 64)), 'depois do período, a sessão para de valer');
$antes = count(emails());
pedir_codigo('ana@exemplo.com', '1.1.1.2');
$ult = emails()[count(emails()) - 1];
ok(count(emails()) === $antes + 1 && strpos($ult->assunto, 'não está ativo') !== false && strpos($ult->texto, 'código') === false, 'sem acesso: não manda código, explica por e-mail');
ok(aviso('PURCHASE_APPROVED', 'ana@exemplo.com', ['subscription' => ['plan' => ['name' => 'Premium anual']]]) === 'reativado premium', 'assinar de novo reativa');
ok(count(emails()) === $antes + 2, 'quem volta recebe o e-mail de acesso de novo');

// reembolso tira na hora
db()->prepare('INSERT INTO sessoes (hash, usuario_id, expira) VALUES (?,?,?)')->execute([hash('sha256', str_repeat('c', 64)), $a['id'], time() + 999]);
ok(aviso('PURCHASE_REFUNDED', 'ana@exemplo.com') === 'acesso retirado', 'reembolso tira o acesso');
ok(!usuario_da_sessao(str_repeat('c', 64)) && !acesso_ativo(u('ana@exemplo.com')), 'reembolso derruba a sessão na hora');
ok(aviso('PURCHASE_CHARGEBACK', 'nunca@comprou.com') === 'sem cliente', 'chargeback de quem não existe não quebra');

// dona nunca perde acesso
ok(aviso('PURCHASE_REFUNDED', 'dona@exemplo.com') === 'dona', 'aviso não mexe na conta da dona');
ok(acesso_ativo(u('dona@exemplo.com')) && u('dona@exemplo.com')['plano'] === 'dona', 'dona segue com acesso sem limite');
ok(count(dados_do_painel(u('dona@exemplo.com'))['vendas']) === 0 && dados_do_painel(u('dona@exemplo.com'))['meta']['plano'] === '', 'dona: painel sem plano nem limite');

// fundadores
for ($i = 1; $i <= 90; $i++) { aviso('PURCHASE_APPROVED', "f$i@ex.com", ['subscription' => ['plan' => ['name' => 'Fundador Essencial anual']]]); }
ok(fundadores_vendidos() === 90, '90 fundadores contados');
$av = array_values(array_filter(emails(), fn($x) => $x->para === 'dona@exemplo.com' && strpos($x->assunto, 'Fundador') !== false));
ok(count($av) === 1 && strpos($av[0]->assunto, '90 de 100') !== false, 'aviso para a dona aos 90 fundadores');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTESTES DE COMPRA PASSARAM\n";
exit($falhas ? 1 : 0);
