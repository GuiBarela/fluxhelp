#!/usr/bin/env bash
#
# Fluxdesk — atualiza todas as instalações de clientes deste servidor, uma por vez.
#
# Uso:  bash scripts/atualizar-todos.sh [opções do atualizar.sh, ex.: --forcar]
#   FLUXDESK_BASE (/var/www/fluxdesk): pasta com uma subpasta por cliente (criadas pelo novo-cliente.sh)
#
# Cada cliente é independente: se um falhar, ele fica em manutenção e os demais seguem.
# No fim, mostra o resumo e sai com erro se algum falhou.

set -uo pipefail

BASE="${FLUXDESK_BASE:-/var/www/fluxdesk}"
OK=() FALHOU=()

shopt -s nullglob
for pasta in "$BASE"/*/; do
    pasta="${pasta%/}"
    [ -f "$pasta/artisan" ] && [ -f "$pasta/scripts/atualizar.sh" ] || continue

    cliente="$(basename "$pasta")"
    printf '\n\033[1;35m######## %s ########\033[0m\n' "$cliente"

    if bash "$pasta/scripts/atualizar.sh" "$@"; then
        OK+=("$cliente")
    else
        FALHOU+=("$cliente")
    fi
done

if [ $(( ${#OK[@]} + ${#FALHOU[@]} )) -eq 0 ]; then
    echo "Nenhuma instalação encontrada em $BASE."
    exit 1
fi

printf '\n\033[1mResumo:\033[0m %d ok, %d com falha\n' "${#OK[@]}" "${#FALHOU[@]}"
[ ${#OK[@]} -eq 0 ] || echo "  ok:     ${OK[*]}"
if [ ${#FALHOU[@]} -gt 0 ]; then
    printf '\033[1;31m  falhou: %s (continuam em manutenção; veja as mensagens acima)\033[0m\n' "${FALHOU[*]}"
    exit 1
fi
