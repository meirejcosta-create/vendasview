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
    && strpos($e[0]->texto, 'vendasview.com/app') !== false && strpos($e[0]->texto, 'suporte@vendasview.com') !== false, 'e-mail de acesso enviado com link e suporte');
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

// troca de plano: cada assinatura em separado (código do assinante da Hotmart)
$sub = fn($code, $plano) => ['subscription' => ['subscriber' => ['code' => $code], 'plan' => ['name' => $plano]]];
ok(aviso('PURCHASE_APPROVED', 'bia@exemplo.com', $sub('SUB-ESS', 'Essencial mensal')) === 'novo essencial', 'Bia assina o Essencial');
ok(aviso('PURCHASE_APPROVED', 'bia@exemplo.com', $sub('SUB-PLUS', 'Plus mensal')) === 'renovado plus', 'Bia assina o Plus (outra assinatura) e sobe de plano');
$prox = (time() + 15 * 86400) * 1000;
$r = receber_compra_hotmart(['id' => 'canc-ess', 'event' => 'SUBSCRIPTION_CANCELLATION', 'data' => ['product' => ['id' => 9132944],
    'subscriber' => ['code' => 'SUB-ESS', 'email' => 'bia@exemplo.com'], 'date_next_charge' => $prox]], 'segredo-1');
ok(strpos($r, 'outra assinatura segue ativa (plus)') === 0, 'cancelar o Essencial antigo não derruba o Plus: ' . $r);
$b = u('bia@exemplo.com');
ok(acesso_ativo($b) && $b['plano'] === 'plus' && $b['acesso_ate'] === null, 'Bia segue ativa no Plus, sem prazo');
db()->prepare('INSERT INTO sessoes (hash, usuario_id, expira) VALUES (?,?,?)')->execute([hash('sha256', str_repeat('d', 64)), $b['id'], time() + 999]);
ok(aviso('PURCHASE_REFUNDED', 'bia@exemplo.com', $sub('SUB-ESS', 'Essencial mensal')) === 'outra assinatura segue ativa (plus)', 'reembolso do Essencial antigo também não derruba o Plus');
ok((bool)usuario_da_sessao(str_repeat('d', 64)), 'sessão da Bia continua valendo');
ok(aviso('PURCHASE_REFUNDED', 'bia@exemplo.com', $sub('SUB-PLUS', 'Plus mensal')) === 'acesso retirado', 'reembolso do Plus (a que restava) tira o acesso');
ok(!usuario_da_sessao(str_repeat('d', 64)) && !acesso_ativo(u('bia@exemplo.com')), 'sem nenhuma assinatura, a sessão cai');
ok(aviso('PURCHASE_REFUNDED', 'bia@exemplo.com', $sub('SUB-XYZ', 'Plus mensal')) === 'assinatura desconhecida', 'reembolso de assinatura que não conhecemos não mexe em nada');

// descer de plano: Premium cancelado vale até o fim do período, depois fica o Essencial
ok(aviso('PURCHASE_APPROVED', 'caio@exemplo.com', $sub('SUB-PREM', 'Premium anual')) === 'novo premium', 'Caio assina o Premium');
ok(aviso('PURCHASE_APPROVED', 'caio@exemplo.com', $sub('SUB-ESS2', 'Essencial mensal')) === 'renovado premium', 'Caio assina o Essencial e segue Premium enquanto o Premium vale');
receber_compra_hotmart(['id' => 'canc-prem', 'event' => 'SUBSCRIPTION_CANCELLATION', 'data' => ['product' => ['id' => 9132944],
    'subscriber' => ['code' => 'SUB-PREM', 'email' => 'caio@exemplo.com'], 'date_next_charge' => (time() + 5 * 86400) * 1000]], 'segredo-1');
ok(u('caio@exemplo.com')['plano'] === 'premium', 'Premium cancelado vale até a próxima cobrança');
ok(recalcular_vencidas(time() + 6 * 86400) === 1 && u('caio@exemplo.com')['plano'] === 'essencial' && acesso_ativo(u('caio@exemplo.com')), 'depois do período, fica o Essencial e o acesso segue');

// cliente de antes das assinaturas separadas: a primeira assinatura de verdade assume a linha antiga
ok(aviso('PURCHASE_APPROVED', 'dani@exemplo.com') === 'novo essencial', 'Dani comprou antes (sem código de assinante)');
ok(aviso('PURCHASE_REFUNDED', 'dani@exemplo.com', $sub('SUB-DANI', 'Essencial mensal')) === 'acesso retirado', 'reembolso com o código de verdade tira o acesso da compra antiga');

// teste grátis / pagamento recusado: atraso dá 3 dias de tolerância, vencida corta, nova aprovação devolve
ok(aviso('PURCHASE_APPROVED', 'eva@exemplo.com', $sub('SUB-EVA', 'Essencial mensal')) === 'novo essencial', 'Eva entra no teste grátis');
ok(strpos(aviso('PURCHASE_DELAYED', 'eva@exemplo.com', $sub('SUB-EVA', 'Essencial mensal')), 'atrasada, acesso até') === 0 && acesso_ativo(u('eva@exemplo.com')), 'cobrança recusada: acesso segue na tolerância');
$ateEva = (int)u('eva@exemplo.com')['acesso_ate'];
ok($ateEva > time() + 2 * 86400 && $ateEva <= time() + 3 * 86400, 'tolerância de 3 dias');
aviso('PURCHASE_DELAYED', 'eva@exemplo.com', $sub('SUB-EVA', 'Essencial mensal'));
ok((int)u('eva@exemplo.com')['acesso_ate'] <= $ateEva, 'nova recusa não estica a tolerância');
ok(recalcular_vencidas(time() + 4 * 86400) >= 1, 'cron passa pela atrasada vencida');
ok(u('eva@exemplo.com')['situacao'] === 'cancelado', 'sem pagar, o acesso acaba no fim da tolerância');
ok(aviso('PURCHASE_APPROVED', 'eva@exemplo.com', $sub('SUB-EVA', 'Essencial mensal')) === 'renovado essencial' && u('eva@exemplo.com')['acesso_ate'] === null, 'pagou depois: acesso volta sem prazo');
ok(aviso('PURCHASE_EXPIRED', 'eva@exemplo.com', $sub('SUB-EVA', 'Essencial mensal')) === 'vencida, acesso retirado' && !acesso_ativo(u('eva@exemplo.com')), 'assinatura vencida tira o acesso na hora');
ok(aviso('PURCHASE_APPROVED', 'eva@exemplo.com', $sub('SUB-EVA', 'Essencial mensal')) === 'reativado essencial' && acesso_ativo(u('eva@exemplo.com')), 'nova aprovação devolve o acesso');
ok(aviso('PURCHASE_DELAYED', 'ninguem@exemplo.com', $sub('SUB-X', 'Essencial mensal')) === 'sem cliente', 'atraso de quem não é cliente não cria nada');
// cancelou no teste: vale até o fim do teste; recusa depois não estica
aviso('PURCHASE_APPROVED', 'fred@exemplo.com', $sub('SUB-FRED', 'Essencial mensal'));
receber_compra_hotmart(['id' => 'canc-fred', 'event' => 'SUBSCRIPTION_CANCELLATION', 'data' => ['product' => ['id' => 9132944],
    'subscriber' => ['code' => 'SUB-FRED', 'email' => 'fred@exemplo.com'], 'date_next_charge' => (time() + 86400) * 1000]], 'segredo-1');
$ateFred = (int)u('fred@exemplo.com')['acesso_ate'];
aviso('PURCHASE_DELAYED', 'fred@exemplo.com', $sub('SUB-FRED', 'Essencial mensal'));
ok((int)u('fred@exemplo.com')['acesso_ate'] === $ateFred, 'cancelou no teste: acesso vai só até o fim do teste');

// troca da chave de criptografia (credencial que não abre = nada muda)
$ruim = false; try { trocar_chave(); } catch (RuntimeException $e) { $ruim = true; }
ok($ruim && db()->query("SELECT COUNT(*) FROM conexoes WHERE segredo='x'")->fetchColumn() == 1, 'troca de chave recusada se alguma credencial não abre');
db()->exec("DELETE FROM conexoes WHERE segredo='x'");
db()->prepare("INSERT INTO conexoes (usuario_id, plataforma, segredo, webhook_id, criado) VALUES (?, 'kiwify', ?, ?, ?)")
    ->execute([u('bia@exemplo.com')['id'], cifrar(['client_id' => 'kid-x', 'client_secret' => 'ksec-x']), str_repeat('b', 32), time()]);
$antes = file_get_contents(arquivo_chave());
$n = trocar_chave();
$todas = array_map(fn($c) => decifrar($c['segredo']), db()->query("SELECT segredo FROM conexoes")->fetchAll());
ok($n === 1 && $todas[0]['client_secret'] === 'ksec-x' && file_get_contents(arquivo_chave()) !== $antes, 'troca de chave: credenciais abrem com a chave nova');
ok(count(glob(arquivo_chave() . '.antiga-*')) >= 1, 'troca de chave: a antiga fica guardada ao lado');
foreach (glob(arquivo_chave() . '.antiga-*') as $f) { unlink($f); }

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTESTES DE COMPRA PASSARAM\n";
exit($falhas ? 1 : 0);
