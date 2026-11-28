<?php

$dir = rtrim($argv[1] ?? '', '\\/');
$src = "$dir/php.ini-production"; $dst = "$dir/php.ini";
if (is_file($dst)) exit(0);
if (!is_file($src)) { fwrite(STDERR, "php.ini-production not found in $dir\n"); exit(1); }
$s = file_get_contents($src);
$ext = str_replace('\\', '/', $dir) . '/ext';
$s = preg_replace('/^;\s*extension_dir\s*=\s*"ext"/m', 'extension_dir = "' . $ext . '"', $s, 1, $n);
if (!$n) $s .= "\nextension_dir = \"$ext\"\n";
foreach (['pdo_pgsql', 'pgsql'] as $e) {
    $s = preg_replace('/^;\s*extension\s*=\s*' . $e . '[ \t]*(?=\r?$)/m', "extension=$e", $s, 1, $n);
    if (!$n && !preg_match('/^extension\s*=\s*' . $e . '[ \t]*(?=\r?$)/m', $s)) $s .= "\nextension=$e\n";
}
file_put_contents($dst, $s);
echo "php.ini created\n";
