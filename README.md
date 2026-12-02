# VendasView

Painel que mostra quanto cada venda deixa no bolso do produtor: quanto ficou com você, com a plataforma (taxas), com coprodutores e com afiliados.

Site: https://vendasview.com · Demonstração: https://vendasview.com/demo/ · App: https://vendasview.com/app/

Plano completo: [VendasView: plano do app de verdade](https://claude.ai/artifact/1LTyb7XE4L2h7xTZb1EVXv)

## Como está montado

Tudo roda na hospedagem Hostinger (PHP + MySQL), sem servidor extra.

| Pasta | Vai para o servidor em | O que é |
| --- | --- | --- |
| `public_html/` | `domains/vendasview.com/public_html/` | Site público, demonstração e o app (`app/`) |
| `servidor/` | `domains/vendasview.com/vendasview-app/` | Código que não pode ficar público: banco, login, Hotmart, robô de sincronização |
| `teste/` | não vai | Teste de ponta a ponta com uma Hotmart de mentira |
| `ferramentas/` | não vai | `montar_app.py` gera `public_html/app/index.html` a partir da demonstração |

- **Login** por código de 6 números enviado por e-mail (sem senha). Na etapa 1 só entra quem está em `usuarios_iniciais` no `config.php`.
- **Hotmart**: a pessoa cola Client ID, Client Secret e Basic (Ferramentas, Credenciais Hotmart). Ficam criptografados (AES-256-GCM, OpenSSL) e nunca voltam para a tela.
- **Kiwify**: a pessoa cola Client ID, Client Secret e Account ID (Kiwify, Apps, API, Criar API Key). Mesma criptografia. A API pública da Kiwify aceita no máximo 90 dias por consulta, então o robô busca de 30 em 30 dias; valores vêm em centavos.
- **Robô** (`servidor/sincronizar.php`): o cron da Hostinger roda a cada 10 minutos. Na primeira vez busca ~13 meses; depois, os últimos 45 dias a cada hora, ou na hora quando chega aviso de venda nova (`app/webhook.php`). Vendas que somem da Hotmart (reembolso, chargeback) saem do painel.
- **Regra do dinheiro (Hotmart)**: você = comissões com o seu ucode; coprodutores = comissões de produtor/coprodutor de outras pessoas; afiliados = comissões de afiliado; Hotmart = bruto menos todas as comissões. Comissão paga em outra moeda é convertida pela taxa que a Hotmart informa.

- **Regra do dinheiro (Kiwify)**: bruto = `payment.charge_amount`; Kiwify (taxas) = bruto menos `payment.net_amount` (taxa + imposto); coprodutores = `revenue_partners` de outras contas; afiliados = `affiliate_commission.amount`; você = sua parte em `revenue_partners` se aparecer, senão líquido menos coprodutores e afiliado. Só entram vendas `paid`/`approved`/`authorized`; reembolso e chargeback saem do painel. Venda com `sale_type` diferente de `producer` é produto de outra conta (aparece em "você é coprodutora").
- **Eduzz**: a pessoa clica em "Conectar Eduzz" e autoriza no login da Eduzz (OAuth, `app/eduzz.php`). Precisa de `eduzz_client_id` e `eduzz_client_secret` no `config.php` (app cadastrado no Console da Eduzz com o endereço de volta `https://vendasview.com/app/eduzz.php` e a permissão `myeduzz_sales_read`); sem eles a aba mostra "em breve". Vendas em `GET /myeduzz/v1/sales` por data de pagamento. Regra: bruto = `grossGain`; você = `netGain`; coprodutores = `partnersGain` (total); afiliados = `affiliatesGain`; Eduzz = o resto. Os nomes dos coprodutores chegam pelo webhook `myeduzz.commission_processed` (o mesmo endereço de aviso da conexão) e valem dali para a frente.
- **Painel**: soma todas as plataformas ligadas e tem o filtro Todas / Hotmart / Kiwify.
- **Clientes (venda do VendasView na Hotmart, produto 9132944)**: a Hotmart avisa cada compra em `app/compra.php?k=<chave>` (o endereço completo aparece no rodapé do painel da dona; a chave é criada sozinha e fica no banco). Compra aprovada cria o cliente e manda o e-mail de acesso; reembolso, chargeback e reclamação tiram o acesso na hora; assinatura cancelada vale até a próxima cobrança. Login só para quem tem acesso ativo.
- **Planos**: Fundador e Essencial veem 12 meses; Plus, 3 anos; Premium, tudo (o robô busca ~6 anos na primeira vez). Subir de plano faz o robô buscar de novo. O plano vem do nome do plano na Hotmart (ou de `planos_por_oferta` no config). A conta da dona (lista `usuarios_iniciais`) não tem limite.
- **Vagas de Fundador**: `app/vagas.php` devolve `{total, vendidas, restantes}` para o contador da página de vendas. Aos 90 e aos 100, a dona recebe e-mail para desativar a oferta (a Hotmart não trava sozinha).
- **Celular**: o app é instalável (`manifest.webmanifest`, `sw.js`, ícones com o logo). No Android, "Instalar app"; no iPhone, Compartilhar > Adicionar à Tela de Início.

## Publicar

1. Criar o banco MySQL na Hostinger e copiar `servidor/config.exemplo.php` para `vendasview-app/config.php` no servidor, preenchido. O `config.php` nunca entra no GitHub.
2. Enviar `servidor/*` para `domains/vendasview.com/vendasview-app/` e `public_html/*` para `domains/vendasview.com/public_html/`.
3. Cron: `*/10 * * * *` → `/usr/bin/php /home/<usuario>/domains/vendasview.com/vendasview-app/sincronizar.php`.

As tabelas são criadas sozinhas no primeiro acesso.

## Testar

```bash
NODE_PATH=$(npm root -g) ./teste/rodar.sh
```

O servidor da Hostinger roda PHP 7.4: o código precisa funcionar nele. Para testar aqui: PHP 7.4+ (pdo_sqlite, curl, openssl), Node e Playwright com Chromium.

## Sequência de e-mails da calculadora

Quem deixa o e-mail na calculadora do site (`lista.php` grava em `lista-espera/calculadora.csv`) recebe o e-mail 0 na hora e, depois, os e-mails 1 a 5 nos dias 1, 3, 5, 7 e 10. Os textos estão no copy-base, seção 6.

- **Quem envia:** o mesmo cron de 10 minutos (`sincronizar.php` chama `sequencia_rodar()`). O remetente é "Óli, do VendasView" <contato@vendasview.com>, configurável em `email_sequencia`.
- **Um e-mail por vez:** nunca saem dois para a mesma pessoa no mesmo dia. Cada e-mail é marcado como enviado antes de sair, então ninguém recebe o mesmo duas vezes.
- **Quem sai da sequência:** quem é cliente ou aparece numa compra da Hotmart sai sozinho. Quem chegou há mais de 12 dias não entra.
- **Descadastro:** todo e-mail tem o link `app/sair.php`, assinado com uma chave guardada no banco, que tira a pessoa na hora. O link também funciona pelo botão "cancelar inscrição" do Gmail.
- **Teste:** `php teste/sequencia.php`.
