<?php
// Ambiente de testes para auditoria: só dados fictícios, banco SQLite local, Hotmart/Kiwify/Eduzz de mentira.
// Nada aqui fala com a produção nem com as plataformas de verdade.
$dados = __DIR__ . '/dados';
return [
    'db_dsn' => 'sqlite:' . $dados . '/auditoria.sqlite', 'db_user' => null, 'db_pass' => null,
    'chave' => '', 'arquivo_chave' => $dados . '/chave.key',
    'usuarios_iniciais' => [['email' => 'dona@exemplo.com', 'nome' => 'Dona Teste', 'empresas' => []]],
    'email_de' => 'VendasView <nao-responda@exemplo.com>',
    'url_app' => 'http://127.0.0.1:8781/app',
    'fuso' => 'America/Sao_Paulo',
    // E-mails não saem: a "Mail API" de mentira grava tudo em dados/emails.jsonl (veja teste/ambiente/caixa.sh)
    'mail_api_token' => 'mt-1', 'mail_api_caixa' => 'ACteste', 'mail_api_base' => 'http://127.0.0.1:8782',
    'hotmart_auth' => 'http://127.0.0.1:8782',
    'hotmart_api' => 'http://127.0.0.1:8782',
    'kiwify_api' => 'http://127.0.0.1:8782/kiwify/v1',
    'eduzz_client_id' => 'ecid', 'eduzz_client_secret' => 'esec',
    'eduzz_accounts' => 'http://127.0.0.1:8782/eduzz-accounts', 'eduzz_accounts_api' => 'http://127.0.0.1:8782/eduzz-accounts',
    'eduzz_api' => 'http://127.0.0.1:8782/eduzz-api',
    // Venda do próprio VendasView (para simular compra, reembolso, cancelamento)
    'produto_hotmart' => '9132944', 'hotmart_hottok' => 'hottok-de-teste',
    'email_suporte' => 'suporte@exemplo.com', 'email_avisos' => 'dona@exemplo.com',
];
