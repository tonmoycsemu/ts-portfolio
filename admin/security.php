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
?>

<?php
try { tf_ensure_schema($conn); } catch (Throwable $e) { }
$me = tf_fetch_admin($conn, (int) $_SESSION['admin_id']);
if (!$me) { header("Location: logout.php"); exit(); }

$ok2fa   = ((int) $me['twofa_enabled'] === 1 && !empty($me['twofa_secret']));
$msg     = "";
$err     = "";
$newCodes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $code   = isset($_POST['code']) ? $_POST['code'] : '';

    if (!tf_csrf_ok()) {
        $err = "This page expired. Please try again.";
    } elseif (!$ok2fa) {
        $err = "2-step verification is not turned on for this account.";
    } elseif ($action === 'regen') {
        list($ok, $m) = tf_check_code($conn, $me, $code, false);
        if ($ok) {
            $newCodes = tf_backup_generate(8);
            $me['twofa_backup_codes'] = tf_backup_hashes($newCodes);
            tf_update_admin($conn, $me['id'], ['twofa_backup_codes' => $me['twofa_backup_codes']]);
            $msg = "New backup codes created. The old ones no longer work.";
        } else {
            $err = $m;
        }
    } elseif ($action === 'reset') {
        $pw = isset($_POST['password']) ? (string) $_POST['password'] : '';
        if (!password_verify($pw, $me['password'])) {
            tf_note_failure($conn, $me);
            $err = "Your password is not correct.";
        } else {
            list($ok, $m) = tf_check_code($conn, $me, $code, false);
            if ($ok) {
                tf_update_admin($conn, $me['id'], [
                    'twofa_secret' => null, 'twofa_enabled' => 0, 'twofa_backup_codes' => null,
                    'twofa_last_step' => 0, 'twofa_fail_count' => 0, 'twofa_locked_until' => 0,
                ]);
                session_unset();
                session_destroy();
                header("Location: login.php");
                exit();
            }
            $err = $m;
        }
    }
}
$csrf = tf_csrf();
$backupLeft = tf_backup_count($me['twofa_backup_codes']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Tonmoy | Security</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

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

                    <!-- Security -->
                    <li class="nav-item active">
                        <a class="nav-link" href="security.php">
                            <i class="fa-solid fa-shield-halved menu-icon"></i>
                            <span class="menu-title">Security</span>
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
                    <h3>Security</h3>
                    <p class="text-muted">Protect your admin panel with a second lock.</p>

                    <style>
                        .sec-status {
                            display: flex;
                            align-items: center;
                            gap: 16px;
                            flex-wrap: wrap;
                        }
                        .sec-ic {
                            width: 54px;
                            height: 54px;
                            border-radius: 16px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 22px;
                            background: rgba(245,194,66,.14);
                            color: #f5c242;
                            box-shadow: 0 0 18px -4px rgba(245,194,66,.5);
                        }
                        .sec-ic.on {
                            background: rgba(34,197,94,.16);
                            color: #4ade80;
                            box-shadow: 0 0 18px -4px rgba(74,222,128,.45);
                        }
                        .sec-codes {
                            display: grid;
                            grid-template-columns: repeat(auto-fill,minmax(150px,1fr));
                            gap: 10px;
                            margin: 16px 0;
                        }
                        .sec-codes span {
                            padding: 10px;
                            text-align: center;
                            font: 600 15px monospace;
                            letter-spacing: .05em;
                            background: #14110a;
                            color: #ffe08a;
                            border: 1px solid rgba(212,160,23,.3);
                            border-radius: 12px;
                        }
                        .sec-grid {
                            display: grid;
                            grid-template-columns: repeat(2,minmax(0,1fr));
                            gap: 24px;
                        }
                        @media (max-width:991px) {
                            .sec-grid {
                                grid-template-columns: 1fr;
                            }
                        }
                        .content-wrapper code {
                            color: #ffd86b;
                            background: rgba(245,194,66,.1);
                            padding: 1px 6px;
                            border-radius: 6px;
                        }
                        .sec-code-input {
                            max-width: 260px;
                            text-align: center;
                            letter-spacing: .3em;
                            font-size: 20px;
                            font-weight: 600;
                        }
                    </style>

                    <?php if ($msg !== "") { ?><div class="alert alert-success"><?= tf_h($msg) ?></div><?php } ?>
                    <?php if ($err !== "") { ?><div class="alert alert-danger"><?= tf_h($err) ?></div><?php } ?>

                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="sec-status">
                                <span class="sec-ic <?= $ok2fa ? 'on' : '' ?>"><i class="fa-solid <?= $ok2fa ? 'fa-shield-halved' : 'fa-shield' ?>"></i></span>
                                <div>
                                    <h4 class="card-title mb-1" style="margin-bottom:4px!important">2-step verification is <?= $ok2fa ? 'ON' : 'OFF' ?></h4>
                                    <?php if ($ok2fa) { ?>
                                        <span class="text-muted">Signed in as <?= tf_h($me['email']) ?> &middot; <?= (int) $backupLeft ?> backup code<?= $backupLeft === 1 ? '' : 's' ?> left</span>
                                    <?php } else { ?>
                                        <span class="text-muted">Set <code>TWOFA_REQUIRED</code> to <code>true</code> in <code>config.php</code>, then log in again to scan the QR code.</span>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($newCodes) { ?>
                        <div class="card mb-4">
                            <div class="card-body">
                                <h4 class="card-title">Your new backup codes</h4>
                                <p class="text-muted mb-0">Each code works once, in place of the app code. They are shown only now. Store them somewhere safe.</p>
                                <div class="sec-codes"><?php foreach ($newCodes as $c) { ?><span><?= tf_h($c) ?></span><?php } ?></div>
                            </div>
                        </div>
                    <?php } ?>

                    <?php if ($ok2fa) { ?>
                        <div class="sec-grid">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title"><i class="fa-solid fa-key"></i> New backup codes</h4>
                                    <p class="text-muted">Lost or used your codes? Make a fresh set. The old set stops working. Enter the current 6-digit code from your app to confirm.</p>
                                    <form method="POST" action="" autocomplete="off">
                                        <input type="hidden" name="csrf" value="<?= tf_h($csrf) ?>">
                                        <input type="hidden" name="action" value="regen">
                                        <div class="form-group">
                                            <label for="secRegenCode">Code from your app</label>
                                            <input id="secRegenCode" type="text" name="code" class="form-control sec-code-input" inputmode="numeric" maxlength="7" autocomplete="one-time-code" placeholder="123456" required>
                                        </div>
                                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-rotate"></i> Create new codes</button>
                                    </form>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title"><i class="fa-solid fa-mobile-screen-button"></i> Change phone</h4>
                                    <p class="text-muted">Got a new phone? This turns 2-step verification off for your account and logs you out. At your next login you scan a new QR code.</p>
                                    <form method="POST" action="" autocomplete="off" onsubmit="return confirm('Remove the current authenticator and log out?');">
                                        <input type="hidden" name="csrf" value="<?= tf_h($csrf) ?>">
                                        <input type="hidden" name="action" value="reset">
                                        <div class="form-group">
                                            <label for="secResetPw">Your password</label>
                                            <input id="secResetPw" type="password" name="password" class="form-control" autocomplete="current-password" required>
                                        </div>
                                        <div class="form-group">
                                            <label for="secResetCode">Code from your app</label>
                                            <input id="secResetCode" type="text" name="code" class="form-control sec-code-input" inputmode="numeric" maxlength="7" autocomplete="one-time-code" placeholder="123456" required>
                                        </div>
                                        <button type="submit" class="btn btn-danger"><i class="fa-solid fa-right-from-bracket"></i> Reset and log out</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>

    <script src="vendors/base/vendor.bundle.base.js"></script>
    <script src="js/jquery.cookie.js" type="text/javascript"></script>
    <script src="js/off-canvas.js"></script>
    <script src="js/hoverable-collapse.js"></script>
    <script src="js/template.js"></script>
    <script src="js/bootstrap.bundle.min.js"></script>
</body>
</html>
