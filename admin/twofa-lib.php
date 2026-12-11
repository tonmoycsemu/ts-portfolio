<?php

if (!defined('TWOFA_ISSUER'))   define('TWOFA_ISSUER', 'Tonmoy Portfolio Admin');
if (!defined('TWOFA_REQUIRED')) define('TWOFA_REQUIRED', true);

/* ---------- small helpers ---------- */

function tf_h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function tf_csrf()
{
    if (empty($_SESSION['tf_csrf'])) $_SESSION['tf_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['tf_csrf'];
}
function tf_csrf_ok()
{
    return isset($_POST['csrf'], $_SESSION['tf_csrf']) && hash_equals($_SESSION['tf_csrf'], (string) $_POST['csrf']);
}

/* ---------- base32 + TOTP ---------- */

function tf_b32_encode($bin)
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $n = strlen($bin); $i < $n; $i++) $bits .= str_pad(decbin(ord($bin[$i])), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function tf_b32_decode($s)
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
    $bits = '';
    for ($i = 0, $n = strlen($s); $i < $n; $i++) $bits .= str_pad(decbin(strpos($alpha, $s[$i])), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function tf_random_secret()
{
    return tf_b32_encode(random_bytes(20));
}   /* 160-bit key */

function tf_hotp($key, $counter)
{
    $bin = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
    $h = hash_hmac('sha1', $bin, $key, true);
    $o = ord($h[19]) & 0x0F;
    $v = ((ord($h[$o]) & 0x7F) << 24) | ((ord($h[$o + 1]) & 0xFF) << 16) | ((ord($h[$o + 2]) & 0xFF) << 8) | (ord($h[$o + 3]) & 0xFF);
    return str_pad((string) ($v % 1000000), 6, '0', STR_PAD_LEFT);
}

/* True when $code is right for now (+/- one 30s step). A step that was already
   used (<= $lastStep) is refused, so one code can never be used twice. */
function tf_totp_verify($secretB32, $code, $lastStep, &$matchedStep = null)
{
    $code = preg_replace('/\s+/', '', (string) $code);
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $key = tf_b32_decode($secretB32);
    $now = intdiv(time(), 30);
    for ($i = -1; $i <= 1; $i++) {
        $step = $now + $i;
        if ($step <= (int) $lastStep) continue;
        if (hash_equals(tf_hotp($key, $step), $code)) { $matchedStep = $step; return true; }
    }
    return false;
}

function tf_otpauth_uri($account, $secret)
{
    return 'otpauth://totp/' . rawurlencode(TWOFA_ISSUER) . ':' . rawurlencode($account)
        . '?secret=' . $secret . '&issuer=' . rawurlencode(TWOFA_ISSUER);   /* SHA1 / 6 digits / 30 s are the defaults */
}

/* ---------- backup codes (one-time, stored as hashes) ---------- */

function tf_backup_normalize($c)
{
    return strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $c));
}

function tf_backup_generate($n = 8)
{
    $alpha = 'abcdefghjkmnpqrstuvwxyz23456789';
    $codes = [];
    for ($i = 0; $i < $n; $i++) {
        $c = '';
        for ($j = 0; $j < 10; $j++) $c .= $alpha[random_int(0, strlen($alpha) - 1)];
        $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
    }
    return $codes;
}

function tf_backup_hashes(array $codes)
{
    return json_encode(array_map(function ($c) { return hash('sha256', tf_backup_normalize($c)); }, $codes));
}

/* Returns the remaining hashes (JSON) when $input is a valid unused code, else null. */
function tf_backup_consume($json, $input)
{
    $list = json_decode((string) $json, true);
    if (!is_array($list)) return null;
    $h = hash('sha256', tf_backup_normalize($input));
    foreach ($list as $i => $stored) {
        if (hash_equals($stored, $h)) { unset($list[$i]); return json_encode(array_values($list)); }
    }
    return null;
}

function tf_backup_count($json)
{
    $l = json_decode((string) $json, true); return is_array($l) ? count($l) : 0;
}

/* ---------- database layer (small on purpose) ---------- */

if (!function_exists('tf_ensure_schema')) {
    /* Adds the extra columns to `admins` the first time (needs ALTER permission). */
    function tf_ensure_schema($conn)
    {
        $need = [
            'twofa_secret'       => 'VARCHAR(64) NULL',
            'twofa_enabled'      => 'TINYINT(1) NOT NULL DEFAULT 0',
            'twofa_last_step'    => 'BIGINT NOT NULL DEFAULT 0',
            'twofa_backup_codes' => 'TEXT NULL',
            'twofa_fail_count'   => 'INT NOT NULL DEFAULT 0',
            'twofa_locked_until' => 'BIGINT NOT NULL DEFAULT 0',
        ];
        try {
            $have = [];
            $res = mysqli_query($conn, 'SHOW COLUMNS FROM admins');
            while ($res && ($r = mysqli_fetch_assoc($res))) $have[$r['Field']] = true;
            foreach ($need as $col => $def) {
                if (!isset($have[$col])) mysqli_query($conn, "ALTER TABLE admins ADD COLUMN $col $def");
            }
        } catch (Throwable $e) {
            /* no ALTER permission: run twofa.sql in phpMyAdmin instead */
        }
    }
}

if (!function_exists('tf_fetch_admin')) {
    function tf_fetch_admin($conn, $id)
    {
        $st = mysqli_prepare($conn, 'SELECT id, username, email, password, twofa_secret, twofa_enabled, twofa_last_step, twofa_backup_codes, twofa_fail_count, twofa_locked_until FROM admins WHERE id = ? LIMIT 1');
        $id = (int) $id;
        mysqli_stmt_bind_param($st, 'i', $id);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        return $row ?: null;
    }
}

if (!function_exists('tf_update_admin')) {
    function tf_update_admin($conn, $id, array $fields)
    {
        $types = ['twofa_secret' => 's', 'twofa_enabled' => 'i', 'twofa_last_step' => 'i',
            'twofa_backup_codes' => 's', 'twofa_fail_count' => 'i', 'twofa_locked_until' => 'i'];
        $set = []; $t = ''; $vals = [];
        foreach ($fields as $col => $val) {
            if (!isset($types[$col])) continue;
            $set[] = "$col = ?"; $t .= $types[$col]; $vals[] = $val;
        }
        if (!$set) return;
        $t .= 'i'; $vals[] = (int) $id;
        $st = mysqli_prepare($conn, 'UPDATE admins SET ' . implode(', ', $set) . ' WHERE id = ?');
        mysqli_stmt_bind_param($st, $t, ...$vals);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}

/* ---------- login state ---------- */

/* Password was right, second step still to do. Not logged in yet. */
function tf_begin_pending($adminId)
{
    session_regenerate_id(true);
    $_SESSION['tf_pending'] = ['id' => (int) $adminId, 'time' => time()];
}

function tf_pending_id()
{
    $p = isset($_SESSION['tf_pending']) ? $_SESSION['tf_pending'] : null;
    if (!$p || time() - (int) $p['time'] > 600) { unset($_SESSION['tf_pending']); return null; }   /* 10 minutes */
    return (int) $p['id'];
}

function tf_complete_login(array $admin)
{
    session_regenerate_id(true);
    unset($_SESSION['tf_pending'], $_SESSION['tf_setup_secret'], $_SESSION['tf_new_codes']);
    $_SESSION['admin_id']       = $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_email']    = $admin['email'];
}

/* ---------- code checking with lock-out ---------- */

define('TF_MAX_FAILS', 5);
define('TF_LOCK_SECONDS', 900);

function tf_locked_seconds(array $a)
{
    return max(0, (int) $a['twofa_locked_until'] - time());
}

function tf_note_failure($conn, array &$a)
{
    $n = (int) $a['twofa_fail_count'] + 1;
    if ($n >= TF_MAX_FAILS) {
        $a['twofa_fail_count'] = 0; $a['twofa_locked_until'] = time() + TF_LOCK_SECONDS;
    } else {
        $a['twofa_fail_count'] = $n;
    }
    tf_update_admin($conn, $a['id'], ['twofa_fail_count' => $a['twofa_fail_count'], 'twofa_locked_until' => $a['twofa_locked_until']]);
}

/* Checks an authenticator code (and optionally a backup code) against the admin's saved secret.
   Returns [true, ''] or [false, 'message']. Updates counters / used codes. */
function tf_check_code($conn, array &$a, $input, $allowBackup)
{
    $wait = tf_locked_seconds($a);
    if ($wait > 0) return [false, 'Too many wrong codes. Try again in ' . ceil($wait / 60) . ' minute(s).'];

    $step = null;
    if (tf_totp_verify($a['twofa_secret'], $input, $a['twofa_last_step'], $step)) {
        $a['twofa_last_step'] = $step; $a['twofa_fail_count'] = 0;
        tf_update_admin($conn, $a['id'], ['twofa_last_step' => $step, 'twofa_fail_count' => 0]);
        return [true, ''];
    }
    if ($allowBackup && ($left = tf_backup_consume($a['twofa_backup_codes'], $input)) !== null) {
        $a['twofa_backup_codes'] = $left; $a['twofa_fail_count'] = 0;
        tf_update_admin($conn, $a['id'], ['twofa_backup_codes' => $left, 'twofa_fail_count' => 0]);
        return [true, ''];
    }
    tf_note_failure($conn, $a);
    $wait = tf_locked_seconds($a);
    return [false, $wait > 0 ? 'Too many wrong codes. Locked for ' . ceil($wait / 60) . ' minutes.' : 'That code is not correct. Check your phone and try the newest code.'];
}

/* ---------- QR code (byte mode, error correction M, versions 1-10) ---------- */

function tf_qr_matrix($data)
{
    $VT = [1 => [10, [[1, 16]]], 2 => [16, [[1, 28]]], 3 => [26, [[1, 44]]], 4 => [18, [[2, 32]]], 5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]], 7 => [18, [[4, 31]]], 8 => [22, [[2, 38], [2, 39]]], 9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]]];
    $ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38],
        8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    $len = strlen($data);
    $ver = 0; $dcw = 0; $cc = 8;
    foreach ($VT as $v => $t) {
        $d = 0; foreach ($t[1] as $g) $d += $g[0] * $g[1];
        $c = $v < 10 ? 8 : 16;
        if (4 + $c + 8 * $len <= 8 * $d) { $ver = $v; $dcw = $d; $cc = $c; break; }
    }
    if (!$ver) throw new Exception('QR data too long');

    /* data bits */
    $bits = [];
    $put = function ($val, $n) use (&$bits) { for ($i = $n - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
    $put(4, 4); $put($len, $cc);
    for ($i = 0; $i < $len; $i++) $put(ord($data[$i]), 8);
    $total = 8 * $dcw;
    for ($i = 0, $t = min(4, $total - count($bits)); $i < $t; $i++) $bits[] = 0;
    while (count($bits) % 8) $bits[] = 0;
    $cw = [];
    for ($i = 0; $i < count($bits); $i += 8) { $b = 0; for ($j = 0; $j < 8; $j++) $b = ($b << 1) | $bits[$i + $j]; $cw[] = $b; }
    for ($pad = 0xEC; count($cw) < $dcw; $pad ^= 0xEC ^ 0x11) $cw[] = $pad;

    /* Reed-Solomon over GF(256) */
    $exp = []; $log = array_fill(0, 256, 0); $x = 1;
    for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 0x100) $x ^= 0x11D; }
    $mul = function ($a, $b) use ($exp, $log) { return ($a && $b) ? $exp[($log[$a] + $log[$b]) % 255] : 0; };
    $n = $VT[$ver][0];
    $gen = [1];
    for ($i = 0; $i < $n; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $c) { $next[$j] ^= $c; $next[$j + 1] ^= $mul($c, $exp[$i]); }
        $gen = $next;
    }
    $divisor = array_slice($gen, 1);
    $rs = function ($block) use ($n, $divisor, $mul) {
        $res = array_fill(0, $n, 0);
        foreach ($block as $b) {
            $f = $b ^ array_shift($res); $res[] = 0;
            foreach ($divisor as $i => $c) $res[$i] ^= $mul($c, $f);
        }
        return $res;
    };

    $blocks = []; $off = 0;
    foreach ($VT[$ver][1] as $g) for ($i = 0; $i < $g[0]; $i++) {
        $d = array_slice($cw, $off, $g[1]); $off += $g[1];
        $blocks[] = [$d, $rs($d)];
    }
    $final = [];
    $maxD = 0; foreach ($blocks as $b) $maxD = max($maxD, count($b[0]));
    for ($i = 0; $i < $maxD; $i++) foreach ($blocks as $b) if (isset($b[0][$i])) $final[] = $b[0][$i];
    for ($i = 0; $i < $n; $i++) foreach ($blocks as $b) $final[] = $b[1][$i];

    /* function patterns */
    $size = 4 * $ver + 17;
    $m = array_fill(0, $size, array_fill(0, $size, null));
    $fn = array_fill(0, $size, array_fill(0, $size, false));
    $setF = function ($r, $c, $dark) use (&$m, &$fn, $size) {
        if ($r < 0 || $c < 0 || $r >= $size || $c >= $size) return;
        $m[$r][$c] = $dark; $fn[$r][$c] = true;
    };
    foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as $o) {
        for ($dr = -1; $dr <= 7; $dr++) for ($dc = -1; $dc <= 7; $dc++) {
            $dark = ($dr >= 0 && $dr <= 6 && ($dc == 0 || $dc == 6)) || ($dc >= 0 && $dc <= 6 && ($dr == 0 || $dr == 6))
                || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4);
            $setF($o[0] + $dr, $o[1] + $dc, $dark);
        }
    }
    for ($i = 8; $i < $size - 8; $i++) { $setF(6, $i, $i % 2 == 0); $setF($i, 6, $i % 2 == 0); }
    $pos = $ALIGN[$ver]; $last = count($pos) - 1;
    foreach ($pos as $ri => $r) foreach ($pos as $ci => $c) {
        if (($ri == 0 && $ci == 0) || ($ri == 0 && $ci == $last) || ($ri == $last && $ci == 0)) continue;
        for ($dr = -2; $dr <= 2; $dr++) for ($dc = -2; $dc <= 2; $dc++) $setF($r + $dr, $c + $dc, max(abs($dr), abs($dc)) != 1);
    }
    for ($i = 0; $i < 9; $i++) { if ($i != 6) { $fn[8][$i] = true; $fn[$i][8] = true; } }
    for ($i = 0; $i < 8; $i++) { $fn[8][$size - 1 - $i] = true; $fn[$size - 1 - $i][8] = true; }
    $setF($size - 8, 8, true);
    if ($ver >= 7) for ($i = 0; $i < 6; $i++) for ($j = 0; $j < 3; $j++) { $fn[$i][$size - 11 + $j] = true; $fn[$size - 11 + $j][$i] = true; }

    $bch = function ($data, $gpoly, $gbits) {
        $d = $data << $gbits;
        $hb = function ($x) { $n = 0; while ($x) { $n++; $x >>= 1; } return $n; };
        $gl = $hb($gpoly);
        while ($hb($d) >= $gl) $d ^= $gpoly << ($hb($d) - $gl);
        return ($data << $gbits) | $d;
    };
    $maskFn = [
        function ($i, $j) { return ($i + $j) % 2 == 0; },
        function ($i, $j) { return $i % 2 == 0; },
        function ($i, $j) { return $j % 3 == 0; },
        function ($i, $j) { return ($i + $j) % 3 == 0; },
        function ($i, $j) { return (intdiv($i, 2) + intdiv($j, 3)) % 2 == 0; },
        function ($i, $j) { return ($i * $j) % 2 + ($i * $j) % 3 == 0; },
        function ($i, $j) { return (($i * $j) % 2 + ($i * $j) % 3) % 2 == 0; },
        function ($i, $j) { return (($i * $j) % 3 + ($i + $j) % 2) % 2 == 0; },
    ];

    $build = function ($mask) use ($m, $fn, $size, $final, $maskFn, $bch, $ver) {
        $mm = $m;
        /* data, zig-zag */
        $inc = -1; $row = $size - 1; $bit = 7; $byte = 0;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col == 6) $col--;
            while (true) {
                for ($c = 0; $c < 2; $c++) {
                    if (!$fn[$row][$col - $c]) {
                        $dark = false;
                        if ($byte < count($final)) $dark = (($final[$byte] >> $bit) & 1) == 1;
                        if ($maskFn[$mask]($row, $col - $c)) $dark = !$dark;
                        $mm[$row][$col - $c] = $dark;
                        if (--$bit == -1) { $byte++; $bit = 7; }
                    }
                }
                $row += $inc;
                if ($row < 0 || $size <= $row) { $row -= $inc; $inc = -$inc; break; }
            }
        }
        /* format info (level M = 0) */
        $bits = $bch($mask, 0x537, 10) ^ 0x5412;
        for ($i = 0; $i < 15; $i++) {
            $d = (($bits >> $i) & 1) == 1;
            if ($i < 6) $mm[$i][8] = $d; elseif ($i < 8) $mm[$i + 1][8] = $d; else $mm[$size - 15 + $i][8] = $d;
            if ($i < 8) $mm[8][$size - $i - 1] = $d; elseif ($i < 9) $mm[8][15 - $i - 1 + 1] = $d; else $mm[8][15 - $i - 1] = $d;
        }
        $mm[$size - 8][8] = true;
        if ($ver >= 7) {
            $vb = $bch($ver, 0x1F25, 12);
            for ($i = 0; $i < 18; $i++) {
                $d = (($vb >> $i) & 1) == 1;
                $mm[intdiv($i, 3)][$i % 3 + $size - 8 - 3] = $d;
                $mm[$i % 3 + $size - 8 - 3][intdiv($i, 3)] = $d;
            }
        }
        return $mm;
    };

    $penalty = function ($mm) use ($size) {
        $p = 0;
        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $size; $a++) {
                $line = [];
                for ($b = 0; $b < $size; $b++) $line[] = $pass ? $mm[$b][$a] : $mm[$a][$b];
                $run = 1;
                for ($b = 1; $b < $size; $b++) {
                    if ($line[$b] === $line[$b - 1]) $run++; else { if ($run >= 5) $p += $run - 2; $run = 1; }
                }
                if ($run >= 5) $p += $run - 2;
                $s = implode('', array_map(function ($x) { return $x ? '1' : '0'; }, $line));
                $p += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
            }
        }
        for ($r = 0; $r < $size - 1; $r++) for ($c = 0; $c < $size - 1; $c++) {
            $v = $mm[$r][$c];
            if ($v === $mm[$r][$c + 1] && $v === $mm[$r + 1][$c] && $v === $mm[$r + 1][$c + 1]) $p += 3;
        }
        $dark = 0; foreach ($mm as $row) foreach ($row as $v) if ($v) $dark++;
        $p += 10 * (int) floor(abs($dark * 100 / ($size * $size) - 50) / 5);
        return $p;
    };

    $best = null; $bestP = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        $mm = $build($mask); $p = $penalty($mm);
        if ($p < $bestP) { $bestP = $p; $best = $mm; }
    }
    return $best;
}

function tf_qr_svg($data, $quiet = 4)
{
    $m = tf_qr_matrix($data);
    $n = count($m); $dim = $n + 2 * $quiet; $path = '';
    for ($r = 0; $r < $n; $r++) {
        for ($c = 0; $c < $n; $c++) {
            if (!$m[$r][$c]) continue;
            $start = $c;
            while ($c + 1 < $n && $m[$r][$c + 1]) $c++;
            $w = $c - $start + 1;
            $path .= 'M' . ($start + $quiet) . ' ' . ($r + $quiet) . 'h' . $w . 'v1h-' . $w . 'z';
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" shape-rendering="crispEdges" role="img" aria-label="QR code to scan with your authenticator app">'
        . '<rect width="' . $dim . '" height="' . $dim . '" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
}
