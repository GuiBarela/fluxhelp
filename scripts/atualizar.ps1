# Fluxdesk — atualiza uma instalação de cliente (Windows) para a versão mais nova do repositório.
#
# Uso (na pasta da instalação):
#   powershell -ExecutionPolicy Bypass -File scripts\atualizar.ps1 [-Forcar] [-SemBackup]
#     -Forcar     roda todos os passos mesmo sem versão nova (ex.: depois de mudar o .env)
#     -SemBackup  pula o backup do banco (não recomendado)
#
# Passos: confere alterações locais → backup do banco → modo manutenção → git pull →
# dependências → build → migrations → caches → reinicia a fila → sai da manutenção.
# Se algo falhar, o sistema FICA em manutenção e o script mostra como voltar.

param(
    [switch]$Forcar,
    [switch]$SemBackup
)

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent $PSScriptRoot)

function Passo([string]$texto) { Write-Host "`n==> $texto" -ForegroundColor Cyan }
function Erro([string]$texto) { Write-Host "`n$texto" -ForegroundColor Red }

# Roda um programa externo e interrompe se ele terminar com erro
function Executar([string]$programa, [string[]]$argumentos) {
    & $programa @argumentos
    if ($LASTEXITCODE -ne 0) { throw "Falhou: $programa $($argumentos -join ' ') (código $LASTEXITCODE)" }
}

function EnvValor([string]$nome) {
    $linha = Get-Content .env | Where-Object { $_ -match "^$nome=" } | Select-Object -Last 1
    if (-not $linha) { return '' }
    $valor = ($linha -replace "^$nome=", '') -replace '\s+#.*$', ''
    return $valor.Trim().Trim('"').Trim("'")
}

if (-not (Test-Path .env)) { Erro 'Arquivo .env não encontrado. Esta pasta é uma instalação do Fluxdesk?'; exit 1 }

Passo 'Conferindo alterações locais'
$alterados = git status --porcelain --untracked-files=no
if ($alterados) {
    Erro 'Há arquivos do sistema alterados nesta instalação (git status). Resolva antes de atualizar:'
    git status --short --untracked-files=no
    exit 1
}

$versaoAnterior = (git rev-parse --short HEAD).Trim()
Executar git @('fetch', '--quiet', 'origin')
$branch = (git rev-parse --abbrev-ref HEAD).Trim()
$novos = [int](git rev-list --count "HEAD..origin/$branch")

if ($novos -eq 0 -and -not $Forcar) {
    Write-Host "Já está na versão mais nova ($versaoAnterior). Nada a fazer (use -Forcar para rodar mesmo assim)."
    exit 0
}
Write-Host "$novos alteração(ões) nova(s) em origin/$branch."
git log --oneline "HEAD..origin/$branch" | Select-Object -First 20

$arquivoBackup = ''
if (-not $SemBackup) {
    Passo 'Backup do banco'
    if (@('mysql', 'mariadb') -notcontains (EnvValor 'DB_CONNECTION')) {
        Erro 'Backup automático só para MySQL/MariaDB. Faça o backup manualmente ou rode com -SemBackup.'
        exit 1
    }

    $mysqldump = (Get-Command mysqldump -ErrorAction SilentlyContinue).Source
    if (-not $mysqldump) {
        # Laragon: C:\laragon\bin\mysql\<versão>\bin\mysqldump.exe
        $mysqldump = Get-ChildItem 'C:\laragon\bin\mysql\*\bin\mysqldump.exe' -ErrorAction SilentlyContinue |
            Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
    }
    if (-not $mysqldump) { Erro 'mysqldump não encontrado. Instale o cliente MySQL ou rode com -SemBackup.'; exit 1 }

    New-Item -ItemType Directory -Force storage\app\backups | Out-Null
    $arquivoBackup = "storage\app\backups\antes-de-atualizar-$(Get-Date -Format 'yyyyMMdd-HHmmss')-$versaoAnterior.sql"

    $env:MYSQL_PWD = EnvValor 'DB_PASSWORD'
    try {
        # --result-file grava o arquivo direto (sem passar pelo PowerShell, que mudaria a codificação)
        Executar $mysqldump @(
            "--host=$(EnvValor 'DB_HOST')", "--port=$(EnvValor 'DB_PORT')", "--user=$(EnvValor 'DB_USERNAME')",
            '--single-transaction', '--routines', '--triggers', '--no-tablespaces',
            "--result-file=$arquivoBackup", (EnvValor 'DB_DATABASE')
        )
    } finally {
        Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
    }
    Write-Host "Backup salvo em $arquivoBackup"
}

try {
    Passo 'Entrando em modo manutenção'
    Executar php @('artisan', 'down', '--retry=60')

    Passo 'Baixando a versão nova'
    Executar git @('merge', '--ff-only', "origin/$branch")

    Passo 'Dependências PHP'
    Executar composer @('install', '--no-dev', '--optimize-autoloader', '--no-interaction')

    Passo 'Telas (npm)'
    Executar npm @('ci', '--no-audit', '--no-fund')
    Executar npm @('run', 'build')

    Passo 'Banco de dados'
    Executar php @('artisan', 'migrate', '--force')

    Passo 'Caches'
    Executar php @('artisan', 'optimize:clear')
    Executar php @('artisan', 'optimize')

    Passo 'Reiniciando a fila'
    Executar php @('artisan', 'queue:restart')
} catch {
    Erro "A atualização FALHOU: $($_.Exception.Message)"
    Erro 'O sistema continua em modo manutenção. Para voltar à versão anterior:'
    Write-Host "  git reset --hard $versaoAnterior"
    if ($arquivoBackup) { Write-Host "  mysql -u <usuario> -p <banco> < $arquivoBackup   # só se as migrations rodaram" }
    Write-Host '  composer install --no-dev --optimize-autoloader; npm ci; npm run build'
    Write-Host '  php artisan optimize; php artisan up'
    exit 1
}

Passo 'Saindo do modo manutenção'
Executar php @('artisan', 'up')

Write-Host "`nFluxdesk atualizado: $versaoAnterior → $((git rev-parse --short HEAD).Trim())" -ForegroundColor Green
