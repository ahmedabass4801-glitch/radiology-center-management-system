@echo off
cd /d "%~dp0.."
netsh advfirewall firewall add rule name="Clinic Web" dir=in action=allow protocol=TCP localport=8080 profile=private,domain,public
netsh advfirewall firewall add rule name="Clinic WS"  dir=in action=allow protocol=TCP localport=8081 profile=private,domain,public
if not exist backups mkdir backups
schtasks /create /f /tn "ClinicServer" /tr "\"%~dp0run_server.bat\"" /sc onstart /ru SYSTEM
schtasks /create /f /tn "ClinicBackup" /tr "\"%~dp0backup.bat\"" /sc hourly /ru SYSTEM
echo Done. Restart the PC or run run_server.bat now.
pause
