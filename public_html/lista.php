<?php
// VendasView: recebe e-mails da lista de espera (nome+plataforma) e da calculadora (só e-mail).
// Grava em CSV FORA da pasta pública. Para a calculadora, envia na hora o e-mail 0 (copy-base, seção 6).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
if (!empty($_POST['site'])) { echo '{"ok":true}'; exit; } // robô (campo escondido)
function campo($k, $max) { $v = trim((string)($_POST[$k] ?? '')); $v = preg_replace('/[\r\n\t]+/', ' ', $v); return mb_substr($v, 0, $max); }
$nome = campo('nome', 120); $email = campo('email', 160); $whats = campo('whatsapp', 30); $plat = campo('plataforma', 20);
$origem = campo('origem', 30) === 'calculadora' ? 'calculadora' : 'lista';
$plats = ['Hotmart','Kiwify','Eduzz','Monetizze','Outra'];
$erro = function(){ http_response_code(422); echo json_encode(['ok'=>false,'erro'=>'Confira os campos e tente de novo.']); exit; };
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $erro();
if ($origem === 'lista' && ($nome === '' || !in_array($plat, $plats, true))) $erro();
if ($origem === 'calculadora') { $nome = ''; $plat = ''; }

$dir = dirname(__DIR__) . '/lista-espera';
if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
$arq = $dir . ($origem === 'calculadora' ? '/calculadora.csv' : '/lista.csv');
$seg = function($s){ return preg_match('/^[=+\-@]/', $s) ? "'".$s : $s; }; // evita fórmulas no Excel
$novo = !file_exists($arq);
$fp = @fopen($arq, 'a');
if (!$fp) { http_response_code(500); echo json_encode(['ok'=>false,'erro'=>'Não foi possível enviar agora. Tente de novo em instantes.']); exit; }
flock($fp, LOCK_EX);
if ($novo) { fwrite($fp, "\xEF\xBB\xBF"); fputcsv($fp, ['data','nome','email','whatsapp','plataforma','origem'], ';'); }
fputcsv($fp, [date('Y-m-d H:i:s'), $seg($nome), $seg(strtolower($email)), $seg($whats), $plat, $origem], ';');
flock($fp, LOCK_UN); fclose($fp);

if ($origem === 'calculadora') {
  // E-mail 0 (texto do copy-base, seção 6, Offer & Lead Gen Strategist). Remetente precisa existir na Hostinger.
  $de = 'contato@vendasview.com';
  $assunto = '=?UTF-8?B?' . base64_encode('De R$ 100, ficaram R$ 30. E nas suas vendas?') . '?=';
  // E-mail 0 reescrito em 06/12 (Content Creator + Offer & Lead Gen): calculadora saiu da página.
  $corpo = "Oi! Aqui é a Óli. Que bom ter você por aqui.\n"
         . "Lembra do exemplo? Numa venda de R$ 100, ficaram R$ 30 com o produtor, depois da taxa, do afiliado e do coprodutor.\n"
         . "O VendasView faz essa conta em cada venda sua e mostra quanto recebeu cada coprodutor, numa tela só.\n"
         . "Veja o painel com dados de exemplo: https://vendasview.com/demo/\n"
         . "Quando quiser ver as suas vendas assim: https://vendasview.com/#planos\n"
         . "Nos próximos dias chegam 5 e-mails curtos sobre líquido, coprodutores e contador.\n\n"
         . "Óli no líquido.\nÓli, do VendasView\n\n"
         . "--\nNão quer mais receber? Responda este e-mail com SAIR.";
  $cab = "From: =?UTF-8?B?" . base64_encode('Óli, do VendasView') . "?= <$de>\r\nReply-To: $de\r\n"
       . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
       . "List-Unsubscribe: <mailto:$de?subject=SAIR>";
  @mail($email, $assunto, $corpo, $cab, "-f$de");
}
echo '{"ok":true}';
