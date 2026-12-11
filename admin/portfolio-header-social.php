<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

/* ==========================================
   HEADER SOCIAL MANAGEMENT - DATABASE
========================================== */

$headerSocialDb = null;

if (isset($pdo) && $pdo instanceof PDO) {
    $headerSocialDb = $pdo;
} elseif (isset($conn) && $conn instanceof mysqli) {
    $headerSocialDb = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $headerSocialDb = $mysqli;
}

if (!$headerSocialDb) {
    die('Database connection not found.');
}

if (!function_exists('headerSocialEsc')) {
    function headerSocialEsc($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

function headerSocialQuery($sql, $params = [])
{
    global $headerSocialDb;

    if ($headerSocialDb instanceof PDO) {
        $stmt = $headerSocialDb->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    $stmt = $headerSocialDb->prepare($sql);

    if (!$stmt) {
        throw new Exception($headerSocialDb->error);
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

/* ==========================================
   CSRF SECURITY
========================================== */

if (empty($_SESSION['header_social_csrf'])) {
    $_SESSION['header_social_csrf'] = bin2hex(random_bytes(32));
}

$headerSocialCsrf = $_SESSION['header_social_csrf'];

$headerSocialMessage = '';
$headerSocialError = '';

/* ==========================================
   SAVE SOCIAL PROFILE
========================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['save_header_social'])
) {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals(
                $headerSocialCsrf,
                $_POST['csrf_token']
            )
        ) {
            throw new Exception('Invalid security token.');
        }

        $socialId = (int)($_POST['social_id'] ?? 0);
        $socialUrl = trim((string)($_POST['link_url'] ?? ''));
        $socialStatus = isset($_POST['social_status']) ? 1 : 0;

        if ($socialId <= 0) {
            throw new Exception('Invalid social profile ID.');
        }

        if (strlen($socialUrl) > 500) {
            throw new Exception('Profile URL is too long.');
        }

        if ($socialUrl === '') {
            $socialUrl = '#';
        }

        if ($socialUrl !== '#') {
            if (
                !filter_var($socialUrl, FILTER_VALIDATE_URL) ||
                !in_array(
                    strtolower((string)parse_url(
                        $socialUrl,
                        PHP_URL_SCHEME
                    )),
                    ['http', 'https'],
                    true
                )
            ) {
                throw new Exception('Enter a valid HTTP(S) URL.');
            }
        }

        if ($socialStatus === 1 && $socialUrl === '#') {
            throw new Exception(
                'Please enter a profile URL before activating.'
            );
        }

        // Update existing record only
        $checkStmt = headerSocialQuery(
            "SELECT id FROM header_social_links WHERE id = ?",
            [$socialId]
        );

        if ($headerSocialDb instanceof PDO) {
            $exists = $checkStmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $checkResult = $checkStmt->get_result();
            $exists = $checkResult
                ? $checkResult->fetch_assoc()
                : null;
        }

        if (!$exists) {
            throw new Exception('Social profile not found.');
        }

        headerSocialQuery(
            "UPDATE header_social_links
             SET link_url = ?, status = ?
             WHERE id = ?",
            [$socialUrl, $socialStatus, $socialId]
        );

        header(
            'Location: portfolio-header-social.php?msg=saved'
        );
        exit();
    } catch (Throwable $e) {
        $headerSocialError = $e->getMessage();
    }
}

if (($_GET['msg'] ?? '') === 'saved') {
    $headerSocialMessage = 'Social profile updated successfully.';
}

/* ==========================================
   FETCH HEADER SOCIAL PROFILES
========================================== */

$headerSocialLinks = [];

$headerSocialIcons = [
    'LinkedIn' => 'fab fa-linkedin-in',
    'GitHub' => 'fab fa-github',
    'Facebook' => 'fab fa-facebook-f',
    'Instagram' => 'fab fa-instagram'
];

try {
    $socialStmt = headerSocialQuery(
        "SELECT *
         FROM header_social_links
         ORDER BY sort_order ASC, id ASC"
    );

    if ($headerSocialDb instanceof PDO) {
        $headerSocialLinks = $socialStmt->fetchAll(
            PDO::FETCH_ASSOC
        );
    } else {
        $result = $socialStmt->get_result();

        $headerSocialLinks = $result
            ? $result->fetch_all(MYSQLI_ASSOC)
            : [];
    }
} catch (Throwable $e) {
    error_log('Header Social Error: ' . $e->getMessage());
    $headerSocialError = 'Could not load social profiles.';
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
        /* =====================================
           HEADER SOCIAL STATUS SWITCH
        ===================================== */

        .header-social-status {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .header-social-switch {
            position: relative;
            display: inline-block;
            width: 56px;
            height: 30px;
            margin: 0;
            flex-shrink: 0;
        }

        .header-social-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .header-social-switch-slider {
            position: absolute;
            inset: 0;
            background: #cccccc;
            border-radius: 30px;
            cursor: pointer;
            transition: background .25s ease;
        }

        .header-social-switch-slider::before {
            content: "";
            position: absolute;
            width: 24px;
            height: 24px;
            left: 3px;
            bottom: 3px;
            background: #ffffff;
            border-radius: 50%;
            transition: transform .25s ease;
        }

        .header-social-switch input:checked + .header-social-switch-slider {
            background: #20c997;
        }

        .header-social-switch input:checked + .header-social-switch-slider::before {
            transform: translateX(26px);
        }

        .header-social-switch input:focus-visible + .header-social-switch-slider {
            outline: 2px solid #333;
            outline-offset: 3px;
        }

        .header-social-status-label {
            font-size: 14px;
            font-weight: 600;
            color: #111;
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

                    <!-- ==========================================
                         HEADER SOCIAL MANAGEMENT
                    ========================================== -->

                    <div class="row">
                        <div class="col-md-12">

                            <h3 class="font-weight-bold mb-2">
                                Header Social Management
                            </h3>

                            <p class="text-muted mb-4">
                                Manage the social profile links displayed
                                in your website header.
                            </p>

                        </div>
                    </div>

                    <!-- SUCCESS MESSAGE -->

                    <?php if ($headerSocialMessage): ?>
                        <div class="alert alert-success">
                            <?= headerSocialEsc($headerSocialMessage) ?>
                        </div>
                    <?php endif; ?>

                    <!-- ERROR MESSAGE -->

                    <?php if ($headerSocialError): ?>
                        <div class="alert alert-danger">
                            <?= headerSocialEsc($headerSocialError) ?>
                        </div>
                    <?php endif; ?>

                    <!-- SOCIAL PROFILE MANAGEMENT -->

                    <div class="row">
                        <div class="col-md-12">

                            <div class="card">
                                <div class="card-body">

                                    <h4 class="card-title">
                                        <i class="fa-solid fa-share-nodes"></i>
                                        HEADER SOCIAL LINKS
                                    </h4>

                                    <p class="text-muted">
                                        Update your LinkedIn, GitHub,
                                        Facebook and Instagram links.
                                    </p>

                                    <div class="table-responsive">

                                        <table class="table table-bordered">

                                            <thead>
                                                <tr>
                                                    <th>Icon</th>
                                                    <th>Platform</th>
                                                    <th>Profile URL</th>
                                                    <th>Status</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>

                                            <tbody>

                                                <?php if (empty($headerSocialLinks)): ?>

                                                    <tr>
                                                        <td colspan="5" class="text-center">
                                                            No social profiles found.
                                                        </td>
                                                    </tr>

                                                <?php else: ?>

                                                    <?php foreach ($headerSocialLinks as $social): ?>

                                                        <?php
                                                        $platform = (string)$social['platform_name'];
                                                        $icon = $headerSocialIcons[$platform] ?? '';
                                                        $formId = 'header-social-' . (int)$social['id'];
                                                        ?>

                                                        <tr>

                                                            <!-- ICON -->

                                                            <td style="vertical-align:middle;">

                                                                <i class="<?= headerSocialEsc($icon) ?>"
                                                                    style="font-size:24px; color:#2585ff;">
                                                                </i>

                                                            </td>

                                                            <!-- PLATFORM -->

                                                            <td style="vertical-align:middle;">

                                                                <strong>
                                                                    <?= headerSocialEsc($platform) ?>
                                                                </strong>

                                                            </td>

                                                            <!-- PROFILE URL -->

                                                            <td style="min-width:250px; vertical-align:middle;">

                                                                <input
                                                                    type="url"
                                                                    name="link_url"
                                                                    form="<?= headerSocialEsc($formId) ?>"
                                                                    class="form-control"
                                                                    maxlength="500"
                                                                    placeholder="https://example.com/profile"
                                                                    value="<?= headerSocialEsc(
                                                                        ($social['link_url'] ?? '#') === '#'
                                                                        ? ''
                                                                        : $social['link_url']
                                                                    ) ?>"
                                                                >

                                                            </td>

                                                            <!-- STATUS -->
                                                            <td style="vertical-align:middle;">
                                                                <div class="header-social-status">
                                                                    <label class="header-social-switch">
                                                                        <input
                                                                            type="checkbox"
                                                                            name="social_status"
                                                                            value="1"
                                                                            form="<?= headerSocialEsc($formId) ?>"
                                                                            class="header-social-status-input"
                                                                            <?= (int)$social['status'] === 1 ? 'checked' : '' ?>
                                                                        >
                                                                        <span class="header-social-switch-slider"></span>
                                                                    </label>
                                                                    <span class="header-social-status-label">
                                                                        <?= (int)$social['status'] === 1 ? 'Active' : 'Inactive' ?>
                                                                    </span>
                                                                </div>
                                                            </td>

                                                            <!-- SAVE ACTION -->

                                                            <td style="vertical-align:middle;">

                                                                <form method="POST"
                                                                    id="<?= headerSocialEsc($formId) ?>">

                                                                    <input
                                                                        type="hidden"
                                                                        name="csrf_token"
                                                                        value="<?= headerSocialEsc($headerSocialCsrf) ?>"
                                                                    >

                                                                    <input
                                                                        type="hidden"
                                                                        name="social_id"
                                                                        value="<?= (int)$social['id'] ?>"
                                                                    >

                                                                    <button
                                                                        type="submit"
                                                                        name="save_header_social"
                                                                        class="btn btn-primary"
                                                                    >

                                                                        <i class="fa-solid fa-floppy-disk"></i>
                                                                        Save

                                                                    </button>

                                                                </form>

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

                    <!-- END HEADER SOCIAL MANAGEMENT -->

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
                    const statusInputs = document.querySelectorAll(
                        ".header-social-status-input"
                    );

                    statusInputs.forEach(function (input) {
                        const container = input.closest(".header-social-status");
                        const label = container.querySelector(
                            ".header-social-status-label"
                        );

                        function updateStatusLabel() {
                            label.textContent = input.checked
                                ? "Active"
                                : "Inactive";
                        }

                        updateStatusLabel();

                        input.addEventListener("change", updateStatusLabel);
                    });
                });
            </script>

</body>

</html>

