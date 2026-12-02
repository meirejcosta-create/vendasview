<?php
// Lista de espera do VendasView: grava em CSV FORA da pasta pública.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
if (!empty($_POST['site'])) { echo '{"ok":true}'; exit; } // robô (campo escondido)
function campo($k, $max) { $v = trim((string)($_POST[$k] ?? '')); $v = preg_replace('/[\r\n\t]+/', ' ', $v); return mb_substr($v, 0, $max); }
$nome = campo('nome', 120); $email = campo('email', 160); $whats = campo('whatsapp', 30); $plat = campo('plataforma', 20);
$plats = ['Hotmart','Kiwify','Eduzz','Monetizze','Outra'];
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($plat, $plats, true)) {
  http_response_code(422); echo json_encode(['ok'=>false,'erro'=>'Confira os campos e tente de novo.']); exit;
}
$dir = dirname(__DIR__) . '/lista-espera';
if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
$arq = $dir . '/lista.csv';
// evita fórmulas no Excel
$seg = function($s){ return preg_match('/^[=+\-@]/', $s) ? "'".$s : $s; };
$novo = !file_exists($arq);
$fp = @fopen($arq, 'a');
if (!$fp) { http_response_code(500); echo json_encode(['ok'=>false,'erro'=>'Não foi possível enviar agora. Tente de novo em instantes.']); exit; }
flock($fp, LOCK_EX);
if ($novo) { fwrite($fp, "\xEF\xBB\xBF"); fputcsv($fp, ['data','nome','email','whatsapp','plataforma'], ';'); }
fputcsv($fp, [date('Y-m-d H:i:s'), $seg($nome), $seg(strtolower($email)), $seg($whats), $plat], ';');
flock($fp, LOCK_UN); fclose($fp);
echo '{"ok":true}';
