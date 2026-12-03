<?php
// Copie para config.php (no servidor, FORA do public_html) e preencha.
// Nunca envie o config.php para o GitHub.
return [
    // Banco de dados MySQL da Hostinger (do próprio site, conecta em 127.0.0.1)
    'db_dsn'  => 'mysql:host=127.0.0.1;port=3306;dbname=NOME_DO_BANCO;charset=utf8mb4',
    'db_user' => 'USUARIO_DO_BANCO',
    'db_pass' => 'SENHA_DO_BANCO',

    // Chave para criptografar as credenciais das plataformas. Deixe vazio: o app cria
    // sozinho o arquivo chave.key ao lado do código na primeira vez. Guarde uma cópia dele.
    'chave' => '',

    // Quem pode entrar na etapa 1 (lista fechada). E-mails em minúsculas.
    'usuarios_iniciais' => [
        // ['email' => 'pessoa@exemplo.com', 'nome' => 'Nome'],
    ],

    // Envio dos códigos pela Hostinger Mail API (recomendado). Token criado para UMA caixa só.
    'mail_api_token' => '',
    'mail_api_caixa' => '', // resourceId da caixa, ex.: AC1a2b3c...

    // Remetente se não houver Mail API (mail() do PHP; pode cair no spam)
    'email_de' => 'VendasView <nao-responda@vendasview.com>',

    // Endereço público do app (sem barra no fim)
    'url_app' => 'https://vendasview.com/app',

    // Venda do VendasView pela Hotmart. O endereço de aviso (compra.php?k=...) aparece no rodapé do painel da dona.
    'produto_hotmart' => '9132944',        // só compras deste produto liberam acesso
    'hotmart_hottok' => '',                // opcional: hottok da Hotmart, aceito além da chave do endereço
    'planos_por_oferta' => [               // opcional: código da oferta => fundador|essencial|plus|premium
        // 'abc123xy' => 'fundador',      //  (sem isso, o plano vem do nome do plano na Hotmart)
    ],
    'email_suporte' => 'suporte@vendasview.com',
    'email_avisos' => '',                  // aviso de 90 e 100 vagas de Fundador (vazio = 1º e-mail da lista)
    'link_planos' => 'https://vendasview.com/#planos', // botão de mais histórico no painel

    // Fuso das datas das vendas
    'fuso' => 'America/Sao_Paulo',
];
