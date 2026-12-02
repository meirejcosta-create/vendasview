<?php
$tmp = __DIR__ . '/tmp';
return [
    'db_dsn' => 'sqlite:' . $tmp . '/teste.sqlite', 'db_user' => null, 'db_pass' => null,
    'chave' => '', 'arquivo_chave' => $tmp . '/chave.key',
    'usuarios_iniciais' => [['email' => 'dona@exemplo.com', 'nome' => 'Dona Teste', 'empresas' => []]],
    'email_de' => 'VendasView <nao-responda@exemplo.com>',
    'url_app' => 'http://127.0.0.1:8781/app',
    'fuso' => 'America/Sao_Paulo',
    'mail_api_token' => 'mt-1', 'mail_api_caixa' => 'ACteste', 'mail_api_base' => 'http://127.0.0.1:8782',
    'hotmart_auth' => 'http://127.0.0.1:8782',
    'hotmart_api' => 'http://127.0.0.1:8782',
    'eduzz_client_id' => 'ecid', 'eduzz_client_secret' => 'esec',
    'eduzz_accounts' => 'http://127.0.0.1:8782/eduzz-accounts', 'eduzz_accounts_api' => 'http://127.0.0.1:8782/eduzz-accounts',
    'eduzz_api' => 'http://127.0.0.1:8782/eduzz-api',
    'kiwify_api' => 'http://127.0.0.1:8782/kiwify/v1',
];
