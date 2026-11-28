@echo off
cd /d "%~dp0.."
for %%I in ("%~dp0..\..") do set ROOT=%%~fI
set CLINIC_PORTABLE=1
set CLINIC_DB_PORT=5433
set CLINIC_PG_BIN=%ROOT%\pgsql\bin
"%ROOT%\php\php.exe" bin\backup.php
pause
