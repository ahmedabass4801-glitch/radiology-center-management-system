@echo off
set PGBIN=C:\Program Files\PostgreSQL\16\bin
cd /d "%~dp0"
"%PGBIN%\psql.exe" -U postgres -f create_db.sql
set PGPASSWORD=CHANGE_ME_DB_PASSWORD
"%PGBIN%\psql.exe" -h 127.0.0.1 -U clinic_app -d clinic -f schema.sql
"C:\php\php.exe" sync_catalog.php
pause
