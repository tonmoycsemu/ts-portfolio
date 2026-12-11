
<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

/* ==========================
   DATABASE CONNECTION
========================== */

$footerDb = null;

if (isset($pdo) && $pdo instanceof PDO) {
    $footerDb = $pdo;
} elseif (isset($conn) && $conn instanceof mysqli) {
    $footerDb = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $footerDb = $mysqli;
}

if (!$footerDb) {
    die("Database connection not found.");
}

/* ==========================
   HELPERS
========================== */

function footerEsc($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function footerQuery($sql, $params = [])
{
    global $footerDb;

    if ($footerDb instanceof PDO) {
        $stmt = $footerDb->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    $stmt = $footerDb->prepare($sql);

    if (!$stmt) {
        throw new Exception($footerDb->error);
    }

    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }

    if (!$stmt->execute()) {
        throw new Exception($stmt->error);
    }

    return $stmt;
}

function footerFetchOne($sql, $params = [])
{
    global $footerDb;

    $stmt = footerQuery($sql, $params);

    if ($footerDb instanceof PDO) {
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $result = $stmt->get_result();

    return $result ? ($result->fetch_assoc() ?: null) : null;
}

/* ==========================
   CSRF PROTECTION
========================== */

if (empty($_SESSION['footer_csrf'])) {
    $_SESSION['footer_csrf'] = bin2hex(random_bytes(32));
}

$footerCsrf = $_SESSION['footer_csrf'];

$footerMessage = '';
$footerError = '';

/* ==========================
   SAVE FOOTER SETTINGS
========================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['save_footer_settings'])
) {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($footerCsrf, $_POST['csrf_token'])
        ) {
            throw new Exception('Invalid security token.');
        }

        $fields = [
            'brand_name',
            'about_number',
            'about_heading',
            'about_description',
            'portfolio_button_text',
            'portfolio_button_link',
            'contact_number',
            'contact_heading',
            'subscribe_description',
            'phone',
            'email',
            'address',
            'copyright_text',
            'contact_button_text',
            'contact_button_link'
        ];

        $data = [];

        foreach ($fields as $field) {
            if (!is_string($_POST[$field] ?? '')) {
                throw new Exception('Invalid form data.');
            }

            $data[$field] = trim($_POST[$field] ?? '');
        }

        $status = isset($_POST['footer_status']) ? 1 : 0;

        if ($data['brand_name'] === '') {
            throw new Exception('Footer brand name is required.');
        }

        if ($data['about_heading'] === '') {
            throw new Exception('About heading is required.');
        }

        if (
            $data['email'] !== '' &&
            !filter_var($data['email'], FILTER_VALIDATE_EMAIL)
        ) {
            throw new Exception('Please enter a valid email.');
        }

        foreach ([
            'portfolio_button_link',
            'contact_button_link'
        ] as $linkField) {
            $link = $data[$linkField];

            if (
                preg_match('~^[a-z][a-z0-9+.-]*:~i', $link) &&
                !preg_match('~^https?://~i', $link)
            ) {
                throw new Exception('Only relative or HTTP(S) links are allowed.');
            }

            if (preg_match('/[<>"\']/', $link)) {
                throw new Exception('Invalid link characters.');
            }
        }

        $settingId = (int)($_POST['footer_setting_id'] ?? 0);
        $values = array_values($data);
        $values[] = $status;

        if ($settingId > 0) {
            $existing = footerFetchOne(
                "SELECT id FROM footer_settings WHERE id = ?",
                [$settingId]
            );
            if (!$existing) {
                throw new Exception('Footer settings record not found.');
            }
            $setParts = [];
            foreach ($fields as $field) {
                $setParts[] = "`$field` = ?";
            }
            $setParts[] = "`status` = ?";
            $values[] = $settingId;
            footerQuery(
                "UPDATE footer_settings SET " . implode(', ', $setParts) . " WHERE id = ?",
                $values
            );
        } else {
            $columns = array_merge($fields, ['status']);
            $columnSql = '`' . implode('`, `', $columns) . '`';
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            footerQuery(
                "INSERT INTO footer_settings ($columnSql) VALUES ($placeholders)",
                $values
            );
        }

        header('Location: portfolio-footer.php?msg=footer_saved');
        exit();
    } catch (Throwable $e) {
        $footerError = $e->getMessage();
    }
}

/* ==========================================
   FOOTER SETTINGS ACTIONS
========================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (
        isset($_POST['toggle_footer_setting']) ||
        isset($_POST['duplicate_footer_setting']) ||
        isset($_POST['delete_footer_setting'])
    )
) {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($footerCsrf, $_POST['csrf_token'])
        ) {
            throw new Exception('Invalid security token.');
        }

        $settingId = (int)($_POST['footer_setting_id'] ?? 0);
        if ($settingId <= 0) {
            throw new Exception('Invalid footer settings ID.');
        }

        $existingSetting = footerFetchOne(
            "SELECT * FROM footer_settings WHERE id = ?",
            [$settingId]
        );
        if (!$existingSetting) {
            throw new Exception('Footer settings not found.');
        }

        if (isset($_POST['toggle_footer_setting'])) {
            footerQuery(
                "UPDATE footer_settings SET status = IF(status = 1, 0, 1) WHERE id = ?",
                [$settingId]
            );
            header('Location: portfolio-footer.php?msg=setting_toggled#footer-settings-list');
            exit();
        }

        if (isset($_POST['duplicate_footer_setting'])) {
            $copyFields = [
                'brand_name', 'about_number', 'about_heading',
                'about_description', 'portfolio_button_text',
                'portfolio_button_link', 'contact_number',
                'contact_heading', 'subscribe_description',
                'phone', 'email', 'address', 'copyright_text',
                'contact_button_text', 'contact_button_link', 'status'
            ];
            $values = [];
            foreach ($copyFields as $field) {
                $values[] = $existingSetting[$field];
            }
            $values[0] = substr((string)$values[0], 0, 145) . ' Copy';
            $values[15] = 0; // Duplicated settings start inactive.
            $columns = '`' . implode('`, `', $copyFields) . '`';
            $placeholders = implode(', ', array_fill(0, count($copyFields), '?'));
            footerQuery(
                "INSERT INTO footer_settings ($columns) VALUES ($placeholders)",
                $values
            );
            header('Location: portfolio-footer.php?msg=setting_duplicated#footer-settings-list');
            exit();
        }

        if (isset($_POST['delete_footer_setting'])) {
            footerQuery(
                "DELETE FROM footer_settings WHERE id = ?",
                [$settingId]
            );
            header('Location: portfolio-footer.php?msg=setting_deleted#footer-settings-list');
            exit();
        }
    } catch (Throwable $e) {
        $footerError = $e->getMessage();
    }
}

/* ==========================================
   FOOTER SOCIAL LINKS CRUD
========================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (
        isset($_POST['save_footer_social']) ||
        isset($_POST['toggle_footer_social']) ||
        isset($_POST['duplicate_footer_social']) ||
        isset($_POST['delete_footer_social'])
    )
) {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($footerCsrf, $_POST['csrf_token'])
        ) {
            throw new Exception('Invalid security token.');
        }

        $socialId = (int)($_POST['social_id'] ?? 0);

        /* DELETE */
        if (isset($_POST['delete_footer_social'])) {
            if ($socialId <= 0) {
                throw new Exception('Invalid social link ID.');
            }

            footerQuery(
                "DELETE FROM footer_social_links WHERE id = ?",
                [$socialId]
            );

            header('Location: portfolio-footer.php?msg=social_deleted#footer-social');
            exit();
        }

        /* TOGGLE */
        if (isset($_POST['toggle_footer_social'])) {
            if ($socialId <= 0) {
                throw new Exception('Invalid social link ID.');
            }

            footerQuery(
                "UPDATE footer_social_links
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$socialId]
            );

            header('Location: portfolio-footer.php?msg=social_toggled#footer-social');
            exit();
        }

        /* DUPLICATE */
        if (isset($_POST['duplicate_footer_social'])) {
            if ($socialId <= 0) {
                throw new Exception('Invalid social link ID.');
            }

            $original = footerFetchOne(
                "SELECT * FROM footer_social_links WHERE id = ?",
                [$socialId]
            );

            if (!$original) {
                throw new Exception('Social link not found.');
            }

            footerQuery(
                "INSERT INTO footer_social_links
                 (platform_name, icon, link_url, sort_order, status)
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $original['platform_name'] . ' Copy',
                    $original['icon'],
                    $original['link_url'],
                    (int)$original['sort_order'] + 1,
                    (int)$original['status']
                ]
            );

            header('Location: portfolio-footer.php?msg=social_duplicated#footer-social');
            exit();
        }

        /* CREATE / UPDATE */
        if (isset($_POST['save_footer_social'])) {
            $platform = trim((string)($_POST['platform_name'] ?? ''));
            $icon = trim((string)($_POST['social_icon'] ?? ''));
            $url = trim((string)($_POST['social_url'] ?? ''));
            $order = max(0, (int)($_POST['social_order'] ?? 0));
            $status = isset($_POST['social_status']) ? 1 : 0;

            if ($platform === '' || $icon === '' || $url === '') {
                throw new Exception(
                    'Platform name, icon and URL are required.'
                );
            }

            if (strlen($platform) > 100 || strlen($icon) > 150 || strlen($url) > 500) {
                throw new Exception('One or more fields exceed the allowed length.');
            }

            if (!preg_match('/^[a-zA-Z0-9 _-]+$/', $platform)) {
                throw new Exception('Invalid platform name.');
            }

            if (!preg_match('/^[a-zA-Z0-9 _-]+$/', $icon)) {
                throw new Exception('Invalid icon class.');
            }

            if (
                $url !== '#' &&
                (
                    !filter_var($url, FILTER_VALIDATE_URL) ||
                    !in_array(
                        strtolower((string)parse_url($url, PHP_URL_SCHEME)),
                        ['http', 'https'],
                        true
                    )
                )
            ) {
                throw new Exception(
                    'Enter a valid HTTP(S) URL or #.'
                );
            }

            if ($socialId > 0) {
                $existingSocial = footerFetchOne(
                    "SELECT id FROM footer_social_links WHERE id = ?",
                    [$socialId]
                );

                if (!$existingSocial) {
                    throw new Exception('Social link not found.');
                }

                footerQuery(
                    "UPDATE footer_social_links
                     SET platform_name = ?,
                         icon = ?,
                         link_url = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ?",
                    [$platform, $icon, $url, $order, $status, $socialId]
                );

                $msg = 'social_updated';
            } else {
                footerQuery(
                    "INSERT INTO footer_social_links
                     (platform_name, icon, link_url, sort_order, status)
                     VALUES (?, ?, ?, ?, ?)",
                    [$platform, $icon, $url, $order, $status]
                );

                $msg = 'social_created';
            }

            header('Location: portfolio-footer.php?msg=' . $msg . '#footer-social');
            exit();
        }
    } catch (Throwable $e) {
        $footerError = $e->getMessage();
    }
}

/* SOCIAL CRUD MESSAGES */

$socialMessages = [
    'social_created'    => 'Social link added successfully.',
    'social_updated'    => 'Social link updated successfully.',
    'social_deleted'    => 'Social link deleted successfully.',
    'social_toggled'    => 'Social link status updated successfully.',
    'social_duplicated' => 'Social link duplicated successfully.'
];

if (isset($socialMessages[$_GET['msg'] ?? ''])) {
    $footerMessage = $socialMessages[$_GET['msg']];
}

/* FETCH SOCIAL LINKS */

$footerSocialLinks = [];
$editFooterSocial = null;

try {
    $socialStmt = footerQuery(
        "SELECT * FROM footer_social_links
         ORDER BY sort_order ASC, id ASC"
    );

    if ($footerDb instanceof PDO) {
        $footerSocialLinks = $socialStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $socialResult = $socialStmt->get_result();
        $footerSocialLinks = $socialResult
            ? $socialResult->fetch_all(MYSQLI_ASSOC)
            : [];
    }

    $editSocialId = (int)($_GET['edit_social'] ?? 0);

    if ($editSocialId > 0) {
        $editFooterSocial = footerFetchOne(
            "SELECT * FROM footer_social_links WHERE id = ?",
            [$editSocialId]
        );
    }
} catch (Throwable $e) {
    $footerError = $e->getMessage();
}

/* ==========================
   SUCCESS MESSAGE
========================== */

if (($_GET['msg'] ?? '') === 'footer_saved') {
    $footerMessage = 'Footer settings saved successfully.';
}

/* ==========================
   FETCH FOOTER DATA
========================== */

$footerSettingsList = [];
$footer = [];

try {
    $settingsStmt = footerQuery(
        "SELECT * FROM footer_settings ORDER BY id ASC"
    );
    if ($footerDb instanceof PDO) {
        $footerSettingsList = $settingsStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $settingsResult = $settingsStmt->get_result();
        $footerSettingsList = $settingsResult
            ? $settingsResult->fetch_all(MYSQLI_ASSOC)
            : [];
    }

    $requestedId = (int)($_GET['edit_footer'] ?? 0);
    if ($requestedId > 0) {
        foreach ($footerSettingsList as $setting) {
            if ((int)$setting['id'] === $requestedId) {
                $footer = $setting;
                break;
            }
        }
        if (!$footer) {
            $footerError = 'Selected footer settings record not found.';
        }
    } elseif (!empty($footerSettingsList)) {
        $footer = $footerSettingsList[0];
    }
} catch (Throwable $e) {
    $footerError = $e->getMessage();
}

$settingMessages = [
    'setting_toggled' => 'Footer status updated successfully.',
    'setting_duplicated' => 'Footer settings duplicated successfully.',
    'setting_deleted' => 'Footer settings deleted successfully.'
];
if (isset($settingMessages[$_GET['msg'] ?? ''])) {
    $footerMessage = $settingMessages[$_GET['msg']];
}

/* ==========================================
   NEWSLETTER SUBSCRIBERS MANAGEMENT
========================================== */

// Subscriber status:
// 0 = Pending
// 1 = Accepted
// 2 = Rejected
// 3 = Unsubscribed (reserved)

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['subscriber_action'])
) {
    try {
        // CSRF validation
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($footerCsrf, $_POST['csrf_token'])
        ) {
            throw new Exception('Invalid security token.');
        }

        $subscriberId = filter_var(
            $_POST['subscriber_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $action = (string)($_POST['subscriber_action'] ?? '');

        if (
            !$subscriberId ||
            $subscriberId < 1 ||
            !in_array($action, ['accept', 'reject', 'delete'], true)
        ) {
            throw new Exception('Invalid subscriber action.');
        }

        // Check subscriber
        $subscriber = footerFetchOne(
            "SELECT id, status
             FROM footer_subscribers
             WHERE id = ?",
            [$subscriberId]
        );

        if (!$subscriber) {
            throw new Exception('Subscriber not found.');
        }

        // DELETE SUBSCRIBER
        if ($action === 'delete') {
            footerQuery(
                "DELETE FROM footer_subscribers WHERE id = ?",
                [$subscriberId]
            );
        } else {
            // Do not reactivate an unsubscribed email
            if ((int)$subscriber['status'] === 3) {
                throw new Exception(
                    'Unsubscribed users cannot be reactivated.'
                );
            }

            // ACCEPT OR REJECT
            $newStatus = $action === 'accept' ? 1 : 2;

            footerQuery(
                "UPDATE footer_subscribers
                 SET status = ?
                 WHERE id = ?",
                [$newStatus, $subscriberId]
            );
        }

        header(
            'Location: portfolio-footer.php?msg=subscriber_' .
            $action .
            '#footer-subscribers'
        );
        exit();
    } catch (Throwable $e) {
        $footerError = $e->getMessage();
    }
}

/* ==========================================
   SUBSCRIBER SUCCESS MESSAGES
========================================== */

$subscriberMessages = [
    'subscriber_accept' => 'Subscriber accepted successfully.',
    'subscriber_reject' => 'Subscriber rejected successfully.',
    'subscriber_delete' => 'Subscriber deleted successfully.'
];

if (isset($subscriberMessages[$_GET['msg'] ?? ''])) {
    $footerMessage = $subscriberMessages[$_GET['msg']];
}

/* ==========================================
   FETCH ALL SUBSCRIBERS
========================================== */

$footerSubscribers = [];

try {
    $subscriberStmt = footerQuery(
        "SELECT
            id,
            email,
            status,
            subscribed_at,
            verified_at,
            unsubscribed_at
         FROM footer_subscribers
         ORDER BY id DESC
         LIMIT 500"
    );

    if ($footerDb instanceof PDO) {
        $footerSubscribers = $subscriberStmt->fetchAll(
            PDO::FETCH_ASSOC
        );
    } else {
        $subscriberResult = $subscriberStmt->get_result();

        $footerSubscribers = $subscriberResult
            ? $subscriberResult->fetch_all(MYSQLI_ASSOC)
            : [];
    }
} catch (Throwable $e) {
    error_log('Subscriber list error: ' . $e->getMessage());

    $footerError = 'Could not load newsletter subscribers.';
}

/* FORM VALUE HELPER */

function footerValue($field)
{
    global $footer;
    return footerEsc($footer[$field] ?? '');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Tonmoy | Portfolio Admin</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        .footer-status-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 10px;
        }

        .footer-switch {
            display: inline-block;
            position: relative;
            width: 46px;
            height: 25px;
            margin: 0;
        }

        .footer-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .footer-switch-slider {
            position: absolute;
            inset: 0;
            background: #ccc;
            border-radius: 30px;
            cursor: pointer;
            transition: 0.25s;
        }

        .footer-switch-slider:before {
            content: "";
            position: absolute;
            width: 19px;
            height: 19px;
            left: 3px;
            bottom: 3px;
            border-radius: 50%;
            background: white;
            transition: 0.25s;
        }

        .footer-switch input:checked + .footer-switch-slider {
            background: #20c997;
        }

        .footer-switch input:checked + .footer-switch-slider:before {
            transform: translateX(21px);
        }

        .footer-switch input:focus-visible + .footer-switch-slider {
            outline: 2px solid #333;
            outline-offset: 3px;
        }

        #footerStatusLabel {
            display: inline-block;
            font-size: 14px;
            font-weight: 500;
        }

        /* FOOTER SOCIAL LINK ACTION BUTTONS */

        .footer-crud-actions {
            display: grid;
            grid-template-columns: repeat(2, 68px);
            gap: 4px;
            width: max-content;
        }

        .footer-crud-actions form {
            margin: 0;
        }

        .footer-crud-btn {
            width: 68px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 1px solid;
            border-radius: 4px;
            background: #fff;
            cursor: pointer;
            text-decoration: none;
            font-size: 22px;
            transition: background-color .2s, color .2s;
        }

        .footer-crud-btn.edit {
            color: #2585ff;
            border-color: #2585ff;
        }

        .footer-crud-btn.toggle {
            color: #f59e0b;
            border-color: #f59e0b;
        }

        .footer-crud-btn.duplicate {
            color: #60a5fa;
            border-color: #60a5fa;
        }

        .footer-crud-btn.delete {
            color: #ff4040;
            border-color: #ff4040;
        }

        .footer-crud-btn:hover {
            background: #f4f7ff;
            text-decoration: none;
        }

        .footer-crud-btn:focus-visible {
            outline: 2px solid #222;
            outline-offset: 2px;
        }

        .footer-social-table td {
            vertical-align: middle;
        }

        .footer-social-url {
            max-width: 150px;
            overflow-wrap: anywhere;
            white-space: normal;
        }

        #footer-social {
            scroll-margin-top: 100px;
        }

        /* Full footer settings table: keep every SQL field visible via horizontal scrolling. */
        .footer-settings-scroll {
            overflow-x: auto;
            max-width: 100%;
        }
        .footer-settings-full-table {
            width: max-content;
            min-width: 100%;
            border-collapse: collapse;
        }
        .footer-settings-full-table th, .footer-settings-full-table td {
            min-width: 120px;
            max-width: 360px;
            vertical-align: middle;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .footer-settings-full-table .footer-settings-long {
            min-width: 270px;
            max-width: 360px;
            white-space: pre-wrap;
        }
        .footer-settings-full-table th:last-child, .footer-settings-full-table td:last-child {
            min-width: 155px;
        }
    </style>

    <!-- Pastel mesh theme -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700&family=Manrope:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="css/admin-theme.css">
</head>
<body>
    <div class="container-scroller">
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo me-5" href="index.php">
                    <img src="images/logo.png" class="me-2" alt="logo"/>
                </a>
                <a class="navbar-brand brand-logo-mini" href="index.php">
                    <img src="images/logo-mini.png" alt="logo"/>
                </a>
            </div>

            <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
                <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                    <span class="fa-solid fa-bars"></span>
                </button>
                <ul class="navbar-nav navbar-nav-right">
                    <li class="nav-item">
                        <a class="tp-viewsite" href="../index.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i><span>View site</span></a>
                    </li>
                    <li class="nav-item nav-profile dropdown">
                        <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
                        </div>
                    </li>
                </ul>
                <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
                    <span class="fa-solid fa-bars"></span>
                </button>
            </div>
        </nav>

        <div class="container-fluid page-body-wrapper">
            <nav class="sidebar sidebar-offcanvas" id="sidebar">
                <ul class="nav" id="sidebarMenu">

                    <!-- Dashboard -->
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">
                            <i class="fa-solid fa-gauge-high menu-icon"></i>
                            <span class="menu-title">Dashboard</span>
                        </a>
                    </li>

                    <!-- Portfolio Home -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-home.php">
                            <i class="fa-solid fa-house menu-icon"></i>
                            <span class="menu-title">Portfolio Home</span>
                        </a>
                    </li>

                    <!-- Main Admin Portfolio -->
                    <li class="nav-item">
                        <a class="nav-link" href="main-portfolio.php">
                            <i class="fa-solid fa-briefcase menu-icon"></i>
                            <span class="menu-title">Portfolio</span>
                        </a>
                    </li>

                    <!-- Main Admin Portfolio Single -->
                    <li class="nav-item">
                        <a class="nav-link" href="main-portfolio-single.php">
                            <i class="fa-solid fa-file-lines menu-icon"></i>
                            <span class="menu-title">Portfolio Single</span>
                        </a>
                    </li>

                    <!-- Portfolio Services -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-services.php">
                            <i class="fa-solid fa-layer-group menu-icon"></i>
                            <span class="menu-title">Portfolio Services</span>
                        </a>
                    </li>

                    <!-- Portfolio Contact -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-contact.php">
                            <i class="fa-solid fa-address-book menu-icon"></i>
                            <span class="menu-title">Portfolio Contact</span>
                        </a>
                    </li>

                    <!-- Portfolio Blog -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-blog.php">
                            <i class="fa-solid fa-newspaper menu-icon"></i>
                            <span class="menu-title">Portfolio Blog</span>
                        </a>
                    </li>

                    <!-- Portfolio Blog Single -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-blog-single.php">
                            <i class="fa-solid fa-file-pen menu-icon"></i>
                            <span class="menu-title">Portfolio Blog Single</span>
                        </a>
                    </li>

                    <!-- Portfolio Footer -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-footer.php">
                            <i class="fa-solid fa-shoe-prints menu-icon"></i>
                            <span class="menu-title">Portfolio Footer</span>
                        </a>
                    </li>

                    <!-- Portfolio Header Social -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-header-social.php">
                            <i class="fa-solid fa-share-nodes menu-icon"></i>
                            <span class="menu-title">Portfolio Header Social</span>
                        </a>
                    </li>

                    <!-- Logout -->
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fa-solid fa-right-from-bracket menu-icon"></i>
                            <span class="menu-title">Logout</span>
                        </a>
                    </li>

                </ul>
            </nav>

            <div class="main-panel">
                <div class="content-wrapper">

                    <!-- FOOTER MANAGEMENT HEADER -->

                    <div class="row">
                        <div class="col-md-12">

                            <h3 class="font-weight-bold mb-2">
                                Footer Management
                            </h3>

                            <p class="text-muted mb-4">
                                Manage your website footer settings from one place.
                            </p>

                        </div>
                    </div>

                    <!-- SUCCESS MESSAGE -->

                    <?php if ($footerMessage): ?>

                        <div class="alert alert-success">
                            <?= footerEsc($footerMessage) ?>
                        </div>

                    <?php endif; ?>

                    <!-- ERROR MESSAGE -->

                    <?php if ($footerError): ?>

                        <div class="alert alert-danger">
                            <?= footerEsc($footerError) ?>
                        </div>

                    <?php endif; ?>

                    <!-- FOOTER SETTINGS -->

                    <div class="row">
                        <div class="col-md-12">

                            <div class="card" id="footer-settings-form">
                                <div class="card-body">

                                    <h4 class="card-title">
                                        <i class="fa-solid fa-gear"></i>
                                        Footer Settings
                                    </h4>

                                    <hr>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= footerEsc($footerCsrf) ?>"
                                        >

                                        <input type="hidden" name="footer_setting_id"
                                            value="<?= (int)($footer['id'] ?? 0) ?>">

                                        <!-- BRAND NAME -->

                                        <div class="form-group">
                                            <label>Footer Brand Name</label>

                                            <input
                                                type="text"
                                                name="brand_name"
                                                class="form-control"
                                                value="<?= footerValue('brand_name') ?>"
                                                required
                                            >
                                        </div>

                                        <!-- ABOUT HEADING -->

                                        <div class="row">

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>About Number</label>

                                                    <input
                                                        type="text"
                                                        name="about_number"
                                                        class="form-control"
                                                        value="<?= footerValue('about_number') ?>"
                                                    >
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>About Heading</label>

                                                    <input
                                                        type="text"
                                                        name="about_heading"
                                                        class="form-control"
                                                        value="<?= footerValue('about_heading') ?>"
                                                        required
                                                    >
                                                </div>
                                            </div>

                                        </div>

                                        <!-- ABOUT DESCRIPTION -->

                                        <div class="form-group">
                                            <label>About Description</label>

                                            <textarea
                                                name="about_description"
                                                class="form-control"
                                                rows="5"
                                            ><?= footerValue('about_description') ?></textarea>
                                        </div>

                                        <!-- PORTFOLIO BUTTON -->

                                        <div class="row">

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Portfolio Button Text</label>

                                                    <input
                                                        type="text"
                                                        name="portfolio_button_text"
                                                        class="form-control"
                                                        value="<?= footerValue('portfolio_button_text') ?>"
                                                    >
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Portfolio Button Link</label>

                                                    <input
                                                        type="text"
                                                        name="portfolio_button_link"
                                                        class="form-control"
                                                        value="<?= footerValue('portfolio_button_link') ?>"
                                                    >
                                                </div>
                                            </div>

                                        </div>

                                        <hr>

                                        <!-- CONTACT HEADING -->

                                        <div class="row">

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Contact Number</label>

                                                    <input
                                                        type="text"
                                                        name="contact_number"
                                                        class="form-control"
                                                        value="<?= footerValue('contact_number') ?>"
                                                    >
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Subscribe / Contacts Heading</label>

                                                    <input
                                                        type="text"
                                                        name="contact_heading"
                                                        class="form-control"
                                                        value="<?= footerValue('contact_heading') ?>"
                                                    >
                                                </div>
                                            </div>

                                        </div>

                                        <!-- SUBSCRIBE DESCRIPTION -->

                                        <div class="form-group">
                                            <label>Subscribe Description</label>

                                            <textarea
                                                name="subscribe_description"
                                                class="form-control"
                                                rows="4"
                                            ><?= footerValue('subscribe_description') ?></textarea>
                                        </div>

                                        <hr>

                                        <!-- PHONE AND EMAIL -->

                                        <div class="row">

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Phone Number</label>

                                                    <input
                                                        type="text"
                                                        name="phone"
                                                        class="form-control"
                                                        value="<?= footerValue('phone') ?>"
                                                    >
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Email Address</label>

                                                    <input
                                                        type="email"
                                                        name="email"
                                                        class="form-control"
                                                        value="<?= footerValue('email') ?>"
                                                    >
                                                </div>
                                            </div>

                                        </div>

                                        <!-- ADDRESS -->

                                        <div class="form-group">
                                            <label>Address</label>

                                            <textarea
                                                name="address"
                                                class="form-control"
                                                rows="3"
                                            ><?= footerValue('address') ?></textarea>
                                        </div>

                                        <!-- COPYRIGHT -->

                                        <div class="form-group">
                                            <label>Copyright Text</label>

                                            <input
                                                type="text"
                                                name="copyright_text"
                                                class="form-control"
                                                value="<?= footerValue('copyright_text') ?>"
                                            >
                                        </div>

                                        <hr>

                                        <!-- CONTACT BUTTON -->

                                        <div class="row">

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Contact Button Text</label>

                                                    <input
                                                        type="text"
                                                        name="contact_button_text"
                                                        class="form-control"
                                                        value="<?= footerValue('contact_button_text') ?>"
                                                    >
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Contact Button Link</label>

                                                    <input
                                                        type="text"
                                                        name="contact_button_link"
                                                        class="form-control"
                                                        value="<?= footerValue('contact_button_link') ?>"
                                                    >
                                                </div>
                                            </div>

                                        </div>

                                        <!-- STATUS -->

                                        <div class="form-group">

                                            <label>Status</label>

                                            <div class="footer-status-row">

                                                <label class="footer-switch">

                                                    <input
                                                        type="checkbox"
                                                        id="footerStatus"
                                                        name="footer_status"
                                                        <?= (int)($footer['status'] ?? 0) === 1 ? 'checked' : '' ?>
                                                    >

                                                    <span class="footer-switch-slider"></span>

                                                </label>

                                                <span id="footerStatusLabel">
                                                    <?= (int)($footer['status'] ?? 0) === 1 ? 'Active' : 'Inactive' ?>
                                                </span>

                                            </div>

                                        </div>

                                        <!-- SAVE BUTTON -->

                                        <button
                                            type="submit"
                                            name="save_footer_settings"
                                            class="btn btn-primary"

                                        >

                                            <i class="fa-solid fa-floppy-disk"></i>
                                            Save Footer Settings

                                        </button>

                                    </form>

                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- ==========================================
                         CURRENT FOOTER SETTINGS / CRUD ACTIONS
                         All 19 database columns + action buttons
                    ========================================== -->
                    <div class="row mt-4" id="footer-settings-list">
                        <div class="col-md-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title"><i class="fa-solid fa-list"></i> CURRENT FOOTER SETTINGS</h4>
                                    <div class="table-responsive footer-settings-scroll" role="region" aria-label="All footer settings database columns" tabindex="0">
                                        <table class="table table-bordered footer-social-table footer-settings-full-table">
                                            <thead>
                                                <tr>
                                                    <th scope="col">ID</th>
                                                    <th scope="col">Brand Name</th>
                                                    <th scope="col">About Number</th>
                                                    <th scope="col">About Heading</th>
                                                    <th scope="col">About Description</th>
                                                    <th scope="col">Portfolio Button Text</th>
                                                    <th scope="col">Portfolio Button Link</th>
                                                    <th scope="col">Contact Number</th>
                                                    <th scope="col">Contact Heading</th>
                                                    <th scope="col">Subscribe Description</th>
                                                    <th scope="col">Phone</th>
                                                    <th scope="col">Email</th>
                                                    <th scope="col">Address</th>
                                                    <th scope="col">Copyright Text</th>
                                                    <th scope="col">Contact Button Text</th>
                                                    <th scope="col">Contact Button Link</th>
                                                    <th scope="col">Status</th>
                                                    <th scope="col">Created At</th>
                                                    <th scope="col">Updated At</th>
                                                    <th scope="col">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($footerSettingsList)): ?>
                                                    <tr><td colspan="20" class="text-center">No footer settings found.</td></tr>
                                                <?php else: ?>
                                                    <?php foreach ($footerSettingsList as $setting): ?>
                                                        <tr>
                                                            <td><?= (int)$setting['id'] ?></td>
                                                            <td><?= footerEsc($setting['brand_name'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['about_number'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['about_heading'] ?? '') ?></td>
                                                            <td class="footer-settings-long"><?= footerEsc($setting['about_description'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['portfolio_button_text'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['portfolio_button_link'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['contact_number'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['contact_heading'] ?? '') ?></td>
                                                            <td class="footer-settings-long"><?= footerEsc($setting['subscribe_description'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['phone'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['email'] ?? '') ?></td>
                                                            <td class="footer-settings-long"><?= footerEsc($setting['address'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['copyright_text'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['contact_button_text'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['contact_button_link'] ?? '') ?></td>
                                                            <td><?= (int)$setting['status'] === 1 ? 'Active' : 'Inactive' ?></td>
                                                            <td><?= footerEsc($setting['created_at'] ?? '') ?></td>
                                                            <td><?= footerEsc($setting['updated_at'] ?? '') ?></td>
                                                            <td>
                                                                <div class="footer-crud-actions">
                                                                    <a href="portfolio-footer.php?edit_footer=<?= (int)$setting['id'] ?>#footer-settings-form"
                                                                        class="footer-crud-btn edit" title="Edit Footer Settings" aria-label="Edit Footer Settings">
                                                                        <i class="fa-solid fa-pen"></i>
                                                                    </a>
                                                                    <form method="POST">
                                                                        <input type="hidden" name="csrf_token" value="<?= footerEsc($footerCsrf) ?>">
                                                                        <input type="hidden" name="footer_setting_id" value="<?= (int)$setting['id'] ?>">
                                                                        <button type="submit" name="toggle_footer_setting" class="footer-crud-btn toggle"
                                                                            title="Toggle Status" aria-label="Toggle Status">
                                                                            <i class="fa-solid fa-power-off"></i>
                                                                        </button>
                                                                    </form>
                                                                    <form method="POST">
                                                                        <input type="hidden" name="csrf_token" value="<?= footerEsc($footerCsrf) ?>">
                                                                        <input type="hidden" name="footer_setting_id" value="<?= (int)$setting['id'] ?>">
                                                                        <button type="submit" name="duplicate_footer_setting" class="footer-crud-btn duplicate"
                                                                            title="Duplicate Footer Settings" aria-label="Duplicate Footer Settings">
                                                                            <i class="fa-solid fa-copy"></i>
                                                                        </button>
                                                                    </form>
                                                                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete these footer settings?');">
                                                                        <input type="hidden" name="csrf_token" value="<?= footerEsc($footerCsrf) ?>">
                                                                        <input type="hidden" name="footer_setting_id" value="<?= (int)$setting['id'] ?>">
                                                                        <button type="submit" name="delete_footer_setting" class="footer-crud-btn delete"
                                                                            title="Delete Footer Settings" aria-label="Delete Footer Settings">
                                                                            <i class="fa-solid fa-trash"></i>
                                                                        </button>
                                                                    </form>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- END CURRENT FOOTER SETTINGS -->

                    <!-- ==========================================
                         FOOTER SOCIAL LINKS MANAGEMENT
                    ========================================== -->

                    <div class="row mt-4" id="footer-social">

                        <!-- ADD / EDIT SOCIAL LINK -->
                        <div class="col-md-4 grid-margin stretch-card">
                            <div class="card">
                                <div class="card-body">

                                    <h4 class="card-title">
                                        <i class="fa-solid fa-share-nodes"></i>
                                        <?= $editFooterSocial ? 'EDIT SOCIAL LINK' : 'ADD SOCIAL LINK' ?>
                                    </h4>

                                    <p class="text-muted">
                                        Manage footer social media links.
                                    </p>

                                    <form method="POST">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= footerEsc($footerCsrf) ?>">

                                        <input type="hidden"
                                            name="social_id"
                                            value="<?= (int)($editFooterSocial['id'] ?? 0) ?>">

                                        <div class="form-group">
                                            <label>Platform Name *</label>
                                            <input type="text"
                                                name="platform_name"
                                                class="form-control"
                                                maxlength="100"
                                                placeholder="LinkedIn"
                                                value="<?= footerEsc($editFooterSocial['platform_name'] ?? '') ?>"
                                                required>
                                        </div>

                                        <div class="form-group">
                                            <label>Font Awesome Icon *</label>
                                            <input type="text"
                                                name="social_icon"
                                                class="form-control"
                                                maxlength="150"
                                                placeholder="fab fa-linkedin-in"
                                                value="<?= footerEsc($editFooterSocial['icon'] ?? '') ?>"
                                                required>
                                        </div>

                                        <div class="form-group">
                                            <label>Profile URL *</label>
                                            <input type="text"
                                                name="social_url"
                                                class="form-control"
                                                maxlength="500"
                                                placeholder="https://example.com"
                                                value="<?= footerEsc($editFooterSocial['link_url'] ?? '#') ?>"
                                                required>
                                        </div>

                                        <div class="form-group">
                                            <label>Sort Order</label>
                                            <input type="number"
                                                name="social_order"
                                                class="form-control"
                                                min="0"
                                                value="<?= (int)($editFooterSocial['sort_order'] ?? 0) ?>">
                                        </div>

                                        <div class="form-group">
                                            <label>Status</label>

                                            <div class="footer-status-row">
                                                <label class="footer-switch">
                                                    <input type="checkbox"
                                                        id="socialStatus"
                                                        name="social_status"
                                                        <?= (int)($editFooterSocial['status'] ?? 1) === 1 ? 'checked' : '' ?>>

                                                    <span class="footer-switch-slider"></span>
                                                </label>

                                                <span id="socialStatusLabel">
                                                    <?= (int)($editFooterSocial['status'] ?? 1) === 1 ? 'Active' : 'Inactive' ?>
                                                </span>
                                            </div>
                                        </div>

                                        <button type="submit"
                                            name="save_footer_social"
                                            class="btn btn-primary">
                                            <i class="fa-solid fa-floppy-disk"></i>
                                            <?= $editFooterSocial ? 'Update Social Link' : 'Add Social Link' ?>
                                        </button>

                                        <?php if ($editFooterSocial): ?>
                                            <a href="portfolio-footer.php#footer-social"
                                                class="btn btn-light">
                                                Cancel
                                            </a>
                                        <?php endif; ?>

                                    </form>

                                </div>
                            </div>
                        </div>

                        <!-- CURRENT SOCIAL LINKS -->
                        <div class="col-md-8 grid-margin stretch-card">
                            <div class="card">
                                <div class="card-body">

                                    <h4 class="card-title">
                                        <i class="fa-solid fa-list"></i>
                                        CURRENT SOCIAL LINKS
                                    </h4>

                                    <p class="text-muted">
                                        Manage social profiles and display order.
                                    </p>

                                    <div class="table-responsive">

                                        <table class="table table-bordered footer-social-table">
                                            <thead>
                                                <tr>
                                                    <th>Icon</th>
                                                    <th>Platform</th>
                                                    <th>Order</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>

                                            <tbody>

                                                <?php if (empty($footerSocialLinks)): ?>
                                                    <tr>
                                                        <td colspan="5" class="text-center">
                                                            No social links found.
                                                        </td>
                                                    </tr>
                                                <?php else: ?>

                                                    <?php foreach ($footerSocialLinks as $social): ?>
                                                        <tr>

                                                            <td>
                                                                <i class="<?= footerEsc($social['icon']) ?>"
                                                                    style="font-size:22px;"></i>
                                                            </td>

                                                            <td>
                                                                <strong><?= footerEsc($social['platform_name']) ?></strong>

                                                                <div class="small text-muted footer-social-url">
                                                                    <?= footerEsc($social['link_url']) ?>
                                                                </div>
                                                            </td>

                                                            <td><?= (int)$social['sort_order'] ?></td>

                                                            <td>
                                                                <?= (int)$social['status'] === 1 ? 'Active' : 'Inactive' ?>
                                                            </td>

                                                            <td>
                                                                <div class="footer-crud-actions">

                                                                    <!-- EDIT -->
                                                                    <a href="portfolio-footer.php?edit_social=<?= (int)$social['id'] ?>#footer-social"
                                                                        class="footer-crud-btn edit"
                                                                        title="Edit"
                                                                        aria-label="Edit Social Link">
                                                                        <i class="fa-solid fa-pen"></i>
                                                                    </a>

                                                                    <!-- TOGGLE -->
                                                                    <form method="POST">
                                                                        <input type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= footerEsc($footerCsrf) ?>">

                                                                        <input type="hidden"
                                                                            name="social_id"
                                                                            value="<?= (int)$social['id'] ?>">

                                                                        <button type="submit"
                                                                            name="toggle_footer_social"
                                                                            class="footer-crud-btn toggle"
                                                                            title="Activate / Deactivate">
                                                                            <i class="fa-solid fa-power-off"></i>
                                                                        </button>
                                                                    </form>

                                                                    <!-- DUPLICATE -->
                                                                    <form method="POST">
                                                                        <input type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= footerEsc($footerCsrf) ?>">

                                                                        <input type="hidden"
                                                                            name="social_id"
                                                                            value="<?= (int)$social['id'] ?>">

                                                                        <button type="submit"
                                                                            name="duplicate_footer_social"
                                                                            class="footer-crud-btn duplicate"
                                                                            title="Duplicate">
                                                                            <i class="fa-solid fa-copy"></i>
                                                                        </button>
                                                                    </form>

                                                                    <!-- DELETE -->
                                                                    <form method="POST"
                                                                        onsubmit="return confirm('Are you sure you want to delete this social link?');">

                                                                        <input type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= footerEsc($footerCsrf) ?>">

                                                                        <input type="hidden"
                                                                            name="social_id"
                                                                            value="<?= (int)$social['id'] ?>">

                                                                        <button type="submit"
                                                                            name="delete_footer_social"
                                                                            class="footer-crud-btn delete"
                                                                            title="Delete">
                                                                            <i class="fa-solid fa-trash"></i>
                                                                        </button>
                                                                    </form>

                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>

                                                <?php endif; ?>

                                            </tbody>
                                        </table>

                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                    <!-- END FOOTER SOCIAL LINKS -->

                    <!-- ==========================================
                         NEWSLETTER SUBSCRIBERS MANAGEMENT
                    ========================================== -->

                    <div class="row mt-4" id="footer-subscribers">
                        <div class="col-md-12">

                            <div class="card">
                                <div class="card-body">

                                    <h4 class="card-title">
                                        <i class="fa-solid fa-envelope-open-text"></i>
                                        NEWSLETTER SUBSCRIBERS
                                    </h4>

                                    <p class="text-muted">
                                        Manage newsletter subscriptions,
                                        review emails and update their status.
                                    </p>

                                    <div class="table-responsive">

                                        <table class="table table-bordered footer-social-table">

                                            <thead>
                                                <tr>
                                                    <th>ID</th>
                                                    <th>Email Address</th>
                                                    <th>Status</th>
                                                    <th>Subscribed At</th>
                                                    <th>Verified At</th>
                                                    <th>Unsubscribed At</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>

                                            <tbody>

                                                <?php if (empty($footerSubscribers)): ?>

                                                    <tr>
                                                        <td colspan="7" class="text-center">
                                                            No subscribers found.
                                                        </td>
                                                    </tr>

                                                <?php else: ?>

                                                    <?php foreach ($footerSubscribers as $subscriber): ?>

                                                        <?php
                                                        $subscriberStatus = (int)$subscriber['status'];

                                                        $statusLabels = [
                                                            0 => 'Pending',
                                                            1 => 'Accepted',
                                                            2 => 'Rejected',
                                                            3 => 'Unsubscribed'
                                                        ];

                                                        $statusLabel = $statusLabels[$subscriberStatus]
                                                            ?? 'Unknown';

                                                        $statusColor = [
                                                            0 => 'warning',
                                                            1 => 'success',
                                                            2 => 'danger',
                                                            3 => 'secondary'
                                                        ];

                                                        $badgeColor = $statusColor[$subscriberStatus]
                                                            ?? 'secondary';
                                                        ?>

                                                        <tr>

                                                            <td>
                                                                <?= (int)$subscriber['id'] ?>
                                                            </td>

                                                            <td>
                                                                <strong>
                                                                    <?= footerEsc($subscriber['email']) ?>
                                                                </strong>
                                                            </td>

                                                            <td>
                                                                <span class="badge badge-<?= footerEsc($badgeColor) ?>">
                                                                    <?= footerEsc($statusLabel) ?>
                                                                </span>
                                                            </td>

                                                            <td>
                                                                <?= footerEsc($subscriber['subscribed_at'] ?? '') ?>
                                                            </td>

                                                            <td>
                                                                <?= footerEsc(
                                                                    $subscriber['verified_at'] ?? 'Not verified'
                                                                ) ?>
                                                            </td>

                                                            <td>
                                                                <?= footerEsc(
                                                                    $subscriber['unsubscribed_at'] ?? '—'
                                                                ) ?>
                                                            </td>

                                                            <td>

                                                                <div class="d-flex flex-wrap"
                                                                    style="gap:6px; min-width:240px;">

                                                                    <!-- ACCEPT -->

                                                                    <?php if ($subscriberStatus !== 3): ?>

                                                                        <form method="POST" style="margin:0">

                                                                            <input
                                                                                type="hidden"
                                                                                name="csrf_token"
                                                                                value="<?= footerEsc($footerCsrf) ?>"
                                                                            >

                                                                            <input
                                                                                type="hidden"
                                                                                name="subscriber_id"
                                                                                value="<?= (int)$subscriber['id'] ?>"
                                                                            >

                                                                            <button
                                                                                type="submit"
                                                                                name="subscriber_action"
                                                                                value="accept"
                                                                                class="btn btn-sm btn-success"
                                                                                <?= $subscriberStatus === 1 ? 'disabled' : '' ?>
                                                                            >
                                                                                <i class="fa-solid fa-check"></i>
                                                                                Accept
                                                                            </button>

                                                                        </form>

                                                                        <!-- REJECT -->

                                                                        <form method="POST" style="margin:0">

                                                                            <input
                                                                                type="hidden"
                                                                                name="csrf_token"
                                                                                value="<?= footerEsc($footerCsrf) ?>"
                                                                            >

                                                                            <input
                                                                                type="hidden"
                                                                                name="subscriber_id"
                                                                                value="<?= (int)$subscriber['id'] ?>"
                                                                            >

                                                                            <button
                                                                                type="submit"
                                                                                name="subscriber_action"
                                                                                value="reject"
                                                                                class="btn btn-sm btn-warning"
                                                                                <?= $subscriberStatus === 2 ? 'disabled' : '' ?>
                                                                            >
                                                                                <i class="fa-solid fa-ban"></i>
                                                                                Reject
                                                                            </button>

                                                                        </form>

                                                                    <?php endif; ?>

                                                                    <!-- DELETE -->

                                                                    <form
                                                                        method="POST"
                                                                        style="margin:0"
                                                                        onsubmit="return confirm('Permanently delete this subscriber?');"
                                                                    >

                                                                        <input
                                                                            type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= footerEsc($footerCsrf) ?>"
                                                                        >

                                                                        <input
                                                                            type="hidden"
                                                                            name="subscriber_id"
                                                                            value="<?= (int)$subscriber['id'] ?>"
                                                                        >

                                                                        <button
                                                                            type="submit"
                                                                            name="subscriber_action"
                                                                            value="delete"
                                                                            class="btn btn-sm btn-danger"
                                                                        >
                                                                            <i class="fa-solid fa-trash"></i>
                                                                            Delete
                                                                        </button>

                                                                    </form>

                                                                </div>

                                                            </td>

                                                        </tr>

                                                    <?php endforeach; ?>

                                                <?php endif; ?>

                                            </tbody>
                                        </table>

                                    </div>

                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- END NEWSLETTER SUBSCRIBERS -->

                </div>
            </div>
        </div>
    </div>

    <script src="vendors/base/vendor.bundle.base.js"></script>
    <script src="vendors/chart.js/Chart.min.js"></script>
    <script src="js/jquery.cookie.js" type="text/javascript"></script>
    <script src="js/off-canvas.js"></script>
    <script src="js/hoverable-collapse.js"></script>
    <script src="js/template.js"></script>
    <script src="js/todolist.js"></script>
    <script src="js/dashboard.js"></script>
    <script src="js/bootstrap.bundle.min.js"></script>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener("click", function (e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute("href");
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains("show");

                    document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
                        if (menu !== targetMenu) {
                            menu.classList.remove("show");
                        }
                    });

                    document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
                        if (item !== link) {
                            item.setAttribute("aria-expanded", "false");
                        }
                    });

                    if (isOpen) {
                        targetMenu.classList.remove("show");
                        this.setAttribute("aria-expanded", "false");
                    } else {
                        targetMenu.classList.add("show");
                        this.setAttribute("aria-expanded", "true");
                    }
                });
            });
        });
    </script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const footerStatus = document.getElementById("footerStatus");
            const footerLabel = document.getElementById("footerStatusLabel");

            if (!footerStatus || !footerLabel) return;

            function updateFooterStatus() {
                footerLabel.textContent = footerStatus.checked
                    ? "Active"
                    : "Inactive";
            }

            updateFooterStatus();

            footerStatus.addEventListener("change", updateFooterStatus);
        });
    </script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const input = document.getElementById("socialStatus");
            const label = document.getElementById("socialStatusLabel");

            if (!input || !label) return;

            function updateSocialStatus() {
                label.textContent = input.checked ? "Active" : "Inactive";
            }

            updateSocialStatus();
            input.addEventListener("change", updateSocialStatus);
        });
    </script>

</body>

</html>

