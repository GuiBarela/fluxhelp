@echo off
rem Fluxhelp - liga o ambiente de desenvolvimento no proprio computador, cada um numa janela:
rem   Sistema         http://127.0.0.1:8010  (pasta fluxhelp)
rem   Site de vendas  http://127.0.0.1:8020  (pasta fluxhelp\site)
rem   Painel central  http://127.0.0.1:8030  (pasta fluxhelp-central, ao lado da fluxhelp)
rem
rem Uso: de dois cliques neste arquivo, ou rode scripts\ligar-local.bat.
rem Antes, ligue o MySQL (Laragon: Start All). Para desligar, feche as janelas.
rem Precisa do php no PATH (veja o MONTAR-AMBIENTE.md).

setlocal
set "SISTEMA=%~dp0.."
set "CENTRAL=%~dp0..\..\fluxhelp-central"

where php >nul 2>nul || (
    echo O comando php nao foi encontrado. Coloque o PHP do Laragon no PATH ou abra o terminal pelo Laragon.
    pause
    exit /b 1
)

start "Fluxhelp - sistema (8010)" /D "%SISTEMA%" php artisan serve --port=8010
start "Fluxhelp - site de vendas (8020)" /D "%SISTEMA%" php -S 127.0.0.1:8020 -t site

if exist "%CENTRAL%\artisan" (
    start "Fluxhelp Central (8030)" /D "%CENTRAL%" php artisan serve --port=8030
) else (
    echo Pasta fluxhelp-central nao encontrada ao lado da fluxhelp: o painel central nao foi ligado.
)

echo.
echo Sistema:         http://127.0.0.1:8010
echo Site de vendas:  http://127.0.0.1:8020
echo Painel central:  http://127.0.0.1:8030
endlocal
