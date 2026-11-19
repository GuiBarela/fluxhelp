#!/usr/bin/env bash
#
# Fluxhelp — backup de todos os clientes deste servidor: banco (mysqldump) e arquivos
# (storage/app com anexos e logo, e o .env com a APP_KEY), um cliente por vez.
#
# Uso:  bash scripts/backup-todos.sh
#
# Variáveis (opcionais):
#   FLUXHELP_BASE          (/var/www/fluxhelp)      pasta com uma subpasta por cliente
#   FLUXHELP_BACKUP_DIR    (/var/backups/fluxhelp)  onde ficam as cópias locais
#   FLUXHELP_BACKUP_DIAS   (14)                     quantos dias de cópias manter (local e remoto)
#   FLUXHELP_BACKUP_REMOTO (vazio)                  destino do rclone fora do servidor, ex.: fluxhelp-cripto:
#   FLUXHELP_BACKUP_PING   (vazio)                  URL do healthchecks.io avisada no sucesso (e /fail na falha)
#
# Cada execução cria FLUXHELP_BACKUP_DIR/AAAA-MM-DD_HHMM/<cliente>/{banco.sql.gz,arquivos.tar.gz}.
# Se um cliente falhar, os outros seguem; no fim, sai com erro se algum falhou.

set -uo pipefail
umask 077

BASE="${FLUXHELP_BASE:-/var/www/fluxhelp}"
DESTINO="${FLUXHELP_BACKUP_DIR:-/var/backups/fluxhelp}"
DIAS="${FLUXHELP_BACKUP_DIAS:-14}"
REMOTO="${FLUXHELP_BACKUP_REMOTO:-}"
PING="${FLUXHELP_BACKUP_PING:-}"

erro() { printf '\033[1;31m%s\033[0m\n' "$1" >&2; }

avisar_monitor() {
    [ -n "$PING" ] || return 0
    curl -fsS -m 10 --retry 3 "$PING$1" >/dev/null || erro "Não consegui avisar o monitor ($PING$1)."
}

if ! [[ "$DIAS" =~ ^[0-9]+$ ]] || [ "$DIAS" -lt 1 ]; then
    erro "FLUXHELP_BACKUP_DIAS precisa ser um número de dias (1 ou mais)."
    exit 1
fi

avisar_monitor /start
CARIMBO="$(date +%Y-%m-%d_%H%M)"
PASTA_EXECUCAO="$DESTINO/$CARIMBO"
mkdir -p "$PASTA_EXECUCAO" || { erro "Não consegui criar $PASTA_EXECUCAO."; avisar_monitor /fail; exit 1; }

# Lê CHAVE do .env do cliente, tirando aspas (ex.: DB_PASSWORD="abc" → abc)
ler_env() {
    local valor
    valor="$(grep -E "^$1=" "$2" | tail -n 1 | cut -d= -f2- | tr -d '\r')"
    valor="${valor%\"}"; valor="${valor#\"}"
    valor="${valor%\'}"; valor="${valor#\'}"
    printf '%s' "$valor"
}

backup_cliente() {
    local pasta="$1" saida="$2" env="$1/.env"
    local banco usuario senha host porta credenciais

    [ -f "$env" ] || { erro "Sem .env em $pasta."; return 1; }
    banco="$(ler_env DB_DATABASE "$env")"
    usuario="$(ler_env DB_USERNAME "$env")"
    senha="$(ler_env DB_PASSWORD "$env")"
    host="$(ler_env DB_HOST "$env")"
    porta="$(ler_env DB_PORT "$env")"
    [ -n "$banco" ] && [ -n "$usuario" ] || { erro "DB_DATABASE/DB_USERNAME vazios no .env."; return 1; }

    mkdir -p "$saida" || return 1

    # Senha num arquivo temporário (fora da linha de comando, que aparece no ps)
    credenciais="$(mktemp)"
    printf '[client]\nuser=%s\npassword="%s"\nhost=%s\nport=%s\n' \
        "$usuario" "${senha//\"/\\\"}" "${host:-127.0.0.1}" "${porta:-3306}" > "$credenciais"

    mysqldump --defaults-extra-file="$credenciais" --single-transaction --quick \
        --routines --triggers --no-tablespaces --default-character-set=utf8mb4 "$banco" \
        | gzip -6 > "$saida/banco.sql.gz"
    local status_dump=("${PIPESTATUS[@]}")
    rm -f "$credenciais"
    if [ "${status_dump[0]}" -ne 0 ] || [ "${status_dump[1]}" -ne 0 ]; then
        erro "mysqldump falhou."
        return 1
    fi

    # Anexos, logo e .env (APP_KEY). Os backups automáticos do atualizar.sh ficam de fora.
    tar -czf "$saida/arquivos.tar.gz" -C "$pasta" --exclude='storage/app/backups' .env storage/app \
        || { erro "tar falhou."; return 1; }

    gzip -t "$saida/banco.sql.gz" && tar -tzf "$saida/arquivos.tar.gz" >/dev/null \
        || { erro "A cópia gerada está corrompida."; return 1; }
}

OK=() FALHOU=()
shopt -s nullglob
for pasta in "$BASE"/*/; do
    pasta="${pasta%/}"
    [ -f "$pasta/artisan" ] || continue
    cliente="$(basename "$pasta")"

    if backup_cliente "$pasta" "$PASTA_EXECUCAO/$cliente"; then
        OK+=("$cliente")
        printf '  ok      %-20s %s\n' "$cliente" "$(du -sh "$PASTA_EXECUCAO/$cliente" | cut -f1)"
    else
        FALHOU+=("$cliente")
        rm -rf "${PASTA_EXECUCAO:?}/$cliente"   # não deixa cópia pela metade parecendo boa
        printf '\033[1;31m  falhou  %s\033[0m\n' "$cliente"
    fi
done

if [ $(( ${#OK[@]} + ${#FALHOU[@]} )) -eq 0 ]; then
    erro "Nenhuma instalação encontrada em $BASE."
    rmdir "$PASTA_EXECUCAO" 2>/dev/null
    avisar_monitor /fail
    exit 1
fi

# ---- Cópia fora do servidor --------------------------------------------------
REMOTO_OK=1
if [ -n "$REMOTO" ]; then
    if ! rclone copy "$PASTA_EXECUCAO" "${REMOTO%/}/$CARIMBO"; then
        erro "Falhou a cópia para $REMOTO (as cópias locais ficaram em $PASTA_EXECUCAO)."
        REMOTO_OK=0
    elif ! rclone delete "${REMOTO%/}" --min-age "${DIAS}d" || ! rclone rmdirs "${REMOTO%/}" --leave-root; then
        erro "Não consegui apagar as cópias antigas em $REMOTO."
    fi
else
    echo "Aviso: FLUXHELP_BACKUP_REMOTO vazio — as cópias ficam só neste servidor."
fi

# ---- Limpeza local (só pastas com o formato de data deste script) -------------
find "$DESTINO" -mindepth 1 -maxdepth 1 -type d -name '20[0-9][0-9]-[0-9][0-9]-[0-9][0-9]_[0-9][0-9][0-9][0-9]' \
    -mtime +"$DIAS" -exec rm -rf {} +

printf '\nBackup %s: %d ok, %d com falha → %s\n' "$CARIMBO" "${#OK[@]}" "${#FALHOU[@]}" "$PASTA_EXECUCAO"
if [ ${#FALHOU[@]} -gt 0 ] || [ "$REMOTO_OK" -eq 0 ]; then
    [ ${#FALHOU[@]} -eq 0 ] || erro "Falharam: ${FALHOU[*]}"
    avisar_monitor /fail
    exit 1
fi
avisar_monitor ""
