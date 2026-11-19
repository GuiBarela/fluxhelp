#!/usr/bin/env bash
#
# Fluxdesk — cria a instalação de um cliente novo num servidor Linux (Ubuntu + Nginx + PHP-FPM + MySQL).
#
# Uso (como o usuário de deploy, com sudo):
#   bash scripts/novo-cliente.sh --cliente acme --dominio acme.fluxdesk.com.br \
#        --admin-nome "Maria Souza" --admin-email maria@acme.com.br \
#        [--empresa "Acme Ltda"] [--cor "#0f766e"] [--email-certbot voce@fluxdesk.com.br] [--sem-servidor-web]
#
#   --cliente           identificador curto (a-z, 0-9 e -): vira a pasta e o nome do banco
#   --dominio           endereço do cliente (o DNS já precisa apontar para este servidor)
#   --admin-nome/email  primeiro administrador: recebe um link para criar a própria senha
#   --empresa / --cor   marca inicial (dá para mudar depois em Gestão → Marca)
#   --email-certbot     e-mail para o certificado HTTPS (Let's Encrypt); sem ele, fica só em HTTP
#   --sem-servidor-web  não mexe em Nginx, HTTPS, permissões nem cron (útil para testar)
#
# Variáveis opcionais (padrões entre parênteses):
#   FLUXDESK_BASE (/var/www/fluxdesk)   pasta onde ficam as instalações, uma subpasta por cliente
#   FLUXDESK_REPO (origin desta pasta)  repositório git do Fluxdesk
#   FLUXDESK_BRANCH (main)
#   MYSQL_ADMIN_USER / MYSQL_ADMIN_PASSWORD (vazios: usa o ~/.my.cnf do usuário de deploy; veja o README)
#   DB_HOST (127.0.0.1)  WEB_USER (www-data)  PHP_FPM_SOCK (/run/php/php8.3-fpm.sock)
#   Envio padrão de e-mail (o serviço de envio do servidor, ex.: Brevo ou Amazon SES; sem ele, os e-mails só vão para o log):
#   FLUXDESK_MAIL_HOST  FLUXDESK_MAIL_PORT (587)  FLUXDESK_MAIL_USERNAME  FLUXDESK_MAIL_PASSWORD
#   FLUXDESK_MAIL_FROM (ex.: nao-responda@fluxdesk.com.br)

set -euo pipefail
umask 002 # arquivos novos graváveis pelo grupo (o www-data também escreve em storage/)

RAIZ_SCRIPT="$(cd "$(dirname "$0")/.." && pwd)"
BASE="${FLUXDESK_BASE:-/var/www/fluxdesk}"
REPO="${FLUXDESK_REPO:-$(git -C "$RAIZ_SCRIPT" remote get-url origin)}"
BRANCH="${FLUXDESK_BRANCH:-main}"
DB_HOST="${DB_HOST:-127.0.0.1}"
WEB_USER="${WEB_USER:-www-data}"
PHP_FPM_SOCK="${PHP_FPM_SOCK:-/run/php/php8.3-fpm.sock}"

CLIENTE="" DOMINIO="" ADMIN_NOME="" ADMIN_EMAIL="" EMPRESA="" COR="" EMAIL_CERTBOT="" SERVIDOR_WEB=1

passo() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }
erro() { printf '\n\033[1;31m%s\033[0m\n' "$1" >&2; }
uso() { sed -n '3,22p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }

while [ $# -gt 0 ]; do
    case "$1" in
        --cliente) CLIENTE="${2:-}"; shift 2 ;;
        --dominio) DOMINIO="${2:-}"; shift 2 ;;
        --admin-nome) ADMIN_NOME="${2:-}"; shift 2 ;;
        --admin-email) ADMIN_EMAIL="${2:-}"; shift 2 ;;
        --empresa) EMPRESA="${2:-}"; shift 2 ;;
        --cor) COR="${2:-}"; shift 2 ;;
        --email-certbot) EMAIL_CERTBOT="${2:-}"; shift 2 ;;
        --sem-servidor-web) SERVIDOR_WEB=0; shift ;;
        -h|--ajuda) uso ;;
        *) erro "Opção desconhecida: $1"; uso ;;
    esac
done

# ---- Validações (antes de criar qualquer coisa) ------------------------------
[ -n "$CLIENTE" ] && [ -n "$DOMINIO" ] && [ -n "$ADMIN_NOME" ] && [ -n "$ADMIN_EMAIL" ] || { erro "Faltam opções obrigatórias."; uso; }
[[ "$CLIENTE" =~ ^[a-z0-9][a-z0-9-]{0,22}$ ]] || { erro "--cliente: use só a-z, 0-9 e - (até 23 caracteres), ex.: acme"; exit 2; }
[[ "$DOMINIO" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { erro "--dominio inválido: $DOMINIO"; exit 2; }
[ -z "$COR" ] || [[ "$COR" =~ ^#[0-9a-fA-F]{6}$ ]] || { erro "--cor: use o formato #rrggbb"; exit 2; }

for programa in git php composer npm mysql; do
    command -v "$programa" >/dev/null || { erro "Programa necessário não encontrado: $programa"; exit 1; }
done

PASTA="$BASE/$CLIENTE"
BANCO="fluxdesk_${CLIENTE//-/_}"
USUARIO_BANCO="$BANCO"
SENHA_BANCO="$(php -r 'echo bin2hex(random_bytes(20));')"
SUDO=""; [ "$(id -u)" -eq 0 ] || SUDO="sudo"

mysql_admin() {
    local args=()
    [ -z "${MYSQL_ADMIN_USER:-}" ] || args+=(-u "$MYSQL_ADMIN_USER")
    MYSQL_PWD="${MYSQL_ADMIN_PASSWORD:-}" mysql "${args[@]}" "$@"
}

[ ! -e "$PASTA" ] || { erro "A pasta $PASTA já existe: esse cliente já foi criado?"; exit 1; }
if [ -n "$(mysql_admin -N -e "SHOW DATABASES LIKE '$BANCO'")" ]; then
    erro "O banco $BANCO já existe: esse cliente já foi criado?"; exit 1
fi

CRIADOS=()
falhou() {
    erro "A criação do cliente FALHOU. Nada foi apagado automaticamente; para limpar e tentar de novo:"
    for item in "${CRIADOS[@]}"; do echo "  $item"; done
}
trap falhou ERR

# ---- Código ------------------------------------------------------------------
passo "Baixando o Fluxdesk em $PASTA"
mkdir -p "$BASE"
git clone --quiet --branch "$BRANCH" "$REPO" "$PASTA"
CRIADOS+=("rm -rf '$PASTA'")
cd "$PASTA"

# ---- Banco -------------------------------------------------------------------
passo "Criando o banco $BANCO"
mysql_admin <<SQL
CREATE DATABASE \`$BANCO\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '$USUARIO_BANCO'@'localhost' IDENTIFIED BY '$SENHA_BANCO';
CREATE USER '$USUARIO_BANCO'@'127.0.0.1' IDENTIFIED BY '$SENHA_BANCO';
GRANT ALL PRIVILEGES ON \`$BANCO\`.* TO '$USUARIO_BANCO'@'localhost';
GRANT ALL PRIVILEGES ON \`$BANCO\`.* TO '$USUARIO_BANCO'@'127.0.0.1';
SQL
CRIADOS+=("mysql -e \"DROP DATABASE \\\`$BANCO\\\`; DROP USER '$USUARIO_BANCO'@'localhost', '$USUARIO_BANCO'@'127.0.0.1';\"")

# ---- .env --------------------------------------------------------------------
passo "Configurando o .env"
ESQUEMA="http"
[ "$SERVIDOR_WEB" -eq 1 ] && [ -n "$EMAIL_CERTBOT" ] && ESQUEMA="https"

definir_env() {
    # Troca (ou acrescenta) CHAVE=valor no .env; os valores aqui nunca têm | nem aspas
    if grep -qE "^$1=" .env; then
        sed -i "s|^$1=.*|$1=$2|" .env
    else
        printf '%s=%s\n' "$1" "$2" >> .env
    fi
}

cp .env.example .env
chmod 640 .env
definir_env APP_ENV production
definir_env APP_DEBUG false
definir_env APP_URL "$ESQUEMA://$DOMINIO"
definir_env LOG_LEVEL warning
definir_env DB_HOST "$DB_HOST"
definir_env DB_DATABASE "$BANCO"
definir_env DB_USERNAME "$USUARIO_BANCO"
definir_env DB_PASSWORD "$SENHA_BANCO"
if [ -n "${FLUXDESK_MAIL_HOST:-}" ]; then
    # Senha entre aspas simples no .env (pode ter qualquer caractere, menos aspas simples)
    case "${FLUXDESK_MAIL_PASSWORD:-}" in *"'"*) erro "FLUXDESK_MAIL_PASSWORD não pode ter aspas simples."; exit 1 ;; esac
    sed -i '/^MAIL_/d' .env
    {
        echo "MAIL_MAILER=smtp"
        echo "MAIL_SCHEME=smtp"
        echo "MAIL_HOST=$FLUXDESK_MAIL_HOST"
        echo "MAIL_PORT=${FLUXDESK_MAIL_PORT:-587}"
        echo "MAIL_USERNAME='${FLUXDESK_MAIL_USERNAME:-}'"
        echo "MAIL_PASSWORD='${FLUXDESK_MAIL_PASSWORD:-}'"
        echo "MAIL_FROM_ADDRESS='${FLUXDESK_MAIL_FROM:?defina FLUXDESK_MAIL_FROM junto com FLUXDESK_MAIL_HOST}'"
    } >> .env
else
    definir_env MAIL_MAILER log
fi
[ "$ESQUEMA" = "https" ] && definir_env SESSION_SECURE_COOKIE true

# ---- Dependências, banco e marca ---------------------------------------------
passo "Dependências PHP"
composer install --no-dev --optimize-autoloader --no-interaction --quiet

passo "Telas (npm)"
npm ci --no-audit --no-fund --silent
npm run build >/dev/null

passo "Chave, tabelas e arquivos públicos"
php artisan key:generate --force --no-interaction
php artisan migrate --force --no-interaction
php artisan storage:link --no-interaction

passo "Marca"
MARCA_ARGS=()
[ -n "$EMPRESA" ] && MARCA_ARGS+=(--empresa="$EMPRESA")
[ -n "$COR" ] && MARCA_ARGS+=(--cor="$COR")
if [ ${#MARCA_ARGS[@]} -gt 0 ]; then
    php artisan helpdesk:marca "${MARCA_ARGS[@]}"
else
    echo "Sem --empresa/--cor: fica a marca padrão (o cliente ajusta em Gestão → Marca)."
fi

# ---- Servidor web, HTTPS e agendador -----------------------------------------
if [ "$SERVIDOR_WEB" -eq 1 ]; then
    passo "Permissões de escrita para o $WEB_USER"
    $SUDO chgrp -R "$WEB_USER" storage bootstrap/cache
    $SUDO chmod -R ug+rwX storage bootstrap/cache
    $SUDO find storage bootstrap/cache -type d -exec chmod g+s {} +
    $SUDO chgrp "$WEB_USER" .env

    passo "Nginx"
    SITE="/etc/nginx/sites-available/fluxdesk-$CLIENTE.conf"
    $SUDO tee "$SITE" >/dev/null <<NGINX
# Fluxdesk — cliente $CLIENTE (gerado por scripts/novo-cliente.sh)
server {
    listen 80;
    listen [::]:80;
    server_name $DOMINIO;
    root $PASTA/public;
    index index.php;
    charset utf-8;

    # Até 5 anexos de 10 MB por envio
    client_max_body_size 60M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|\$) {
        fastcgi_pass unix:$PHP_FPM_SOCK;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGINX
    $SUDO ln -s "$SITE" "/etc/nginx/sites-enabled/fluxdesk-$CLIENTE.conf"
    CRIADOS+=("sudo rm -f /etc/nginx/sites-enabled/fluxdesk-$CLIENTE.conf $SITE && sudo systemctl reload nginx")
    $SUDO nginx -t
    $SUDO systemctl reload nginx

    if [ -n "$EMAIL_CERTBOT" ]; then
        passo "HTTPS (Let's Encrypt)"
        $SUDO certbot --nginx -d "$DOMINIO" --non-interactive --agree-tos -m "$EMAIL_CERTBOT" --redirect
    else
        echo "Sem --email-certbot: o site fica em HTTP. Rode depois: sudo certbot --nginx -d $DOMINIO"
    fi

    passo "Agendador (cron)"
    $SUDO tee "/etc/cron.d/fluxdesk-$CLIENTE" >/dev/null <<CRON
# Fluxdesk — cliente $CLIENTE: agendador do Laravel (fila de e-mails, automações, recorrentes, alertas)
* * * * * $WEB_USER cd $PASTA && umask 002 && php artisan schedule:run >> /dev/null 2>&1
CRON
    CRIADOS+=("sudo rm -f /etc/cron.d/fluxdesk-$CLIENTE")
fi

passo "Caches de produção"
php artisan optimize --no-interaction >/dev/null

trap - ERR

passo "Primeiro administrador"
php artisan helpdesk:admin --nome="$ADMIN_NOME" --email="$ADMIN_EMAIL" --link

printf '\n\033[1;32mCliente %s criado: %s://%s\033[0m\n' "$CLIENTE" "$ESQUEMA" "$DOMINIO"
cat <<FIM
  Pasta:  $PASTA
  Banco:  $BANCO (usuário e senha no .env da pasta)

Falta fazer:
  1. Envie o link acima ao administrador do cliente (ele cria a própria senha).
  2. E-mail: o administrador do cliente pode usar o e-mail da empresa em Gestão → E-mail.
     Sem isso, vale o envio padrão do servidor (FLUXDESK_MAIL_*; se não estiver definido, os e-mails só vão para o log).
  3. Guarde a APP_KEY do .env no seu gerenciador de senhas: sem ela, as chaves de licença do cliente ficam ilegíveis.
  4. Cadastre $ESQUEMA://$DOMINIO/saude no monitor de disponibilidade (veja "Monitoramento" no README).
FIM
