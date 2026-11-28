<?php

require __DIR__ . '/../config/config.php';
if ($argc < 2 || !is_file($argv[1])) { echo "Usage: php restore.php <backup.dump>\n"; exit(1); }
echo "سيتم استبدال قاعدة البيانات الحالية بالنسخة: {$argv[1]}\nاكتب YES للمتابعة: ";
if (trim(fgets(STDIN)) !== 'YES') { echo "تم الإلغاء\n"; exit; }
$win = DIRECTORY_SEPARATOR === '\\';
$b = $win ? '"' . PG_BIN . '\\pg_restore.exe"' : 'pg_restore';
putenv('PGPASSWORD=' . DB_PASS);
passthru($b . ' -h ' . DB_HOST . ' -p ' . DB_PORT . ' -U ' . DB_USER . ' -d ' . DB_NAME . ' --clean --if-exists --no-owner ' . escapeshellarg($argv[1]), $rc);
echo $rc === 0 ? "تمت الاستعادة بنجاح\n" : "انتهت الاستعادة مع تحذيرات/أخطاء (راجع الرسائل أعلاه)\n";
