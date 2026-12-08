#!/usr/bin/env bash
# Mostra os e-mails que o ambiente de testes "enviou" (nenhum sai de verdade).
cd "$(dirname "$0")"
[ -s dados/emails.jsonl ] || { echo "Nenhum e-mail ainda."; exit 0; }
php -r 'foreach (file("dados/emails.jsonl") as $l) { $j = json_decode($l, true); echo "Para: {$j["para"]}\nAssunto: {$j["assunto"]}\n{$j["texto"]}\n", str_repeat("-", 60), "\n"; }'
