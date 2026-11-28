<?php

require __DIR__ . '/../config/config.php';
$GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';
$srv = @stream_socket_server('tcp://0.0.0.0:' . WS_PORT, $e1, $s1);
$int = @stream_socket_server('tcp://127.0.0.1:' . WS_INTERNAL_PORT, $e2, $s2);
if (!$srv || !$int) { fwrite(STDERR, "Cannot bind ports (already running?)\n"); exit(1); }
$clients = []; $pending = []; $lastPing = time();

function frame($txt, $op = 1) {
    $l = strlen($txt);
    if ($l < 126) $h = chr(0x80 | $op) . chr($l);
    elseif ($l < 65536) $h = chr(0x80 | $op) . chr(126) . pack('n', $l);
    else $h = chr(0x80 | $op) . chr(127) . pack('NN', 0, $l);
    return $h . $txt;
}
function decode($b, &$op) {
    if (strlen($b) < 2) return null;
    $op = ord($b[0]) & 15; $m = ord($b[1]) & 128; $len = ord($b[1]) & 127; $i = 2;
    if ($len == 126) { if (strlen($b) < 4) return null; $len = unpack('n', substr($b, 2, 2))[1]; $i = 4; }
    elseif ($len == 127) { if (strlen($b) < 10) return null; $len = unpack('N', substr($b, 6, 4))[1]; $i = 10; }
    $mask = ''; if ($m) { $mask = substr($b, $i, 4); $i += 4; }
    $d = substr($b, $i, $len);
    if ($m) for ($k = 0, $n = strlen($d); $k < $n; $k++) $d[$k] = $d[$k] ^ $mask[$k % 4];
    return $d;
}
function drop($s) { global $clients, $pending; unset($clients[(int)$s], $pending[(int)$s]); @fclose($s); }
function broadcast($t) { global $clients; $f = frame($t); foreach ($clients as $c) { if (@fwrite($c, $f) === false) drop($c); } }

while (true) {
    $read = [$srv, $int];
    foreach ($clients as $c) $read[] = $c;
    foreach ($pending as $c) $read[] = $c;
    $w = $x = null;
    if (@stream_select($read, $w, $x, 10) === false) { usleep(200000); continue; }
    foreach ($read as $s) {
        if ($s === $srv) {
            $c = @stream_socket_accept($srv, 0);
            if ($c) { stream_set_blocking($c, false); $pending[(int)$c] = $c; }
        } elseif ($s === $int) {
            $c = @stream_socket_accept($int, 0);
            if ($c) { stream_set_timeout($c, 1); $m = trim((string)fread($c, 64)); fclose($c); if ($m === 'changed') broadcast('changed'); }
        } elseif (isset($pending[(int)$s])) {
            $d = fread($s, 4096);
            if ($d === '' || $d === false) { if (feof($s)) drop($s); continue; }
            if (preg_match('/Sec-WebSocket-Key:\s*(.+?)\r\n/i', $d, $m)) {
                $acc = base64_encode(sha1(trim($m[1]) . $GUID, true));
                fwrite($s, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $acc\r\n\r\n");
                unset($pending[(int)$s]); $clients[(int)$s] = $s;
            } else drop($s);
        } elseif (isset($clients[(int)$s])) {
            $d = fread($s, 65535);
            if ($d === '' || $d === false) { if (feof($s)) drop($s); continue; }
            $op = 0; $p = decode($d, $op);
            if ($op === 8) drop($s);
            elseif ($op === 9) @fwrite($s, frame((string)$p, 10));
        }
    }
    if (time() - $lastPing >= 20) { $lastPing = time(); $f = frame('', 9); foreach ($clients as $c) { if (@fwrite($c, $f) === false) drop($c); } }
}
