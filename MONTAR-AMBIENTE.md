# Montar o ambiente do Fluxhelp num computador novo

Guia para o **Claude Code** (ou uma pessoa) deixar um Windows pronto para desenvolver o Fluxhelp: o sistema dos clientes, o painel central de cobrança e o site de vendas, todos rodando no próprio computador.

## Como pedir ao Claude

Instale o app do Claude, abra a aba **Code**, escolha a pasta `Documentos` (ou outra onde os projetos devem ficar) e mande:

> Siga o guia MONTAR-AMBIENTE.md do repositório privado github.com/GuiBarela/fluxhelp para montar o ambiente do Fluxhelp neste computador. Se o repositório ainda não estiver clonado, clone primeiro. Responda em português.

---

## Instruções para o Claude

Execute as etapas em ordem. Ao fim de cada uma, confira o resultado indicado antes de seguir. Diga ao usuário o que está fazendo em frases curtas, em português.

### Regras (valem o tempo todo)

- Responda em português.
- **Nunca** faça commit de `.env`, de backups `.sql` nem de planilhas.
- **Nunca** faça `git push` sem perguntar ao usuário antes.
- Use só os bancos `fluxhelp` e `fluxhelp_central`. Se existir um banco chamado `helpdesk`, **não mexa nele**: é de outro sistema em produção.
- **Não peça nem leia chaves e senhas pelo chat.** A chave do Asaas e a senha do painel o usuário digita sozinho, no `.env` ou no terminal (etapas 6 e 7).
- Não instale programas sem avisar o usuário. Se faltar algum, diga qual e de onde baixar, e espere ele instalar.

### Etapa 1: conferir os programas

Rode e confira as versões:

| Comando | Precisa de |
|---|---|
| `git --version` | qualquer |
| `php -v` | **8.3 ou mais novo**, com as extensões `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` e `zip` (`php -m`) |
| `composer --version` | 2.x |
| `node -v` | **22.x** (o Vite não roda em versões antigas) |
| `mysql --version` | MySQL 8 ou MariaDB 10.6+ |

O mais simples no Windows é o **Laragon Full** (PHP, MySQL, Composer e Node 22). Sem o Laragon, instale o **Node.js 22 LTS** à parte. O MySQL precisa estar **ligado** (botão *Start All* do Laragon).

- **Comando não encontrado** (`php`, `mysql`, `composer`, `node`): o Laragon não põe as pastas dele no PATH. Com o aval do usuário, acrescente ao PATH **do usuário** (sem apagar o que já existe) as pastas `C:\laragon\bin\php\php-*`, `C:\laragon\bin\mysql\mysql-*\bin`, `C:\laragon\bin\composer` e `C:\laragon\bin\nodejs\node-v22` (ou peça para ele usar o menu do Laragon *Tools → Path → Add Laragon to Path*). Só vale em terminais abertos depois; até lá, use o caminho completo.
- **Falta a extensão `zip`**: o Laragon vem com ela desligada. Ligue pelo menu *PHP → Extensions → zip* do Laragon, ou troque `;extension=zip` por `extension=zip` no `php.ini` (guarde uma cópia antes).

### Etapa 2: baixar os repositórios

Os dois são privados. Na primeira vez, o Git abre uma janela para o usuário entrar na conta do GitHub: avise e espere.

```powershell
git clone https://github.com/GuiBarela/fluxhelp.git
git clone https://github.com/GuiBarela/fluxhelp-central.git
```

Se as pastas já existirem, rode `git pull` em cada uma em vez de clonar.

### Etapa 3: criar os bancos

```powershell
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS fluxhelp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS fluxhelp_central CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

Se o MySQL tiver senha no `root`, pergunte ao usuário qual usuário usar e ajuste `DB_USERNAME` e `DB_PASSWORD` nos dois `.env` (sem repetir a senha no chat).

### Etapa 4: o sistema (pasta `fluxhelp`)

```powershell
composer install
npm ci
npm run build
copy .env.example .env
php artisan key:generate
```

No `.env`, troque `APP_URL` para `http://127.0.0.1:8010`. Depois:

```powershell
php artisan migrate --seed
php artisan storage:link
php artisan test --compact
```

**Confira:** todos os testes passam. O `--seed` cria dados de demonstração (fictícios), o que só é permitido neste banco `fluxhelp`.

### Etapa 5: o painel central (pasta `fluxhelp-central`)

```powershell
composer install
npm ci
npm run build
copy .env.example .env
php artisan key:generate
```

No `.env`, troque `APP_URL` para `http://127.0.0.1:8030`. Depois:

```powershell
php artisan migrate
php artisan db:seed
php artisan test --compact
```

**Confira:** todos os testes passam e existem os planos Essencial, Equipe e Empresa.

### Etapa 6: chave do Asaas (o usuário faz)

Peça ao usuário para:

1. Entrar no **Asaas sandbox** (sandbox.asaas.com), em *Integrações → Chaves de API*, e copiar a chave (ou gerar uma nova: o Asaas só mostra a chave uma vez). Ela começa com `$aact_hmlg_`.
2. Abrir `fluxhelp-central\.env` e colar depois de `ASAAS_API_KEY=`.

Para conferir **sem mostrar a chave**, rode na pasta `fluxhelp-central`:

```powershell
php artisan tinker --execute '$k = (string) config("services.asaas.key"); echo json_encode(["tamanho" => strlen($k), "sandbox" => str_starts_with($k, "\$aact_hmlg_")]);'
```

O esperado é `"sandbox":true` com tamanho maior que 100. `ASAAS_WEBHOOK_TOKEN` pode ficar vazio no computador local (o Asaas não alcança o computador pela internet).

### Etapa 7: usuário do painel (o usuário faz)

O comando pede nome, e-mail e senha de forma interativa. Peça ao usuário para rodar no terminal, na pasta `fluxhelp-central`:

```powershell
php artisan central:usuario
```

### Etapa 8: ligar e conferir

O usuário liga os três de uma vez com dois cliques em `fluxhelp\scripts\ligar-local.bat` (abre uma janela para cada um; para desligar, é só fechar as janelas). O Claude pode ligar cada um em segundo plano:

| O quê | Comando (na pasta) | Endereço |
|---|---|---|
| Sistema | `php artisan serve --port=8010` (`fluxhelp`) | http://127.0.0.1:8010 |
| Painel central | `php artisan serve --port=8030` (`fluxhelp-central`) | http://127.0.0.1:8030 |
| Site de vendas | `php -S 127.0.0.1:8020 -t site` (`fluxhelp`) | http://127.0.0.1:8020 |

**Confira:**

- `http://127.0.0.1:8010/login` abre com o título **Fluxhelp**. Login de demonstração: `admin@helpdesk.test`, senha `password`.
- `http://127.0.0.1:8030/entrar` abre com o título **Fluxhelp Central**, e o usuário consegue entrar com a conta da etapa 7.
- `http://127.0.0.1:8020` mostra o site de vendas.

No fim, mostre ao usuário um resumo: o que ficou pronto, os endereços, e o que não foi feito (se algum passo foi pulado).

---

## Para continuar trabalhando

- Para ligar o ambiente: Laragon em *Start All* e dois cliques em `fluxhelp\scripts\ligar-local.bat`.
- Antes de começar, rode `git pull` nas duas pastas; ao terminar, faça commit e (com o usuário de acordo) push. O GitHub é o que liga o computador de casa e o notebook.
- Cada pasta tem o próprio README com os detalhes: instalação em servidor, scripts de cliente novo, atualização, backup, monitoramento, e-mail, assinatura (`helpdesk:assinatura`) e o painel central (Asaas, webhook, régua de cobrança).
- O `.env` de cada computador é só dele. Se mudar uma configuração que vale para todos, mude também o `.env.example`.
