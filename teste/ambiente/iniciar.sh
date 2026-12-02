#!/usr/bin/env bash
# Sobe o VendasView em http://127.0.0.1:8781/app/ com dados fictícios (Ctrl+C para parar).
# Precisa de PHP 7.4+ com pdo_sqlite, curl e openssl.
set -euo pipefail
cd "$(dirname "$0")/../.."
A=teste/ambiente
rm -rf $A/dados && mkdir -p $A/dados
export VV_CONFIG="$PWD/$A/config.php" VV_LIB="$PWD/servidor/lib.php" VV_CAIXA="$PWD/$A/dados/emails.jsonl"
php -S 127.0.0.1:8782 teste/hotmart_falsa.php >$A/dados/plataformas.log 2>&1 & H=$!
php -S 127.0.0.1:8781 -t public_html >$A/dados/app.log 2>&1 & S=$!
trap 'kill $H $S 2>/dev/null' EXIT
# Sincronização em laço (no servidor real é o cron de 10 em 10 minutos)
( while sleep 15; do php servidor/sincronizar.php >>$A/dados/sync.log 2>&1 || true; done ) & L=$!
trap 'kill $H $S $L 2>/dev/null' EXIT
sleep 1
cat <<TXT

VendasView de testes no ar: http://127.0.0.1:8781/app/

Entrar:   e-mail dona@exemplo.com. O código chega em: teste/ambiente/caixa.sh
Hotmart:  cole  Basic Y2lkLWNlcnRvOnNlYy1jZXJ0bw==   (errado: Y2lkLWNlcnRvOmVycmFkbw==)
Kiwify:   Client ID kid-certo · Client Secret ksec-certo · Account ID ACC-EU
Eduzz:    botão Conectar Eduzz (autoriza na hora, de mentira)
Compras:  php teste/ambiente/simular_compra.php PURCHASE_APPROVED cliente@exemplo.com essencial
          (eventos: PURCHASE_APPROVED, PURCHASE_REFUNDED, PURCHASE_CHARGEBACK, SUBSCRIPTION_CANCELLATION)
Logs:     teste/ambiente/dados/*.log

Ctrl+C para parar. Tudo é apagado e recriado a cada início.
TXT
wait $S
