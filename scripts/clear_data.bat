@echo off
set "PGBIN=C:\Program Files\PostgreSQL\16\bin"
set "PGPASSWORD=CHANGE_ME_DB_PASSWORD"
cd /d "%~dp0.."

echo ==============================================================
echo   WARNING: this will permanently delete ALL patients, bookings,
echo   exams, payments and daily records.
echo   The exam list and prices will NOT be deleted.
echo ==============================================================
echo.
set /p ANS=Type YES to continue: 
if /i not "%ANS%"=="YES" goto cancelled

echo.
echo Taking a backup before deleting...
"C:\php\php.exe" bin\backup.php >> backups\backup_log.txt 2>&1

echo Deleting data...
"%PGBIN%\psql.exe" -h 127.0.0.1 -U clinic_app -d clinic -v ON_ERROR_STOP=1 -f database\clear_data.sql
if errorlevel 1 goto failed

echo.
echo Done. All old data was deleted. Refresh the pages (F5).
pause
exit /b 0

:cancelled
echo Cancelled. Nothing was deleted.
pause
exit /b 0

:failed
echo.
echo ERROR: data was NOT deleted. Make sure PostgreSQL is running.
pause
exit /b 1
