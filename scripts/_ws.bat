@echo off
cd /d "%~dp0.."
:loop
"C:\php\php.exe" bin\ws_server.php
if exist stop.flag exit /b
ping -n 4 127.0.0.1 >nul
goto loop
