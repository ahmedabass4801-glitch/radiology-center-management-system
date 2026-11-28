@echo off
setlocal
cd /d "%~dp0.."
for %%I in ("%~dp0..\..") do set ROOT=%%~fI
set PHP=%ROOT%\php\php.exe
set PGBIN=%ROOT%\pgsql\bin
set PGDATA=%ROOT%\pgdata
set CLINIC_PORTABLE=1
set CLINIC_DB_PORT=5433
set CLINIC_PG_BIN=%PGBIN%

if not exist "%PHP%" (echo [X] php.exe not found in "%ROOT%\php" & pause & exit /b 1)
if not exist "%PGBIN%\pg_ctl.exe" (echo [X] pgsql not found in "%ROOT%\pgsql" & pause & exit /b 1)

"%PHP%" -n bin\portable_prepare.php "%ROOT%\php"
if errorlevel 1 (echo [X] php.ini setup failed & pause & exit /b 1)
"%PHP%" -m | findstr /i "pdo_pgsql" >nul
if errorlevel 1 (echo [X] PHP cannot load pdo_pgsql. Install vc_redist.x64.exe then try again. & pause & exit /b 1)

set FIRST=
if not exist "%PGDATA%\PG_VERSION" (
  echo Creating database folder, first run only...
  "%PGBIN%\initdb.exe" -D "%PGDATA%" -U postgres -A trust -E UTF8 --locale=C
  if errorlevel 1 (echo [X] initdb failed. Do NOT run as Administrator. Folder must be on NTFS. & pause & exit /b 1)
  set FIRST=1
)

"%PGBIN%\pg_ctl.exe" -D "%PGDATA%" status >nul 2>&1
if errorlevel 1 (
  "%PGBIN%\pg_ctl.exe" -D "%PGDATA%" -o "-p %CLINIC_DB_PORT%" -l "%ROOT%\pg.log" -w start
  if errorlevel 1 (echo [X] PostgreSQL did not start. See "%ROOT%\pg.log" & pause & exit /b 1)
)

if defined FIRST (
  "%PGBIN%\psql.exe" -h 127.0.0.1 -p %CLINIC_DB_PORT% -U postgres -f database\create_db.sql
  "%PGBIN%\psql.exe" -h 127.0.0.1 -p %CLINIC_DB_PORT% -U clinic_app -d clinic -f database\schema.sql
)

"%PHP%" bin\sync_catalog.php
if errorlevel 1 (echo [X] bin\sync_catalog.php failed & pause & exit /b 1)

start "clinic-web" /min "%PHP%" -S 0.0.0.0:8080 -t public
start "clinic-ws" /min "%PHP%" bin\ws_server.php

echo.
echo ===== System is running =====
echo Reception : http://localhost:8080/
echo MRI room  : http://localhost:8080/mri.html
echo From another device use this PC address:
ipconfig | findstr /i "IPv4"
echo (If Windows Firewall asks about php.exe: Allow access on Private networks)
echo To stop: run portable_stop.bat
pause
