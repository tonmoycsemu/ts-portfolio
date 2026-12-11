<?php
/* ------------------------------------------------------------------
   Tiny e-mail sender, no libraries needed.
   MAIL_MODE (set in config.php):
     'smtp' : send through an SMTP server (Gmail, your hosting mail, ...)  <- use this live
     'log'  : do not send; write the e-mail to a text file in the server's
              temp folder (for testing on localhost, see mail_log_path())
     'mail' : PHP's built-in mail() (only works if the server is set up for it)
   ------------------------------------------------------------------ */

function mail_conf($name, $default = '')
{
    return defined($name) ? constant($name) : $default;
}

function mail_mode()
{
    return strtolower((string) mail_conf('MAIL_MODE', 'smtp'));
}

function mail_is_configured()
{
    $m = mail_mode();
    if ($m === 'log' || $m === 'mail') return true;
    return trim((string) mail_conf('SMTP_HOST')) !== '' && trim((string) mail_conf('MAIL_FROM')) !== '';
}

function mail_log_path()
{
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'tonmoy-mail-log.txt';
}

/* Google shows an App Password as "abcd efgh ijkl mnop" with special (non-breaking) spaces.
   Copying it keeps them and Gmail then answers "535 BadCredentials". Gmail App Passwords never
   contain spaces, so for Gmail every kind of space is removed automatically. */
function mail_clean_password($host, $pass)
{
    if (preg_match('/(^|\.)(gmail|googlemail)\.com$/i', (string) $host)) {
        $c = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $pass);
        return $c === null ? $pass : $c;
    }
    return trim($pass);
}

function mail_line($s)
{
    return trim(preg_replace('/[\r\n]+/', ' ', (string) $s));
}   /* blocks header injection */

function mail_b64_header($s)
{
    return '=?UTF-8?B?' . base64_encode($s) . '?=';
}

/* Builds the full message text. */
function mail_build($to, $subject, $text, $html)
{
    $from     = mail_line(mail_conf('MAIL_FROM'));
    $fromName = mail_line(mail_conf('MAIL_FROM_NAME', 'Admin'));
    $host     = preg_replace('/[^A-Za-z0-9.\-]/', '', substr(strstr($from, '@'), 1)) ?: 'localhost';
    $b        = 'b' . bin2hex(random_bytes(10));

    $h  = 'Date: ' . date('r') . "\r\n";
    $h .= 'From: ' . mail_b64_header($fromName) . ' <' . $from . ">\r\n";
    $h .= 'To: <' . mail_line($to) . ">\r\n";
    $h .= 'Subject: ' . mail_b64_header(mail_line($subject)) . "\r\n";
    $h .= 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . ">\r\n";
    $h .= "MIME-Version: 1.0\r\n";

    $part = function ($type, $body) {
        return "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    };
    if ($html === null) {
        return $h . $part('text/plain', $text);
    }
    return $h . 'Content-Type: multipart/alternative; boundary="' . $b . "\"\r\n\r\n"
        . '--' . $b . "\r\n" . $part('text/plain', $text)
        . '--' . $b . "\r\n" . $part('text/html', $html)
        . '--' . $b . "--\r\n";
}

/* Returns [true, ''] or [false, 'reason']. */
function mail_send($to, $subject, $text, $html = null)
{
    $to = trim((string) $to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'Invalid recipient address'];
    $mode = mail_mode();

    if ($mode === 'log') {
        $entry = '=== ' . date('Y-m-d H:i:s') . " ===\nTo: $to\nSubject: $subject\n\n$text\n\n";
        return @file_put_contents(mail_log_path(), $entry, FILE_APPEND | LOCK_EX) === false ? [false, 'Cannot write ' . mail_log_path()] : [true, ''];
    }
    if (!mail_is_configured()) return [false, 'Mail is not configured'];

    if ($mode === 'mail') {
        $from = mail_line(mail_conf('MAIL_FROM', 'no-reply@localhost'));
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: " . mail_b64_header(mail_line(mail_conf('MAIL_FROM_NAME', 'Admin'))) . " <$from>";
        return @mail($to, mail_b64_header(mail_line($subject)), $text, $headers) ? [true, ''] : [false, 'mail() failed'];
    }

    return mail_smtp(mail_build($to, $subject, $text, $html), $to);
}

/* ---------- SMTP ---------- */

function mail_smtp($message, $to)
{
    $host   = trim((string) mail_conf('SMTP_HOST'));
    $port   = (int) mail_conf('SMTP_PORT', 587);
    $secure = strtolower((string) mail_conf('SMTP_SECURE', 'tls'));      /* 'tls' (STARTTLS, port 587), 'ssl' (port 465) or '' */
    $user   = trim((string) mail_conf('SMTP_USER'));
    $pass   = mail_clean_password($host, (string) mail_conf('SMTP_PASS'));
    $from   = mail_line(mail_conf('MAIL_FROM'));
    $verify = (bool) mail_conf('SMTP_VERIFY_TLS', true);

    $ctx = stream_context_create(['ssl' => ['verify_peer' => $verify, 'verify_peer_name' => $verify, 'SNI_enabled' => true]]);
    $fp  = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return [false, "Cannot connect to $host:$port ($errstr)"];
    stream_set_timeout($fp, 15);

    $read = function () use ($fp) {
        $code = 0; $text = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $text .= $line;
            $code = (int) substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        return [$code, trim($text)];
    };
    $cmd = function ($c, array $ok) use ($fp, $read) {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        list($code, $text) = $read();
        return in_array($code, $ok, true) ? [true, $text] : [false, $text !== '' ? $text : 'No reply from server'];
    };
    $fail = function ($why) use ($fp) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); return [false, $why]; };

    list($ok, $r) = $cmd(null, [220]);                 if (!$ok) return $fail("Server greeting: $r");
    $ehlo = 'localhost';
    list($ok, $r) = $cmd("EHLO $ehlo", [250]);         if (!$ok) return $fail("EHLO: $r");

    if ($secure === 'tls') {
        list($ok, $r) = $cmd('STARTTLS', [220]);       if (!$ok) return $fail("STARTTLS: $r");
        $method = defined('STREAM_CRYPTO_METHOD_TLS_CLIENT') ? STREAM_CRYPTO_METHOD_TLS_CLIENT : STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (!@stream_socket_enable_crypto($fp, true, $method)) return $fail('TLS handshake failed');
        list($ok, $r) = $cmd("EHLO $ehlo", [250]);     if (!$ok) return $fail("EHLO after TLS: $r");
    }
    if ($user !== '') {
        list($ok, $r) = $cmd('AUTH LOGIN', [334]);                  if (!$ok) return $fail("AUTH: $r");
        list($ok, $r) = $cmd(base64_encode($user), [334]);          if (!$ok) return $fail("AUTH user: $r");
        list($ok, $r) = $cmd(base64_encode($pass), [235]);          if (!$ok) return $fail("Login refused: $r");
    }
    list($ok, $r) = $cmd("MAIL FROM:<$from>", [250]);               if (!$ok) return $fail("MAIL FROM: $r");
    list($ok, $r) = $cmd("RCPT TO:<$to>", [250, 251]);              if (!$ok) return $fail("RCPT TO: $r");
    list($ok, $r) = $cmd('DATA', [354]);                            if (!$ok) return $fail("DATA: $r");

    $message = preg_replace('/\r\n|\r|\n/', "\r\n", $message);
    $message = preg_replace('/^\./m', '..', $message);              /* dot-stuffing */
    fwrite($fp, $message . "\r\n.\r\n");
    list($ok, $r) = $cmd(null, [250]);                              /* reply to the final dot */
    if (!$ok) return $fail("Message refused: $r");

    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return [true, ''];
}
