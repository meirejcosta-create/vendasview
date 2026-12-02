<?php
// VendasView: link de descadastro dos e-mails da calculadora. Tira a pessoa na hora.
declare(strict_types=1);
require getenv('VV_LIB') ?: dirname(__DIR__, 2) . '/vendasview-app/lib.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$email = (string)($_GET['e'] ?? $_POST['e'] ?? '');
$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
try {
    $ok = descadastrar($email, $token);
} catch (Throwable $e) {
    $ok = false;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // "cancelar inscrição" do Gmail e de outros (um clique)
    http_response_code($ok ? 200 : 400);
    exit;
}
$msg = $ok ? 'Pronto, você não vai mais receber os e-mails da Óli sobre a calculadora.' : 'Este link não funcionou. Responda qualquer e-mail nosso com SAIR que a gente tira você da lista.';
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>VendasView</title>
<style>body{margin:0;background:#fdf8ec;color:#2a2418;font:17px/1.5 system-ui,sans-serif;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:16px}main{max-width:440px;background:#fff;border:1px solid #e8d9b0;border-radius:18px;padding:26px}a{color:#8a6a1f;font-weight:700}</style></head>
<body><main><p><?= htmlspecialchars($msg) ?></p><p><a href="https://vendasview.com">Voltar ao VendasView</a></p></main></body></html>
