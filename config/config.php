<?php
date_default_timezone_set('Africa/Cairo');
define('TZ', 'Africa/Cairo');
define('DB_HOST', '127.0.0.1');
define('DB_PORT', getenv('CLINIC_DB_PORT') ?: '5432');
define('DB_NAME', 'clinic');
define('DB_USER', 'clinic_app');
define('DB_PASS', getenv('CLINIC_DB_PASS') ?: 'CHANGE_ME_DB_PASSWORD');
define('WS_PORT', 8081);
define('WS_INTERNAL_PORT', 8082);
define('BACKUP_DIR', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups');
define('BACKUP_TARGETS', ['E:\\ClinicBackups2', 'F:\\ClinicBackups3']);
define('PG_BIN', getenv('CLINIC_PG_BIN') ?: 'C:\\Program Files\\PostgreSQL\\16\\bin');
define('KEEP_RECENT', 48);
define('KEEP_DAILY_DAYS', 365);
define('RETENTION_DAYS', 365);
