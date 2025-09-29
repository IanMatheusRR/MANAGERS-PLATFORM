@echo off
REM Define o título da janela do terminal
title Servidor da Plataforma AT

REM Define o caminho para a pasta do Oracle Instant Client
set ORACLE_CLIENT_PATH=%~dp0instantclient

echo -----------------------------------------------------------------
echo Configurando o ambiente temporariamente...
echo Adicionando Oracle Instant Client ao PATH:
echo %ORACLE_CLIENT_PATH%
echo -----------------------------------------------------------------

REM Adiciona a pasta do Instant Client ao PATH desta janela do terminal
set PATH=%PATH%;%ORACLE_CLIENT_PATH%

echo.
echo -----------------------------------------------------------------
echo Iniciando o servidor PHP em http://localhost:8000
echo Pressione Ctrl+C nesta janela para parar o servidor.
echo -----------------------------------------------------------------

REM Inicia o servidor PHP a partir da pasta php-portable
%~dp0php-portable\php.exe -S localhost:8000 -t %~dp0