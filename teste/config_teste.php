<?php
$tmp = __DIR__ . '/tmp';
return [
    'db_dsn' => 'sqlite:' . $tmp . '/teste.sqlite', 'db_user' => null, 'db_pass' => null,
    'chave' => base64_encode(str_repeat('k', 32)),
    'usuarios_iniciais' => [['email' => 'dona@exemplo.com', 'nome' => 'Dona Teste', 'empresas' => []]],
    'email_de' => 'VendasView <nao-responda@exemplo.com>',
    'url_app' => 'http://127.0.0.1:8781/app',
    'fuso' => 'America/Sao_Paulo',
    'emails_em_arquivo' => $tmp . '/emails.jsonl',
    'hotmart_auth' => 'http://127.0.0.1:8782',
    'hotmart_api' => 'http://127.0.0.1:8782',
];
