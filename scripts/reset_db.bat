@echo off
set "PGBIN=C:\Program Files\PostgreSQL\16\bin"
cd /d "%~dp0.."

echo ==============================================================
echo   WARNING: this will DELETE the whole "clinic" database and
echo   create it again from scratch (empty, with the exam list).
echo   ALL patients, bookings and payments will be lost.
echo ==============================================================
echo.
set /p ANS=Type YES to continue: 
if /i not "%ANS%"=="YES" goto cancelled

echo.
echo Taking a backup before deleting...
if not exist backups mkdir backups
"C:\php\php.exe" bin\backup.php >> backups\backup_log.txt 2>&1

echo.
echo Enter the password of the PostgreSQL "postgres" user when asked.
"%PGBIN%\psql.exe" -U postgres -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS clinic WITH (FORCE);" -c "DROP USER IF EXISTS clinic_app;"
if errorlevel 1 goto failed

"%PGBIN%\psql.exe" -U postgres -v ON_ERROR_STOP=1 -f database\create_db.sql
if errorlevel 1 goto failed

set "PGPASSWORD=CHANGE_ME_DB_PASSWORD"
"%PGBIN%\psql.exe" -h 127.0.0.1 -U clinic_app -d clinic -v ON_ERROR_STOP=1 -f database\schema.sql
if errorlevel 1 goto failed

"C:\php\php.exe" bin\sync_catalog.php
if errorlevel 1 goto failed

echo.
echo Done. The database was recreated from scratch. Refresh the pages (F5).
pause
exit /b 0

:cancelled
echo Cancelled. Nothing was deleted.
pause
exit /b 0

:failed
echo.
echo ERROR: something failed. Make sure PostgreSQL is running and the postgres password is correct.
pause
exit /b 1
