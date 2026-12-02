<?php
// VendasView: conectar a Eduzz pelo login da própria Eduzz (OAuth). Ida: manda para a Eduzz. Volta: recebe ?code=.
declare(strict_types=1);
$lib = getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
require $lib;
ini_set('log_errors', '1');
ini_set('error_log', dirname($lib) . '/erros.log');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function voltar(string $q): void
{
    header('Location: ./' . $q, true, 302);
    exit;
}

function cookie_eduzz(string $v, int $exp): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('vv_eduzz', $v, ['expires' => $exp, 'path' => '/app/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

try {
    $u = usuario_da_sessao($_COOKIE[VV_COOKIE] ?? null);
    if (!$u) {
        voltar('');
    }
    if (!eduzz_disponivel()) {
        voltar('?erro=' . rawurlencode('A conexão com a Eduzz ainda não foi liberada. Tente mais tarde.'));
    }
    $code = (string)($_GET['code'] ?? '');
    if ($code === '') {
        // Ida: marca que foi esta pessoa, neste navegador, que pediu (a Eduzz não devolve "state").
        $marca = bin2hex(random_bytes(16));
        db()->prepare('INSERT INTO limites (chave, criado) VALUES (?,?)')->execute(['eduzz:' . $u['id'] . ':' . $marca, time()]);
        cookie_eduzz($marca, time() + 900);
        header('Location: ' . eduzz_url_login(), true, 302);
        exit;
    }
    $marca = (string)($_COOKIE['vv_eduzz'] ?? '');
    $s = db()->prepare('SELECT COUNT(*) FROM limites WHERE chave=? AND criado > ?');
    $s->execute(['eduzz:' . $u['id'] . ':' . $marca, time() - 900]);
    if (!preg_match('/^[a-f0-9]{32}$/', $marca) || !(int)$s->fetchColumn()) {
        voltar('?erro=' . rawurlencode('A autorização da Eduzz demorou ou veio de outro lugar. Clique em Conectar Eduzz de novo.'));
    }
    db()->prepare('DELETE FROM limites WHERE chave=?')->execute(['eduzz:' . $u['id'] . ':' . $marca]);
    cookie_eduzz('', time() - 3600);
    conectar_eduzz((int)$u['id'], $code);
    voltar('?ligada=eduzz');
} catch (DomainException $e) {
    voltar('?erro=' . rawurlencode($e->getMessage()));
} catch (Throwable $e) {
    error_log('VendasView eduzz: ' . get_class($e) . ': ' . $e->getMessage());
    voltar('?erro=' . rawurlencode('Não deu para conectar a Eduzz agora. Tente de novo em instantes.'));
}
