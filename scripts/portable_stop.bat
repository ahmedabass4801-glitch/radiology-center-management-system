@echo off
cd /d "%~dp0.."
for %%I in ("%~dp0..\..") do set ROOT=%%~fI
taskkill /f /im php.exe >nul 2>&1
"%ROOT%\pgsql\bin\pg_ctl.exe" -D "%ROOT%\pgdata" -m fast stop
echo Stopped. You can remove the flash drive now.
pause
