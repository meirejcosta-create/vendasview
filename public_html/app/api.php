<?php
// VendasView: API do app (o código fica em ../../vendasview-app, fora do public_html)
declare(strict_types=1);

$lib = getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
require $lib;
ini_set('log_errors', '1');
ini_set('error_log', dirname($lib) . '/erros.log');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function responder(int $code, array $corpo): void
{
    http_response_code($code);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
}

function corpo(): array
{
    $j = json_decode((string)file_get_contents('php://input'), true);
    return is_array($j) ? $j : [];
}

function https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function por_cookie(string $token, int $exp): void
{
    setcookie(VV_COOKIE, $token, [
        'expires' => $exp, 'path' => '/app/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

$acao = (string)($_GET['acao'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

// Proteção contra envio de outro site: todo POST precisa do cabeçalho X-VV.
if ($metodo === 'POST' && ($_SERVER['HTTP_X_VV'] ?? '') !== '1') {
    responder(403, ['erro' => 'Pedido recusado.']);
}

try {
    $token = $_COOKIE[VV_COOKIE] ?? null;
    switch ("$metodo $acao") {
        case 'POST codigo':
            pedir_codigo((string)(corpo()['email'] ?? ''), $ip);
            responder(200, ['ok' => true]);

        case 'POST entrar':
            if (!limite('entrar:' . $ip, 30, 3600)) {
                responder(429, ['erro' => 'Muitas tentativas. Espere um pouco.']);
            }
            $c = corpo();
            [$tok, $exp] = entrar((string)($c['email'] ?? ''), (string)($c['codigo'] ?? ''));
            por_cookie($tok, $exp);
            responder(200, ['ok' => true]);

        case 'POST sair':
            sair($token);
            por_cookie('', time() - 3600);
            responder(200, ['ok' => true]);
    }

    $u = usuario_da_sessao($token);
    if (!$u) {
        responder(401, ['erro' => 'Entre de novo.']);
    }

    switch ("$metodo $acao") {
        case 'GET eu':
            $cons = array_map(fn($c) => [
                'plataforma' => $c['plataforma'], 'status' => $c['status'], 'erro' => $c['erro'],
                'ultima_sync' => $c['ultima_sync'] ? (int)$c['ultima_sync'] : null,
                'sincronizando' => (bool)$c['precisa_sync'] || !$c['inicial_ok'],
                'webhook' => rtrim((string)cfg('url_app'), '/') . '/webhook.php?id=' . $c['webhook_id'],
            ], conexoes_do_usuario((int)$u['id']));
            responder(200, ['email' => $u['email'], 'nome' => $u['nome'], 'conexoes' => $cons, 'eduzz' => eduzz_disponivel(),
                'compras' => ($u['plano'] ?? 'dona') === 'dona' ? ['url' => url_compras(), 'fundadores' => fundadores_vendidos()] : null,
                'quem' => quem_sou_eu((int)$u['id'])]);

        case 'POST quem':
            if (!limite('quem:' . $u['id'], 20, 3600)) {
                responder(429, ['erro' => 'Muitas tentativas. Espere um pouco.']);
            }
            responder(200, ['ok' => true, 'refazendo' => confirmar_dono((int)$u['id'], (string)(corpo()['id'] ?? ''))]);

        case 'POST conectar':
            if (!limite('conectar:' . $u['id'], 10, 3600)) {
                responder(429, ['erro' => 'Muitas tentativas. Espere um pouco.']);
            }
            $c = corpo();
            if (($c['plataforma'] ?? 'hotmart') === 'kiwify') {
                salvar_conexao_kiwify((int)$u['id'], (string)($c['client_id'] ?? ''), (string)($c['client_secret'] ?? ''), (string)($c['account_id'] ?? ''));
            } else {
                salvar_conexao_hotmart((int)$u['id'], (string)($c['client_id'] ?? ''), (string)($c['client_secret'] ?? ''), (string)($c['basic'] ?? ''));
            }
            responder(200, ['ok' => true]);

        case 'POST atualizar':
            db()->prepare('UPDATE conexoes SET precisa_sync=1 WHERE usuario_id=?')->execute([$u['id']]);
            responder(200, ['ok' => true]);

        case 'GET dados':
            responder(200, dados_do_painel($u));
    }
    responder(404, ['erro' => 'Não encontrado.']);
} catch (DomainException $e) {
    responder(400, ['erro' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('VendasView: ' . get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    responder(500, ['erro' => 'Algo deu errado do nosso lado. Tente de novo em instantes.']);
}
