@echo off
cd /d "%~dp0.."
if exist stop.flag del stop.flag
"C:\php\php.exe" bin\sync_catalog.php
start "clinic-web" /min "%~dp0_web.bat"
start "clinic-ws" /min "%~dp0_ws.bat"
