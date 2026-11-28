<?php

require __DIR__ . '/../config/config.php';
$sep = DIRECTORY_SEPARATOR; $win = $sep === '\\';
$bin = function ($n) use ($sep, $win) { return $win ? '"' . PG_BIN . $sep . $n . '.exe"' : $n; };
if (!is_dir(BACKUP_DIR)) @mkdir(BACKUP_DIR, 0777, true);
$stamp = date('Y-m-d_H-i-s');
$file = BACKUP_DIR . $sep . "clinic_$stamp.dump";
$status = ['ok' => false, 'last_attempt' => date('Y-m-d H:i'), 'last_success' => null, 'file' => null, 'size' => 0, 'copies' => [], 'error' => null];
$old = backupOld();
if ($old) { $status['last_success'] = $old['last_success']; $status['file'] = $old['file']; }
putenv('PGPASSWORD=' . DB_PASS);
$cmd = $bin('pg_dump') . ' -h ' . DB_HOST . ' -p ' . DB_PORT . ' -U ' . DB_USER . ' -F c -f ' . escapeshellarg($file) . ' ' . DB_NAME . ' 2>&1';
exec($cmd, $o, $rc);
if ($rc !== 0 || !is_file($file) || filesize($file) < 100) {
    $status['error'] = 'pg_dump failed: ' . implode(' ', $o); @unlink($file);
} else {
    exec($bin('pg_restore') . ' --list ' . escapeshellarg($file) . ' 2>&1', $o2, $rc2);  
    if ($rc2 !== 0) { $status['error'] = 'verify failed'; @unlink($file); }
    else {
        $status['ok'] = true; $status['last_success'] = date('Y-m-d H:i'); $status['file'] = basename($file); $status['size'] = filesize($file);
        foreach (BACKUP_TARGETS as $t) {
            $okc = false;
            if (!is_dir($t)) @mkdir($t, 0777, true);
            if (is_dir($t) && @copy($file, $t . $sep . basename($file))) { $okc = true; prune($t); }
            $status['copies'][] = ['target' => $t, 'ok' => $okc];
        }
        prune(BACKUP_DIR);
    }
}
file_put_contents(BACKUP_DIR . $sep . 'status.json', json_encode($status, JSON_UNESCAPED_UNICODE));
echo ($status['ok'] ? 'OK ' : 'FAILED ') . $status['error'] . "\n";
foreach ($status['copies'] as $c) echo ($c['ok'] ? '  copied -> ' : '  FAILED  -> ') . $c['target'] . "\n";
exit($status['ok'] ? 0 : 1);

function backupOld() { $f = BACKUP_DIR . DIRECTORY_SEPARATOR . 'status.json'; return is_file($f) ? json_decode(file_get_contents($f), true) : null; }
function prune($dir) {  
    $files = glob($dir . DIRECTORY_SEPARATOR . 'clinic_*.dump'); rsort($files);
    $seen = [];
    foreach ($files as $i => $f) {
        if ($i < KEEP_RECENT) continue;
        $day = substr(basename($f), 7, 10);
        $age = (time() - filemtime($f)) / 86400;
        if ($age > KEEP_DAILY_DAYS || isset($seen[$day])) @unlink($f); else $seen[$day] = true;
    }
}
