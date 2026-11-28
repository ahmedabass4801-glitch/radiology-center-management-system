@echo off
cd /d "%~dp0"
"C:\php\php.exe" backup.php >> backups\backup_log.txt 2>&1
