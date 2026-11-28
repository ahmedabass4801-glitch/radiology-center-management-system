<?php
require __DIR__ . '/../config/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

class ApiError extends Exception {}
function out($d) { echo json_encode(['ok' => true, 'data' => $d], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR); exit; }
function fail($m) { echo json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE); exit; }
function bad($m) { throw new ApiError($m); }

try {
    $pdo = new PDO('pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec("SET TIME ZONE '" . TZ . "'");
} catch (Throwable $e) { @file_put_contents(__DIR__ . '/../error.log', date('c') . ' db connect: ' . $e->getMessage() . "\n", FILE_APPEND); fail('تعذر الاتصال بقاعدة البيانات'); }

function ex($sql, $p = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s; }
function qa($sql, $p = []) { return ex($sql, $p)->fetchAll(); }
function q1($sql, $p = []) { $r = qa($sql, $p); return $r ? $r[0] : null; }
function audit($a, $d) { ex('INSERT INTO audit_log(action,detail) VALUES(?,?)', [$a, json_encode($d, JSON_UNESCAPED_UNICODE)]); }
function notify() {
    $f = @stream_socket_client('tcp://127.0.0.1:' . WS_INTERNAL_PORT, $en, $es, 1);
    if ($f) { @fwrite($f, "changed\n"); @fclose($f); }
}
function vdate($d) { if (!is_string($d) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) bad('تاريخ غير صحيح'); return $d; }
function vfuture($d) { $d = vdate($d); if ($d < date('Y-m-d')) bad('مينفعش الحجز لتاريخ قبل النهاردة'); return $d; }
function vnum($v, $name, $min = 0) { if (!is_numeric($v) || $v < $min) bad("قيمة غير صحيحة: $name"); return $v + 0; }
function vstr($v, $name) { $v = trim((string)$v); if ($v === '') bad("مطلوب: $name"); return $v; }

function digits($s) {
    return strtr((string)$s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
                              '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
}
function vname($n) {
    $n = trim(preg_replace('/\s+/u', ' ', (string)$n));
    if ($n === '') bad('اكتب اسم المريض');
    if (!preg_match('/^[\p{L}\p{M}\s.\'\-]+$/u', $n)) bad('الاسم لازم يكون حروف فقط (بدون أرقام أو رموز)');
    if (strlen($n) > 200) bad('الاسم طويل جدًا');
    return $n;
}
function vphone($p) {
    $p = preg_replace('/\s+/', '', digits($p));
    if ($p === '') return '';
    if (!preg_match('/^01[0125]\d{8}$/', $p)) bad('رقم الهاتف لازم 11 رقم ويبدأ بـ 010 أو 011 أو 012 أو 015');
    return $p;
}
function vage($a) {
    $a = trim(digits($a));
    if ($a === '') return null;
    if (!preg_match('/^\d{1,3}$/', $a) || (int)$a > 120) bad('السن غير صحيح (من 0 إلى 120)');
    return (int)$a;
}
function vdoctor($d) {
    $d = trim(preg_replace('/\s+/u', ' ', (string)$d));
    if (strlen($d) > 400) bad('اسم الطبيب طويل جدًا');
    return $d;
}
function ensureSchema() {
    $cols = [['patients', 'doctor', 'TEXT'], ['exams', 'report_doctor', 'TEXT'], ['exams', 'technician', 'TEXT'], ['payments', 'counted_date', 'DATE']];
    foreach ($cols as $c) {
        try {
            if (!q1("SELECT 1 AS x FROM information_schema.columns WHERE table_name=? AND column_name=?", [$c[0], $c[1]]))
                ex('ALTER TABLE ' . $c[0] . ' ADD COLUMN ' . $c[1] . ' ' . $c[2]);
        } catch (Throwable $e) {
            @file_put_contents(__DIR__ . '/../error.log', date('c') . ' schema: ' . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}
function visitKey($v) {
    $best = null;
    foreach ($v['exams'] as $e) {
        if (in_array($e['status'], ['booked', 'in_progress'], true)) {
            $k = -((int)$e['priority']) * 1000000000000 + (int)$e['queue_pos'];
            if ($best === null || $k < $best) $best = $k;
        }
    }
    return $best === null ? PHP_INT_MAX : $best;
}
const STATUSES = ['booked', 'in_progress', 'done', 'no_show'];

function etaMap($date) {
    if ($date !== date('Y-m-d')) return [];
    $rows = qa("SELECT e.id,e.specialty_id,e.duration_min,e.status FROM exams e JOIN visits v ON v.id=e.visit_id
        WHERE v.visit_date=? AND NOT v.cancelled AND e.status IN ('booked','in_progress')
        ORDER BY e.specialty_id, (e.status='in_progress') DESC, e.priority DESC, e.queue_pos, e.id", [$date]);
    $m = []; $cum = []; $pos = [];
    foreach ($rows as $r) {
        $s = $r['specialty_id']; $c = isset($cum[$s]) ? $cum[$s] : 0; $p = isset($pos[$s]) ? $pos[$s] : 0;
        $in = $r['status'] === 'in_progress';
        $m[$r['id']] = ['pos' => $p + 1, 'eta_min' => $in ? 0 : $c, 'eta_at' => date('H:i', time() + ($in ? 0 : $c) * 60)];
        $cum[$s] = $c + (int)$r['duration_min']; $pos[$s] = $p + 1;
    }
    return $m;
}
function attach(&$visits, $date = null) {
    if (!$visits) return;
    $ids = implode(',', array_map('intval', array_column($visits, 'id')));
    $eta = $date ? etaMap($date) : [];
    $exams = qa("SELECT e.*, COALESCE((SELECT SUM(amount) FROM payments p WHERE p.exam_id=e.id),0) AS paid
        FROM exams e WHERE e.visit_id IN ($ids) ORDER BY e.priority DESC, e.queue_pos, e.id");
    $pays = qa("SELECT p.*, e.exam_name FROM payments p LEFT JOIN exams e ON e.id=p.exam_id WHERE p.visit_id IN ($ids) ORDER BY p.paid_at");
    foreach ($visits as &$v) {
        $v['exams'] = []; $v['payments'] = []; $v['total'] = 0; $v['paid'] = 0;
        foreach ($exams as $e) if ($e['visit_id'] == $v['id']) {
            if (isset($eta[$e['id']])) $e['eta'] = $eta[$e['id']];
            $v['exams'][] = $e;
            if ($e['status'] !== 'no_show') $v['total'] += $e['price'];
        }
        foreach ($pays as $p) if ($p['visit_id'] == $v['id']) { $v['payments'][] = $p; $v['paid'] += $p['amount']; }
        $v['remaining'] = $v['total'] - $v['paid'];
    }
}

function recalc($vid) {  
    if (!$vid) return;
    ex("UPDATE visits SET balance =
          COALESCE((SELECT SUM(price) FROM exams WHERE visit_id=? AND status<>'no_show'),0)
        - COALESCE((SELECT SUM(amount) FROM payments WHERE visit_id=?),0) WHERE id=?", [$vid, $vid, $vid]);
}

function retentionDays() { return defined('RETENTION_DAYS') ? (int)RETENTION_DAYS : 30; }
function purge_old($days) {
    $cut = date('Y-m-d', strtotime("-$days days"));
   
    $last = q1('SELECT GREATEST((SELECT MAX(created_at) FROM visits), (SELECT MAX(paid_at) FROM payments)) AS m')['m'];
    if (!$last || strtotime($last) < time() - 7 * 86400) return ['skipped' => 'no_recent_activity'];
    $old = "SELECT id FROM visits WHERE visit_date < ? AND balance <= 0";  
   
    ex("UPDATE payments p SET patient_name = pt.name, visit_date = v.visit_date,
            exam_label = (SELECT string_agg(exam_name, '، ' ORDER BY id) FROM exams WHERE visit_id = v.id),
            exam_id = NULL, patient_id = NULL, visit_id = NULL
        FROM visits v JOIN patients pt ON pt.id = v.patient_id
        WHERE p.visit_id = v.id AND v.visit_date < ? AND v.balance <= 0 AND p.paid_at >= ?", [$cut, $cut]);
    ex("DELETE FROM payments WHERE visit_id IN ($old)", [$cut]);
    ex("DELETE FROM exams    WHERE visit_id IN ($old)", [$cut]);
    $nv = ex('DELETE FROM visits WHERE visit_date < ? AND balance <= 0', [$cut])->rowCount();
    $np = ex('DELETE FROM patients WHERE created_at < ? AND NOT EXISTS (SELECT 1 FROM visits v WHERE v.patient_id = patients.id)', [$cut])->rowCount();
    ex('DELETE FROM payments WHERE visit_id IS NULL AND paid_at < ?', [$cut]);
    $nr = ex('DELETE FROM refunds WHERE at < ?', [$cut])->rowCount();
    ex('DELETE FROM audit_log WHERE at < ?', [$cut]);
    return ['cut' => $cut, 'visits' => $nv, 'patients' => $np, 'refunds' => $nr];
}
function maybePurge() {  
    global $pdo;
    $days = retentionDays();
    if ($days <= 0) return;
    $today = date('Y-m-d');
    try {
        $m = q1("SELECT v FROM meta WHERE k='last_purge'");
        if ($m && $m['v'] === $today) return;
        $pdo->beginTransaction();
        if (!q1('SELECT pg_try_advisory_xact_lock(7001) AS ok')['ok']) { $pdo->rollBack(); return; }
        $m = q1("SELECT v FROM meta WHERE k='last_purge'");
        if ($m && $m['v'] === $today) { $pdo->rollBack(); return; }
        $r = purge_old($days);
        ex("INSERT INTO meta(k,v) VALUES('last_purge',?) ON CONFLICT (k) DO UPDATE SET v=EXCLUDED.v", [$today]);
        audit('purge', $r);
        $pdo->commit();
        if (!isset($r['skipped'])) notify();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        @file_put_contents(__DIR__ . '/../error.log', date('c') . ' purge: ' . $e->getMessage() . "\n", FILE_APPEND);
    }
}
function backupStatus() {
    $f = BACKUP_DIR . DIRECTORY_SEPARATOR . 'status.json';
    return is_file($f) ? json_decode(file_get_contents($f), true) : null;
}

function a_bootstrap($in) {
    ensureSchema();
    maybePurge();
    return [
        'today' => date('Y-m-d'),
        'specialties' => qa('SELECT * FROM specialties ORDER BY id'),
        'exam_types' => qa('SELECT t.*, s.name AS specialty_name FROM exam_types t JOIN specialties s ON s.id=t.specialty_id ORDER BY t.name'),
        'backup' => backupStatus(),
    ];
}
function a_day($in) {
    $d = vdate($in['date'] ?? '');
    $v = qa('SELECT v.*, p.name AS patient_name, p.phone, p.age, p.doctor, p.notes AS patient_notes FROM visits v JOIN patients p ON p.id=v.patient_id WHERE v.visit_date=? ORDER BY v.id', [$d]);
    attach($v, $d);
    usort($v, function ($a, $b) {  
        $ka = visitKey($a); $kb = visitKey($b);
        return $ka <=> $kb ?: $a['id'] <=> $b['id'];
    });
    return ['date' => $d, 'visits' => $v];
}
function a_patient_search($in) {
    $q = trim($in['q'] ?? '');
    if ($q === '') return [];
    if (ctype_digit($q) && strlen($q) <= 6)
        return qa('SELECT * FROM patients WHERE id=? OR phone LIKE ? ORDER BY id DESC LIMIT 30', [(int)$q, "%$q%"]);
    return qa('SELECT * FROM patients WHERE name ILIKE ? OR phone LIKE ? ORDER BY id DESC LIMIT 30', ["%$q%", "%$q%"]);
}
function a_patient_history($in) {
    $p = q1('SELECT * FROM patients WHERE id=?', [(int)($in['id'] ?? 0)]);
    if (!$p) bad('المريض غير موجود');
    $v = qa('SELECT v.* FROM visits v WHERE v.patient_id=? ORDER BY v.visit_date DESC, v.id DESC', [$p['id']]);
    attach($v);
    $due = 0; foreach ($v as $x) if (!$x['cancelled']) $due += $x['remaining'];
    return ['patient' => $p, 'visits' => $v, 'due' => $due];
}
function a_daily($in) {
    $from = vdate($in['from'] ?? date('Y-m-d')); $to = vdate($in['to'] ?? $from);
    // تاريخ احتساب الدفعة = الأحدث من (تاريخ الدفع، تاريخ الكشف):
    //  - دفع قبل يوم الكشف  => تتحسب في يوم الكشف
    //  - دفع يوم الكشف أو بعده => تتحسب يوم ما اتدفعت
    $pays = qa("SELECT * FROM (
        SELECT p.id, p.amount, p.paid_at, p.note, p.patient_id,
          COALESCE(pt.name, p.patient_name) AS patient_name,
          COALESCE(v.visit_date, p.visit_date) AS visit_date,
          COALESCE(e.exam_name, (SELECT string_agg(x.exam_name, '، ') FROM exams x WHERE x.visit_id=v.id), p.exam_label) AS exam_label,
          COALESCE(p.counted_date, GREATEST(p.paid_at::date, COALESCE(v.visit_date, p.visit_date, p.paid_at::date))) AS eff_date
        FROM payments p LEFT JOIN visits v ON v.id=p.visit_id LEFT JOIN patients pt ON pt.id=p.patient_id LEFT JOIN exams e ON e.id=p.exam_id
        WHERE p.paid_at < (?::date + 1) OR p.counted_date <= ?::date) t
        WHERE eff_date >= ?::date AND eff_date <= ?::date ORDER BY paid_at", [$to, $to, $from, $to]);
    $refs = qa("SELECT id, amount, at AS paid_at, patient_name, exam_label, visit_date FROM refunds
        WHERE at >= ?::date AND at < (?::date + 1) ORDER BY at", [$from, $to]);
    $paid = 0; $refunded = 0; $entries = [];
    foreach ($pays as $r) { $paid += $r['amount']; $r['kind'] = 'payment'; $entries[] = $r; }
    foreach ($refs as $r) { $refunded += $r['amount']; $r['kind'] = 'refund'; $entries[] = $r; }
    usort($entries, function ($a, $b) { return strcmp($a['paid_at'], $b['paid_at']); });
    return ['from' => $from, 'to' => $to, 'total' => $paid - $refunded, 'paid' => $paid, 'refunded' => $refunded, 'entries' => $entries];
}
function a_mri_queue($in) {
    $d = date('Y-m-d');  // the MRI screen only shows today
    $rows = qa("SELECT e.*, p.name AS patient_name, p.phone, p.age, p.id AS patient_id, p.doctor, v.notes AS visit_notes
        FROM exams e JOIN visits v ON v.id=e.visit_id JOIN patients p ON p.id=v.patient_id JOIN specialties s ON s.id=e.specialty_id
        WHERE v.visit_date=? AND NOT v.cancelled AND s.show_in_mri ORDER BY e.priority DESC, e.queue_pos, e.id", [$d]);
    $eta = etaMap($d);
    foreach ($rows as &$r) if (isset($eta[$r['id']])) $r['eta'] = $eta[$r['id']];
    return ['date' => $d, 'today' => date('Y-m-d'), 'exams' => $rows];
}
function a_unpaid($in) {
    $v = qa('SELECT v.*, p.name AS patient_name, p.phone, p.age FROM visits v JOIN patients p ON p.id=v.patient_id
             WHERE v.balance > 0 ORDER BY v.visit_date, v.id LIMIT 500');
    attach($v);
    $t = q1('SELECT COUNT(*) AS n, COALESCE(SUM(balance),0) AS s FROM visits WHERE balance > 0');
    return ['visits' => $v, 'count' => (int)$t['n'], 'total' => $t['s']];
}
function a_backup_status($in) { return backupStatus(); }

function a_patient_save($in) {
    $name = vname($in['name'] ?? '');
    $phone = vphone($in['phone'] ?? ''); $age = vage($in['age'] ?? ''); $notes = trim($in['notes'] ?? ''); $doctor = vdoctor($in['doctor'] ?? '');
    if (!empty($in['id'])) {
        ex('UPDATE patients SET name=?, phone=?, age=?, notes=?, doctor=? WHERE id=?', [$name, $phone, $age, $notes, $doctor, (int)$in['id']]);
        audit('patient_update', ['id' => (int)$in['id']]); return ['id' => (int)$in['id']];
    }
    $r = q1('INSERT INTO patients(name,phone,age,notes,doctor) VALUES(?,?,?,?,?) RETURNING id', [$name, $phone, $age, $notes, $doctor]);
    audit('patient_create', $r); return $r;
}
function a_visit_create($in) {
    $date = vfuture($in['visit_date'] ?? '');
    if (!empty($in['patient_id'])) {
        $pid = (int)$in['patient_id'];
        if (!q1('SELECT id FROM patients WHERE id=?', [$pid])) bad('المريض غير موجود');
    } else {
        $pid = a_patient_save(['name' => $in['patient_name'] ?? '', 'phone' => $in['patient_phone'] ?? '', 'age' => $in['patient_age'] ?? '', 'doctor' => $in['patient_doctor'] ?? ''])['id'];
    }
    $list = $in['exams'] ?? [];
    if (!is_array($list) || !count($list)) bad('أضف فحصًا واحدًا على الأقل');
    $vid = q1('INSERT INTO visits(patient_id,visit_date,notes) VALUES(?,?,?) RETURNING id', [$pid, $date, trim($in['notes'] ?? '')])['id'];
    $rd = vdoctor($in['report_doctor'] ?? ''); $tc = vdoctor($in['technician'] ?? '');
    $total = 0;
    foreach ($list as $e) {
        $t = q1('SELECT t.*, s.name AS specialty_name FROM exam_types t JOIN specialties s ON s.id=t.specialty_id WHERE t.id=? AND t.active', [(int)($e['exam_type_id'] ?? 0)]);
        if (!$t) bad('اختر نوع الفحص من القائمة');
        $price = vnum(isset($e['price']) && $e['price'] !== '' ? $e['price'] : $t['price'], 'السعر');
        $dur = (int)vnum(isset($e['duration_min']) && $e['duration_min'] !== '' ? $e['duration_min'] : $t['duration_min'], 'المدة', 1);
        $pos = q1('SELECT COALESCE(MAX(queue_pos),0)+1 AS n FROM exams')['n'];
        ex('INSERT INTO exams(visit_id,exam_type_id,exam_name,specialty_id,specialty_name,price,duration_min,queue_pos,report_doctor,technician)
            VALUES(?,?,?,?,?,?,?,?,?,?)', [$vid, $t['id'], $t['name'], $t['specialty_id'], $t['specialty_name'], $price, $dur, $pos, $rd, $tc]);
        $total += $price;
    }
    $paid = vnum($in['paid'] ?? 0, 'المدفوع');
    if ($paid > $total) bad('المبلغ المدفوع أكبر من إجمالي الفحوصات');
    if ($paid > 0) ex('INSERT INTO payments(visit_id,patient_id,amount,note) VALUES(?,?,?,?)', [$vid, $pid, $paid, 'دفعة عند الحجز']);
    recalc($vid);
    audit('visit_create', ['visit' => $vid, 'patient' => $pid, 'total' => $total, 'paid' => $paid]);
    return ['visit_id' => $vid, 'patient_id' => $pid, 'visit_date' => $date];
}
function a_visit_move($in) {
    $v = q1('SELECT * FROM visits WHERE id=? FOR UPDATE', [(int)($in['visit_id'] ?? 0)]);
    if (!$v) bad('الحجز غير موجود'); if ($v['cancelled']) bad('الحجز ملغي');
    $d = vfuture($in['visit_date'] ?? '');
    $pin = !empty($in['pin']) && $d !== $v['visit_date'];
    // pin: money already paid stays counted in the day it is counted in now; only the case moves
    if ($pin)
        ex('UPDATE payments SET counted_date = GREATEST(paid_at::date, ?::date) WHERE visit_id=? AND counted_date IS NULL', [$v['visit_date'], $v['id']]);
    ex('UPDATE visits SET visit_date=? WHERE id=?', [$d, $v['id']]);
    ex("UPDATE exams SET version=version+1 WHERE visit_id=?", [$v['id']]);
    audit('visit_move', ['visit' => $v['id'], 'from' => $v['visit_date'], 'to' => $d, 'pinned' => $pin]);
    return true;
}
function a_visit_delete($in) {
    $v = q1('SELECT * FROM visits WHERE id=? FOR UPDATE', [(int)($in['visit_id'] ?? 0)]);
    if (!$v) bad('الحجز غير موجود');
    $today = date('Y-m-d');
    $pt = q1('SELECT name FROM patients WHERE id=?', [$v['patient_id']]);
    $label = q1("SELECT string_agg(exam_name, '، ' ORDER BY id) AS l FROM exams WHERE visit_id=?", [$v['id']])['l'];
    $paid = q1('SELECT COALESCE(SUM(amount),0) AS s FROM payments WHERE visit_id=?', [$v['id']])['s'];
    $examined = (bool)q1("SELECT 1 AS x FROM exams WHERE visit_id=? AND status IN ('in_progress','done')", [$v['id']]);
    // Exam already started/done  => money is deducted from the CANCEL day's daily (as a refund)
    // Exam not done yet          => money is removed from the EXAM day's daily
    $refundNow = $examined;
    if ($refundNow) {
        ex('UPDATE payments SET patient_name=?, exam_label=?, visit_date=?, exam_id=NULL, visit_id=NULL, patient_id=NULL WHERE visit_id=?',
           [$pt['name'], $label, $v['visit_date'], $v['id']]);
        if ($paid > 0)
            ex('INSERT INTO refunds(amount,patient_name,exam_label,visit_date) VALUES(?,?,?,?)', [$paid, $pt['name'], $label, $v['visit_date']]);
    } else {
        ex('DELETE FROM payments WHERE visit_id=?', [$v['id']]);
    }
    ex('DELETE FROM exams WHERE visit_id=?', [$v['id']]);
    ex('DELETE FROM visits WHERE id=?', [$v['id']]);
    if (!q1('SELECT 1 AS x FROM visits WHERE patient_id=? LIMIT 1', [$v['patient_id']]))
        ex('DELETE FROM patients WHERE id=?', [$v['patient_id']]);
    audit('visit_cancel', ['visit' => $v['id'], 'amount' => $paid, 'mode' => $refundNow ? 'refund_today' : 'removed_from_visit_day', 'visit_date' => $v['visit_date']]);
    return ['refunded' => $refundNow ? $paid : 0, 'removed' => $refundNow ? 0 : $paid, 'visit_date' => $v['visit_date']];
}
function a_exam_repeat($in) {   
    $e = q1('SELECT e.*, v.patient_id FROM exams e JOIN visits v ON v.id=e.visit_id WHERE e.id=? FOR UPDATE OF e', [(int)($in['id'] ?? 0)]);
    if (!$e) bad('الفحص غير موجود');
    if ($e['status'] !== 'done') bad('إعادة الفحص متاحة للفحوصات المنتهية فقط');
    if (q1("SELECT 1 AS x FROM exams WHERE repeat_of=? AND status IN ('booked','in_progress')", [$e['id']]))
        bad('تم عمل إعادة لهذا الفحص بالفعل وهي لسه ما خلصتش');
    $vid = q1('INSERT INTO visits(patient_id,visit_date,notes) VALUES(?,?,?) RETURNING id', [$e['patient_id'], date('Y-m-d'), 'إعادة فحص'])['id'];
    $pos = q1('SELECT COALESCE(MAX(queue_pos),0)+1 AS n FROM exams')['n'];
    $r = q1("INSERT INTO exams(visit_id,exam_type_id,exam_name,specialty_id,specialty_name,price,duration_min,status,queue_pos,repeat_of)
             VALUES(?,?,?,?,?,0,?,'booked',?,?) RETURNING id",
        [$vid, $e['exam_type_id'], $e['exam_name'], $e['specialty_id'], $e['specialty_name'], $e['duration_min'], $pos, $e['id']]);
    audit('exam_repeat', ['from' => $e['id'], 'visit' => $vid]);
    return ['visit_id' => $vid, 'exam_id' => $r['id']];
}
function checkVersion($r, $in) {
    if ($r->rowCount() === 0) bad('تم تعديل هذا الفحص من جهاز آخر. تم تحديث الشاشة، أعد المحاولة.');
}
function a_exam_update($in) {
    $id = (int)($in['id'] ?? 0); $ver = (int)($in['version'] ?? 0);
    $e = q1('SELECT * FROM exams WHERE id=?', [$id]); if (!$e) bad('الفحص غير موجود');
    $name = vstr($in['exam_name'] ?? $e['exam_name'], 'اسم الفحص');
    $price = isset($in['price']) ? vnum($in['price'], 'السعر') : $e['price'];
    $dur = (int)vnum($in['duration_min'] ?? $e['duration_min'], 'المدة', 1);
    $prio = !empty($in['priority']) ? 1 : 0;
    $paid = q1('SELECT COALESCE(SUM(amount),0) AS s FROM payments WHERE exam_id=?', [$id])['s'];
    if ($price < $paid) bad('السعر أقل من المبلغ المدفوع لهذا الفحص');
    $rd = array_key_exists('report_doctor', $in) ? vdoctor($in['report_doctor']) : (string)$e['report_doctor'];
    $tc = array_key_exists('technician', $in) ? vdoctor($in['technician']) : (string)$e['technician'];
    $r = ex('UPDATE exams SET exam_name=?, price=?, duration_min=?, priority=?, notes=?, report_doctor=?, technician=?, version=version+1 WHERE id=? AND version=?',
        [$name, $price, $dur, $prio, trim($in['notes'] ?? ''), $rd, $tc, $id, $ver]);
    checkVersion($r, $in);
    recalc($e['visit_id']);
    audit('exam_update', ['id' => $id]); return true;
}
function a_exam_status($in) {
    $id = (int)($in['id'] ?? 0); $ver = (int)($in['version'] ?? 0); $st = $in['status'] ?? '';
    if (!in_array($st, STATUSES, true)) bad('حالة غير صحيحة');
    $e = q1('SELECT visit_id FROM exams WHERE id=?', [$id]); if (!$e) bad('الفحص غير موجود');
    $extra = $st === 'in_progress' ? ', started_at=now()' : ($st === 'done' ? ', finished_at=now()' : '');
    $r = ex("UPDATE exams SET status=?, version=version+1 $extra WHERE id=? AND version=?", [$st, $id, $ver]);
    checkVersion($r, $in);
    recalc($e['visit_id']);
    audit('exam_status', ['id' => $id, 'status' => $st]); return true;
}
function a_queue_move($in) {
    $id = (int)($in['id'] ?? 0); $dir = ($in['dir'] ?? '') === 'up' ? -1 : 1;
    $e = q1('SELECT e.*, v.visit_date FROM exams e JOIN visits v ON v.id=e.visit_id WHERE e.id=?', [$id]);
    if (!$e) bad('الفحص غير موجود');
    $list = qa("SELECT e.id, e.priority FROM exams e JOIN visits v ON v.id=e.visit_id
        WHERE v.visit_date=? AND e.specialty_id=? AND NOT v.cancelled AND e.status IN ('booked','in_progress')
        ORDER BY e.priority DESC, e.queue_pos, e.id FOR UPDATE OF e", [$e['visit_date'], $e['specialty_id']]);
    $i = -1; foreach ($list as $k => $r) if ($r['id'] == $id) $i = $k;
    $j = $i + $dir;
    if ($i < 0 || $j < 0 || $j >= count($list)) return true;
    $list[$i]['priority'] = $list[$j]['priority'];
    $t = $list[$i]; $list[$i] = $list[$j]; $list[$j] = $t;
    foreach ($list as $k => $r) ex('UPDATE exams SET queue_pos=?, priority=?, version=version+1 WHERE id=?', [$k + 1, $r['priority'], $r['id']]);
    audit('queue_move', $in); return true;
}
function a_payment_add($in) {
    $v = q1('SELECT * FROM visits WHERE id=? FOR UPDATE', [(int)($in['visit_id'] ?? 0)]);
    if (!$v) bad('الحجز غير موجود');
    $amt = vnum($in['amount'] ?? 0, 'المبلغ', 0.01);
    $eid = !empty($in['exam_id']) ? (int)$in['exam_id'] : null;
    if ($eid) {
        $e = q1('SELECT * FROM exams WHERE id=? AND visit_id=?', [$eid, $v['id']]); if (!$e) bad('الفحص لا يتبع هذا الحجز');
        $pe = q1('SELECT COALESCE(SUM(amount),0) AS s FROM payments WHERE exam_id=?', [$eid])['s'];
        if ($pe + $amt > $e['price']) bad('المبلغ أكبر من المتبقي لهذا الفحص');
    }
    $t = q1("SELECT COALESCE((SELECT SUM(price) FROM exams WHERE visit_id=? AND status<>'no_show'),0) AS t,
                    COALESCE((SELECT SUM(amount) FROM payments WHERE visit_id=?),0) AS p", [$v['id'], $v['id']]);
    if ($t['p'] + $amt > $t['t']) bad('المبلغ أكبر من المتبقي على الحجز (' . ($t['t'] - $t['p']) . ')');
    $r = q1('INSERT INTO payments(visit_id,exam_id,patient_id,amount,note) VALUES(?,?,?,?,?) RETURNING id', [$v['id'], $eid, $v['patient_id'], $amt, trim($in['note'] ?? '')]);
    recalc($v['id']);
    audit('payment_add', ['id' => $r['id'], 'visit' => $v['id'], 'amount' => $amt]);
    return $r;
}

$WRITE = ['patient_save', 'visit_create', 'visit_move', 'visit_delete', 'exam_update', 'exam_status',
          'queue_move', 'exam_repeat', 'payment_add'];
$a = $_GET['action'] ?? '';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
try {
    if (!function_exists('a_' . $a)) fail('طلب غير معروف');
    if (in_array($a, $WRITE, true)) {
        $pdo->beginTransaction();
        $r = call_user_func('a_' . $a, $in);
        $pdo->commit();
        notify();           
        out($r);
    }
    out(call_user_func('a_' . $a, $in));
} catch (ApiError $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail($e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    @file_put_contents(__DIR__ . '/../error.log', date('c') . ' ' . $e->getMessage() . "\n", FILE_APPEND);
    fail('تعذر تنفيذ العملية ولم يتم الحفظ');
}
