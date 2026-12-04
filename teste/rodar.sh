#!/usr/bin/env bash
# Teste de ponta a ponta: login por código, ligar Hotmart (falsa), sincronizar e ver o painel.
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf teste/tmp && mkdir -p teste/tmp
export VV_CONFIG="$PWD/teste/config_teste.php" VV_LIB="$PWD/servidor/lib.php"
php -S 127.0.0.1:8782 teste/hotmart_falsa.php >teste/tmp/hotmart.log 2>&1 & H=$!
php -S 127.0.0.1:8781 -t public_html >teste/tmp/app.log 2>&1 & A=$!
trap 'kill $H $A 2>/dev/null' EXIT
sleep 1
php teste/compras.php
php teste/auditoria.php
php teste/sequencia.php
php teste/juros.php
node teste/navegador.js
