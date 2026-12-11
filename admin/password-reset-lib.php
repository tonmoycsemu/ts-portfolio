<?php

define('PR_TTL_SECONDS', 600);
define('PR_MAX_ATTEMPTS', 5);
define('PR_RESEND_GAP', 60);
define('PR_MAX_PER_HOUR', 5);
define('PR_MIN_PASSWORD', 8);

/* ---------- database layer (small on purpose, replaceable in tests) ---------- */

if (!function_exists('pr_ensure_schema')) {
    function pr_ensure_schema($conn)
    {
        $need = [
            'pr_hash'         => 'VARCHAR(255) NULL',
            'pr_expires'      => 'BIGINT NOT NULL DEFAULT 0',
            'pr_attempts'     => 'INT NOT NULL DEFAULT 0',
            'pr_last_sent'    => 'BIGINT NOT NULL DEFAULT 0',
            'pr_window_start' => 'BIGINT NOT NULL DEFAULT 0',
            'pr_window_count' => 'INT NOT NULL DEFAULT 0',
        ];
        try {
            $have = [];
            $res = mysqli_query($conn, 'SHOW COLUMNS FROM admins');
            while ($res && ($r = mysqli_fetch_assoc($res))) $have[$r['Field']] = true;
            foreach ($need as $col => $def) {
                if (!isset($have[$col])) mysqli_query($conn, "ALTER TABLE admins ADD COLUMN $col $def");
            }
        } catch (Throwable $e) {
            /* no ALTER permission: run the SQL in password-reset.sql in phpMyAdmin */
        }
    }
}

if (!function_exists('pr_find_by_email')) {
    function pr_find_by_email($conn, $email)
    {
        $st = mysqli_prepare($conn, 'SELECT id, username, email, pr_hash, pr_expires, pr_attempts, pr_last_sent, pr_window_start, pr_window_count FROM admins WHERE email = ? LIMIT 1');
        mysqli_stmt_bind_param($st, 's', $email);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        return $row ?: null;
    }
}

if (!function_exists('pr_update')) {
    function pr_update($conn, $id, array $fields)
    {
        $types = ['password' => 's', 'pr_hash' => 's', 'pr_expires' => 'i', 'pr_attempts' => 'i',
            'pr_last_sent' => 'i', 'pr_window_start' => 'i', 'pr_window_count' => 'i'];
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

/* ---------- helpers ---------- */

function pr_clean_email($email)
{
    $email = trim((string) $email);
    return (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : '';
}

/* a***@gmail.com  (same look whether or not the account exists) */
function pr_mask_email($email)
{
    $at = strrpos($email, '@');
    if ($at === false) return '';
    return substr($email, 0, 1) . str_repeat('*', max(2, min(6, $at - 1))) . substr($email, $at);
}

/* ---------- 1. send a code ---------- */

/* Always behaves the same from the outside. Returns [sent(bool), debugMessage]. */
function pr_request_code($conn, $email)
{
    $email = pr_clean_email($email);
    if ($email === '') return [false, 'invalid e-mail'];

    $admin = pr_find_by_email($conn, $email);
    if (!$admin) return [false, 'no such account'];

    $now = time();
    if ($now - (int) $admin['pr_last_sent'] < PR_RESEND_GAP) return [false, 'asked too soon'];

    $winStart = (int) $admin['pr_window_start']; $winCount = (int) $admin['pr_window_count'];
    if ($now - $winStart > 3600) { $winStart = $now; $winCount = 0; }
    if ($winCount >= PR_MAX_PER_HOUR) return [false, 'hourly limit'];

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    pr_update($conn, $admin['id'], [
        'pr_hash'         => password_hash($code, PASSWORD_DEFAULT),
        'pr_expires'      => $now + PR_TTL_SECONDS,
        'pr_attempts'     => 0,
        'pr_last_sent'    => $now,
        'pr_window_start' => $winStart,
        'pr_window_count' => $winCount + 1,
    ]);

    $brand   = mail_conf('MAIL_FROM_NAME', 'Admin Panel');
    $minutes = (int) (PR_TTL_SECONDS / 60);
    $text = "Hello " . $admin['username'] . ",\n\n"
        . "Your password reset code is: $code\n\n"
        . "It expires in $minutes minutes and works once.\n"
        . "If you did not ask for this, ignore this e-mail. Your password will not change.\n\n- $brand";
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:480px;margin:auto;padding:24px;color:#2b2453">'
        . '<h2 style="margin:0 0 12px">Reset your password</h2>'
        . '<p>Hello ' . htmlspecialchars($admin['username'], ENT_QUOTES, 'UTF-8') . ', use this code to reset your admin password:</p>'
        . '<p style="font-size:34px;font-weight:700;letter-spacing:8px;background:#f4f0ff;border-radius:12px;text-align:center;padding:16px;margin:18px 0">' . $code . '</p>'
        . '<p style="color:#6b6585">It expires in ' . $minutes . ' minutes and works once. If you did not ask for this, ignore this e-mail. Your password will not change.</p>'
        . '<p style="color:#9b95b3;font-size:13px">' . htmlspecialchars($brand, ENT_QUOTES, 'UTF-8') . '</p></div>';

    list($ok, $err) = mail_send($admin['email'], "Your password reset code: $code", $text, $html);
    if (!$ok) error_log('[password reset] mail failed: ' . $err);
    return [$ok, $ok ? '' : $err];
}

/* ---------- 2. check the code and set the new password ---------- */

/* Returns [true, ''] or [false, 'message shown to the visitor']. */
function pr_reset_password($conn, $email, $code, $newPassword, $confirm)
{
    if (strlen($newPassword) < PR_MIN_PASSWORD) return [false, 'Your new password must be at least ' . PR_MIN_PASSWORD . ' characters.'];
    if ($newPassword !== $confirm)              return [false, 'The two passwords do not match.'];

    $generic = 'That code is wrong or has expired. Check the newest e-mail, or ask for a new code.';
    $code = preg_replace('/\s+/', '', (string) $code);
    $email = pr_clean_email($email);
    if ($email === '' || !preg_match('/^\d{6}$/', $code)) return [false, $generic];

    $admin = pr_find_by_email($conn, $email);
    if (!$admin || empty($admin['pr_hash']) || (int) $admin['pr_expires'] < time() || (int) $admin['pr_attempts'] >= PR_MAX_ATTEMPTS) {
        return [false, $generic];
    }
    if (!password_verify($code, $admin['pr_hash'])) {
        $n = (int) $admin['pr_attempts'] + 1;
        pr_update($conn, $admin['id'], $n >= PR_MAX_ATTEMPTS ? ['pr_attempts' => $n, 'pr_hash' => null, 'pr_expires' => 0] : ['pr_attempts' => $n]);
        return [false, $n >= PR_MAX_ATTEMPTS ? 'Too many wrong codes. Ask for a new code.' : $generic];
    }

    pr_update($conn, $admin['id'], [
        'password' => password_hash($newPassword, PASSWORD_DEFAULT),
        'pr_hash' => null, 'pr_expires' => 0, 'pr_attempts' => 0,
    ]);
    return [true, ''];
}
