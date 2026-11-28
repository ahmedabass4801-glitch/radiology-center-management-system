<?php
require __DIR__ . '/../config/config.php';
$c = require __DIR__ . '/../config/catalog.php';
$specs = $c['specialties'] ?? []; $exams = $c['exams'] ?? []; $mri = $c['mri_specialty'] ?? '';
$err = [];
if (!in_array($mri, $specs, true)) $err[] = "mri_specialty \"{$mri}\" was not found in the specialties list";
$names = [];
foreach ($exams as $i => $e) {
    $n = $i + 1;
    if (!is_array($e) || count($e) < 4) { $err[] = "Exam #$n is incomplete: expected [name, specialty, price, duration]"; continue; }
    if (!in_array($e[1], $specs, true)) $err[] = "Exam \"{$e[0]}\": specialty \"{$e[1]}\" was not found in the specialties list";
    if (!is_numeric($e[2]) || $e[2] < 0) $err[] = "Exam \"{$e[0]}\": invalid price";
    if (!is_numeric($e[3]) || $e[3] < 1) $err[] = "Exam \"{$e[0]}\": invalid duration";
    if (isset($names[$e[0]])) $err[] = "Duplicate exam name: \"{$e[0]}\"";
    $names[$e[0]] = true;
}
if ($err) { echo "Update failed. Fix the following errors in catalog.php:\n - " . implode("\n - ", $err) . "\n"; exit(1); }

$pdo = new PDO('pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->beginTransaction();
$sid = []; $eid = [];
$pdo->exec('UPDATE specialties SET active=FALSE; UPDATE exam_types SET active=FALSE;');
$st = $pdo->prepare('INSERT INTO specialties(name,show_in_mri,active) VALUES(?,?,TRUE) ON CONFLICT (name) DO UPDATE SET show_in_mri=EXCLUDED.show_in_mri, active=TRUE RETURNING id');
foreach ($specs as $s) { $st->execute([$s, $s === $mri ? 't' : 'f']); $sid[$s] = $st->fetch()['id']; }
$st = $pdo->prepare('INSERT INTO exam_types(name,specialty_id,price,duration_min,active) VALUES(?,?,?,?,TRUE)
    ON CONFLICT (name) DO UPDATE SET specialty_id=EXCLUDED.specialty_id, price=EXCLUDED.price, duration_min=EXCLUDED.duration_min, active=TRUE RETURNING id');
foreach ($exams as $e) { $st->execute([$e[0], $sid[$e[1]], $e[2], (int)$e[3]]); $eid[$e[0]] = $st->fetch()['id']; }
$pdo->commit();
echo "All data has been updated successfully: " . count($specs) . " specialties, " . count($exams) . " exams\n";
