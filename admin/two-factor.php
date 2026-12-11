<?php
include("config.php");

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

if (isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$pendingId = tf_pending_id();
if ($pendingId === null) {
    header("Location: login.php");
    exit();
}

try { tf_ensure_schema($conn); } catch (Throwable $e) { /* columns may already exist */ }

$admin = tf_fetch_admin($conn, $pendingId);
if (!$admin) {
    unset($_SESSION['tf_pending']);
    header("Location: login.php");
    exit();
}

$enabled = ((int) $admin['twofa_enabled'] === 1 && !empty($admin['twofa_secret']));
$error   = "";
$view    = $enabled ? 'verify' : 'setup';

if (!empty($_SESSION['tf_new_codes'])) {
    $view = 'codes';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if (!tf_csrf_ok()) {
        $error = "This page expired. Please try again.";
    } elseif ($action === 'cancel') {
        unset($_SESSION['tf_pending'], $_SESSION['tf_setup_secret'], $_SESSION['tf_new_codes']);
        header("Location: login.php");
        exit();
    } elseif ($action === 'verify' && $enabled) {
        list($ok, $msg) = tf_check_code($conn, $admin, isset($_POST['code']) ? $_POST['code'] : '', true);
        if ($ok) {
            tf_complete_login($admin);
            header("Location: index.php");
            exit();
        }
        $error = $msg;
    } elseif ($action === 'setup_confirm' && !$enabled) {
        $secret = isset($_SESSION['tf_setup_secret']) ? $_SESSION['tf_setup_secret'] : '';
        $wait   = tf_locked_seconds($admin);
        $step   = null;
        if ($wait > 0) {
            $error = "Too many wrong codes. Try again in " . ceil($wait / 60) . " minute(s).";
        } elseif ($secret !== '' && tf_totp_verify($secret, isset($_POST['code']) ? $_POST['code'] : '', 0, $step)) {
            $codes = tf_backup_generate(8);
            tf_update_admin($conn, $admin['id'], [
                'twofa_secret'       => $secret,
                'twofa_enabled'      => 1,
                'twofa_last_step'    => $step,
                'twofa_backup_codes' => tf_backup_hashes($codes),
                'twofa_fail_count'   => 0,
                'twofa_locked_until' => 0,
            ]);
            $_SESSION['tf_new_codes'] = $codes;
            unset($_SESSION['tf_setup_secret']);
            $view = 'codes';
        } else {
            tf_note_failure($conn, $admin);
            $error = "That code is not correct. Make sure your phone's clock is automatic, then try the newest code.";
        }
    } elseif ($action === 'finish' && !empty($_SESSION['tf_new_codes'])) {
        $fresh = tf_fetch_admin($conn, $admin['id']);
        tf_complete_login($fresh);
        header("Location: index.php");
        exit();
    }
}

/* data for the setup screen */
$qrSvg = "";
$manualKey = "";
if ($view === 'setup') {
    if (empty($_SESSION['tf_setup_secret'])) {
        $_SESSION['tf_setup_secret'] = tf_random_secret();
    }
    $secret    = $_SESSION['tf_setup_secret'];
    $manualKey = trim(chunk_split($secret, 4, ' '));
    try {
        $qrSvg = tf_qr_svg(tf_otpauth_uri($admin['email'], $secret));
    } catch (Throwable $e) {
        $qrSvg = "";   /* very long e-mail: the manual key below still works */
    }
}
$csrf = tf_csrf();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Tonmoy | 2-Step Verification</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700&family=Manrope:wght@400;500;600;700&display=swap">

    <style>
        /* ===== Black + gold theme (same look as the admin panel) ===== */
        html, body, .container-scroller, .page-body-wrapper {
            background: #050505;
        }
        body, .auth-form-light, .form-control, .btn {
            font-family: "Manrope",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;
        }
        .content-wrapper {
            min-height: 100vh;
            position: relative;
            overflow: hidden;
            background: radial-gradient(900px 520px at 85% 8%,rgba(245,194,66,.16),transparent 60%),
                radial-gradient(700px 500px at 8% 100%,rgba(184,134,11,.14),transparent 60%),
                linear-gradient(rgba(0,0,0,.6),rgba(0,0,0,.8)),
                url("images/logout_bg.jpg") !important;
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }
        .content-wrapper > .row {
            position: relative;
            z-index: 2;
        }

        /* glowing gold mesh in two corners */
        .content-wrapper::before, .content-wrapper::after {
            content: "";
            position: absolute;
            width: 46%;
            height: 46%;
            pointer-events: none;
            z-index: 1;
            background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 520 160'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='1' y2='0'%3E%3Cstop offset='0' stop-color='%23d4a017'/%3E%3Cstop offset='.45' stop-color='%23f5c242'/%3E%3Cstop offset='.75' stop-color='%23ffe08a'/%3E%3Cstop offset='1' stop-color='%23f5c242'/%3E%3C/linearGradient%3E%3ClinearGradient id='f' x1='0' y1='0' x2='1' y2='0'%3E%3Cstop offset='0' stop-color='%23fff' stop-opacity='0'/%3E%3Cstop offset='.35' stop-color='%23fff'/%3E%3C/linearGradient%3E%3Cmask id='m'%3E%3Crect width='100%25' height='100%25' fill='url(%23f)'/%3E%3C/mask%3E%3C/defs%3E%3Cg mask='url(%23m)'%3E%3Cpath d='M272 62L273 100M431 22L400 38M266 35L263 35M212 51L128 58M456 70L410 118M504 37L514 -2M308 33L344 59M272 62L263 35M300 38L300 77M485 63L504 37M29 194L8 214M382 52L377 38M24 143L33 128M278 57L272 62M435 28L438 1M435 73L432 46M212 51L242 62M436 73L456 70M207 83L235 95M475 47L471 32M435 73L410 118M470 56L464 64M235 95L274 154M154 109L127 124M235 95L216 72M485 63L456 70M514 -2L506 -14M431 22L432 46M236 43L242 62M175 98L171 117M127 128L171 117M300 77L344 59M33 128L46 103M212 51L236 43M540 1L504 37M436 73L432 46M382 52L364 75M35 101L10 131M154 109L123 74M367 10L400 38M80 112L130 158M456 -13L506 -14M242 62L216 72M154 109L175 98M221 102L199 101M456 -13L438 1M435 28L431 22M365 95L344 59M435 73L382 52M475 47L482 54M432 46L456 70M471 32L438 1M127 128L130 158M207 83L212 51M456 70L412 142M261 24L263 35M80 112L46 103M540 1L485 63M221 102L274 154M147 70L173 92M235 95L242 62M154 109L171 117M212 51L261 24M274 154L273 100M352 56L367 10M278 57L300 38M484 17L504 37M300 38L261 24M364 75L385 111M540 1L514 -2M10 131L1 201M382 52L385 111M456 70L464 64M475 47L470 56M278 57L300 77M154 109L147 70M273 100L300 77M526 -14L514 -2M236 43L261 24M266 35L272 62M33 128L10 131M26 167L10 131M26 167L80 112M33 128L80 112M212 51L147 70M485 63L482 54M123 74L110 53M432 46L400 38M526 -14L506 -14M29 194L1 201M367 10L438 1M147 70L128 58M236 43L263 35M436 73L410 118M110 53L46 103M26 167L1 201M484 17L514 -2M300 38L344 59M456 -13L484 17M382 52L400 38M367 10L377 38M173 92L199 101M431 22L438 1M485 63L470 56M367 10L308 33M484 17L471 32M365 95L364 75M278 57L266 35M471 32L435 28M410 118L412 142M352 56L382 52M207 83L173 92M470 56L471 32M352 56L377 38M127 128L80 112M171 117L130 158M207 83L199 101M207 83L221 102M29 194L26 167M367 10L431 22M123 74L80 112M123 74L128 58M266 35L300 38M352 56L344 59M242 62L263 35M207 83L216 72M154 109L127 128M147 70L123 74M80 112L127 124M272 62L300 77M175 98L173 92M221 102L171 117M175 98L199 101M470 56L482 54M26 167L33 128M110 53L80 112M1 201L8 214M110 53L128 58M410 118L385 111M365 95L385 111M435 28L432 46M274 154L300 77M171 117L199 101M300 38L308 33M471 32L504 37M221 102L235 95M127 128L127 124M272 62L242 62M24 143L10 131M123 74L127 124M470 56L432 46M435 73L385 111M365 95L300 77M235 95L273 100M154 109L173 92M485 63L464 64M484 17L506 -14M364 75L344 59M484 17L438 1M212 51L173 92M435 73L436 73M352 56L308 33M261 24L308 33M540 1L526 -14M242 62L273 100M33 128L35 101M475 47L504 37M471 32L432 46M266 35L261 24M352 56L364 75M432 46L464 64M435 73L400 38M212 51L216 72M377 38L400 38M504 37L482 54M35 101L46 103M385 111L412 142M24 143L26 167' stroke='url(%23g)' stroke-opacity='.55' fill='none'/%3E%3Ccircle cx='435' cy='73' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='436' cy='73' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='278' cy='57' r='2.0' fill='%23ffe08a'/%3E%3Ccircle cx='154' cy='109' r='3.5' fill='%23ffd86b'/%3E%3Ccircle cx='207' cy='83' r='2.0' fill='%23f5c242'/%3E%3Ccircle cx='221' cy='102' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='24' cy='143' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='352' cy='56' r='3.5' fill='%23ffd86b'/%3E%3Ccircle cx='127' cy='128' r='2.0' fill='%23ffd86b'/%3E%3Ccircle cx='235' cy='95' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='485' cy='63' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='212' cy='51' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='266' cy='35' r='2.0' fill='%23ffe08a'/%3E%3Ccircle cx='365' cy='95' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='33' cy='128' r='2.0' fill='%23f5c242'/%3E%3Ccircle cx='300' cy='38' r='3.5' fill='%23ffe08a'/%3E%3Ccircle cx='147' cy='70' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='475' cy='47' r='2.0' fill='%23f5c242'/%3E%3Ccircle cx='35' cy='101' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='367' cy='10' r='3.5' fill='%23ffd86b'/%3E%3Ccircle cx='470' cy='56' r='2.0' fill='%23f5c242'/%3E%3Ccircle cx='123' cy='74' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='484' cy='17' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='471' cy='32' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='10' cy='131' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='382' cy='52' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='272' cy='62' r='3.5' fill='%23ffe08a'/%3E%3Ccircle cx='236' cy='43' r='2.0' fill='%23f5c242'/%3E%3Ccircle cx='110' cy='53' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='175' cy='98' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='435' cy='28' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='171' cy='117' r='2.0' fill='%23ffd86b'/%3E%3Ccircle cx='80' cy='112' r='2.0' fill='%23f5c242'/%3E%3Ccircle cx='377' cy='38' r='2.0' fill='%23ffd86b'/%3E%3Ccircle cx='242' cy='62' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='431' cy='22' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='127' cy='124' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='173' cy='92' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='432' cy='46' r='2.0' fill='%23ffd86b'/%3E%3Ccircle cx='274' cy='154' r='3.5' fill='%23ffe08a'/%3E%3Ccircle cx='273' cy='100' r='3.5' fill='%23ffe08a'/%3E%3Ccircle cx='128' cy='58' r='2.0' fill='%23ffd86b'/%3E%3Ccircle cx='504' cy='37' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='46' cy='103' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='456' cy='70' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='199' cy='101' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='216' cy='72' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='300' cy='77' r='2.5' fill='%23ffe08a'/%3E%3Ccircle cx='130' cy='158' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='400' cy='38' r='3.5' fill='%23ffd86b'/%3E%3Ccircle cx='364' cy='75' r='3.5' fill='%23ffd86b'/%3E%3Ccircle cx='482' cy='54' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='464' cy='64' r='3.5' fill='%23f5c242'/%3E%3Ccircle cx='410' cy='118' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='385' cy='111' r='2.5' fill='%23ffd86b'/%3E%3Ccircle cx='438' cy='1' r='2.5' fill='%23f5c242'/%3E%3Ccircle cx='261' cy='24' r='2.5' fill='%23ffe08a'/%3E%3Ccircle cx='308' cy='33' r='2.5' fill='%23ffe08a'/%3E%3Ccircle cx='263' cy='35' r='3.5' fill='%23ffe08a'/%3E%3Ccircle cx='412' cy='142' r='2.0' fill='%23ffd86b'/%3E%3Ccircle cx='344' cy='59' r='2.5' fill='%23ffe08a'/%3E%3C/g%3E%3C/svg%3E") no-repeat center/contain;
            filter: drop-shadow(0 0 2px rgba(255,208,90,.8)) drop-shadow(0 0 8px rgba(245,194,66,.35)) brightness(1.15);
            animation: authBreath 4.5s ease-in-out infinite;
        }
        .content-wrapper::before {
            top: 0;
            right: 0;
            background-position: right top;
        }
        .content-wrapper::after {
            bottom: 0;
            left: 0;
            transform: scale(-1,-1);
            animation-delay: -2.2s;
        }
        @keyframes authBreath {
            0%, 100% {
                opacity: .25;
            }
            50% {
                opacity: .7;
            }
        }

        /* card */
        .auth-form-light {
            position: relative;
            overflow: hidden;
            color: #a39a82;
            background: linear-gradient(180deg,#110e07,#0a0a0a) !important;
            border: 1px solid rgba(212,160,23,.45);
            border-radius: 22px;
            box-shadow: 0 30px 70px -28px rgba(245,194,66,.5),inset 0 0 50px rgba(245,194,66,.05) !important;
        }
        .auth-form-light::before {
            content: "";
            position: absolute;
            top: 0;
            left: 8%;
            right: 8%;
            height: 1px;
            background: linear-gradient(90deg,transparent,#f5c242,transparent);
        }
        .auth-form-light::after {
            content: "";
            position: absolute;
            top: 0;
            left: -60%;
            width: 35%;
            height: 100%;
            pointer-events: none;
            background: linear-gradient(100deg,transparent,rgba(255,225,140,.10),transparent);
            transform: skewX(-20deg);
            animation: authSweep 7s ease-in-out infinite;
        }
        @keyframes authSweep {
            0% {
                left: -60%;
            }
            60%, 100% {
                left: 140%;
            }
        }
        .auth-form-light > * {
            position: relative;
            z-index: 1;
        }
        .brand-logo img {
            filter: drop-shadow(0 0 8px rgba(245,194,66,.4));
        }

        /* text */
        .auth-form-light h4 {
            color: #f4ecd4;
            font-family: "Sora","Manrope",sans-serif;
            font-weight: 700;
            text-shadow: 0 0 18px rgba(245,194,66,.3);
        }
        .auth-form-light h4 i {
            color: #f5c242;
        }
        .auth-form-light h6 {
            color: #a39a82;
            line-height: 1.6;
        }
        .auth-form-light h6 b, .auth-form-light b {
            color: #ffe08a;
        }
        .auth-form-light a, .auth-form-light .text-primary {
            color: #f5c242 !important;
            text-decoration: none;
        }
        .auth-form-light a:hover {
            color: #ffe08a !important;
            text-decoration: underline;
        }

        /* inputs */
        .auth-form-light .form-control {
            background: #14110a !important;
            border: 1px solid rgba(212,160,23,.35) !important;
            color: #f4ecd4 !important;
            border-radius: 12px;
            outline: 0 !important;
        }
        .auth-form-light .form-control::placeholder {
            color: #6f674f;
        }
        .auth-form-light .form-control:focus {
            border-color: #f5c242 !important;
            box-shadow: 0 0 0 4px rgba(245,194,66,.18) !important;
        }
        .auth-form-light input:-webkit-autofill, .auth-form-light input:-webkit-autofill:focus {
            -webkit-box-shadow: 0 0 0 1000px #14110a inset !important;
            -webkit-text-fill-color: #f4ecd4 !important;
            caret-color: #f4ecd4;
        }

        /* buttons */
        .auth-form-light .btn-primary, .auth-form-light .auth-form-btn {
            position: relative;
            overflow: hidden;
            border: 0 !important;
            border-radius: 12px;
            background: linear-gradient(135deg,#b8860b,#f5c242 50%,#ffe08a) !important;
            color: #1a1405 !important;
            font-weight: 700;
            letter-spacing: .5px;
            box-shadow: 0 10px 24px -10px rgba(245,194,66,.65);
            transition: transform .2s ease,box-shadow .2s ease,filter .2s ease;
        }
        .auth-form-light .btn-primary:hover {
            transform: translateY(-2px);
            filter: brightness(1.06);
            box-shadow: 0 14px 30px -10px rgba(245,194,66,.85);
        }
        .auth-form-light .btn-primary:active {
            transform: translateY(0) scale(.98);
        }
        .auth-form-light .btn-primary::after {
            content: "";
            position: absolute;
            top: 0;
            left: -75%;
            width: 50%;
            height: 100%;
            pointer-events: none;
            background: linear-gradient(120deg,transparent,rgba(255,255,255,.5),transparent);
            transform: skewX(-20deg);
            transition: left .6s ease;
        }
        .auth-form-light .btn-primary:hover::after {
            left: 130%;
        }
        .auth-form-light .btn-outline-primary {
            background: transparent !important;
            border: 1px solid rgba(245,194,66,.55) !important;
            color: #f5c242 !important;
            border-radius: 12px;
        }
        .auth-form-light .btn-outline-primary:hover {
            background: #f5c242 !important;
            color: #1a1405 !important;
        }

        /* alerts */
        .auth-form-light .alert {
            border: 0;
            border-left: 4px solid #f5c242;
            border-radius: 12px;
        }
        .auth-form-light .alert-info {
            background: rgba(245,194,66,.10);
            color: #ffe08a;
        }
        .auth-form-light .alert-warning {
            background: rgba(245,194,66,.12);
            color: #ffd86b;
        }
        .auth-form-light .alert-success {
            background: rgba(34,197,94,.12);
            color: #86efac;
            border-left-color: #22c55e;
        }
        .auth-form-light .alert-danger {
            background: rgba(244,63,94,.12);
            color: #fda4af;
            border-left-color: #f43f5e;
        }

        @media (prefers-reduced-motion:reduce) {
            .content-wrapper::before, .content-wrapper::after, .auth-form-light::after {
                animation: none;
            }
        }
        .tf-qr {
            width: 210px;
            height: 210px;
            margin: 18px auto 8px;
            padding: 8px;
            background: #fff;
            border: 2px solid #f5c242;
            border-radius: 12px;
            box-shadow: 0 0 24px -4px rgba(245,194,66,.6);
        }
        .tf-qr svg {
            display: block;
            width: 100%;
            height: 100%;
        }
        .tf-key {
            display: block;
            margin: 6px auto 0;
            padding: 8px 12px;
            max-width: 100%;
            text-align: center;
            font: 600 15px/1.4 monospace;
            letter-spacing: .08em;
            background: #14110a;
            color: #ffe08a;
            border: 1px solid rgba(212,160,23,.35);
            border-radius: 8px;
            word-break: break-all;
            user-select: all;
        }
        .tf-hint {
            font-size: 13px;
            color: #a39a82;
        }
        .tf-code {
            text-align: center;
            font-size: 26px!important;
            letter-spacing: .35em;
            font-weight: 600;
        }
        .tf-code::placeholder {
            letter-spacing: normal;
            font-size: 15px;
            font-weight: 400;
        }
        .tf-steps {
            padding-left: 18px;
            margin: 14px 0 0;
            font-size: 14px;
            color: #a39a82;
        }
        .tf-steps li {
            margin-bottom: 4px;
        }
        .tf-codes {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin: 16px 0;
        }
        .tf-codes span {
            padding: 9px 6px;
            text-align: center;
            font: 600 15px monospace;
            letter-spacing: .05em;
            background: #14110a;
            color: #ffe08a;
            border: 1px solid rgba(212,160,23,.3);
            border-radius: 8px;
        }
        .tf-link {
            background: none;
            border: 0;
            padding: 0;
            color: #f5c242;
            cursor: pointer;
            font-size: 14px;
        }
        .tf-link:hover {
            color: #ffe08a;
        }
    </style>
</head>

<body>
    <div class="container-scroller">
        <div class="container-fluid page-body-wrapper full-page-wrapper">
            <div class="content-wrapper d-flex align-items-center auth px-0">
                <div class="row w-100 mx-0">
                    <div class="col-lg-4 mx-auto">
                        <div class="auth-form-light text-left py-5 px-4 px-sm-5">
                            <div class="brand-logo">
                                <img src="images/logo.png" alt="logo">
                            </div>

                            <?php if ($view === 'verify') { ?>
                                <h4><i class="fa-solid fa-shield-halved me-2"></i>2-step verification</h4>
                                <h6 class="font-weight-light">Open your authenticator app and enter the 6-digit code for <b><?= tf_h(TWOFA_ISSUER) ?></b>.</h6>

                            <?php } elseif ($view === 'setup') { ?>
                                <h4><i class="fa-solid fa-mobile-screen-button me-2"></i>Set up 2-step verification</h4>
                                <h6 class="font-weight-light">One-time setup. It adds a second lock to your admin panel.</h6>
                                <ol class="tf-steps">
                                    <li>Install <b>Google Authenticator</b>, <b>Microsoft Authenticator</b> or Authy on your phone.</li>
                                    <li>Choose <b>Add account</b> and scan this QR code.</li>
                                    <li>Type the 6-digit code it shows below.</li>
                                </ol>
                                <?php if ($qrSvg !== "") { ?>
                                    <div class="tf-qr"><?= $qrSvg ?></div>
                                <?php } ?>
                                <div class="text-center tf-hint">Can't scan? Enter this key manually (time-based):</div>
                                <code class="tf-key"><?= tf_h($manualKey) ?></code>

                            <?php } else { ?>
                                <h4><i class="fa-solid fa-key me-2"></i>Save your backup codes</h4>
                                <h6 class="font-weight-light">2-step verification is on. If you lose your phone, each code below works <b>once</b> instead of the app code. They are shown only now. Store them somewhere safe.</h6>
                            <?php } ?>

                            <?php if (!empty($error)) { ?>
                                <div class="alert alert-danger mt-3"><?= tf_h($error) ?></div>
                            <?php } ?>

                            <?php if ($view === 'codes') { ?>
                                <div class="tf-codes" id="tfCodes">
                                    <?php foreach ($_SESSION['tf_new_codes'] as $c) { ?><span><?= tf_h($c) ?></span><?php } ?>
                                </div>
                                <button type="button" class="btn btn-block btn-outline-primary mb-2" id="tfCopy"><i class="fa-solid fa-copy me-1"></i> Copy codes</button>
                                <form method="POST" action="">
                                    <input type="hidden" name="csrf" value="<?= tf_h($csrf) ?>">
                                    <input type="hidden" name="action" value="finish">
                                    <button type="submit" class="btn btn-block btn-primary btn-lg font-weight-medium auth-form-btn">I saved them, continue</button>
                                </form>
                            <?php } else { ?>
                                <form class="pt-3" method="POST" action="" autocomplete="off">
                                    <input type="hidden" name="csrf" value="<?= tf_h($csrf) ?>">
                                    <input type="hidden" name="action" value="<?= $view === 'verify' ? 'verify' : 'setup_confirm' ?>">
                                    <div class="form-group">
                                        <input type="text" class="form-control form-control-lg tf-code" name="code" autofocus
                                            inputmode="<?= $view === 'verify' ? 'text' : 'numeric' ?>" autocomplete="one-time-code"
                                            maxlength="<?= $view === 'verify' ? 16 : 7 ?>"
                                            placeholder="<?= $view === 'verify' ? '123456 or backup code' : '123456' ?>">
                                    </div>
                                    <div class="mt-3">
                                        <button type="submit" class="btn btn-block btn-primary btn-lg font-weight-medium auth-form-btn">
                                            <?= $view === 'verify' ? 'Verify' : 'Turn on 2-step verification' ?>
                                        </button>
                                    </div>
                                </form>
                                <form method="POST" action="" class="text-center mt-4">
                                    <input type="hidden" name="csrf" value="<?= tf_h($csrf) ?>">
                                    <input type="hidden" name="action" value="cancel">
                                    <button type="submit" class="tf-link"><i class="fa-solid fa-arrow-left me-1"></i> Back to login</button>
                                </form>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="vendors/base/vendor.bundle.base.js"></script>
    <script src="js/off-canvas.js"></script>
    <script src="js/hoverable-collapse.js"></script>
    <script src="js/template.js"></script>
    <script src="js/todolist.js"></script>
    <script>
        (function () {
            var btn = document.getElementById('tfCopy'), box = document.getElementById('tfCodes');
            if (!btn || !box) return;
            btn.addEventListener('click', function () {
                var txt = Array.prototype.map.call(box.children, function (s) { return s.textContent; }).join('\n');
                if (navigator.clipboard) { navigator.clipboard.writeText(txt).then(function () { btn.textContent = 'Copied'; }); }
            });
        })();
    </script>
</body>
</html>
