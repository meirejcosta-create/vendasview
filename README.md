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
- **Robô** (`servidor/sincronizar.php`): o cron da Hostinger roda a cada 10 minutos. Na primeira vez busca ~13 meses; depois, os últimos 45 dias a cada hora, ou na hora quando chega aviso de venda nova (`app/webhook.php`). Vendas que somem da Hotmart (reembolso, chargeback) saem do painel.
- **Regra do dinheiro**: você = comissões com o seu ucode; coprodutores = comissões de produtor/coprodutor de outras pessoas; afiliados = comissões de afiliado; Hotmart = bruto menos todas as comissões. Comissão paga em outra moeda é convertida pela taxa que a Hotmart informa.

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
