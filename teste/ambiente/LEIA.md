# Ambiente de testes do VendasView (dados fictícios)

Uma cópia completa do sistema que roda no seu computador. Banco SQLite próprio, Hotmart, Kiwify, Eduzz e
e-mail de mentira. Não fala com a produção nem com as plataformas de verdade, e não tem dados reais.

## Precisa de
PHP 7.4 ou mais novo com pdo_sqlite, curl e openssl. Para os testes automáticos: Node 18+ e Playwright com Chromium.

## Subir o app
    bash teste/ambiente/iniciar.sh
Abra http://127.0.0.1:8781/app/ e siga as instruções que aparecem no terminal:
- Entrar com dona@exemplo.com. O código aparece com `bash teste/ambiente/caixa.sh`.
- Hotmart: cole `Basic Y2lkLWNlcnRvOnNlYy1jZXJ0bw==` (errado: `Y2lkLWNlcnRvOmVycmFkbw==`).
- Kiwify: Client ID `kid-certo`, Client Secret `ksec-certo`, Account ID `ACC-EU`.
- Eduzz: botão Conectar Eduzz (autoriza na hora).
A sincronização roda a cada 15 segundos (no servidor real, 10 minutos).

## Simular compras do VendasView
    php teste/ambiente/simular_compra.php PURCHASE_APPROVED ana@exemplo.com plus
    php teste/ambiente/simular_compra.php SUBSCRIPTION_CANCELLATION ana@exemplo.com plus 20
    php teste/ambiente/simular_compra.php PURCHASE_REFUNDED ana@exemplo.com
Depois tente entrar com ana@exemplo.com e veja o resultado em caixa.sh.

## Testes automáticos (120 verificações)
    NODE_PATH=$(npm root -g) bash teste/rodar.sh

## O que fica de fora
O config.php do servidor, a chave de criptografia, senhas, tokens e qualquer dado real.
