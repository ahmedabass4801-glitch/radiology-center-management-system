@echo off
cd /d "%~dp0.."
powershell -Command "Start-Process -FilePath '%~dp0install_tasks.bat' -Verb RunAs -Wait"
timeout /t 3 /nobreak >nul
start "" "%~dp0run_server.bat"
exit
