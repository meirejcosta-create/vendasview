<?php
// VendasView: biblioteca do servidor (fica FORA do public_html).
declare(strict_types=1);

const VV_VERSAO_BANCO = 6;

function cfg(?string $k = null)
{
    static $c = null;
    if ($c === null) {
        $arq = getenv('VV_CONFIG') ?: __DIR__ . '/config.php';
        if (!is_file($arq)) {
            throw new RuntimeException('config.php não encontrado');
        }
        $c = require $arq;
        date_default_timezone_set($c['fuso'] ?? 'America/Sao_Paulo');
    }
    return $k === null ? $c : ($c[$k] ?? null);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $pdo = new PDO(cfg('db_dsn'), cfg('db_user'), cfg('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    migrar($pdo);
    return $pdo;
}

function e_sqlite(): bool
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function migrar(PDO $pdo): void
{
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $pdo->exec('CREATE TABLE IF NOT EXISTS vv_meta (chave VARCHAR(40) PRIMARY KEY, valor TEXT)');
    $v = (int)($pdo->query("SELECT valor FROM vv_meta WHERE chave='versao'")->fetchColumn() ?: 0);
    if ($v < 1) {
        $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $blob = $sqlite ? 'BLOB' : 'MEDIUMBLOB';
        $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
            id $id, email VARCHAR(190) NOT NULL UNIQUE, nome VARCHAR(190) NOT NULL DEFAULT '',
            empresas TEXT, criado INT NOT NULL)$fim");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sessoes (
            hash CHAR(64) PRIMARY KEY, usuario_id INT NOT NULL, expira INT NOT NULL)$fim");
        $pdo->exec("CREATE TABLE IF NOT EXISTS codigos (
            id $id, usuario_id INT NOT NULL, hash CHAR(64) NOT NULL, expira INT NOT NULL,
            tentativas INT NOT NULL DEFAULT 0, criado INT NOT NULL)$fim");
        $pdo->exec("CREATE TABLE IF NOT EXISTS limites (
            id $id, chave VARCHAR(190) NOT NULL, criado INT NOT NULL)$fim");
        $pdo->exec("CREATE TABLE IF NOT EXISTS conexoes (
            id $id, usuario_id INT NOT NULL, plataforma VARCHAR(20) NOT NULL, segredo $blob NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'nova', erro TEXT, ucode_dono VARCHAR(80),
            ultima_sync INT, precisa_sync INT NOT NULL DEFAULT 1, inicial_ok INT NOT NULL DEFAULT 0,
            webhook_id CHAR(32) NOT NULL UNIQUE, criado INT NOT NULL,
            UNIQUE (usuario_id, plataforma))$fim");
        $pdo->exec("CREATE TABLE IF NOT EXISTS vendas (
            usuario_id INT NOT NULL, plataforma VARCHAR(20) NOT NULL, transacao VARCHAR(64) NOT NULL,
            pedido_ms BIGINT NOT NULL, data CHAR(10) NOT NULL, produto_id VARCHAR(40) NOT NULL,
            produto_nome VARCHAR(255) NOT NULL DEFAULT '', oferta VARCHAR(40) NOT NULL DEFAULT '',
            moeda CHAR(3) NOT NULL, bruto DECIMAL(14,2) NOT NULL, voce DECIMAL(14,2) NOT NULL,
            taxa DECIMAL(14,2) NOT NULL, coprod DECIMAL(14,2) NOT NULL, afiliado DECIMAL(14,2) NOT NULL,
            afiliado_nome VARCHAR(190) NOT NULL DEFAULT '', coprodutores TEXT,
            produtor_ucode VARCHAR(80) NOT NULL DEFAULT '', produtor_nome VARCHAR(190) NOT NULL DEFAULT '',
            atualizado INT NOT NULL,
            PRIMARY KEY (usuario_id, plataforma, transacao))$fim");
        $pdo->exec('CREATE INDEX ' . ($sqlite ? 'IF NOT EXISTS ' : '') . 'vendas_data ON vendas (usuario_id, data)');
        $pdo->exec('CREATE INDEX ' . ($sqlite ? 'IF NOT EXISTS ' : '') . 'limites_chave ON limites (chave, criado)');
        gravar_meta($pdo, 'versao', '1');
    }
    if ($v < 2) {
        // Nomes dos coprodutores da Eduzz, que só chegam pelo aviso de comissão processada.
        $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS eduzz_comissoes (
            usuario_id INT NOT NULL, fatura VARCHAR(64) NOT NULL, dados TEXT NOT NULL, criado INT NOT NULL,
            PRIMARY KEY (usuario_id, fatura))$fim");
        gravar_meta($pdo, 'versao', '2');
    }
    if ($v < 3) {
        // Clientes que compram pela Hotmart: plano, situação e até quando vale o acesso.
        // Quem já existia (lista fechada da etapa 1) vira 'dona': acesso sem limite.
        $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN plano VARCHAR(20) NOT NULL DEFAULT 'dona'");
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN situacao VARCHAR(20) NOT NULL DEFAULT 'ativo'");
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN acesso_ate INT NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS compras (
            id $id, evento_id VARCHAR(80) NOT NULL UNIQUE, evento VARCHAR(40) NOT NULL, email VARCHAR(190) NOT NULL,
            transacao VARCHAR(64) NOT NULL DEFAULT '', plano VARCHAR(20) NOT NULL DEFAULT '', criado INT NOT NULL)$fim");
        gravar_meta($pdo, 'versao', '3');
    }
    if ($v < 4) {
        // Sequência de e-mails de quem deixou o e-mail na calculadora do site.
        $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS sequencia (
            email VARCHAR(190) PRIMARY KEY, inicio INT NOT NULL, passo INT NOT NULL DEFAULT 0,
            ultimo_envio INT NULL, saiu VARCHAR(20) NULL, saiu_em INT NULL)$fim");
        gravar_meta($pdo, 'versao', '4');
    }
    if ($v < 5) {
        // Cada assinatura do VendasView em separado: cancelar ou reembolsar uma não derruba a outra.
        // Quem já era cliente ganha uma linha "u:<e-mail>", adotada pela primeira assinatura de verdade que chegar.
        $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS assinaturas (
            codigo VARCHAR(120) PRIMARY KEY, usuario_id INT NOT NULL, plano VARCHAR(20) NOT NULL,
            situacao VARCHAR(20) NOT NULL, acesso_ate INT NULL, transacao VARCHAR(64) NOT NULL DEFAULT '', atualizado INT NOT NULL)$fim");
        $pdo->exec('CREATE INDEX ' . ($sqlite ? 'IF NOT EXISTS ' : '') . 'assinaturas_usuario ON assinaturas (usuario_id)');
        foreach ($pdo->query("SELECT id, email, plano, situacao, acesso_ate FROM usuarios WHERE plano <> 'dona'")->fetchAll() as $u) {
            $pdo->prepare('INSERT INTO assinaturas (codigo, usuario_id, plano, situacao, acesso_ate, atualizado) VALUES (?,?,?,?,?,?)')
                ->execute(['u:' . $u['email'], $u['id'], $u['plano'], $u['situacao'], $u['acesso_ate'], time()]);
        }
        gravar_meta($pdo, 'versao', '5');
    }
    if ($v < 6) {
        // Auditoria de 03/12: (1) venda que some da plataforma só sai do painel se continuar sumida na rodada seguinte;
        // (2) venda sem o detalhe das comissões fica "pendente" e fora dos totais; (3) a cliente confirma quem é ela nas vendas.
        $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS sumidas (
            usuario_id INT NOT NULL, plataforma VARCHAR(20) NOT NULL, transacao VARCHAR(64) NOT NULL, desde INT NOT NULL,
            PRIMARY KEY (usuario_id, plataforma, transacao))$fim");
        $pdo->exec("ALTER TABLE vendas ADD COLUMN conciliacao VARCHAR(12) NOT NULL DEFAULT 'ok'");
        $pdo->exec('ALTER TABLE vendas ADD COLUMN pendente_desde INT NULL');
        $pdo->exec('ALTER TABLE conexoes ADD COLUMN dono_confirmado INT NOT NULL DEFAULT 0');
        $pdo->exec("CREATE TABLE IF NOT EXISTS participantes (
            conexao_id INT NOT NULL, ucode VARCHAR(80) NOT NULL, nome VARCHAR(190) NOT NULL DEFAULT '', vendas INT NOT NULL DEFAULT 0,
            PRIMARY KEY (conexao_id, ucode))$fim");
        // Conexões que já existiam foram conferidas à mão pela dona; as novas passam a pedir confirmação.
        $pdo->exec("UPDATE conexoes SET dono_confirmado=1 WHERE ucode_dono IS NOT NULL AND ucode_dono <> ''");
        gravar_meta($pdo, 'versao', '6');
    }
    if ($v < 7) {
        // A dona passa a ver todo o histórico (cerca de 6 anos): as conexões dela buscam tudo de novo uma vez.
        $pdo->exec("UPDATE conexoes SET inicial_ok=0, precisa_sync=1 WHERE usuario_id IN (SELECT id FROM usuarios WHERE plano='dona')");
        gravar_meta($pdo, 'versao', '7');
    }
    if ($v < 8) {
        // Juros do parcelamento separados da taxa, e "Club" da Hotmart contado como taxa: todas as conexões buscam de novo.
        $pdo->exec('ALTER TABLE vendas ADD COLUMN juros DECIMAL(14,2) NOT NULL DEFAULT 0');
        $pdo->exec('UPDATE conexoes SET inicial_ok=0, precisa_sync=1');
        gravar_meta($pdo, 'versao', '8');
    }
    if ($v < 9) {
        // A busca completa da versão 8 foi atropelada por uma rodada que já estava em andamento: busca tudo de novo.
        $pdo->exec('UPDATE conexoes SET inicial_ok=0, precisa_sync=1');
        gravar_meta($pdo, 'versao', '9');
    }
    if ($v < 10) {
        // Câmbio de cada venda em outra moeda (reais por unidade), para o total geral em reais: busca tudo de novo.
        $pdo->exec('ALTER TABLE vendas ADD COLUMN cambio DECIMAL(16,8) NULL');
        $pdo->exec('UPDATE conexoes SET inicial_ok=0, precisa_sync=1');
        gravar_meta($pdo, 'versao', '10');
    }
    // Usuários da lista fechada (etapa 1)
    foreach ((array)(cfg('usuarios_iniciais') ?? []) as $u) {
        $email = strtolower(trim($u['email'] ?? ''));
        if ($email === '') {
            continue;
        }
        $s = $pdo->prepare('SELECT id FROM usuarios WHERE email=?');
        $s->execute([$email]);
        if (!$s->fetchColumn()) {
            $pdo->prepare('INSERT INTO usuarios (email, nome, empresas, criado) VALUES (?,?,?,?)')
                ->execute([$email, (string)($u['nome'] ?? ''), json_encode($u['empresas'] ?? []), time()]);
        }
    }
}

function gravar_meta(PDO $pdo, string $k, string $v): void
{
    $pdo->prepare('DELETE FROM vv_meta WHERE chave=?')->execute([$k]);
    $pdo->prepare('INSERT INTO vv_meta (chave, valor) VALUES (?,?)')->execute([$k, $v]);
}

/* ---------- criptografia das credenciais ---------- */

/** Arquivo da chave de criptografia (config 'arquivo_chave' ou chave.key ao lado deste código). */
function arquivo_chave(): string
{
    return (string)(cfg('arquivo_chave') ?: __DIR__ . '/chave.key');
}

/**
 * Chave de 32 bytes, em base64, nesta ordem: variável de ambiente VV_CHAVE (servidor próprio), 'chave' no config,
 * arquivo da chave (criado na primeira vez). $trocar = nova chave depois de trocar_chave().
 */
function chave(?string $trocar = null): string
{
    static $k = null;
    if ($trocar !== null) {
        $k = $trocar;
    }
    if ($k !== null) {
        return $k;
    }
    $txt = (string)(getenv('VV_CHAVE') ?: cfg('chave'));
    if ($txt === '') {
        // Sem chave no config: usa (ou cria na primeira vez) o arquivo chave.key ao lado deste código.
        $arq = arquivo_chave();
        if (!is_file($arq)) {
            file_put_contents($arq, base64_encode(random_bytes(32)), LOCK_EX);
            @chmod($arq, 0600);
        }
        $txt = trim((string)file_get_contents($arq));
    }
    $k = base64_decode($txt, true);
    if ($k === false || strlen($k) !== 32) {
        throw new RuntimeException('chave inválida no config.php');
    }
    return $k;
}

function cifrar(array $dados): string
{
    // AES-256-GCM (OpenSSL), funciona no PHP 7.4 da hospedagem. Formato: "v1" + iv(12) + tag(16) + texto
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt((string)json_encode($dados), 'aes-256-gcm', chave(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($c === false) {
        throw new RuntimeException('não foi possível criptografar');
    }
    return 'v1' . $iv . $tag . $c;
}

function decifrar(string $blob): array
{
    if (substr($blob, 0, 2) !== 'v1') {
        throw new RuntimeException('formato de credencial desconhecido');
    }
    $iv = substr($blob, 2, 12);
    $tag = substr($blob, 14, 16);
    $p = openssl_decrypt(substr($blob, 30), 'aes-256-gcm', chave(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($p === false) {
        throw new RuntimeException('não foi possível abrir a credencial');
    }
    return json_decode($p, true);
}

/**
 * Troca a chave de criptografia: abre todas as credenciais com a chave atual, cria uma chave nova,
 * guarda a antiga ao lado (para voltar se algo der errado) e cifra tudo de novo. Só funciona com a chave em arquivo.
 * Devolve quantas conexões foram cifradas de novo.
 */
function trocar_chave(): int
{
    if (getenv('VV_CHAVE') || (string)cfg('chave') !== '') {
        throw new RuntimeException('A chave não está em arquivo; troque-a onde ela estiver guardada.');
    }
    $pdo = db();
    $abertas = [];
    foreach ($pdo->query('SELECT id, segredo FROM conexoes')->fetchAll() as $c) {
        $abertas[(int)$c['id']] = decifrar((string)$c['segredo']); // falha aqui = nada muda
    }
    $arq = arquivo_chave();
    $velha = (string)file_get_contents($arq);
    $nova = random_bytes(32);
    $copia = $arq . '.antiga-' . date('Ymd-His');
    if (file_put_contents($copia, $velha, LOCK_EX) === false) {
        throw new RuntimeException('Não consegui guardar a cópia da chave antiga.');
    }
    @chmod($copia, 0600);
    $pdo->beginTransaction();
    try {
        chave($nova);
        $up = $pdo->prepare('UPDATE conexoes SET segredo=? WHERE id=?');
        foreach ($abertas as $id => $dados) {
            $up->execute([cifrar($dados), $id]);
        }
        if (file_put_contents($arq . '.nova', base64_encode($nova), LOCK_EX) === false || !rename($arq . '.nova', $arq)) {
            throw new RuntimeException('Não consegui gravar a chave nova.');
        }
        @chmod($arq, 0600);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        chave(base64_decode(trim($velha), true) ?: null);
        throw $e;
    }
    return count($abertas);
}

/* ---------- limites de tentativas ---------- */

function limite(string $chave, int $max, int $janela): bool
{
    $agora = time();
    db()->prepare('DELETE FROM limites WHERE criado < ?')->execute([$agora - 86400]);
    $s = db()->prepare('SELECT COUNT(*) FROM limites WHERE chave=? AND criado > ?');
    $s->execute([$chave, $agora - $janela]);
    if ((int)$s->fetchColumn() >= $max) {
        return false;
    }
    db()->prepare('INSERT INTO limites (chave, criado) VALUES (?,?)')->execute([$chave, $agora]);
    return true;
}

/* ---------- login por código no e-mail ---------- */

const VV_COOKIE = 'vv_sessao';
const VV_SESSAO_DIAS = 30;

function pedir_codigo(string $email, string $ip): void
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    if (!limite('ip:' . $ip, 20, 3600) || !limite('email:' . $email, 5, 3600)) {
        throw new DomainException('Muitos pedidos de código. Espere alguns minutos e tente de novo.');
    }
    $s = db()->prepare('SELECT * FROM usuarios WHERE email=?');
    $s->execute([$email]);
    $u = $s->fetch();
    if (!$u) {
        return; // não revela se o e-mail existe
    }
    if (!acesso_ativo($u)) {
        if (limite('fim:' . $email, 1, 86400)) {
            enviar_email($email, 'Seu acesso ao VendasView não está ativo',
                "Olá!\n\nRecebemos um pedido para entrar no VendasView com este e-mail, mas a assinatura dele não está ativa agora.\n\n" .
                "Para voltar a ver o seu painel, assine de novo em https://vendasview.com. Suas conexões continuam guardadas.\n\n" .
                'Ficou com alguma dúvida? Veja a página de ajuda em https://vendasview.com/ajuda ou escreva para ' . suporte() . " que a gente ajuda.\n\nEquipe VendasView");
        }
        return;
    }
    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare('DELETE FROM codigos WHERE usuario_id=?')->execute([$u['id']]);
    db()->prepare('INSERT INTO codigos (usuario_id, hash, expira, criado) VALUES (?,?,?,?)')
        ->execute([$u['id'], hash('sha256', $codigo), time() + 600, time()]);
    enviar_email(
        $email,
        "Seu código do VendasView: $codigo",
        "Olá" . ($u['nome'] ? ', ' . $u['nome'] : '') . "!\n\n" .
        "Seu código para entrar no VendasView é: $codigo\n\n" .
        "Ele vale por 10 minutos. Se não foi você que pediu, é só ignorar este e-mail.\n\nVendasView"
    );
}

/**
 * $op (opcional): 'nome' = nome do remetente, 'de' = endereço do remetente (envio pelo mail()),
 * 'cabecalhos' = linhas extras (ex.: List-Unsubscribe).
 */
function enviar_email(string $para, string $assunto, string $texto, array $op = []): void
{
    if ($arq = cfg('emails_em_arquivo')) { // usado só nos testes
        file_put_contents($arq, json_encode(['para' => $para, 'assunto' => $assunto, 'texto' => $texto, 'op' => $op], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        return;
    }
    if ($tok = cfg('mail_api_token')) { // Hostinger Mail API (entrega confiável, com SPF/DKIM do domínio)
        $base = cfg('mail_api_base') ?: 'https://api.mail.hostinger.com';
        [$code] = http_json('POST', $base . '/api/v1/mailboxes/' . rawurlencode((string)cfg('mail_api_caixa')) . '/send', [
            'Authorization: Bearer ' . $tok, 'Content-Type: application/json',
        ], json_encode(['to' => [$para], 'displayName' => (string)($op['nome'] ?? 'VendasView'), 'subject' => $assunto, 'text' => $texto], JSON_UNESCAPED_UNICODE));
        if ($code !== 204 && $code !== 200 && $code !== 202) {
            throw new RuntimeException('Mail API respondeu ' . $code);
        }
        return;
    }
    $de = (string)cfg('email_de');
    $extra = '';
    if (!empty($op['de'])) {
        $end = (string)$op['de'];
        $de = (!empty($op['nome']) ? '=?UTF-8?B?' . base64_encode((string)$op['nome']) . '?= ' : '') . "<$end>";
        $extra = "-f$end";
    }
    $cab = "From: $de\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\nMIME-Version: 1.0";
    foreach ((array)($op['cabecalhos'] ?? []) as $l) {
        $cab .= "\r\n" . preg_replace('/[\r\n]+/', ' ', (string)$l);
    }
    $assunto = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
    if (!($extra !== '' ? mail($para, $assunto, $texto, $cab, $extra) : mail($para, $assunto, $texto, $cab))) {
        throw new RuntimeException('Não consegui enviar o e-mail agora.');
    }
}

function entrar(string $email, string $codigo): array
{
    $email = strtolower(trim($email));
    $codigo = preg_replace('/\D/', '', $codigo);
    $s = db()->prepare('SELECT c.id, c.hash, c.expira, c.tentativas, u.id AS uid
        FROM codigos c JOIN usuarios u ON u.id=c.usuario_id WHERE u.email=?');
    $s->execute([$email]);
    $c = $s->fetch();
    if (!$c || $c['expira'] < time() || $c['tentativas'] >= 5) {
        throw new DomainException('Código vencido. Peça um novo.');
    }
    if (!hash_equals($c['hash'], hash('sha256', $codigo))) {
        db()->prepare('UPDATE codigos SET tentativas=tentativas+1 WHERE id=?')->execute([$c['id']]);
        throw new DomainException('Código errado. Confira no e-mail e tente de novo.');
    }
    db()->prepare('DELETE FROM codigos WHERE id=?')->execute([$c['id']]);
    $token = bin2hex(random_bytes(32));
    $exp = time() + VV_SESSAO_DIAS * 86400;
    db()->prepare('DELETE FROM sessoes WHERE expira < ?')->execute([time()]);
    db()->prepare('INSERT INTO sessoes (hash, usuario_id, expira) VALUES (?,?,?)')
        ->execute([hash('sha256', $token), $c['uid'], $exp]);
    return [$token, $exp];
}

function usuario_da_sessao(?string $token): ?array
{
    if (!$token || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $s = db()->prepare('SELECT u.* FROM sessoes s JOIN usuarios u ON u.id=s.usuario_id WHERE s.hash=? AND s.expira > ?');
    $s->execute([hash('sha256', $token), time()]);
    $u = $s->fetch();
    return $u && acesso_ativo($u) ? $u : null;
}

function sair(?string $token): void
{
    if ($token) {
        db()->prepare('DELETE FROM sessoes WHERE hash=?')->execute([hash('sha256', $token)]);
    }
}

/* ---------- conexões com plataformas ---------- */

function conexoes_do_usuario(int $uid): array
{
    $s = db()->prepare('SELECT id, plataforma, status, erro, ultima_sync, precisa_sync, inicial_ok, webhook_id FROM conexoes WHERE usuario_id=? ORDER BY id');
    $s->execute([$uid]);
    return $s->fetchAll();
}

/** Acha o código Basic no que a pessoa colou: só o código, "Basic xxx" ou o bloco inteiro da Hotmart. */
function hotmart_basic_colado(string $txt): string
{
    $txt = trim($txt);
    if (preg_match('/Basic\s+([A-Za-z0-9+\/=]{20,})/i', $txt, $m)) {
        return $m[1];
    }
    if (preg_match_all('/[A-Za-z0-9+\/]{20,}={0,2}/', $txt, $m)) {
        foreach ($m[0] as $cand) { // o Basic é o único que vira "id:secret" ao decodificar
            $d = base64_decode($cand, true);
            if ($d !== false && preg_match('/^[\x20-\x7e]+:[\x20-\x7e]+$/', $d)) {
                return $cand;
            }
        }
    }
    return preg_replace('/\s+/', '', $txt);
}

function salvar_conexao_hotmart(int $uid, string $clientId, string $clientSecret, string $basic): void
{
    $clientId = trim($clientId);
    $clientSecret = trim($clientSecret);
    $basic = hotmart_basic_colado($basic);
    // O Basic já carrega o Client ID e o Client Secret (base64 de "id:secret"). Basta colar só ele.
    $par = base64_decode($basic, true);
    if (($clientId === '' || $clientSecret === '') && $par !== false && substr_count($par, ':') >= 1) {
        [$id, $sec] = explode(':', $par, 2);
        $clientId = $clientId !== '' ? $clientId : trim($id);
        $clientSecret = $clientSecret !== '' ? $clientSecret : trim($sec);
    }
    if ($clientId === '' || $clientSecret === '' || $basic === '') {
        throw new DomainException('Preencha os três campos com as credenciais da Hotmart.');
    }
    $cred = ['client_id' => $clientId, 'client_secret' => $clientSecret, 'basic' => $basic];
    hotmart_token($cred, true); // testa antes de salvar
    gravar_conexao($uid, 'hotmart', cifrar($cred));
}

function salvar_conexao_kiwify(int $uid, string $clientId, string $clientSecret, string $accountId): void
{
    $clientId = trim($clientId);
    $clientSecret = trim($clientSecret);
    $accountId = trim($accountId);
    if ($clientId === '' || $clientSecret === '' || $accountId === '') {
        throw new DomainException('Preencha os três campos com os dados da API da Kiwify.');
    }
    $cred = ['client_id' => $clientId, 'client_secret' => $clientSecret, 'account_id' => $accountId];
    $token = kiwify_token($cred, true); // testa antes de salvar
    kiwify_pagina($token, $cred, ['start_date' => date('Y-m-d', time() - 86400), 'end_date' => date('Y-m-d', time() + 86400)], 1, 1, true);
    gravar_conexao($uid, 'kiwify', cifrar($cred), $accountId);
}

function gravar_conexao(int $uid, string $plataforma, string $blob, ?string $dono = null): void
{
    $s = db()->prepare('SELECT id FROM conexoes WHERE usuario_id=? AND plataforma=?');
    $s->execute([$uid, $plataforma]);
    if ($id = $s->fetchColumn()) {
        db()->prepare("UPDATE conexoes SET segredo=?, status='ok', erro=NULL, precisa_sync=1, ucode_dono=COALESCE(?, ucode_dono) WHERE id=?")
            ->execute([$blob, $dono, $id]);
    } else {
        db()->prepare("INSERT INTO conexoes (usuario_id, plataforma, segredo, status, webhook_id, criado, precisa_sync, ucode_dono)
            VALUES (?, ?, ?, 'ok', ?, ?, 1, ?)")
            ->execute([$uid, $plataforma, $blob, bin2hex(random_bytes(16)), time(), $dono]);
    }
}

/* ---------- Eduzz: conexão pelo login da própria Eduzz (OAuth) ---------- */

function eduzz_disponivel(): bool
{
    return (string)cfg('eduzz_client_id') !== '' && (string)cfg('eduzz_client_secret') !== '';
}

function eduzz_redirect(): string
{
    return rtrim((string)cfg('url_app'), '/') . '/eduzz.php';
}

function eduzz_url_login(): string
{
    $base = rtrim((string)(cfg('eduzz_accounts') ?: 'https://accounts.eduzz.com'), '/');
    return $base . '/oauth/authorize?' . http_build_query([
        'client_id' => cfg('eduzz_client_id'),
        'responseType' => 'code',
        'response_type' => 'code', // a documentação usa os dois nomes
        'redirectTo' => eduzz_redirect(),
    ]);
}

/** Troca o código que a Eduzz devolveu pelo token e salva a conexão. */
function conectar_eduzz(int $uid, string $code): void
{
    $code = trim($code);
    if ($code === '' || strlen($code) > 512) {
        throw new DomainException('A Eduzz não mandou a autorização. Tente conectar de novo.');
    }
    $base = rtrim((string)(cfg('eduzz_accounts_api') ?: 'https://accounts-api.eduzz.com'), '/');
    [$st, $j] = http_json('POST', $base . '/oauth/token', ['Content-Type: application/json', 'Accept: application/json'], (string)json_encode([
        'client_id' => cfg('eduzz_client_id'),
        'client_secret' => cfg('eduzz_client_secret'),
        'code' => $code,
        'redirect_uri' => eduzz_redirect(),
        'grant_type' => 'authorization_code',
    ]));
    if ($st !== 200 || empty($j['access_token'])) {
        throw new DomainException('A Eduzz não confirmou a autorização (código ' . $st . '). Tente conectar de novo.');
    }
    $user = (array)($j['user'] ?? []);
    $eduzzId = (string)($user['eduzzId'] ?? $user['eduzz_id'] ?? '');
    $cred = ['access_token' => $j['access_token'], 'eduzz_id' => $eduzzId, 'user_id' => trim((string)($user['id'] ?? ''))];
    gravar_conexao($uid, 'eduzz', cifrar($cred), $eduzzId !== '' ? $eduzzId : null);
}

/** Guarda os nomes dos coprodutores e afiliados que a Eduzz manda no aviso "comissão processada". */
function guardar_comissao_eduzz(string $webhookId, array $j): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $webhookId) || ($j['event'] ?? '') !== 'myeduzz.commission_processed'
        && ($j['event'] ?? '') !== 'commission_processed') {
        return false;
    }
    $s = db()->prepare("SELECT usuario_id FROM conexoes WHERE webhook_id=? AND plataforma='eduzz'");
    $s->execute([$webhookId]);
    $uid = $s->fetchColumn();
    $fatura = (string)($j['data']['invoiceId'] ?? '');
    if (!$uid || $fatura === '' || strlen($fatura) > 64) {
        return false;
    }
    $valor = function ($x) {
        $c = is_array($x['commission'] ?? null) ? $x['commission'] : $x;
        return round((float)($c['value'] ?? 0), 2);
    };
    $lista = function ($xs) use ($valor) {
        $o = [];
        foreach (array_slice((array)$xs, 0, 50) as $x) {
            if (is_array($x)) {
                $o[] = [mb_substr((string)($x['name'] ?? 'Sem nome'), 0, 190), $valor($x)];
            }
        }
        return $o;
    };
    $com = (array)($j['data']['commissions'] ?? []);
    $dados = json_encode(['coprodutores' => $lista($com['coproducers'] ?? []), 'afiliados' => $lista($com['affiliates'] ?? [])], JSON_UNESCAPED_UNICODE);
    db()->prepare('DELETE FROM eduzz_comissoes WHERE usuario_id=? AND fatura=?')->execute([$uid, $fatura]);
    db()->prepare('INSERT INTO eduzz_comissoes (usuario_id, fatura, dados, criado) VALUES (?,?,?,?)')->execute([$uid, $fatura, $dados, time()]);
    return true;
}

function marcar_sync_por_webhook(string $webhookId): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $webhookId)) {
        return false;
    }
    $s = db()->prepare('UPDATE conexoes SET precisa_sync=1 WHERE webhook_id=?');
    $s->execute([$webhookId]);
    return $s->rowCount() > 0;
}

/* ---------- Hotmart ---------- */

function http_json(string $metodo, string $url, array $cab, ?string $corpo = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $cab,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    if ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
    }
    $r = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) {
        throw new RuntimeException('Sem resposta da plataforma: ' . $err);
    }
    $j = json_decode((string)$r, true);
    return [$code, is_array($j) ? $j : []];
}

function hotmart_token(array $cred, bool $teste = false): string
{
    $base = cfg('hotmart_auth') ?: 'https://api-sec-vlc.hotmart.com';
    $url = $base . '/security/oauth/token?' . http_build_query([
        'grant_type' => 'client_credentials',
        'client_id' => $cred['client_id'],
        'client_secret' => $cred['client_secret'],
    ]);
    [$code, $j] = http_json('POST', $url, ['Authorization: Basic ' . $cred['basic'], 'Content-Type: application/json']);
    if ($code !== 200 || empty($j['access_token'])) {
        throw new DomainException($teste
            ? 'A Hotmart não aceitou essas credenciais. Confira se copiou o Client ID, o Client Secret e o Basic certinho.'
            : 'A Hotmart recusou as credenciais (código ' . $code . ').');
    }
    return $j['access_token'];
}

/** Busca todas as páginas de um endpoint da Hotmart. */
function hotmart_todas(string $token, string $caminho, array $params): array
{
    $base = cfg('hotmart_api') ?: 'https://developers.hotmart.com';
    $espera = (float)(cfg('espera_429') ?? 5); // segundos da primeira espera; dobra a cada nova tentativa
    $itens = [];
    $pagina = null;
    $voltas = 0;
    do {
        if (++$voltas > 400) {
            throw new RuntimeException('Páginas demais na Hotmart');
        }
        $p = $params + ['max_results' => 500];
        if ($pagina) {
            $p['page_token'] = $pagina;
        }
        // Cada página tem no máximo 6 tentativas quando a Hotmart pede pausa (429).
        // Se não der, a rodada para com erro: nada é gravado nem apagado e o painel fica como estava.
        for ($tentativa = 0; ; $tentativa++) {
            [$code, $j] = http_json('GET', $base . $caminho . '?' . http_build_query($p), [
                'Authorization: Bearer ' . $token, 'Content-Type: application/json',
            ]);
            if ($code !== 429) {
                break;
            }
            if ($tentativa >= 5) {
                throw new RuntimeException("Hotmart pediu pausa (429) 6 vezes em $caminho; tenta de novo na próxima rodada");
            }
            usleep((int)($espera * (2 ** $tentativa) * 1000000));
        }
        if ($code !== 200 || $j === []) { // 200 sem corpo JSON também é falha: não dá para saber se não há vendas
            throw new RuntimeException("Hotmart respondeu $code em $caminho");
        }
        foreach ((array)($j['items'] ?? []) as $it) {
            $itens[] = $it;
        }
        $pagina = $j['page_info']['next_page_token'] ?? null;
    } while ($pagina);
    return $itens;
}

function ms_para_data($ms): string
{
    return date('Y-m-d', (int)floor(((float)$ms) / 1000));
}

/**
 * Transforma vendas + comissões da Hotmart nas linhas do painel.
 * Regras:
 *  - você = soma das comissões cujo ucode é o seu;
 *  - coprodutores = comissões de PRODUCER/COPRODUCER de outras pessoas;
 *  - afiliados = comissões AFFILIATE de outras pessoas;
 *  - Hotmart (taxas) = bruto menos todas as comissões.
 * Comissões pagas em outra moeda são convertidas para a moeda da venda pela taxa informada.
 */
function montar_linhas_hotmart(array $historico, array $comissoes, string $ucodeDono): array
{
    $porTransacao = [];
    foreach ($comissoes as $c) {
        if (!empty($c['transaction'])) {
            $porTransacao[$c['transaction']] = $c;
        }
    }
    $linhas = [];
    foreach ($historico as $h) {
        $p = $h['purchase'] ?? [];
        $t = $p['transaction'] ?? null;
        if (!$t) {
            continue;
        }
        $moeda = strtoupper($p['price']['currency_code'] ?? 'BRL');
        $bruto = (float)($p['price']['value'] ?? 0);
        $voce = $cop = $af = $club = 0.0;
        $cps = [];
        $afNome = '';
        $com = $porTransacao[$t] ?? null;
        // Sem o detalhe das comissões não dá para saber de quem é o dinheiro: a venda fica pendente (fora dos totais).
        $pendente = !$com || empty($com['commissions']);
        $taxaCambio = (float)($com['exchange_rate_currency_payout'] ?? 0);
        $cambio = $moeda === 'BRL' ? 1.0 : null; // reais por unidade da moeda da venda
        foreach (($com['commissions'] ?? []) as $c) {
            $v = (float)($c['commission']['value'] ?? 0);
            $cm = strtoupper($c['commission']['currency_code'] ?? $moeda);
            if ($cm === 'BRL' && $moeda !== 'BRL' && $taxaCambio > 0) {
                $cambio = $taxaCambio;
            }
            if ($cm !== $moeda) {
                if ($taxaCambio <= 0) {
                    $pendente = true; // outra moeda sem câmbio informado: não soma valor sem converter
                    continue;
                }
                $v = $v / $taxaCambio;
            }
            $quem = $c['user'] ?? [];
            $src = strtoupper($c['source'] ?? '');
            if (($quem['ucode'] ?? '') === $ucodeDono && $ucodeDono !== '') {
                $voce += $v;
            } elseif (in_array(mb_strtolower(trim((string)($quem['name'] ?? ''))), ['club', 'hotmart', 'hotmart club'], true)) {
                $club += $v; // cobrança da própria Hotmart (área de membros), não é coprodutor
            } elseif ($src === 'AFFILIATE') {
                $af += $v;
                $afNome = (string)($quem['name'] ?? '');
            } else {
                $cop += $v;
                $cps[] = [(string)($quem['name'] ?? 'Sem nome'), round($v, 2), null];
            }
        }
        // Arredonda cada parte e põe a diferença de centavos na taxa: você + coprodutores + afiliados + taxa = bruto.
        $voce = round($voce, 2);
        $cop = round($cop, 2);
        $af = round($af, 2);
        $taxa = $pendente ? 0.0 : max(0.0, round($bruto - $voce - $cop - $af, 2));
        // Juros do parcelamento: o comprador paga e ficam com a Hotmart. É o que sobra da taxa além da tarifa
        // informada (hotmart_fee.total) e do "Club". Sem a tarifa na resposta, fica tudo como taxa.
        $juros = 0.0;
        $fee = $p['hotmart_fee']['total'] ?? null;
        $feeMoeda = strtoupper((string)($p['hotmart_fee']['currency_code'] ?? $moeda));
        if (!$pendente && is_numeric($fee) && $feeMoeda === $moeda) {
            $juros = max(0.0, round($taxa - (float)$fee - $club, 2));
            if ($juros < 0.05) {
                $juros = 0.0; // diferença de centavos não é juros
            }
        }
        $liquido = $bruto - $taxa; // percentual de coprodução é sobre a venda já sem a taxa Hotmart
        foreach ($cps as $i => $z) {
            $cps[$i][2] = (!$pendente && $liquido > 0) ? round($z[1] / $liquido * 100, 1) : null;
        }
        $pedidoMs = (float)($p['order_date'] ?? $p['approved_date'] ?? 0);
        $linhas[] = [
            'transacao' => $t,
            'pedido_ms' => (int)$pedidoMs,
            'data' => ms_para_data($p['approved_date'] ?? $pedidoMs),
            'produto_id' => (string)($h['product']['id'] ?? ''),
            'produto_nome' => (string)($h['product']['name'] ?? ''),
            'oferta' => (string)($p['offer']['code'] ?? ''),
            'moeda' => $moeda,
            'bruto' => round($bruto, 2),
            'voce' => round($voce, 2),
            'taxa' => round($taxa, 2),
            'juros' => $juros,
            'cambio' => $cambio,
            'coprod' => round($cop, 2),
            'afiliado' => round($af, 2),
            'afiliado_nome' => $afNome,
            'coprodutores' => json_encode($cps, JSON_UNESCAPED_UNICODE),
            'produtor_ucode' => (string)($h['producer']['ucode'] ?? ''),
            'produtor_nome' => (string)($h['producer']['name'] ?? ''),
            'conciliacao' => $pendente ? 'pendente' : 'ok',
        ];
    }
    return $linhas;
}

function descobrir_ucode_dono(array $historico): string
{
    $n = [];
    foreach ($historico as $h) {
        $u = $h['producer']['ucode'] ?? '';
        if ($u !== '') {
            $n[$u] = ($n[$u] ?? 0) + 1;
        }
    }
    arsort($n);
    return (string)(array_key_first($n) ?? '');
}

function gravar_linhas(int $uid, string $plataforma, array $linhas, ?int $agora = null): void
{
    $agora = $agora ?? time();
    $cols = ['usuario_id', 'plataforma', 'transacao', 'pedido_ms', 'data', 'produto_id', 'produto_nome', 'oferta', 'moeda',
        'bruto', 'voce', 'taxa', 'juros', 'cambio', 'coprod', 'afiliado', 'afiliado_nome', 'coprodutores', 'produtor_ucode', 'produtor_nome',
        'conciliacao', 'atualizado', 'pendente_desde'];
    $upd = array_slice($cols, 3, -1);
    $sql = 'INSERT INTO vendas (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    // pendente_desde guarda a primeira vez que a venda ficou pendente; volta a NULL quando fecha.
    if (e_sqlite()) {
        $sql .= ' ON CONFLICT(usuario_id, plataforma, transacao) DO UPDATE SET ' . implode(',', array_map(fn($c) => "$c=excluded.$c", $upd))
            . ", pendente_desde=CASE WHEN excluded.conciliacao='ok' THEN NULL ELSE COALESCE(vendas.pendente_desde, excluded.pendente_desde) END";
    } else {
        $sql .= ' ON DUPLICATE KEY UPDATE pendente_desde=IF(VALUES(conciliacao)=\'ok\', NULL, COALESCE(pendente_desde, VALUES(pendente_desde))), '
            . implode(',', array_map(fn($c) => "$c=VALUES($c)", $upd));
    }
    $st = db()->prepare($sql);
    foreach ($linhas as $l) {
        $l['conciliacao'] = $l['conciliacao'] ?? 'ok';
        $st->execute(array_merge([$uid, $plataforma], array_map(fn($c) => $l[$c] ?? ($c === 'juros' ? 0 : ($c === 'cambio' ? ($l['moeda'] === 'BRL' ? 1 : null) : null)), array_slice($cols, 2, -2)),
            [$agora, $l['conciliacao'] === 'ok' ? null : $agora]));
    }
}

/**
 * Tira do painel as vendas da janela [a, b) que não vieram na consulta (reembolso, chargeback, cancelamento).
 * Proteção da auditoria: uma venda só sai quando some em duas rodadas seguidas. Na primeira vez fica anotada
 * em "sumidas"; se voltar, a anotação é apagada. Assim uma resposta incompleta da plataforma nunca zera o painel.
 * Devolve quantas vendas saíram.
 */
function remover_sumidas(int $uid, string $plataforma, int $a, int $b, array $ids, ?int $agora = null): int
{
    $agora = $agora ?? time();
    $s = db()->prepare('SELECT transacao FROM vendas WHERE usuario_id=? AND plataforma=? AND pedido_ms >= ? AND pedido_ms < ?');
    $s->execute([$uid, $plataforma, $a * 1000, $b * 1000]);
    $noBanco = $s->fetchAll(PDO::FETCH_COLUMN);
    $faltam = array_values(array_diff($noBanco, $ids));
    $q = db()->prepare('SELECT transacao FROM sumidas WHERE usuario_id=? AND plataforma=?');
    $q->execute([$uid, $plataforma]);
    $jaSumidas = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
    // Voltou na consulta: deixa de ser suspeita.
    $volta = db()->prepare('DELETE FROM sumidas WHERE usuario_id=? AND plataforma=? AND transacao=?');
    foreach (array_intersect($ids, array_keys($jaSumidas)) as $t) {
        $volta->execute([$uid, $plataforma, $t]);
    }
    $del = db()->prepare('DELETE FROM vendas WHERE usuario_id=? AND plataforma=? AND transacao=?');
    $anota = db()->prepare('INSERT INTO sumidas (usuario_id, plataforma, transacao, desde) VALUES (?,?,?,?)');
    $saiu = 0;
    foreach ($faltam as $t) {
        if (isset($jaSumidas[$t])) {
            $del->execute([$uid, $plataforma, $t]);
            $volta->execute([$uid, $plataforma, $t]);
            $saiu++;
        } else {
            $anota->execute([$uid, $plataforma, $t, $agora]);
        }
    }
    return $saiu;
}

/**
 * Sincroniza uma conexão Hotmart. Na primeira vez busca ~13 meses; depois, os últimos 45 dias.
 * Vendas da janela que sumiram da Hotmart (reembolso, chargeback) saem do painel.
 */
function sincronizar_hotmart(array $con, ?int $agora = null): int
{
    $agora = $agora ?? time();
    $cred = decifrar($con['segredo']);
    $token = hotmart_token($cred);
    $dias = $con['inicial_ok'] ? 45 : dias_iniciais((int)$con['usuario_id']);
    $inicio = $agora - $dias * 86400;
    $total = 0;
    $ucode = (string)($con['ucode_dono'] ?? '');
    $todasComissoes = [];
    for ($a = $inicio; $a < $agora; $a += 30 * 86400) {
        $b = min($a + 30 * 86400, $agora);
        $params = ['start_date' => $a * 1000, 'end_date' => $b * 1000];
        $hist = hotmart_todas($token, '/payments/api/v1/sales/history', $params);
        if ($ucode === '' && $hist) {
            $ucode = descobrir_ucode_dono($hist);
            db()->prepare('UPDATE conexoes SET ucode_dono=? WHERE id=?')->execute([$ucode, $con['id']]);
        }
        $com = $hist ? hotmart_todas($token, '/payments/api/v1/sales/commissions', $params) : [];
        array_push($todasComissoes, ...$com);
        $linhas = montar_linhas_hotmart($hist, $com, $ucode);
        db()->beginTransaction();
        gravar_linhas((int)$con['usuario_id'], 'hotmart', $linhas, $agora);
        remover_sumidas((int)$con['usuario_id'], 'hotmart', $a, $b, array_column($linhas, 'transacao'), $agora);
        db()->commit();
        $total += count($linhas);
    }
    gravar_participantes((int)$con['id'], $todasComissoes);
    db()->prepare("UPDATE conexoes SET ultima_sync=?, precisa_sync=0, inicial_ok=1, status='ok', erro=NULL WHERE id=?")
        ->execute([$agora, $con['id']]);
    // Só um nome como produtor ou coprodutor em todas as vendas: não há dúvida de quem é a dona.
    if (empty($con['dono_confirmado'])) {
        $ps = participantes((int)$con['id']);
        if (count($ps) === 1 && $ps[0]['ucode'] === $ucode) {
            db()->prepare('UPDATE conexoes SET dono_confirmado=1 WHERE id=?')->execute([$con['id']]);
        }
    }
    return $total;
}

/**
 * Guarda quem aparece como produtor ou coprodutor nas comissões, com quantas vendas.
 * É a lista que a cliente usa para dizer "sou eu" (auditoria P0-3). Recebe as comissões da rodada inteira;
 * a conta guardada só cresce, para a busca curta de 45 dias não diminuir o número da busca completa.
 */
function gravar_participantes(int $conexaoId, array $comissoes): void
{
    $n = [];
    foreach ($comissoes as $c) {
        $vistos = [];
        foreach (($c['commissions'] ?? []) as $x) {
            $src = strtoupper((string)($x['source'] ?? ''));
            $uc = (string)($x['user']['ucode'] ?? '');
            if ($uc === '' || $src === 'AFFILIATE' || isset($vistos[$uc])) {
                continue;
            }
            $vistos[$uc] = 1;
            $n[$uc] = ['nome' => mb_substr((string)($x['user']['name'] ?? ''), 0, 190), 'vendas' => ($n[$uc]['vendas'] ?? 0) + 1];
        }
    }
    $sel = db()->prepare('SELECT vendas FROM participantes WHERE conexao_id=? AND ucode=?');
    $ins = db()->prepare('INSERT INTO participantes (conexao_id, ucode, nome, vendas) VALUES (?,?,?,?)');
    $upd = db()->prepare('UPDATE participantes SET nome=?, vendas=? WHERE conexao_id=? AND ucode=?');
    foreach ($n as $uc => $x) {
        $sel->execute([$conexaoId, $uc]);
        $antes = $sel->fetchColumn();
        if ($antes === false) {
            $ins->execute([$conexaoId, $uc, $x['nome'], $x['vendas']]);
        } else {
            $upd->execute([$x['nome'] !== '' ? $x['nome'] : '', max((int)$antes, $x['vendas']), $conexaoId, $uc]);
        }
    }
}

function participantes(int $conexaoId): array
{
    $s = db()->prepare('SELECT ucode, nome, vendas FROM participantes WHERE conexao_id=? ORDER BY vendas DESC, nome');
    $s->execute([$conexaoId]);
    return array_map(fn($r) => ['ucode' => $r['ucode'], 'nome' => $r['nome'] ?: 'Sem nome', 'vendas' => (int)$r['vendas']], $s->fetchAll());
}

/** O que a tela "Qual destes nomes é você?" precisa. Null quando não há Hotmart ou ainda não há vendas. */
function quem_sou_eu(int $uid): ?array
{
    $s = db()->prepare("SELECT id, ucode_dono, dono_confirmado FROM conexoes WHERE usuario_id=? AND plataforma='hotmart'");
    $s->execute([$uid]);
    $c = $s->fetch();
    if (!$c) {
        return null;
    }
    $ps = participantes((int)$c['id']);
    if (!$ps) {
        return null;
    }
    $atual = null;
    foreach ($ps as $p) {
        if ($p['ucode'] === (string)$c['ucode_dono']) {
            $atual = $p['nome'];
        }
    }
    // O código do participante na Hotmart não vai para a tela: cada nome leva só uma marca derivada dele.
    return ['confirmado' => (bool)$c['dono_confirmado'], 'atual' => $atual,
        'opcoes' => array_map(fn($p) => ['id' => marca_participante((int)$c['id'], $p['ucode']), 'nome' => $p['nome'], 'vendas' => $p['vendas']], $ps)];
}

function marca_participante(int $conexaoId, string $ucode): string
{
    return substr(hash('sha256', $conexaoId . ':' . $ucode), 0, 16);
}

/**
 * A cliente diz qual nome é o dela. Se mudou, as vendas da Hotmart são buscadas de novo do começo
 * para refazer "quanto ficou com você" com a pessoa certa. Devolve true quando as contas vão ser refeitas.
 */
function confirmar_dono(int $uid, string $marca): bool
{
    $s = db()->prepare("SELECT id, ucode_dono FROM conexoes WHERE usuario_id=? AND plataforma='hotmart'");
    $s->execute([$uid]);
    $c = $s->fetch();
    $novo = null;
    foreach ($c ? participantes((int)$c['id']) : [] as $p) {
        if (hash_equals(marca_participante((int)$c['id'], $p['ucode']), $marca)) {
            $novo = $p['ucode'];
        }
    }
    if ($novo === null) {
        throw new DomainException('Esse nome não está mais na lista. Atualize a página e tente de novo.');
    }
    if ($novo === (string)$c['ucode_dono']) {
        db()->prepare('UPDATE conexoes SET dono_confirmado=1 WHERE id=?')->execute([$c['id']]);
        return false;
    }
    db()->prepare('UPDATE conexoes SET ucode_dono=?, dono_confirmado=1, inicial_ok=0, precisa_sync=1 WHERE id=?')->execute([$novo, $c['id']]);
    return true;
}

/* ---------- Kiwify (API pública oficial, só leitura) ---------- */

function kiwify_base(): string
{
    return rtrim((string)(cfg('kiwify_api') ?: 'https://public-api.kiwify.com/v1'), '/');
}

function kiwify_token(array $cred, bool $teste = false): string
{
    [$code, $j] = http_json('POST', kiwify_base() . '/oauth/token', ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['client_id' => $cred['client_id'], 'client_secret' => $cred['client_secret']]));
    if ($code !== 200 || empty($j['access_token'])) {
        throw new DomainException($teste
            ? 'A Kiwify não aceitou esses dados. Confira se copiou o Client ID e o Client Secret certinho (a chave da API precisa estar ativa).'
            : 'A Kiwify recusou a chave da API (código ' . $code . '). Crie uma chave nova e ligue de novo.');
    }
    return $j['access_token'];
}

/** Uma página de vendas da Kiwify. Devolve [itens, total informado]. */
function kiwify_pagina(string $token, array $cred, array $params, int $pagina, int $tamanho = 100, bool $teste = false): array
{
    $url = kiwify_base() . '/sales?' . http_build_query($params + [
        'view_full_sale_details' => 'true', 'page_size' => $tamanho, 'page_number' => $pagina,
    ]);
    $cab = ['Authorization: Bearer ' . $token, 'x-kiwify-account-id: ' . $cred['account_id'], 'Accept: application/json'];
    for ($tentativa = 0; ; $tentativa++) {
        [$code, $j] = http_json('GET', $url, $cab);
        if ($code === 429 && $tentativa < 6) {
            sleep(10); // limite da Kiwify: 100 pedidos por minuto
            continue;
        }
        break;
    }
    if ($code === 401 || $code === 403 || ($code === 400 && ($j['error'] ?? '') === 'auth_error')) {
        throw new DomainException($teste
            ? 'A Kiwify não liberou as vendas dessa conta. Confira o Account ID e se a chave tem permissão de vendas.'
            : 'A Kiwify recusou o acesso às vendas (código ' . $code . '). Confira a chave da API e ligue de novo.');
    }
    if ($code !== 200) {
        throw new RuntimeException("Kiwify respondeu $code em /sales");
    }
    return [(array)($j['data'] ?? []), (int)($j['pagination']['count'] ?? 0)];
}

function kiwify_todas(string $token, array $cred, array $params): array
{
    $itens = [];
    $maior = 0;
    for ($pg = 1; $pg <= 1000; $pg++) {
        [$lote, $total] = kiwify_pagina($token, $cred, $params, $pg);
        $n = count($lote);
        foreach ($lote as $it) {
            $itens[] = $it;
        }
        // Para quando a página vem vazia, vem menor que as anteriores, ou já pegamos o total informado.
        if ($n === 0 || $n < $maior || ($total > $n && count($itens) >= $total)) {
            return $itens;
        }
        $maior = max($maior, $n);
    }
    throw new RuntimeException('Páginas demais na Kiwify');
}

/** Datas da Kiwify vêm em ISO 8601 (UTC). */
function iso_para_ts($iso): int
{
    $t = $iso ? strtotime((string)$iso) : false;
    return $t === false ? 0 : $t;
}

/**
 * Transforma vendas da Kiwify nas linhas do painel. Valores da Kiwify vêm em centavos.
 * Regras:
 *  - bruto = o que o cliente pagou (payment.charge_amount);
 *  - Kiwify (taxas) = bruto menos o líquido da venda (taxa da Kiwify + imposto sobre a venda);
 *  - coprodutores = revenue_partners de outras contas (net_amount_split);
 *  - afiliados = affiliate_commission.amount;
 *  - você = sua parte em revenue_partners, se aparecer; senão, o líquido menos coprodutores e afiliado.
 * Só entram vendas pagas/aprovadas; reembolso, chargeback e recusadas ficam fora.
 */
function montar_linhas_kiwify(array $vendas, string $contaDono): array
{
    $c = fn($v) => ((float)$v) / 100;
    $linhas = [];
    foreach ($vendas as $s) {
        $id = (string)($s['id'] ?? '');
        $status = strtolower((string)($s['status'] ?? ''));
        if ($id === '' || !in_array($status, ['paid', 'approved', 'authorized'], true)) {
            continue;
        }
        $p = (array)($s['payment'] ?? []);
        $moeda = strtoupper((string)($p['charge_currency'] ?? $s['currency'] ?? 'BRL'));
        $bruto = $c($p['charge_amount'] ?? $p['product_base_price'] ?? 0);
        $taxas = $c($p['fee'] ?? 0) + $c($p['sale_tax_amount'] ?? 0);
        $liquido = isset($p['net_amount']) ? $c($p['net_amount']) : max(0.0, $bruto - $taxas);
        if ($bruto <= 0) {
            $bruto = $liquido + $taxas;
        }
        $minhaParte = null;
        $cop = 0.0;
        $cps = [];
        foreach ((array)($s['revenue_partners'] ?? []) as $rp) {
            $v = $c($rp['net_amount_split'] ?? 0);
            if ($contaDono !== '' && (string)($rp['account_id'] ?? '') === $contaDono) {
                $minhaParte = ($minhaParte ?? 0) + $v;
                continue;
            }
            $cop += $v;
            $pc = isset($rp['percentage']) ? round((float)$rp['percentage'], 1) : null;
            $cps[] = [(string)($rp['legal_name'] ?? 'Sem nome'), round($v, 2), $pc];
        }
        $af = $c($s['affiliate_commission']['amount'] ?? 0);
        $afNome = $af > 0 ? (string)($s['affiliate_commission']['name'] ?? 'Afiliado') : '';
        $produtora = strtolower((string)($s['sale_type'] ?? 'producer')) === 'producer';
        if ($produtora) {
            $voce = $minhaParte ?? max(0.0, $liquido - $cop - $af);
            $taxa = max(0.0, $bruto - $liquido);
        } else {
            // Venda de produto de outra pessoa (você é coprodutora ou afiliada): o líquido da Kiwify é a sua parte.
            $voce = $minhaParte ?? $liquido;
            $taxa = $taxas > 0 ? $taxas : max(0.0, $bruto - $liquido);
            $resto = max(0.0, $bruto - $taxa - $voce - $cop - $af);
            if ($resto > 0.005) {
                $cop += $resto;
                $cps[] = ['Produtor(a) do produto', round($resto, 2), null];
            }
        }
        $criado = iso_para_ts($s['created_at'] ?? null);
        $aprovado = iso_para_ts($s['approved_date'] ?? null) ?: $criado;
        $linhas[] = [
            'transacao' => substr($id, 0, 64),
            'pedido_ms' => $criado * 1000,
            'data' => date('Y-m-d', $aprovado),
            'produto_id' => substr((string)($s['product']['id'] ?? ''), 0, 40),
            'produto_nome' => (string)($s['product']['name'] ?? ''),
            'oferta' => '',
            'moeda' => $moeda,
            'bruto' => round($bruto, 2),
            'voce' => round($voce, 2),
            'taxa' => round($taxa, 2),
            'coprod' => round($cop, 2),
            'afiliado' => round($af, 2),
            'afiliado_nome' => $afNome,
            'coprodutores' => json_encode($cps, JSON_UNESCAPED_UNICODE),
            'produtor_ucode' => $produtora ? '' : 'outra-conta',
            'produtor_nome' => '',
        ];
    }
    return $linhas;
}

/**
 * Sincroniza uma conexão Kiwify. Na primeira vez busca ~13 meses; depois, os últimos 45 dias.
 * A Kiwify aceita no máximo 90 dias por consulta; buscamos de 30 em 30.
 */
function sincronizar_kiwify(array $con, ?int $agora = null): int
{
    $agora = $agora ?? time();
    $cred = decifrar($con['segredo']);
    $token = kiwify_token($cred);
    $dias = $con['inicial_ok'] ? 45 : dias_iniciais((int)$con['usuario_id']);
    $hoje = strtotime(date('Y-m-d', $agora) . ' 00:00:00');
    $inicio = $hoje - $dias * 86400;
    $fimTudo = $hoje + 86400;
    $total = 0;
    $uid = (int)$con['usuario_id'];
    for ($a = $inicio; $a < $fimTudo; $a += 30 * 86400) {
        $b = min($a + 30 * 86400, $fimTudo);
        $vendas = kiwify_todas($token, $cred, ['start_date' => date('Y-m-d', $a), 'end_date' => date('Y-m-d', $b)]);
        $linhas = montar_linhas_kiwify($vendas, (string)($cred['account_id'] ?? ''));
        db()->beginTransaction();
        gravar_linhas($uid, 'kiwify', $linhas, $agora);
        remover_sumidas($uid, 'kiwify', $a, $b, array_column($linhas, 'transacao'), $agora);
        db()->commit();
        $total += count($linhas);
    }
    db()->prepare("UPDATE conexoes SET ultima_sync=?, precisa_sync=0, inicial_ok=1, status='ok', erro=NULL WHERE id=?")
        ->execute([$agora, $con['id']]);
    return $total;
}

/* ---------- Eduzz (API oficial MyEduzz, só leitura) ---------- */

function eduzz_todas(string $token, array $params): array
{
    $base = rtrim((string)(cfg('eduzz_api') ?: 'https://api.eduzz.com'), '/');
    $itens = [];
    $tam = 100;
    for ($pg = 1; $pg <= 1000; $pg++) {
        $url = $base . '/myeduzz/v1/sales?' . http_build_query($params + ['page' => $pg, 'itemsPerPage' => $tam]);
        for ($t = 0; ; $t++) {
            [$code, $j] = http_json('GET', $url, ['Authorization: Bearer ' . $token, 'Accept: application/json']);
            if ($code === 429 && $t < 6) {
                sleep(15); // limite da Eduzz: 30 pedidos por minuto
                continue;
            }
            break;
        }
        if ($code === 401 || $code === 403) {
            throw new DomainException('A Eduzz recusou o acesso às vendas (código ' . $code . '). Conecte a Eduzz de novo.');
        }
        if ($code !== 200) {
            throw new RuntimeException("Eduzz respondeu $code em /myeduzz/v1/sales");
        }
        $lote = (array)($j['items'] ?? []);
        foreach ($lote as $it) {
            $itens[] = $it;
        }
        $paginas = (int)($j['pages'] ?? 0);
        if (!$lote || ($paginas > 0 && $pg >= $paginas) || ($paginas === 0 && count($lote) < (int)($j['itemsPerPage'] ?? $tam))) {
            return $itens;
        }
    }
    throw new RuntimeException('Páginas demais na Eduzz');
}

/**
 * Transforma vendas da Eduzz nas linhas do painel.
 * Regras: bruto = grossGain (ou total); você = netGain; coprodutores = partnersGain; afiliados = affiliatesGain;
 * Eduzz (taxas) = bruto menos as três partes. Só entram vendas pagas.
 * Os nomes dos coprodutores vêm do aviso de comissão (tabela eduzz_comissoes) quando existir.
 */
function montar_linhas_eduzz(array $vendas, string $eduzzDono, array $nomes): array
{
    $v = fn($x) => is_array($x) ? (float)($x['value'] ?? 0) : (float)$x;
    $linhas = [];
    foreach ($vendas as $s) {
        $id = (string)($s['id'] ?? '');
        if ($id === '' || strtolower((string)($s['status'] ?? '')) !== 'paid') {
            continue;
        }
        $moeda = strtoupper((string)($s['grossGain']['currency'] ?? $s['currency'] ?? 'BRL'));
        $bruto = $v($s['grossGain'] ?? null) ?: $v($s['total'] ?? null);
        $voce = $v($s['netGain'] ?? null);
        $cop = $v($s['partnersGain'] ?? null);
        $af = $v($s['affiliatesGain'] ?? null);
        $taxa = max(0.0, $bruto - $voce - $cop - $af);
        $cps = [];
        $n = $nomes[$id] ?? null;
        if ($cop > 0) {
            if ($n && !empty($n['coprodutores'])) {
                foreach ($n['coprodutores'] as $z) {
                    $cps[] = [(string)$z[0], (float)$z[1], null];
                }
            } else {
                $cps[] = ['Coprodutores (Eduzz)', round($cop, 2), null];
            }
        }
        $liquido = $bruto - $taxa;
        foreach ($cps as $i => $z) {
            $cps[$i][2] = $liquido > 0 ? round($z[1] / $liquido * 100, 1) : null;
        }
        $produtor = (string)($s['producer']['id'] ?? '');
        $deOutra = $eduzzDono !== '' && $produtor !== '' && $produtor !== $eduzzDono;
        $quando = iso_para_ts($s['paidAt'] ?? null) ?: iso_para_ts($s['createdAt'] ?? null);
        $linhas[] = [
            'transacao' => substr($id, 0, 64),
            'pedido_ms' => $quando * 1000,
            'data' => date('Y-m-d', $quando),
            'produto_id' => substr('e' . (string)($s['product']['id'] ?? ''), 0, 40),
            'produto_nome' => (string)($s['product']['name'] ?? ''),
            'oferta' => mb_substr((string)($s['offer']['name'] ?? ''), 0, 40),
            'moeda' => $moeda,
            'bruto' => round($bruto, 2),
            'voce' => round($voce, 2),
            'taxa' => round($taxa, 2),
            'coprod' => round($cop, 2),
            'afiliado' => round($af, 2),
            'afiliado_nome' => $af > 0 ? (string)($s['affiliate']['name'] ?? 'Afiliado') : '',
            'coprodutores' => json_encode($cps, JSON_UNESCAPED_UNICODE),
            'produtor_ucode' => $deOutra ? 'outra-conta' : '',
            'produtor_nome' => $deOutra ? (string)($s['producer']['name'] ?? '') : '',
        ];
    }
    return $linhas;
}

/** Sincroniza uma conexão Eduzz pela data de pagamento. Primeira vez ~13 meses; depois 45 dias. */
function sincronizar_eduzz(array $con, ?int $agora = null): int
{
    $agora = $agora ?? time();
    $cred = decifrar($con['segredo']);
    $uid = (int)$con['usuario_id'];
    $s = db()->prepare('SELECT fatura, dados FROM eduzz_comissoes WHERE usuario_id=?');
    $s->execute([$uid]);
    $nomes = [];
    foreach ($s->fetchAll() as $r) {
        $nomes[$r['fatura']] = json_decode((string)$r['dados'], true);
    }
    $dias = $con['inicial_ok'] ? 45 : dias_iniciais((int)$con['usuario_id']);
    $inicio = $agora - $dias * 86400;
    $total = 0;
    for ($a = $inicio; $a < $agora; $a += 30 * 86400) {
        $b = min($a + 30 * 86400, $agora);
        $vendas = eduzz_todas((string)$cred['access_token'], [
            'startDate' => gmdate('Y-m-d\TH:i:s\Z', $a), 'endDate' => gmdate('Y-m-d\TH:i:s\Z', $b), 'referenceDate' => 'paidAt',
        ]);
        $linhas = montar_linhas_eduzz($vendas, (string)($cred['eduzz_id'] ?? ''), $nomes);
        db()->beginTransaction();
        gravar_linhas($uid, 'eduzz', $linhas, $agora);
        remover_sumidas($uid, 'eduzz', $a, $b, array_column($linhas, 'transacao'), $agora);
        db()->commit();
        $total += count($linhas);
    }
    db()->prepare("UPDATE conexoes SET ultima_sync=?, precisa_sync=0, inicial_ok=1, status='ok', erro=NULL WHERE id=?")
        ->execute([$agora, $con['id']]);
    return $total;
}

/** Roda pelo cron: sincroniza o que foi pedido ou está há mais de 1 hora sem atualizar. */
function rodar_sincronizacoes(): array
{
    $s = db()->prepare("SELECT * FROM conexoes WHERE status <> 'pausada' AND (precisa_sync=1 OR ultima_sync IS NULL OR ultima_sync < ?)");
    $s->execute([time() - 3600]);
    $res = [];
    foreach ($s->fetchAll() as $con) {
        try {
            $n = $con['plataforma'] === 'hotmart' ? sincronizar_hotmart($con)
                : ($con['plataforma'] === 'kiwify' ? sincronizar_kiwify($con)
                : ($con['plataforma'] === 'eduzz' ? sincronizar_eduzz($con) : 0));
            $res[] = "conexao {$con['id']}: $n vendas";
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $status = $e instanceof DomainException ? 'erro' : 'ok';
            db()->prepare('UPDATE conexoes SET erro=?, status=?, precisa_sync=0, ultima_sync=? WHERE id=?')
                ->execute([mb_substr($e->getMessage(), 0, 500), $status, time(), $con['id']]);
            $res[] = "conexao {$con['id']}: erro " . $e->getMessage();
        }
    }
    return $res;
}

/* ---------- dados para o painel ---------- */

function dados_do_painel(array $u): array
{
    $uid = (int)$u['id'];
    $empresas = array_map('mb_strtolower', (array)(json_decode((string)$u['empresas'], true) ?: []));
    $meses = PLANOS[$u['plano'] ?? 'dona']['meses'] ?? null;
    $corte = $meses ? date('Y-m-d', strtotime("-$meses months")) : '0000-00-00';
    $s = db()->prepare('SELECT * FROM vendas WHERE usuario_id=? AND data >= ? ORDER BY data');
    $s->execute([$uid, $corte]);
    $vendas = [];
    $nomes = [];
    $coprodPor = [];
    $produtos = [];
    $souCo = [];
    $cs = db()->prepare('SELECT plataforma, ucode_dono, ultima_sync FROM conexoes WHERE usuario_id=?');
    $cs->execute([$uid]);
    $eu = '';
    $ultima = 0;
    $plats = [];
    foreach ($cs->fetchAll() as $c) {
        $plats[] = $c['plataforma'];
        $ultima = max($ultima, (int)$c['ultima_sync']);
        if ($c['plataforma'] === 'hotmart') {
            $eu = (string)($c['ucode_dono'] ?? '');
        }
    }
    $pendentes = [];
    foreach ($s->fetchAll() as $r) {
        $pid = $r['produto_id'];
        $nomes[$pid] = $r['produto_nome'];
        if (($r['conciliacao'] ?? 'ok') !== 'ok') {
            // Sem o detalhe das comissões: aparece à parte e fica fora de todos os totais (auditoria P0-2).
            $pendentes[] = ['d' => $r['data'], 't' => $r['transacao'], 'p' => $pid, 'm' => $r['moeda'], 'b' => (float)$r['bruto'],
                'pl' => $r['plataforma'], 'dias' => $r['pendente_desde'] ? intdiv(time() - (int)$r['pendente_desde'], 86400) : 0];
            continue;
        }
        $cp = [];
        foreach ((array)json_decode((string)$r['coprodutores'], true) as $z) {
            $own = in_array(mb_strtolower((string)$z[0]), $empresas, true);
            $cp[] = [$z[0], (float)$z[1], $z[2], $own];
            $coprodPor[$pid][$z[0]] = 1;
        }
        $vendas[] = [
            'd' => $r['data'], 't' => $r['transacao'], 'p' => $pid, 'o' => $r['oferta'], 'm' => $r['moeda'],
            'b' => (float)$r['bruto'], 'v' => (float)$r['voce'], 'h' => (float)$r['taxa'], 'j' => (float)($r['juros'] ?? 0), 'x' => isset($r['cambio']) ? (float)$r['cambio'] : null, 'c' => (float)$r['coprod'],
            'a' => (float)$r['afiliado'], 'af' => $r['afiliado_nome'] ?: null, 'cp' => $cp, 'pl' => $r['plataforma'],
        ];
        $deOutra = $r['plataforma'] === 'hotmart'
            ? ($eu !== '' && $r['produtor_ucode'] !== '' && $r['produtor_ucode'] !== $eu)
            : $r['produtor_ucode'] === 'outra-conta';
        if ($deOutra) {
            $k = $pid;
            $souCo[$k] = $souCo[$k] ?? ['produto' => $r['produto_nome'], 'dono' => $r['produtor_nome'] ?: 'Outra conta', 'b' => 0, 'v' => 0, 'desde' => $r['data']];
            $souCo[$k]['b'] += (float)$r['bruto'];
            $souCo[$k]['v'] += (float)$r['voce'];
        } else {
            $produtos[$pid] = $produtos[$pid] ?? ['id' => $pid, 'nome' => $r['produto_nome'], 'status' => 'Ativa · com vendas', 'preco' => '', 'moeda' => $r['moeda'], 'ofertas' => []];
            if ($r['oferta'] !== '') {
                $produtos[$pid]['ofertas'][$r['oferta']] = 1;
            }
        }
    }
    $fmt = fn($d) => implode('/', array_reverse(explode('-', $d)));
    return [
        'meta' => [
            'conta' => $u['nome'] ?: $u['email'],
            'inicio' => $vendas ? $vendas[0]['d'] : date('Y-m-d'),
            'fim' => date('Y-m-d'),
            'atualizado' => $ultima ? date('d/m/Y \à\s H:i', $ultima) : 'ainda não',
            'plataformas' => $plats,
            'plano' => PLANOS[$u['plano'] ?? 'dona']['nome'] ?? '',
            'historico' => $meses ? ($meses <= 12 ? 'últimos 12 meses' : 'últimos ' . intdiv($meses, 12) . ' anos') : 'todo o histórico',
            'upgrade' => $meses ? (string)(cfg('link_planos') ?: 'https://vendasview.com/#planos') : '',
        ],
        'nomes' => (object)$nomes,
        'produtos' => array_values(array_map(fn($p) => ['ofertas' => implode(', ', array_keys($p['ofertas']))] + $p, $produtos)),
        'coprodPorProduto' => (object)array_map('array_keys', $coprodPor),
        'souCoprodutora' => array_values(array_map(fn($x) => [
            'produto' => $x['produto'], 'dono' => $x['dono'],
            'pc' => $x['b'] > 0 ? round($x['v'] / $x['b'] * 100, 1) . '% das vendas' : '–',
            'desde' => $fmt($x['desde']), 'ate' => 'sem prazo', 'status' => 'Com vendas no período',
        ], $souCo)),
        'vendas' => $vendas,
        'pendentes' => $pendentes,
    ];
}


/* ---------- clientes: compras do VendasView pela Hotmart ---------- */

// meses = quanto histórico o painel mostra (null = tudo); dias = quanto o robô busca na primeira vez.
const PLANOS = [
    'dona' => ['nome' => '', 'meses' => null, 'dias' => 2200],
    'fundador' => ['nome' => 'Fundador', 'meses' => 12, 'dias' => 400],
    'essencial' => ['nome' => 'Essencial', 'meses' => 12, 'dias' => 400],
    'plus' => ['nome' => 'Plus', 'meses' => 36, 'dias' => 1130],
    'premium' => ['nome' => 'Premium', 'meses' => null, 'dias' => 2200],
];
const VV_VAGAS_FUNDADOR = 100;

function suporte(): string
{
    return (string)(cfg('email_suporte') ?: 'suporte@vendasview.com');
}

function acesso_ativo(array $u): bool
{
    if (($u['plano'] ?? 'dona') === 'dona') {
        return true;
    }
    if (!empty($u['acesso_ate'])) { // cancelou: vale até o fim do período já pago
        return (int)$u['acesso_ate'] > time();
    }
    return ($u['situacao'] ?? '') === 'ativo';
}

function dias_iniciais(int $uid): int
{
    $s = db()->prepare('SELECT plano FROM usuarios WHERE id=?');
    $s->execute([$uid]);
    return PLANOS[(string)$s->fetchColumn()]['dias'] ?? 400;
}

/** Descobre o plano pela oferta (config 'planos_por_oferta') ou pelo nome do plano/oferta na Hotmart. */
function plano_da_compra(array $d): string
{
    $oferta = (string)($d['purchase']['offer']['code'] ?? '');
    $mapa = (array)(cfg('planos_por_oferta') ?? []);
    if ($oferta !== '' && isset($mapa[$oferta], PLANOS[$mapa[$oferta]])) {
        return $mapa[$oferta];
    }
    $txt = mb_strtolower(implode(' ', [
        $d['subscription']['plan']['name'] ?? '', $d['purchase']['offer']['name'] ?? '',
        $d['purchase']['origin']['sck'] ?? '', $d['purchase']['origin']['src'] ?? '', $d['purchase']['origin']['xcod'] ?? '',
    ]));
    foreach (['fundador', 'premium', 'plus', 'essencial'] as $p) {
        if (strpos($txt, $p) !== false) {
            return $p;
        }
    }
    return 'essencial';
}

/**
 * Recebe o aviso da Hotmart (webhook 2.0) de uma compra do próprio VendasView.
 * Compra aprovada: cria ou reativa o cliente e manda o e-mail de acesso.
 * Reembolso, chargeback: tira o acesso na hora. Assinatura cancelada: vale até o fim do período pago.
 * Pagamento atrasado (PURCHASE_DELAYED): o acesso segue por mais TOLERANCIA_ATRASO; vencida a assinatura
 * (PURCHASE_EXPIRED), sai na hora. Uma nova aprovação devolve o acesso. Vale também para o fim do teste grátis.
 * Devolve o que foi feito (para o log e os testes).
 */
const TOLERANCIA_ATRASO = 3 * 86400; // dias de acesso depois de um pagamento recusado (inclui o 1º após o teste grátis)

function receber_compra_hotmart(array $j, string $hottok, string $chave = ''): string
{
    $esperado = (string)cfg('hotmart_hottok');
    $porHottok = $esperado !== '' && hash_equals($esperado, $hottok);
    $porChave = $chave !== '' && hash_equals(segredo_compras(), $chave);
    if (!$porHottok && !$porChave) {
        throw new DomainException('chave');
    }
    $evento = strtoupper((string)($j['event'] ?? ''));
    $d = (array)($j['data'] ?? []);
    $prod = (string)($d['product']['id'] ?? '');
    $meu = (string)(cfg('produto_hotmart') ?? '9132944');
    if ($meu !== '' && $prod !== $meu) {
        return 'outro produto';
    }
    $email = strtolower(trim((string)($d['buyer']['email'] ?? $d['subscriber']['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'sem e-mail';
    }
    $eid = (string)($j['id'] ?? '');
    if ($eid === '') {
        $eid = hash('sha256', json_encode($j));
    }
    $transacao = (string)($d['purchase']['transaction'] ?? '');
    $plano = plano_da_compra($d);
    $pdo = db();
    try {
        $pdo->prepare('INSERT INTO compras (evento_id, evento, email, transacao, plano, criado) VALUES (?,?,?,?,?,?)')
            ->execute([mb_substr($eid, 0, 80), mb_substr($evento, 0, 40), $email, mb_substr($transacao, 0, 64), $plano, time()]);
    } catch (PDOException $e) {
        return 'repetido'; // a Hotmart reenvia o mesmo aviso; só vale uma vez
    }
    $s = $pdo->prepare('SELECT * FROM usuarios WHERE email=?');
    $s->execute([$email]);
    $u = $s->fetch() ?: null;
    if ($u && ($u['plano'] ?? '') === 'dona') {
        return 'dona';
    }
    $codigo = codigo_assinatura($d, $email);
    $aprovada = in_array($evento, ['PURCHASE_APPROVED', 'PURCHASE_COMPLETE'], true);
    $retirada = in_array($evento, ['PURCHASE_REFUNDED', 'PURCHASE_CHARGEBACK', 'PURCHASE_PROTEST'], true);
    $cancelada = $evento === 'SUBSCRIPTION_CANCELLATION' || ($evento === 'PURCHASE_CANCELED' && !empty($d['subscription']));
    $atrasada = $evento === 'PURCHASE_DELAYED';
    $vencida = $evento === 'PURCHASE_EXPIRED';
    if (!$aprovada && !$retirada && !$cancelada && !$atrasada && !$vencida) {
        return 'ignorado ' . $evento;
    }
    if (!$u) {
        if (!$aprovada) {
            return 'sem cliente';
        }
        $nome = trim((string)($d['buyer']['name'] ?? ''));
        $nome = $nome !== '' ? explode(' ', $nome)[0] : '';
        $pdo->prepare("INSERT INTO usuarios (email, nome, empresas, criado, plano, situacao, acesso_ate) VALUES (?,?,?,?,?, 'ativo', NULL)")
            ->execute([$email, $nome, '[]', time(), $plano]);
        $uid = (int)$pdo->lastInsertId();
        gravar_assinatura($uid, $codigo, $plano, 'ativo', null, $transacao);
        email_de_acesso($email, $nome);
        avisar_fundadores($plano);
        return 'novo ' . $plano;
    }
    $uid = (int)$u['id'];
    adotar_assinatura_antiga($uid, $email, $codigo);
    $estava = acesso_ativo($u);
    $planoAntes = (string)$u['plano'];
    if ($aprovada) {
        gravar_assinatura($uid, $codigo, $plano, 'ativo', null, $transacao);
    } else {
        $a = $pdo->prepare('SELECT * FROM assinaturas WHERE codigo=?');
        $a->execute([$codigo]);
        $atual = $a->fetch() ?: null;
        if (!$atual) {
            return 'assinatura desconhecida';
        }
        if ($retirada) {
            gravar_assinatura($uid, $codigo, (string)$atual['plano'], 'retirada', time(), $transacao);
        } elseif ($atrasada || $vencida) {
            if ($atual['situacao'] === 'retirada') {
                return 'já sem acesso';
            }
            $ate = $vencida ? time() : time() + TOLERANCIA_ATRASO;
            if ($atual['situacao'] !== 'ativo' && (int)$atual['acesso_ate'] < $ate) {
                $ate = (int)$atual['acesso_ate']; // já cancelada antes: não estica o prazo
            }
            gravar_assinatura($uid, $codigo, (string)$atual['plano'], 'atrasada', $ate, $transacao);
        } else {
            $prox = (float)($d['date_next_charge'] ?? $d['subscription']['date_next_charge'] ?? 0) / 1000;
            $ate = $prox > time() ? (int)$prox : time();
            gravar_assinatura($uid, $codigo, (string)$atual['plano'], 'cancelada', $ate, $transacao);
        }
    }
    $r = recalcular_acesso($uid);
    if ($aprovada) {
        if ((PLANOS[$r['plano']]['dias'] ?? 0) > (PLANOS[$planoAntes]['dias'] ?? 0)) { // mais histórico: busca de novo
            $pdo->prepare('UPDATE conexoes SET inicial_ok=0, precisa_sync=1 WHERE usuario_id=?')->execute([$uid]);
        }
        if (!$estava) {
            email_de_acesso($email, (string)$u['nome']);
        }
        return ($estava ? 'renovado ' : 'reativado ') . $r['plano'];
    }
    if ($r['ativo'] && $r['acesso_ate'] === null) {
        return 'outra assinatura segue ativa (' . $r['plano'] . ')';
    }
    if ($retirada) {
        return 'acesso retirado';
    }
    if ($atrasada || $vencida) {
        return $r['ativo'] ? 'atrasada, acesso até ' . date('d/m/Y', (int)$r['acesso_ate']) : 'vencida, acesso retirado';
    }
    return 'cancelado até ' . date('d/m/Y', (int)$r['acesso_ate']);
}

/** Código que identifica a assinatura do aviso: o do assinante na Hotmart; sem ele, uma linha por e-mail. */
function codigo_assinatura(array $d, string $email): string
{
    $c = (string)($d['subscription']['subscriber']['code'] ?? $d['subscriber']['code'] ?? '');
    return $c !== '' ? 'hm:' . mb_substr($c, 0, 100) : 'u:' . $email;
}

function gravar_assinatura(int $uid, string $codigo, string $plano, string $situacao, ?int $ate, string $transacao): void
{
    db()->prepare('DELETE FROM assinaturas WHERE codigo=?')->execute([$codigo]);
    db()->prepare('INSERT INTO assinaturas (codigo, usuario_id, plano, situacao, acesso_ate, transacao, atualizado) VALUES (?,?,?,?,?,?,?)')
        ->execute([$codigo, $uid, $plano, $situacao, $ate, mb_substr($transacao, 0, 64), time()]);
}

/** Cliente de antes das assinaturas separadas: a primeira assinatura de verdade que chega assume a linha "u:<e-mail>". */
function adotar_assinatura_antiga(int $uid, string $email, string $codigo): void
{
    if (strpos($codigo, 'hm:') !== 0) {
        return;
    }
    $s = db()->prepare('SELECT COUNT(*) FROM assinaturas WHERE codigo=?');
    $s->execute([$codigo]);
    if ((int)$s->fetchColumn() === 0) {
        db()->prepare('UPDATE assinaturas SET codigo=? WHERE codigo=? AND usuario_id=?')->execute([$codigo, 'u:' . $email, $uid]);
    }
}

/**
 * Acesso do cliente = o melhor entre as assinaturas dele: ativa sem prazo vence; senão, a que vale até mais tarde.
 * O plano é o de mais histórico entre as que ainda dão acesso. Sem nenhuma, as sessões caem na hora.
 */
function recalcular_acesso(int $uid, ?int $agora = null): array
{
    $s = db()->prepare('SELECT * FROM assinaturas WHERE usuario_id=?');
    $s->execute([$uid]);
    $agora = $agora ?? time();
    $plano = '';
    $semPrazo = false;
    $ate = 0;
    $ultimoPlano = 'essencial';
    foreach ($s->fetchAll() as $a) {
        $ultimoPlano = (string)$a['plano'];
        $vale = $a['situacao'] === 'ativo' || ((int)$a['acesso_ate'] > $agora && in_array($a['situacao'], ['cancelada', 'atrasada'], true));
        if (!$vale) {
            continue;
        }
        if ($a['situacao'] === 'ativo') {
            $semPrazo = true;
        } else {
            $ate = max($ate, (int)$a['acesso_ate']);
        }
        if ($plano === '' || (PLANOS[$a['plano']]['dias'] ?? 0) > (PLANOS[$plano]['dias'] ?? 0)) {
            $plano = (string)$a['plano'];
        }
    }
    $ativo = $semPrazo || $ate > $agora;
    $acessoAte = $semPrazo ? null : ($ativo ? $ate : $agora);
    db()->prepare('UPDATE usuarios SET plano=?, situacao=?, acesso_ate=? WHERE id=?')
        ->execute([$plano ?: $ultimoPlano, $ativo ? 'ativo' : 'cancelado', $acessoAte, $uid]);
    if (!$ativo) {
        db()->prepare('DELETE FROM sessoes WHERE usuario_id=?')->execute([$uid]);
    }
    return ['ativo' => $ativo, 'plano' => $plano ?: $ultimoPlano, 'acesso_ate' => $acessoAte];
}

/** Roda pelo cron: refaz o plano de quem teve uma assinatura cancelada vencendo nos últimos 2 dias. */
function recalcular_vencidas(?int $agora = null): int
{
    $agora = $agora ?? time();
    $s = db()->prepare("SELECT DISTINCT usuario_id FROM assinaturas WHERE situacao IN ('cancelada','atrasada') AND acesso_ate <= ? AND acesso_ate > ?");
    $s->execute([$agora, $agora - 2 * 86400]);
    $n = 0;
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        recalcular_acesso((int)$uid, $agora);
        $n++;
    }
    return $n;
}

function email_de_acesso(string $email, string $nome): void
{
    // Texto: seção 5 de textos-produto-hotmart.md (Ad Creative Strategist + Content Creator + Offer & Lead Gen Strategist).
    enviar_email($email, 'Seu acesso ao VendasView está liberado',
        'Olá' . ($nome !== '' ? ', ' . $nome : '') . "! Que bom ter você no VendasView.\n\n" .
        "Para começar, são 3 passos:\n\n" .
        "1. Acesse vendasview.com/app\n" .
        "2. Entre com o mesmo e-mail que você usou na compra. Vamos mandar um código de acesso para ele.\n" .
        "3. Conecte sua conta Hotmart ou Kiwify. O passo a passo na tela guia você do início ao fim.\n\n" .
        "A conexão é só de leitura: o VendasView vê suas vendas, mas não muda nada na sua conta.\n\n" .
        'Ficou com alguma dúvida? Veja a página de ajuda em https://vendasview.com/ajuda ou escreva para ' . suporte() . " que a gente ajuda.\n\nUm abraço,\nEquipe VendasView");
}

function fundadores_vendidos(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM usuarios WHERE plano='fundador'")->fetchColumn();
}

/** Avisa a dona quando as vagas de Fundador estão acabando (a Hotmart não trava sozinha). */
function avisar_fundadores(string $plano): void
{
    $para = (string)(cfg('email_avisos') ?: (((array)cfg('usuarios_iniciais'))[0]['email'] ?? ''));
    if ($plano !== 'fundador' || $para === '') {
        return;
    }
    $n = fundadores_vendidos();
    if ($n === 90 || $n >= VV_VAGAS_FUNDADOR) {
        try {
            enviar_email($para, "VendasView: $n de " . VV_VAGAS_FUNDADOR . ' vagas de Fundador vendidas',
                $n >= VV_VAGAS_FUNDADOR
                    ? "As vagas de Fundador acabaram ($n vendidas). Desative a oferta Fundador na Hotmart agora para não vender além das " . VV_VAGAS_FUNDADOR . '.'
                    : "Já foram $n vagas de Fundador. Faltam " . (VV_VAGAS_FUNDADOR - $n) . '. Quando chegar a ' . VV_VAGAS_FUNDADOR . ', desative a oferta na Hotmart.');
        } catch (Throwable $e) {
            error_log('VendasView aviso fundadores: ' . $e->getMessage());
        }
    }
}

/** Chave secreta do endereço de aviso de compras. Criada sozinha na primeira vez, guardada no banco. */
function segredo_compras(): string
{
    $v = db()->query("SELECT valor FROM vv_meta WHERE chave='segredo_compras'")->fetchColumn();
    if (!$v) {
        $v = bin2hex(random_bytes(20));
        gravar_meta(db(), 'segredo_compras', $v);
    }
    return (string)$v;
}

function url_compras(): string
{
    return rtrim((string)cfg('url_app'), '/') . '/compra.php?k=' . segredo_compras();
}

/* ---------- Sequência de e-mails da calculadora (textos: copy-base, seção 6) ---------- */

const VV_SEQ_DIAS = [1, 3, 5, 7, 10]; // e-mails 1 a 5, em dias depois do cadastro

function arquivo_calculadora(): string
{
    return (string)(cfg('arquivo_calculadora') ?: dirname(__DIR__) . '/lista-espera/calculadora.csv');
}

function segredo_sequencia(): string
{
    $v = db()->query("SELECT valor FROM vv_meta WHERE chave='segredo_sequencia'")->fetchColumn();
    if (!$v) {
        $v = bin2hex(random_bytes(20));
        gravar_meta(db(), 'segredo_sequencia', $v);
    }
    return (string)$v;
}

function token_descadastro(string $email): string
{
    return substr(hash_hmac('sha256', strtolower(trim($email)), segredo_sequencia()), 0, 32);
}

function url_descadastro(string $email): string
{
    $email = strtolower(trim($email));
    return rtrim((string)cfg('url_app'), '/') . '/sair.php?e=' . rawurlencode($email) . '&t=' . token_descadastro($email);
}

/** Tira o e-mail da sequência na hora. Devolve false se o link não confere. */
function descadastrar(string $email, string $token): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || !hash_equals(token_descadastro($email), $token)) {
        return false;
    }
    $s = db()->prepare('SELECT email FROM sequencia WHERE email=?');
    $s->execute([$email]);
    if ($s->fetchColumn()) {
        db()->prepare("UPDATE sequencia SET saiu='descadastro', saiu_em=? WHERE email=?")->execute([time(), $email]);
    } else {
        db()->prepare("INSERT INTO sequencia (email, inicio, passo, saiu, saiu_em) VALUES (?,?,5,'descadastro',?)")
            ->execute([$email, time(), time()]);
    }
    return true;
}

/** Lê as linhas novas do calculadora.csv (o lista.php do site grava lá) e põe na sequência. */
function sequencia_importar(?int $agora = null): int
{
    $agora = $agora ?? time();
    $arq = arquivo_calculadora();
    if (!is_file($arq)) {
        return 0;
    }
    $pos = (int)(db()->query("SELECT valor FROM vv_meta WHERE chave='seq_csv_pos'")->fetchColumn() ?: 0);
    $tam = filesize($arq);
    if ($pos > $tam) {
        $pos = 0; // arquivo foi trocado
    }
    $fp = fopen($arq, 'r');
    if (!$fp) {
        return 0;
    }
    fseek($fp, $pos);
    $n = 0;
    $ins = db()->prepare('INSERT INTO sequencia (email, inicio, passo, saiu, saiu_em) VALUES (?,?,0,?,?)');
    $ja = db()->prepare('SELECT 1 FROM sequencia WHERE email=?');
    while (($l = fgetcsv($fp, 0, ';')) !== false) {
        $pos = ftell($fp);
        if (count($l) < 3) {
            continue;
        }
        $data = preg_replace('/^\xEF\xBB\xBF/', '', (string)$l[0]);
        $email = strtolower(ltrim(trim((string)$l[2]), "'"));
        $quando = strtotime($data);
        if (!$quando || !filter_var($email, FILTER_VALIDATE_EMAIL) || (($l[5] ?? '') !== 'calculadora')) {
            continue; // cabeçalho ou linha da lista de espera
        }
        $ja->execute([$email]);
        if ($ja->fetchColumn()) {
            continue; // não recomeça para quem já está (ou já saiu)
        }
        $velho = $quando < $agora - 12 * 86400; // chegou tarde demais para a série
        $ins->execute([$email, $quando, $velho ? 'antigo' : null, $velho ? $agora : null]);
        $n++;
    }
    fclose($fp);
    gravar_meta(db(), 'seq_csv_pos', (string)$pos);
    return $n;
}

/** Já é cliente (ou comprou)? Então sai da sequência. */
function e_cliente(string $email): bool
{
    $s = db()->prepare('SELECT 1 FROM usuarios WHERE email=? UNION SELECT 1 FROM compras WHERE email=?');
    $s->execute([$email, $email]);
    return (bool)$s->fetchColumn();
}

/** Texto do e-mail $n (1 a 5) da sequência: [assunto, corpo]. */
function sequencia_email(int $n, string $email): array
{
    $site = 'https://vendasview.com';
    $u = function (string $caminho, string $ancora = '') use ($site, $n) {
        return $site . $caminho . '?utm_source=email&utm_medium=sequencia&utm_campaign=vv_calc&utm_content=e' . $n . $ancora;
    };
    $vagas = fundadores_vendidos() < VV_VAGAS_FUNDADOR;
    switch ($n) {
        case 1:
            $a = 'Seu número de ontem era uma média';
            $t = "Oi! Ontem você calculou seu líquido e a calculadora mostrou um número. Ele está perto, mas não é exato.\n\n"
               . "Ela usa médias: uma comissão de afiliado, uma parte de coprodução. Só que cada venda sua tem um afiliado diferente, um cupom diferente, às vezes uma moeda diferente. Somando centenas de vendas, a diferença cresce.\n\n"
               . "No VendasView, eu anoto venda por venda, com os dados da própria plataforma. Sem média e sem planilha.\n\n"
               . "Ver como funciona: " . $u('/') . "\n\nÓli";
            break;
        case 2:
            $a = 'Seu coprodutor pediu o extrato do mês';
            $t = "Pergunta rápida: se o seu coprodutor, ou o seu contador, pedisse agora quanto cada coprodutor recebeu no último trimestre, quanto tempo você levaria para responder?\n\n"
               . "No VendasView, essa resposta é o extrato dos coprodutores: uma coluna por coprodutor, venda a venda. Você escolhe o período, confere e copia a tabela para mandar.\n\n"
               . "Vale também se você é o coprodutor: dá para ver quanto recebeu de cada parceria.\n\n"
               . "Ver o painel: " . $u('/demo/') . "\n\nÓli";
            break;
        case 3:
            $a = '"Não quero dar acesso à minha conta"';
            $t = "Faz todo sentido ter esse cuidado. Então vai o que acontece de verdade:\n\n"
               . "- A conexão é só de leitura, pela API oficial da Hotmart e da Kiwify.\n"
               . "- Eu vejo suas vendas. Não altero produto, oferta, preço nem pagamento.\n"
               . "- Você pode apagar a conexão quando quiser.\n\n"
               . "Quer ver antes de conectar? O painel com dados de exemplo está na página, sem cadastro. E, se assinar, são 7 dias de garantia: se não valer, você pede tudo de volta.\n\n"
               . "Ver o painel de exemplo: " . $u('/demo/') . "\n\nÓli\n\n"
               . "O VendasView é uma ferramenta independente, sem vínculo com a Hotmart nem com a Kiwify.";
            break;
        case 4:
            $a = 'O produto que mais vende x o que mais deixa';
            $t = "Um exemplo (valores de exemplo): o Curso A vendeu R$ 12 mil, mas quase tudo veio de afiliado e tem coprodução. Ficaram R$ 4 mil. A Mentoria B vendeu R$ 8 mil e é só sua. Ficaram R$ 7 mil.\n\n"
               . "Olhando o faturamento, o Curso A ganha. Olhando o líquido, a Mentoria B ganha.\n\n"
               . "Não estou dizendo qual produto você deve priorizar. Estou dizendo que, com o líquido por produto na tela, a decisão fica com você e com o número certo.\n\n"
               . ($vagas
                   ? "Para começar: Fundador, R$ 297 por ano e renovando sempre a R$ 297 enquanto você assinar (o anual normal é R$ 397; só 100 vagas), ou Essencial, R$ 47/mês. Os dois com 12 meses de histórico.\n\n"
                   : "As 100 vagas de Fundador já foram. Hoje você começa pelo Essencial: R$ 47/mês, com 12 meses de histórico.\n\n")
               . "Escolher meu plano: " . $u('/', '#planos') . "\n\nÓli";
            break;
        default:
            $a = $vagas ? 'R$ 297 por ano, para sempre (ainda tem vaga)' : 'Último e-mail desta série';
            $t = "Este é o último e-mail sobre o assunto. Prometo.\n\n"
               . "Se você ainda não sabe quanto ficou com você no mês passado, o VendasView mostra isso no primeiro acesso, com os números da sua conta.\n\n"
               . ($vagas
                   ? "As 100 vagas de Fundador ainda não acabaram. Fundador paga R$ 297 por ano e renova sempre a R$ 297, enquanto continuar assinando. O anual normal é R$ 397, então são R$ 100 a menos todo ano. Quando as vagas acabarem, esse preço não volta.\n\n"
                   : "O Essencial sai por R$ 47/mês. Se você já sabe que vai usar o ano todo, o anual sai mais em conta que 12 mensalidades.\n\n")
               . "E são 7 dias de garantia. Assina, conecta, olha, decide.\n\n"
               . "Ver meu líquido real: " . $u('/', '#planos') . "\n\n"
               . "Bruto é o que você vende. Líquido é o que fica.\nÓli no líquido.";
    }
    $t .= "\n\n--\nNão quer mais receber os e-mails da Óli? Um clique e você sai na hora: " . url_descadastro($email);
    return [$a, $t];
}

/** Roda pelo cron: importa quem entrou e manda o próximo e-mail de quem está na vez (um por envio). */
function sequencia_rodar(?int $agora = null): array
{
    $agora = $agora ?? time();
    $res = [];
    $novos = sequencia_importar($agora);
    if ($novos) {
        $res[] = "sequencia: $novos novo(s)";
    }
    $de = (string)(cfg('email_sequencia') ?: 'contato@vendasview.com');
    $s = db()->prepare('SELECT * FROM sequencia WHERE saiu IS NULL AND passo < ? ORDER BY inicio LIMIT 300');
    $s->execute([count(VV_SEQ_DIAS)]);
    foreach ($s->fetchAll() as $r) {
        $email = (string)$r['email'];
        $k = (int)$r['passo'];
        if (e_cliente($email)) {
            db()->prepare("UPDATE sequencia SET saiu='comprou', saiu_em=? WHERE email=?")->execute([$agora, $email]);
            continue;
        }
        if ($agora < (int)$r['inicio'] + VV_SEQ_DIAS[$k] * 86400) {
            continue;
        }
        if ($r['ultimo_envio'] !== null && $agora - (int)$r['ultimo_envio'] < 20 * 3600) {
            continue; // nunca dois no mesmo dia, mesmo se o cron atrasou
        }
        // Marca antes de mandar: se algo falhar no meio, ninguém recebe o mesmo e-mail duas vezes.
        $up = db()->prepare('UPDATE sequencia SET passo=?, ultimo_envio=? WHERE email=? AND passo=?');
        $up->execute([$k + 1, $agora, $email, $k]);
        if ($up->rowCount() !== 1) {
            continue;
        }
        [$assunto, $texto] = sequencia_email($k + 1, $email);
        $sair = url_descadastro($email);
        try {
            enviar_email($email, $assunto, $texto, ['nome' => 'Óli, do VendasView', 'de' => $de, 'cabecalhos' => [
                "Reply-To: $de", "List-Unsubscribe: <$sair>, <mailto:$de?subject=SAIR>", 'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
            ]]);
            $res[] = 'sequencia: e-mail ' . ($k + 1) . ' enviado';
        } catch (Throwable $e) {
            $res[] = 'sequencia: falhou o e-mail ' . ($k + 1) . ': ' . $e->getMessage();
        }
    }
    return $res;
}
