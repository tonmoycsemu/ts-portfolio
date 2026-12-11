<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/* =========================================================
   RESPONSE HELPER
========================================================= */

function subscribeResponse($success, $message)
{
    echo json_encode([
        'success' => $success,
        'message' => $message
    ]);
    exit;
}

/* =========================================================
   REQUEST VALIDATION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    subscribeResponse(false, 'Method not allowed.');
}

$email = trim((string)($_POST['email'] ?? ''));
$consent = $_POST['subscribe_consent'] ?? '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    subscribeResponse(false, 'Please enter a valid email address.');
}

if ($consent !== '1') {
    subscribeResponse(false, 'Please agree to receive email updates.');
}

/* =========================================================
   SAVE SUBSCRIBER
========================================================= */

try {
    require_once __DIR__ . '/admin/config.php';

    $db = null;

    if (isset($pdo) && $pdo instanceof PDO) {
        $db = $pdo;
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $db = $conn;
    } elseif (isset($mysqli) && $mysqli instanceof mysqli) {
        $db = $mysqli;
    }

    if (!$db) {
        throw new Exception('Database connection unavailable.');
    }

    if ($db instanceof PDO) {
        $check = $db->prepare(
            "SELECT id
             FROM footer_subscribers
             WHERE email = ?
             LIMIT 1"
        );
        $check->execute([$email]);

        if ($check->fetch()) {
            subscribeResponse(false, 'This email is already registered.');
        }

        $insert = $db->prepare(
            "INSERT INTO footer_subscribers
                (email, status, subscribed_at)
             VALUES (?, 'pending', NOW())"
        );
        $insert->execute([$email]);
    } else {
        $check = $db->prepare(
            "SELECT id
             FROM footer_subscribers
             WHERE email = ?
             LIMIT 1"
        );
        $check->bind_param('s', $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $check->close();
            subscribeResponse(false, 'This email is already registered.');
        }

        $check->close();

        $insert = $db->prepare(
            "INSERT INTO footer_subscribers
                (email, status, subscribed_at)
             VALUES (?, 'pending', NOW())"
        );
        $insert->bind_param('s', $email);
        $insert->execute();
        $insert->close();
    }

    subscribeResponse(
        true,
        'Email received. Subscription confirmation is not enabled yet.'
    );
} catch (Throwable $e) {
    error_log('Footer subscription error: ' . $e->getMessage());

    http_response_code(500);
    subscribeResponse(
        false,
        'Subscription could not be saved. Please try again.'
    );
}
