@echo off
cd /d "%~dp0.."
echo stop > stop.flag
taskkill /f /im php.exe
echo Server stopped. Run run_server.bat to start again.
