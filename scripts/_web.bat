@echo off
cd /d "%~dp0.."
:loop
"C:\php\php.exe" -S 0.0.0.0:8080 -t public
if exist stop.flag exit /b
ping -n 4 127.0.0.1 >nul
goto loop
