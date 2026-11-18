#!/usr/bin/env bash
#
# Fluxdesk — atualiza uma instalação de cliente para a versão mais nova do repositório.
#
# Uso (na pasta da instalação):  bash scripts/atualizar.sh [--forcar] [--sem-backup]
#   --forcar      roda todos os passos mesmo sem versão nova (ex.: depois de mudar o .env)
#   --sem-backup  pula o backup do banco (não recomendado)
#
# Passos: confere alterações locais → backup do banco → modo manutenção → git pull →
# dependências → build → migrations → caches → reinicia a fila → sai da manutenção.
# Se algo falhar, o sistema FICA em manutenção e o script mostra como voltar.

set -euo pipefail
umask 002 # arquivos novos graváveis pelo grupo (o www-data também escreve em storage/)

cd "$(dirname "$0")/.."

FORCAR=0
BACKUP=1
for arg in "$@"; do
    case "$arg" in
        --forcar) FORCAR=1 ;;
        --sem-backup) BACKUP=0 ;;
        *) echo "Opção desconhecida: $arg" >&2; exit 2 ;;
    esac
done

passo() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }
erro() { printf '\n\033[1;31m%s\033[0m\n' "$1" >&2; }

env_valor() {
    # Lê uma variável do .env (sem aspas e sem comentários)
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/[[:space:]]*#.*$//' -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/" || true
}

[ -f .env ] || { erro "Arquivo .env não encontrado. Esta pasta é uma instalação do Fluxdesk?"; exit 1; }

passo "Conferindo alterações locais"
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    erro "Há arquivos do sistema alterados nesta instalação (git status). Resolva antes de atualizar:"
    git status --short --untracked-files=no
    exit 1
fi

VERSAO_ANTERIOR="$(git rev-parse --short HEAD)"
git fetch --quiet origin
BRANCH="$(git rev-parse --abbrev-ref HEAD)"
NOVOS="$(git rev-list --count "HEAD..origin/$BRANCH")"

if [ "$NOVOS" -eq 0 ] && [ "$FORCAR" -eq 0 ]; then
    echo "Já está na versão mais nova ($VERSAO_ANTERIOR). Nada a fazer (use --forcar para rodar mesmo assim)."
    exit 0
fi
echo "$NOVOS alteração(ões) nova(s) em origin/$BRANCH."
git log --oneline "HEAD..origin/$BRANCH" | head -n 20

ARQUIVO_BACKUP=""
if [ "$BACKUP" -eq 1 ]; then
    passo "Backup do banco"
    if [ "$(env_valor DB_CONNECTION)" != "mysql" ] && [ "$(env_valor DB_CONNECTION)" != "mariadb" ]; then
        erro "Backup automático só para MySQL/MariaDB. Faça o backup manualmente ou rode com --sem-backup."
        exit 1
    fi
    command -v mysqldump >/dev/null || { erro "mysqldump não encontrado. Instale o cliente MySQL ou rode com --sem-backup."; exit 1; }

    mkdir -p storage/app/backups
    ARQUIVO_BACKUP="storage/app/backups/antes-de-atualizar-$(date +%Y%m%d-%H%M%S)-$VERSAO_ANTERIOR.sql"
    MYSQL_PWD="$(env_valor DB_PASSWORD)" mysqldump \
        --host="$(env_valor DB_HOST)" --port="$(env_valor DB_PORT)" --user="$(env_valor DB_USERNAME)" \
        --single-transaction --routines --triggers --no-tablespaces \
        "$(env_valor DB_DATABASE)" > "$ARQUIVO_BACKUP"
    echo "Backup salvo em $ARQUIVO_BACKUP"
fi

falhou() {
    erro "A atualização FALHOU. O sistema continua em modo manutenção."
    echo "Para voltar à versão anterior:"
    echo "  git reset --hard $VERSAO_ANTERIOR"
    [ -n "$ARQUIVO_BACKUP" ] && echo "  mysql -u <usuario> -p <banco> < $ARQUIVO_BACKUP   # só se as migrations rodaram"
    echo "  composer install --no-dev --optimize-autoloader && npm ci && npm run build"
    echo "  php artisan optimize && php artisan up"
}
trap falhou ERR

passo "Entrando em modo manutenção"
php artisan down --retry=60

passo "Baixando a versão nova"
git merge --ff-only "origin/$BRANCH"

passo "Dependências PHP"
composer install --no-dev --optimize-autoloader --no-interaction

passo "Telas (npm)"
npm ci --no-audit --no-fund
npm run build

passo "Banco de dados"
php artisan migrate --force

passo "Caches"
php artisan optimize:clear
php artisan optimize

passo "Reiniciando a fila"
php artisan queue:restart

trap - ERR

passo "Saindo do modo manutenção"
php artisan up

printf '\n\033[1;32mFluxdesk atualizado: %s → %s\033[0m\n' "$VERSAO_ANTERIOR" "$(git rev-parse --short HEAD)"
