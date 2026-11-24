# Fluxhelp

Portal de TI para empresas, em **Laravel 13 + Blade/Tailwind + MySQL**: chamados com SLA em horário comercial, automações, catálogo de serviços com aprovação, chamados recorrentes, inventário (ativos, estoque, licenças, contratos, servidores e domínios), salas, diretório de funcionários, setores com permissões e gráficos de gestão. Também tem base de conhecimento, admissões e desligamentos, problemas e mudanças, monitoramento de servidores, revisão de acessos, auditoria, custos de TI, busca geral (Ctrl+K), painel e relatório da diretoria em PDF, solicitações de compra com aprovação, orçamento por setor, reuniões, metas, comunicados, ausências, pedidos aos setores, estoques dos setores, patrimônio, reembolsos, políticas, "Meu setor" para gestores, projetos, fornecedores, frota, celulares e linhas telefônicas.

**Perfis:** o *superadministrador* (a TI) acessa tudo; o *administrador* acessa tudo menos celulares, auditoria e as configurações de atendimento da TI. O `php artisan helpdesk:admin` cria o primeiro superadministrador.

> **Uma instalação por cliente:** cada empresa tem a própria pasta (ou servidor), o próprio banco de dados e o próprio endereço. O nome, o logo e a cor de cada cliente são configurados na tela **Gestão → Marca** (só administradores), sem mexer no código.

## Requisitos

- PHP 8.3+ com as extensões `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` e `zip`
- Composer 2, Node.js 20+ e npm
- MySQL 8 (ou MariaDB 10.6+)
- Servidor web (Apache/Nginx) apontando para a pasta `public/`, com HTTPS

## Instalar um cliente novo

```bash
# 1. Código e dependências
git clone <repositório> fluxhelp-cliente && cd fluxhelp-cliente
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
| `MAIL_*` | Envio padrão (`MAIL_MAILER=smtp`, servidor, porta, usuário, senha e remetente). O cliente pode trocar pelo SMTP dele em **Gestão → E-mail** |

```bash
# 3. Banco, arquivos públicos e primeiro administrador
php artisan migrate --force
php artisan storage:link
php artisan helpdesk:admin

# 4. Cache de produção
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Depois, entre com o administrador e abra **Gestão → Marca** para definir o nome do sistema, o nome da empresa, o logo e a cor principal. Em **Gestão → E-mail** ficam o envio e as respostas por e-mail (veja [E-mail](#e-mail)), e em **Gestão → Configurações de atendimento**, o expediente, os feriados e as automações.

> ⚠️ **Não rode `db:seed` em produção**: o seeder cria dados de demonstração (usuários com a senha `password`).

## Vários clientes num servidor Linux

Cada cliente fica em `/var/www/fluxhelp/<cliente>`, com banco e usuário MySQL próprios, um site no Nginx, HTTPS e o próprio cron.

### Preparar o servidor (uma vez, Ubuntu 24.04)

```bash
sudo apt update && sudo apt install -y nginx mysql-server git unzip certbot python3-certbot-nginx \
    php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs   # o Vite precisa do Node 22
# Composer: https://getcomposer.org/download/ (instale em /usr/local/bin/composer)
```

1. **Usuário de deploy** (é ele quem roda os scripts, nunca o root): `sudo adduser deploy && sudo usermod -aG sudo,www-data deploy`.
2. **Pasta dos clientes:** `sudo mkdir -p /var/www/fluxhelp && sudo chown deploy:www-data /var/www/fluxhelp`.
3. **Acesso ao repositório (privado):** como `deploy`, gere uma chave (`ssh-keygen -t ed25519`) e cadastre a pública no GitHub em *Settings → Deploy keys* do repositório (só leitura). Depois clone uma cópia de referência, de onde os scripts são rodados: `git clone git@github.com:GuiBarela/fluxhelp.git ~/fluxhelp`.
4. **MySQL:** crie um usuário só para criar os bancos dos clientes e guarde a senha no `~/.my.cnf` do `deploy` (`chmod 600`):
   ```sql
   CREATE USER 'fluxhelp_admin'@'localhost' IDENTIFIED BY 'senha-forte';
   GRANT ALL PRIVILEGES ON *.* TO 'fluxhelp_admin'@'localhost' WITH GRANT OPTION;
   ```
   ```ini
   [client]
   user=fluxhelp_admin
   password=senha-forte
   ```
5. **PHP:** em `/etc/php/8.3/fpm/php.ini`, ajuste `upload_max_filesize = 10M` e `post_max_size = 60M` (anexos de chamados).
6. **Permissões compartilhadas:** `sudo systemctl edit php8.3-fpm` e acrescente `[Service]` + `UMask=0002`; depois `sudo systemctl restart php8.3-fpm`. Assim o PHP e o `deploy` conseguem escrever nos mesmos arquivos de `storage/`.

### Criar um cliente

O DNS do domínio do cliente precisa apontar para o servidor antes (para o HTTPS funcionar). Então, como `deploy`:

```bash
bash ~/fluxhelp/scripts/novo-cliente.sh --cliente acme --dominio acme.fluxhelp.com.br \
    --admin-nome "Maria Souza" --admin-email maria@acme.com.br \
    --empresa "Acme Ltda" --cor "#0f766e" --email-certbot voce@fluxhelp.com.br
```

O script confere se o cliente ainda não existe e então cria a pasta, o banco e o usuário MySQL (com senha aleatória), o `.env` de produção, instala as dependências, roda as migrations, aplica a marca, configura o Nginx, o HTTPS e o cron. No fim, mostra um **link para o administrador do cliente criar a própria senha** (vale 24 h; depois disso, ele usa "Esqueci minha senha" ou você roda `php artisan helpdesk:admin --nome=... --email=... --link` na pasta do cliente). Se algo falhar, nada é apagado e o script mostra os comandos para limpar.

Para os e-mails já saírem pelo seu serviço de envio, defina antes as variáveis `FLUXHELP_MAIL_HOST`, `FLUXHELP_MAIL_PORT`, `FLUXHELP_MAIL_USERNAME`, `FLUXHELP_MAIL_PASSWORD` e `FLUXHELP_MAIL_FROM` (por exemplo no `~/.bashrc` do `deploy`); sem elas, os e-mails do cliente só vão para o log até ele configurar o SMTP próprio. Depois de criar, guarde a `APP_KEY` no seu gerenciador de senhas.

O rodapé e a tela de login mostram o link **Feito com Fluxhelp**, que leva ao site de vendas (`HELPDESK_CREDIT_NAME` e `HELPDESK_CREDIT_URL` no `.env`). Para esconder num cliente (ex.: plano que inclui marca 100% própria), rode na pasta dele `php artisan helpdesk:marca --credito=nao`; para voltar, `--credito=sim`.

### Atualizar todos os clientes

```bash
bash ~/fluxhelp/scripts/atualizar-todos.sh
```

Roda o `atualizar.sh` (abaixo) em cada pasta de `/var/www/fluxhelp`. Se um cliente falhar, ele fica em manutenção e os outros continuam; no fim aparece o resumo.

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

## E-mail

Cada cliente escolhe em **Gestão → E-mail** (só administradores):

- **Envio padrão:** os e-mails saem pelo serviço de envio do servidor (`MAIL_*` do `.env`, ex.: Brevo ou Amazon SES, com o domínio do remetente verificado no serviço), com o nome da marca do cliente.
- **E-mail da empresa (SMTP):** o cliente informa o servidor, a porta, o usuário, a senha e o endereço do remetente.
- **Respostas por e-mail:** a caixa IMAP que o sistema lê a cada minuto para registrar as respostas nos chamados.

As senhas ficam no banco criptografadas com a `APP_KEY` (se a chave mudar, é preciso digitá-las de novo). A tela tem botões para enviar um e-mail de teste e testar a caixa de respostas. As variáveis `HELPDESK_INBOUND_*` e `HELPDESK_IMAP_*` do `.env` só valem enquanto a tela não for salva.


## Assinatura (cobrança)

A situação de cada cliente é definida pelo comando abaixo, rodado na pasta dele. Quem roda é o painel central de cobrança (ou você, à mão). Sem nada definido, o cliente fica **ativo e sem limite**.

```bash
php artisan helpdesk:assinatura                                   # mostra a situação atual
php artisan helpdesk:assinatura --situacao=teste --teste-ate=2026-12-03 --plano=Equipe --tecnicos=10
php artisan helpdesk:assinatura --situacao=pendente --vencimento=2026-12-05 --link-pagamento=https://...
php artisan helpdesk:assinatura --situacao=ativa --vencimento=nenhum --link-pagamento=nenhum
```

| Situação | O que acontece |
|---|---|
| `ativa` | Normal. |
| `teste` | Faixa "Teste grátis até ..." para os administradores. |
| `pendente` | Faixa de pagamento pendente com o botão **Pagar agora** (link da fatura), só para os administradores. |
| `leitura` | Todos podem consultar, mas ninguém cria nem altera nada (entrar, sair e trocar a senha continuam). As respostas por e-mail, as automações e os chamados recorrentes ficam parados até liberar. |
| `bloqueada` | Todas as telas mostram "Acesso suspenso"; o administrador vê o link de pagamento. Nenhum dado é apagado. |

`--tecnicos` limita quantas pessoas atendem chamados (administradores contam; `0` = sem limite). Passando do limite, o sistema não deixa cadastrar, importar nem liberar "Atender chamados" para mais ninguém; quem já está continua. A rota `/saude` funciona em todas as situações.

## Agendador e fila

O agendador do Laravel envia a fila de e-mails, lê as respostas por e-mail, roda as automações de chamados, abre os chamados recorrentes e manda os alertas de vencimento. Ele precisa ficar ligado:

- **Linux (cron):** `* * * * * cd /caminho/do/cliente && php artisan schedule:run >> /dev/null 2>&1`
- **Windows:** dê dois cliques em `scripts\iniciar-agendador.vbs` (roda `php artisan schedule:work` sem janela). Para iniciar com o Windows: `Win+R` → `shell:startup` → cole um **atalho** para esse arquivo.

A fila (`QUEUE_CONNECTION=database`) é processada pelo próprio agendador a cada minuto. Com mais volume, rode um worker dedicado (Supervisor): `php artisan queue:work --tries=3`.

## Backup

Cada cliente precisa do **banco**, de `storage/app` (anexos e logo) e da **`APP_KEY`** do `.env`. As chaves de licença do inventário são criptografadas com a `APP_KEY`: sem ela ficam ilegíveis, e quem tiver o banco **e** a chave consegue lê-las. Por isso o backup inteiro deve ser tratado como dado sigiloso (LGPD).

O `scripts/backup-todos.sh` faz tudo isso para todos os clientes do servidor. Cada execução cria `/var/backups/fluxhelp/AAAA-MM-DD_HHMM/<cliente>/` com `banco.sql.gz` e `arquivos.tar.gz` (`.env` + `storage/app`), confere se os arquivos abrem, apaga as cópias com mais de 14 dias e, se configurado, envia uma cópia para fora do servidor. Se um cliente falhar, os outros seguem e o script termina com erro.

### Configurar (uma vez, no servidor)

1. **Pasta local:** `sudo mkdir -p /var/backups/fluxhelp && sudo chown deploy: /var/backups/fluxhelp && sudo chmod 700 /var/backups/fluxhelp`.
2. **Cópia fora do servidor (obrigatória na prática):** se o servidor for perdido, a cópia local vai junto. Crie um bucket num armazenamento de objetos (Backblaze B2, Wasabi, Amazon S3, Cloudflare R2…), instale o rclone (`sudo apt install -y rclone`) e, como `deploy`, rode `rclone config` duas vezes:
   - um remote do provedor (ex.: `b2`), com uma chave de acesso **só daquele bucket**;
   - um remote do tipo **crypt** chamado `fluxhelp-cripto` apontando para `b2:nome-do-bucket`. Ele criptografa tudo antes de enviar. **Guarde as duas senhas do crypt no seu gerenciador de senhas**: sem elas, o backup remoto não pode ser lido.
3. **Aviso se o backup não rodar:** crie uma verificação no [healthchecks.io](https://healthchecks.io) (grátis) com período de 1 dia e tolerância de 2 h, e cadastre seu e-mail ou WhatsApp/Telegram. O script avisa o início, o sucesso e a falha; se ele nem rodar, o healthchecks avisa você.
4. **Agendar** em `/etc/cron.d/fluxhelp-backup` (todo dia às 3h15):
   ```cron
   FLUXHELP_BACKUP_REMOTO=fluxhelp-cripto:
   FLUXHELP_BACKUP_PING=https://hc-ping.com/seu-codigo
   15 3 * * * deploy bash /home/deploy/fluxhelp/scripts/backup-todos.sh >> /var/backups/fluxhelp/backup.log 2>&1
   ```
   Rode uma vez à mão (`bash ~/fluxhelp/scripts/backup-todos.sh`) para conferir.

Opcionais: `FLUXHELP_BACKUP_DIAS` (padrão 14), `FLUXHELP_BACKUP_DIR` e `FLUXHELP_BASE`.

### Restaurar um cliente

Teste a restauração de vez em quando (num banco de teste): backup que nunca foi restaurado não é garantia.

```bash
# 1. Baixe a cópia (se o servidor local foi perdido)
rclone copy fluxhelp-cripto:2026-11-19_0315/acme /tmp/restaurar-acme

# 2. Banco: restaura por cima do banco do cliente (use um banco vazio para testar)
cd /var/www/fluxhelp/acme && php artisan down
gunzip -c /tmp/restaurar-acme/banco.sql.gz | mysql fluxhelp_acme

# 3. Arquivos e .env (APP_KEY)
tar -xzf /tmp/restaurar-acme/arquivos.tar.gz -C /var/www/fluxhelp/acme
php artisan optimize && php artisan up
```

Num servidor novo, crie o cliente antes com o `novo-cliente.sh` (mesmo `--cliente` e `--dominio`) e depois siga os passos acima: o `.env` restaurado traz a `APP_KEY` e a senha do banco antigas. Ajuste então a senha do usuário MySQL (`ALTER USER ... IDENTIFIED BY '<DB_PASSWORD do .env>'`).

## Monitoramento

- **Site e agendador fora do ar:** cada cliente tem a rota pública `https://<domínio>/saude`. Ela responde **200** quando o banco, o agendador e a fila estão funcionando, e **503** dizendo o que falhou (sem nenhum dado do cliente). Cadastre essa URL num monitor de disponibilidade, como UptimeRobot ou Better Stack (os planos grátis bastam no começo), conferindo a cada 5 minutos e avisando por e-mail ou app. O agendador parado não derruba o site, mas para os e-mails, as automações e os chamados recorrentes; por isso ele é verificado aqui.
- **Erros do sistema:** para receber os erros na hora num canal do Slack (ou do Discord, com `/slack` no fim da URL do webhook), acrescente ao `.env` do cliente `LOG_STACK=daily,slack` e `LOG_SLACK_WEBHOOK_URL=<url do webhook>` e rode `php artisan optimize`. Os logs ficam em `storage/logs/`.
- **Backup:** o healthchecks.io (acima) avisa se o backup falhar ou não rodar.
- **Disco:** confira com `df -h` de vez em quando; anexos e backups locais crescem com o tempo.

## Segurança

- Use sempre HTTPS. Com `HELPDESK_REGISTRATION=false` (padrão), só o administrador cria contas.

## Site de vendas

A landing page fica em `site/index.html`: um arquivo só, sem servidor. Para ver no computador: `php -S 127.0.0.1:8020 -t site`. Para publicar, use um serviço de site estático (ex.: Cloudflare Pages, apontando para a pasta `site`) no domínio fluxhelp.com.br. O botão **Entrar** leva para `https://<empresa>.fluxhelp.com.br/login`.

## Desenvolvimento

```bash
cp .env.example .env && php artisan key:generate
php artisan migrate --seed   # dados de demonstração (admin@helpdesk.test / password)
composer run dev
php artisan test --compact
```
