# Fluxdesk

Portal de TI para empresas, em **Laravel 13 + Blade/Tailwind + MySQL**: chamados com SLA em horário comercial, automações, catálogo de serviços com aprovação, chamados recorrentes, inventário (ativos, estoque, licenças, contratos, servidores e domínios), salas, diretório de funcionários, cofre de senhas com 2FA, setores com permissões e gráficos de gestão.

> **Uma instalação por cliente:** cada empresa tem a própria pasta (ou servidor), o próprio banco de dados e o próprio endereço. O nome, o logo e a cor de cada cliente são configurados na tela **Gestão → Marca** (só administradores), sem mexer no código.

## Requisitos

- PHP 8.3+ com as extensões `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` e `zip`
- Composer 2, Node.js 20+ e npm
- MySQL 8 (ou MariaDB 10.6+)
- Servidor web (Apache/Nginx) apontando para a pasta `public/`, com HTTPS

## Instalar um cliente novo

```bash
# 1. Código e dependências
git clone <repositório> fluxdesk-cliente && cd fluxdesk-cliente
composer install --no-dev --optimize-autoloader
npm ci && npm run build

# 2. Configuração
cp .env.example .env
php artisan key:generate
```

Edite o `.env`:

| Variável | O que colocar |
|---|---|
| `APP_NAME` | Nome padrão do sistema (a tela **Marca** pode trocar depois) |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | Endereço do cliente, com `https://` (usado nos links dos e-mails e no logo) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Banco **exclusivo** deste cliente |
| `MAIL_*` | SMTP do cliente (`MAIL_MAILER=smtp`, servidor, porta, usuário, senha e remetente) |
| `HELPDESK_INBOUND_*` | Opcional: caixa IMAP para registrar nos chamados as respostas por e-mail |

```bash
# 3. Banco, arquivos públicos e primeiro administrador
php artisan migrate --force
php artisan storage:link
php artisan helpdesk:admin

# 4. Cache de produção
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Depois, entre com o administrador e abra **Gestão → Marca** para definir o nome do sistema, o nome da empresa, o logo e a cor principal. Em **Gestão → Configurações de atendimento** ficam o expediente, os feriados e as automações.

> ⚠️ **Não rode `db:seed` em produção**: o seeder cria dados de demonstração (usuários com a senha `password`).

## Atualizar um cliente

Quando houver versão nova no repositório, rode na pasta da instalação:

```bash
bash scripts/atualizar.sh                                         # Linux
powershell -ExecutionPolicy Bypass -File scripts\atualizar.ps1    # Windows
```

O script recusa atualizar se algum arquivo do sistema foi alterado na instalação. Ele faz o backup do banco (`mysqldump`) em `storage/app/backups/`, coloca o sistema em manutenção, baixa a versão nova, reinstala as dependências, gera as telas, roda as migrations, refaz os caches, reinicia a fila e tira o sistema da manutenção. Se algum passo falhar, o sistema **fica em manutenção** e o script mostra os comandos para voltar à versão anterior.

- Sem versão nova, ele só avisa e sai. Use `--forcar` / `-Forcar` para rodar todos os passos mesmo assim (ex.: depois de mudar o `.env`).
- `--sem-backup` / `-SemBackup` pula o backup (só se você já fez um por fora).
- Apague os backups antigos de `storage/app/backups/` de vez em quando: eles contêm todos os dados do cliente.

## Agendador e fila

O agendador do Laravel envia a fila de e-mails, lê as respostas por e-mail, roda as automações de chamados, abre os chamados recorrentes e manda os alertas de vencimento. Ele precisa ficar ligado:

- **Linux (cron):** `* * * * * cd /caminho/do/cliente && php artisan schedule:run >> /dev/null 2>&1`
- **Windows:** dê dois cliques em `scripts\iniciar-agendador.vbs` (roda `php artisan schedule:work` sem janela). Para iniciar com o Windows: `Win+R` → `shell:startup` → cole um **atalho** para esse arquivo.

A fila (`QUEUE_CONNECTION=database`) é processada pelo próprio agendador a cada minuto. Com mais volume, rode um worker dedicado (Supervisor): `php artisan queue:work --tries=3`.

## Backup e segurança

- Faça backup do **banco**, de `storage/app` (anexos e logo) e da **`APP_KEY`**. As senhas do cofre são criptografadas com a `APP_KEY`: sem ela ficam ilegíveis, e quem tiver o banco **e** a chave consegue lê-las.
- Use sempre HTTPS. Com `HELPDESK_REGISTRATION=false` (padrão), só o administrador cria contas.

## Desenvolvimento

```bash
cp .env.example .env && php artisan key:generate
php artisan migrate --seed   # dados de demonstração (admin@helpdesk.test / password)
composer run dev
php artisan test --compact
```
