<?php
require_once __DIR__ . '/admin/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/* =========================================================
   RESPONSE HELPER
========================================================= */

function contactReply($ok, $text, $code = 200)
{
    http_response_code($code);
    echo json_encode([
        'success' => $ok,
        'message' => $text
    ]);
    exit;
}

/* =========================================================
   REQUEST VALIDATION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    contactReply(false, 'Method not allowed.', 405);
}

if (!empty($_POST['website'])) {
    contactReply(true, 'Message received.');
}

$name = trim((string)($_POST['name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$subject = trim((string)($_POST['subject'] ?? ''));
$comments = trim((string)($_POST['comments'] ?? ''));

if (!$name || !$email || !$phone || !$subject || !$comments) {
    contactReply(false, 'Please fill in all fields.', 422);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    contactReply(false, 'Please enter a valid email.', 422);
}

if (
    strlen($name) > 150 ||
    strlen($email) > 190 ||
    strlen($phone) > 80 ||
    strlen($subject) > 200 ||
    strlen($comments) > 12000
) {
    contactReply(false, 'Some fields are too long.', 422);
}

// Rate limiting per browser session. Do not expose visitors' messages in errors.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (
    isset($_SESSION['last_contact_submit']) &&
    time() - $_SESSION['last_contact_submit'] < 30
) {
    contactReply(false, 'Please wait 30 seconds before sending another message.', 429);
}

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$db = isset($pdo) && $pdo instanceof PDO
    ? $pdo
    : (isset($conn) && $conn instanceof mysqli
        ? $conn
        : (isset($mysqli) && $mysqli instanceof mysqli
            ? $mysqli
            : null));

/* =========================================================
   SAVE MESSAGE
========================================================= */

try {
    if ($db instanceof PDO) {
        $s = $db->prepare(
            'INSERT INTO portfolio_contact_messages
                (sender_name, sender_email, sender_phone, subject, message)
             VALUES (?, ?, ?, ?, ?)'
        );

        $s->execute([
            $name,
            $email,
            $phone,
            $subject,
            $comments
        ]);
    } elseif ($db instanceof mysqli) {
        $s = $db->prepare(
            'INSERT INTO portfolio_contact_messages
                (sender_name, sender_email, sender_phone, subject, message)
             VALUES (?, ?, ?, ?, ?)'
        );

        if (!$s) {
            throw new RuntimeException('Query failed');
        }

        $s->bind_param(
            'sssss',
            $name,
            $email,
            $phone,
            $subject,
            $comments
        );

        if (!$s->execute()) {
            throw new RuntimeException('Save failed');
        }
    } else {
        throw new RuntimeException('No connection');
    }

    $_SESSION['last_contact_submit'] = time();

    contactReply(true, 'Thank you! Your message has been received.');
} catch (Throwable $e) {
    error_log('Contact submission failed: ' . $e->getMessage());

    contactReply(
        false,
        'Could not save your message. Please try again later.',
        500
    );
}
