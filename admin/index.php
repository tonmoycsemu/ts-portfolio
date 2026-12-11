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
                    <?php
                    /* ------------------------------------------------------------
                       Dashboard numbers — same values as before, in one place.
                       No database changes. Later you can fill these from queries.
                       ------------------------------------------------------------ */
                    $dbxName        = "Tonmoy";
                    $totalProjects  = 20;
                    $completedWorks = 15;
                    $clientProjects = 8;
                    $technologies   = 7;

                    $projectMix = [
                        ["label" => "Frontend projects",   "count" => 12, "color" => "#f5c242"],
                        ["label" => "Backend projects",    "count" => 5,  "color" => "#b8860b"],
                        ["label" => "Full stack projects", "count" => 3,  "color" => "#fff0b3"],
                    ];

                    $skills = [
                        ["HTML / CSS", 90],
                        ["Responsive design", 90],
                        ["Bootstrap", 85],
                        ["JavaScript", 80],
                        ["PHP / MySQL", 75],
                        ["UI/UX design", 70],
                    ];

                    $sections = [
                        ["portfolio-home.php",          "fa-house",        "Home",          "Hero text, intro and photo"],
                        ["main-portfolio.php",          "fa-briefcase",    "Projects",      "Add, edit or remove work"],
                        ["main-portfolio-single.php",   "fa-file-lines",   "Project pages", "Details for each project"],
                        ["portfolio-services.php",      "fa-layer-group",  "Services",      "What you offer clients"],
                        ["portfolio-blog.php",          "fa-newspaper",    "Blog",          "Posts list and categories"],
                        ["portfolio-blog-single.php",   "fa-file-pen",     "Blog posts",    "Write and edit articles"],
                        ["portfolio-contact.php",       "fa-address-book", "Contact",       "Email, phone and address"],
                        ["portfolio-header-social.php", "fa-share-nodes",  "Social links",  "Icons shown in the header"],
                        ["portfolio-footer.php",        "fa-shoe-prints",  "Footer",        "Footer text and links"],
                    ];

                    $dbxHour     = (int) date("G");
                    $dbxGreeting = $dbxHour < 12 ? "Good morning" : ($dbxHour < 17 ? "Good afternoon" : "Good evening");
                    $dbxPct      = $totalProjects > 0 ? round($completedWorks / $totalProjects * 100) : 0;
                    $skillAvg    = count($skills) ? round(array_sum(array_column($skills, 1)) / count($skills)) : 0;
                    $inProgress  = max(0, $totalProjects - $completedWorks);
                    $mixTotal    = array_sum(array_column($projectMix, "count"));
                    $clientPct   = $totalProjects > 0 ? round($clientProjects / $totalProjects * 100) : 0;

                    if (!function_exists('dbx_e')) {
                        function dbx_e($v)
                        {
                            return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8");
                        }
                    }
                    ?>
                    <style>
                        /* Dashboard styles are scoped to .dbx. Sidebar theme lives in css/admin-theme.css. */
                        .dbx {
                            --ink: #f4ecd4;
                            --mute: #a39a82;
                            --line: rgba(212,160,23,.22);
                            --violet: #f5c242;
                            --pink: #ffe08a;
                            --amber: #f5c242;
                            --indigo: #d4a017;
                            --grad: linear-gradient(100deg,#b8860b 0%,#f5c242 50%,#ffe08a 100%);
                            font-family: "Manrope",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;
                            color: var(--ink);
                            max-width: 1360px;
                            margin: 0 auto;
                        }
                        .dbx * {
                            box-sizing: border-box;
                        }
                        .dbx a {
                            text-decoration: none;
                        }
                        .dbx h1, .dbx h2, .dbx .num {
                            font-family: "Sora","Manrope",system-ui,sans-serif;
                            color: var(--ink);
                            letter-spacing: -.02em;
                            margin: 0;
                        }
                        .dbx :focus-visible {
                            outline: 2px solid var(--violet);
                            outline-offset: 3px;
                            border-radius: 10px;
                        }

                        /* ---------- hero with wire mesh ---------- */
                        .dbx-hero {
                            position: relative;
                            overflow: hidden;
                            border-radius: 26px;
                            margin-bottom: 24px;
                            min-height: 320px;
                            display: grid;
                            grid-template-columns: minmax(0,1fr) 300px;
                            align-items: center;
                            gap: 24px;
                            padding: 44px 56px;
                            background: linear-gradient(115deg,#e7f0ff 0%,#f1eaff 38%,#ffe6f3 70%,#fff2e2 100%);
                            border: 1px solid #fff;
                            box-shadow: 0 20px 50px -20px rgba(139,92,246,.25);
                        }
                        .dbx-mesh {
                            position: absolute;
                            inset: 0;
                            width: 100%;
                            height: 100%;
                            pointer-events: none;
                            -webkit-mask-image: linear-gradient(100deg,rgba(0,0,0,.28) 0%,rgba(0,0,0,.12) 38%,#000 66%);
                            mask-image: linear-gradient(100deg,rgba(0,0,0,.28) 0%,rgba(0,0,0,.12) 38%,#000 66%);
                        }
                        .dbx-hero:after {
                            content: "";
                            position: absolute;
                            left: -120px;
                            top: -160px;
                            width: 460px;
                            height: 460px;
                            border-radius: 50%;
                            background: radial-gradient(circle,rgba(255,255,255,.85),transparent 65%);
                            pointer-events: none;
                        }
                        .dbx-hero-txt {
                            position: relative;
                            z-index: 2;
                            max-width: 560px;
                        }
                        .dbx-date {
                            margin: 0 0 12px;
                            font-weight: 600;
                            font-size: 14.5px;
                            color: var(--mute);
                        }
                        .dbx-hero h1 {
                            font-size: 42px;
                            font-weight: 700;
                            line-height: 1.1;
                        }
                        .dbx-hero-txt > p.lead {
                            margin: 14px 0 0;
                            font-size: 16.5px;
                            line-height: 1.6;
                            color: #5b5478;
                            max-width: 460px;
                        }
                        .dbx-btns {
                            display: flex;
                            gap: 12px;
                            flex-wrap: wrap;
                            margin-top: 28px;
                        }
                        .dbx-btn {
                            display: inline-flex;
                            align-items: center;
                            gap: 9px;
                            height: 48px;
                            padding: 0 22px;
                            border-radius: 14px;
                            font-weight: 700;
                            font-size: 15px;
                            transition: transform .12s,box-shadow .2s,background .2s;
                        }
                        .dbx-btn:active {
                            transform: translateY(1px);
                        }
                        .dbx-btn.main {
                            background: var(--grad);
                            color: #fff;
                            box-shadow: 0 10px 24px -8px rgba(236,72,153,.55);
                        }
                        .dbx-btn.main:hover {
                            color: #fff;
                            box-shadow: 0 14px 30px -8px rgba(236,72,153,.7);
                        }
                        .dbx-btn.soft {
                            background: rgba(255,255,255,.75);
                            color: var(--ink);
                            border: 1px solid #fff;
                            backdrop-filter: blur(6px);
                        }
                        .dbx-btn.soft:hover {
                            background: #fff;
                            color: var(--ink);
                        }

                        .dbx-me {
                            position: relative;
                            z-index: 2;
                            justify-self: center;
                            text-align: center;
                        }
                        .dbx-ring {
                            position: relative;
                            width: 236px;
                            height: 236px;
                            border-radius: 50%;
                            padding: 9px;
                            background: conic-gradient(from -90deg,#f59e0b,#ec4899 calc(var(--p)*.5%),#8b5cf6 calc(var(--p)*1%),rgba(255,255,255,.7) 0);
                            box-shadow: 0 18px 40px -14px rgba(139,92,246,.45);
                        }
                        .dbx-ring > div {
                            width: 100%;
                            height: 100%;
                            border-radius: 50%;
                            overflow: hidden;
                            background: #fff;
                            border: 6px solid #fff;
                        }
                        .dbx-ring img {
                            width: 100%;
                            height: 100%;
                            object-fit: cover;
                            object-position: top center;
                            display: block;
                        }
                        .dbx-done {
                            display: inline-flex;
                            align-items: center;
                            gap: 10px;
                            margin-top: -22px;
                            position: relative;
                            padding: 9px 16px;
                            border-radius: 999px;
                            background: #fff;
                            box-shadow: 0 10px 24px -10px rgba(43,36,83,.35);
                            font-size: 14px;
                            font-weight: 600;
                            color: var(--mute);
                            white-space: nowrap;
                        }
                        .dbx-done b {
                            font-family: "Sora",sans-serif;
                            font-size: 16px;
                            color: var(--ink);
                        }

                        /* ---------- stats ---------- */
                        .dbx-stats {
                            display: grid;
                            grid-template-columns: repeat(4,minmax(0,1fr));
                            gap: 20px;
                            margin-bottom: 24px;
                        }
                        .dbx-stat {
                            --c: #8b5cf6;
                            --t: #f1ebff;
                            display: flex;
                            flex-direction: column;
                            gap: 16px;
                            background: #fff;
                            border: 1px solid var(--line);
                            border-radius: 22px;
                            padding: 24px;
                            color: var(--ink);
                            transition: transform .15s,box-shadow .2s,border-color .15s;
                        }
                        .dbx-stat:hover {
                            transform: translateY(-2px);
                            border-color: #d8c8fb;
                            box-shadow: 0 18px 36px -22px rgba(139,92,246,.55);
                            color: var(--ink);
                        }
                        .dbx-stat .ic {
                            width: 48px;
                            height: 48px;
                            border-radius: 15px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            background: var(--t);
                            color: var(--c);
                            font-size: 19px;
                        }
                        .dbx-stat .bar {
                            height: 6px;
                            border-radius: 999px;
                            background: #f3f0fa;
                            overflow: hidden;
                            margin-top: auto;
                        }
                        .dbx-stat .bar i {
                            display: block;
                            height: 100%;
                            border-radius: 999px;
                            background: var(--c);
                        }
                        .dbx-focus {
                            display: flex;
                            align-items: center;
                            gap: 20px;
                            margin: -4px 0 24px;
                            padding: 20px 26px;
                            border-radius: 22px;
                            background: #fff;
                            border: 1px solid var(--line);
                            color: var(--ink);
                            transition: border-color .15s,box-shadow .2s;
                        }
                        .dbx-focus:hover {
                            border-color: #d8c8fb;
                            box-shadow: 0 18px 36px -24px rgba(139,92,246,.55);
                            color: var(--ink);
                        }
                        .dbx-focus .ic {
                            flex: 0 0 48px;
                            height: 48px;
                            border-radius: 15px;
                            background: #f1ebff;
                            color: var(--violet);
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 19px;
                        }
                        .dbx-focus .tx {
                            flex: 1;
                            min-width: 0;
                        }
                        .dbx-focus small {
                            display: block;
                            font-size: 12.5px;
                            font-weight: 700;
                            letter-spacing: .06em;
                            text-transform: uppercase;
                            color: var(--violet);
                        }
                        .dbx-focus b {
                            display: block;
                            margin: 2px 0 10px;
                            font-family: "Sora",sans-serif;
                            font-size: 18px;
                            color: var(--ink);
                        }
                        .dbx-focus .bar {
                            height: 6px;
                            max-width: 420px;
                            border-radius: 999px;
                            background: #f3f0fa;
                            overflow: hidden;
                        }
                        .dbx-focus .bar i {
                            display: block;
                            height: 100%;
                            border-radius: 999px;
                            background: var(--violet);
                        }
                        .dbx-focus .go {
                            display: inline-flex;
                            align-items: center;
                            gap: 8px;
                            font-weight: 700;
                            font-size: 14.5px;
                            color: var(--violet);
                            white-space: nowrap;
                        }
                        .dbx-focus:hover .go {
                            color: var(--pink);
                        }
                        .dbx-focus:hover .go i {
                            transform: translateX(3px);
                        }
                        .dbx-focus .go i {
                            transition: transform .15s;
                        }
                        .dbx-stat .num {
                            font-size: 38px;
                            font-weight: 700;
                            line-height: 1;
                        }
                        .dbx-stat h3 {
                            margin: 6px 0 0;
                            font-size: 15.5px;
                            font-weight: 700;
                            color: var(--ink);
                        }
                        .dbx-stat p {
                            margin: 3px 0 0;
                            font-size: 13.5px;
                            color: var(--mute);
                        }

                        /* ---------- panels ---------- */
                        .dbx-row {
                            display: grid;
                            grid-template-columns: minmax(0,1fr) minmax(0,1.15fr);
                            gap: 24px;
                            margin-bottom: 24px;
                        }
                        .dbx-panel {
                            background: #fff;
                            border: 1px solid var(--line);
                            border-radius: 24px;
                            padding: 28px 30px;
                        }
                        .dbx-ph {
                            display: flex;
                            align-items: baseline;
                            justify-content: space-between;
                            gap: 12px;
                            margin-bottom: 22px;
                        }
                        .dbx-ph h2 {
                            font-size: 20px;
                            font-weight: 700;
                        }
                        .dbx-ph p {
                            margin: 0;
                            font-size: 13.5px;
                            color: var(--mute);
                        }

                        /* donut */
                        .dbx-mix {
                            display: grid;
                            grid-template-columns: 180px minmax(0,1fr);
                            gap: 28px;
                            align-items: center;
                        }
                        .dbx-donut {
                            position: relative;
                            width: 180px;
                            height: 180px;
                        }
                        .dbx-donut svg {
                            width: 100%;
                            height: 100%;
                            transform: rotate(-90deg);
                        }
                        .dbx-donut div {
                            position: absolute;
                            inset: 0;
                            display: flex;
                            flex-direction: column;
                            align-items: center;
                            justify-content: center;
                        }
                        .dbx-donut div .num {
                            font-size: 36px;
                            font-weight: 700;
                            line-height: 1;
                        }
                        .dbx-donut div span {
                            font-size: 13px;
                            color: var(--mute);
                            margin-top: 4px;
                        }
                        .dbx-legend {
                            list-style: none;
                            margin: 0;
                            padding: 0;
                        }
                        .dbx-legend li {
                            display: grid;
                            grid-template-columns: 12px 1fr auto;
                            gap: 12px;
                            align-items: center;
                            padding: 13px 0;
                            border-bottom: 1px solid #f2eff9;
                            font-size: 15px;
                        }
                        .dbx-legend li:last-child {
                            border-bottom: 0;
                        }
                        .dbx-legend i {
                            width: 12px;
                            height: 12px;
                            border-radius: 50%;
                        }
                        .dbx-legend span {
                            font-weight: 600;
                        }
                        .dbx-legend b {
                            font-weight: 700;
                            font-variant-numeric: tabular-nums;
                        }
                        .dbx-legend b small {
                            color: var(--mute);
                            font-weight: 600;
                            margin-left: 8px;
                        }

                        /* skills */
                        .dbx-skills {
                            list-style: none;
                            margin: 0;
                            padding: 0;
                            display: grid;
                            gap: 17px;
                        }
                        .dbx-skills li {
                            display: grid;
                            grid-template-columns: 150px 1fr 44px;
                            gap: 16px;
                            align-items: center;
                            font-size: 15px;
                        }
                        .dbx-skills span {
                            font-weight: 600;
                        }
                        .dbx-skills .tr {
                            height: 10px;
                            border-radius: 999px;
                            background: #f3f0fa;
                            overflow: hidden;
                        }
                        .dbx-skills .tr i {
                            display: block;
                            height: 100%;
                            border-radius: 999px;
                            background: var(--violet);
                        }
                        .dbx-skills b {
                            text-align: right;
                            font-size: 14px;
                            color: var(--mute);
                            font-variant-numeric: tabular-nums;
                        }

                        /* quick edit */
                        .dbx-edit {
                            display: grid;
                            grid-template-columns: repeat(3,minmax(0,1fr));
                            gap: 14px;
                        }
                        .dbx-item {
                            display: flex;
                            align-items: center;
                            gap: 14px;
                            padding: 16px 18px;
                            border-radius: 18px;
                            border: 1px solid var(--line);
                            color: var(--ink);
                            background: #fff;
                            transition: border-color .15s,background .15s,box-shadow .2s;
                        }
                        .dbx-item:hover {
                            border-color: #d8c8fb;
                            background: #fbf9ff;
                            color: var(--ink);
                            box-shadow: 0 10px 24px -14px rgba(139,92,246,.5);
                        }
                        .dbx-item .ic {
                            flex: 0 0 42px;
                            height: 42px;
                            border-radius: 13px;
                            background: linear-gradient(135deg,#fff1e2,#fde4f2 55%,#efe6ff);
                            color: var(--violet);
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 16px;
                        }
                        .dbx-item b {
                            display: block;
                            font-size: 15px;
                            font-weight: 700;
                        }
                        .dbx-item small {
                            display: block;
                            margin-top: 2px;
                            font-size: 13.5px;
                            color: var(--mute);
                        }
                        .dbx-item em {
                            margin-left: auto;
                            font-size: 13px;
                            color: #c3bcd9;
                            transition: color .15s,transform .15s;
                        }
                        .dbx-item:hover em {
                            color: var(--pink);
                            transform: translateX(3px);
                        }

                        /* ===== Hero: black background + shiny golden mesh ===== */
                        .dbx-hero {
                            background: radial-gradient(120% 140% at 85% 20%,#1c1608 0%,#0b0b0b 45%,#000 100%);
                            border: 1px solid rgba(212,160,23,.45);
                            box-shadow: 0 20px 50px -20px rgba(212,160,23,.35),inset 0 0 60px rgba(212,160,23,.07);
                        }
                        .dbx-hero:after {
                            background: radial-gradient(circle,rgba(245,194,66,.18),transparent 65%);
                        }
                        .dbx-hero:before {
                            /* slow golden light sweep */
                            content: "";
                            position: absolute;
                            top: 0;
                            left: -40%;
                            width: 35%;
                            height: 100%;
                            z-index: 1;
                            pointer-events: none;
                            background: linear-gradient(100deg,transparent,rgba(255,225,140,.10),transparent);
                            transform: skewX(-20deg);
                            animation: dbxSweep 7s ease-in-out infinite;
                        }
                        @keyframes dbxSweep {
                            0% {
                                left: -40%;
                            }
                            60%, 100% {
                                left: 130%;
                            }
                        }

                        .dbx-mesh {
                            filter: drop-shadow(0 0 3px rgba(255,200,80,.75));
                        }
                        .dbx-mesh circle {
                            transform-box: fill-box;
                            transform-origin: center;
                            animation: dbxTwinkle 3.2s ease-in-out infinite;
                        }
                        .dbx-mesh circle:nth-child(3n) {
                            animation-delay: -.8s;
                        }
                        .dbx-mesh circle:nth-child(3n+1) {
                            animation-delay: -1.7s;
                        }
                        .dbx-mesh circle:nth-child(5n) {
                            animation-duration: 4.4s;
                            animation-delay: -2.6s;
                        }
                        @keyframes dbxTwinkle {
                            0%, 100% {
                                opacity: .55;
                                transform: scale(1);
                            }
                            50% {
                                opacity: 1;
                                transform: scale(1.7);
                            }
                        }

                        .dbx .dbx-hero h1 {
                            color: #fff;
                        }
                        .dbx-date {
                            color: #d4a017;
                        }
                        .dbx-hero-txt > p.lead {
                            color: #cfc7b0;
                        }

                        .dbx-btn.main {
                            background: linear-gradient(135deg,#b8860b,#f5c242 50%,#ffe08a);
                            color: #1a1405;
                            box-shadow: 0 10px 24px -8px rgba(245,194,66,.55);
                        }
                        .dbx-btn.main:hover {
                            color: #000;
                            box-shadow: 0 14px 30px -8px rgba(245,194,66,.8);
                        }
                        .dbx-btn.soft {
                            background: rgba(255,255,255,.06);
                            color: #f5c242;
                            border: 1px solid rgba(245,194,66,.5);
                        }
                        .dbx-btn.soft:hover {
                            background: rgba(245,194,66,.15);
                            color: #ffe08a;
                        }

                        .dbx-ring {
                            background: conic-gradient(from -90deg,#8a6212,#f5c242 calc(var(--p)*.5%),#fff0b3 calc(var(--p)*1%),rgba(255,255,255,.12) 0);
                            box-shadow: 0 0 34px -4px rgba(245,194,66,.55);
                        }
                        .dbx-ring > div {
                            border-color: #0b0b0b;
                            background: #0b0b0b;
                        }
                        .dbx-done {
                            background: #0b0b0b;
                            border: 1px solid rgba(245,194,66,.5);
                            color: #cfc7b0;
                            box-shadow: 0 10px 24px -10px rgba(245,194,66,.4);
                        }
                        .dbx-done b {
                            color: #f5c242;
                        }

                        @media (prefers-reduced-motion:reduce) {
                            .dbx-hero:before, .dbx-mesh circle {
                                animation: none;
                            }
                        }

                        /* ===== Dashboard cards / panels on black ===== */
                        .dbx-stat, .dbx-focus, .dbx-panel, .dbx-item {
                            background: linear-gradient(180deg,#0f0d08,#0a0a0a);
                            border-color: rgba(212,160,23,.22);
                        }
                        .dbx-stat:hover, .dbx-focus:hover {
                            border-color: rgba(245,194,66,.6);
                            box-shadow: 0 18px 36px -22px rgba(245,194,66,.55);
                        }
                        .dbx-stat .bar, .dbx-focus .bar, .dbx-skills .tr {
                            background: #1f1a0d;
                        }
                        .dbx-stat .bar i, .dbx-focus .bar i, .dbx-skills .tr i {
                            background: linear-gradient(90deg,#b8860b,#f5c242,#ffe08a);
                            box-shadow: 0 0 10px rgba(245,194,66,.45);
                        }
                        .dbx-focus .ic {
                            background: rgba(245,194,66,.14);
                        }
                        .dbx-legend li {
                            border-bottom-color: rgba(212,160,23,.15);
                        }
                        .dbx-item:hover {
                            background: #14110a;
                            border-color: rgba(245,194,66,.6);
                            box-shadow: 0 10px 24px -14px rgba(245,194,66,.5);
                        }
                        .dbx-item .ic {
                            background: linear-gradient(135deg,#2a2008,#1a1405);
                            color: #f5c242;
                        }
                        .dbx-item em {
                            color: #6f674f;
                        }
                        .dbx-donut svg circle:not(:first-child) {
                            filter: drop-shadow(0 0 4px rgba(245,194,66,.5));
                        }
                        .dbx :focus-visible {
                            outline-color: #f5c242;
                        }

                        @media (max-width:1399px) {
                            .dbx-stats {
                                grid-template-columns: repeat(2,minmax(0,1fr));
                            }
                        }
                        @media (max-width:1199px) {
                            .dbx-row {
                                grid-template-columns: 1fr;
                            }
                            .dbx-edit {
                                grid-template-columns: repeat(2,minmax(0,1fr));
                            }
                        }
                        @media (max-width:991px) {
                            .dbx-hero {
                                grid-template-columns: 1fr;
                                padding: 34px 28px;
                                text-align: left;
                            }
                            .dbx-me {
                                justify-self: start;
                            }
                        }
                        @media (max-width:767px) {
                            .dbx-hero {
                                padding: 26px 20px;
                                border-radius: 22px;
                            }
                            .dbx-hero h1 {
                                font-size: 30px;
                            }
                            .dbx-btns {
                                flex-direction: column;
                            }
                            .dbx-btn {
                                width: 100%;
                                justify-content: center;
                            }
                            .dbx-ring {
                                width: 180px;
                                height: 180px;
                            }
                            .dbx-stats {
                                grid-template-columns: 1fr 1fr;
                                gap: 14px;
                            }
                            .dbx-stat {
                                padding: 18px;
                            }
                            .dbx-stat .num {
                                font-size: 30px;
                            }
                            .dbx-panel {
                                padding: 22px 20px;
                            }
                            .dbx-mix {
                                grid-template-columns: 1fr;
                                justify-items: center;
                            }
                            .dbx-legend {
                                width: 100%;
                            }
                            .dbx-skills li {
                                grid-template-columns: 110px 1fr 38px;
                                gap: 10px;
                                font-size: 14px;
                            }
                            .dbx-edit {
                                grid-template-columns: 1fr;
                            }
                            .dbx-focus {
                                flex-wrap: wrap;
                                padding: 18px;
                            }
                            .dbx-focus .go {
                                width: 100%;
                            }
                        }
                    </style>

                    <div class="dbx">

                        <!-- Hero -->
                        <section class="dbx-hero">
                            <svg class="dbx-mesh" viewBox="0 0 1200 420" preserveAspectRatio="xMaxYMax slice" aria-hidden="true"><defs><linearGradient id="dbxLine" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="500" y2="0" spreadMethod="reflect"><stop offset="0" stop-color="#8a6212"/><stop offset="0.25" stop-color="#d4a017"/><stop offset="0.5" stop-color="#fff0b3"/><stop offset="0.75" stop-color="#f5c242"/><stop offset="1" stop-color="#9a6f10"/><animateTransform attributeName="gradientTransform" type="translate" values="0 0;500 0;0 0" dur="9s" repeatCount="indefinite"/></linearGradient></defs><g stroke="url(#dbxLine)" stroke-width="1" stroke-opacity=".8" fill="none"><path d="M922 199L835 204M808 175L835 204M345 159L362 147M446 277L529 301M1044 153L1042 187M760 203L765 192M436 261L425 292M286 236L308 195M744 203L729 237M726 124L617 96M6 387L20 375M-33 488L84 428M980 125L1003 88M1087 145L1082 137M980 161L942 166M661 257L649 251M953 114L942 166M694 237L658 278M286 236L235 261M117 239L25 297M-14 407L11 443M1044 153L1004 166M726 124L715 154M442 217L510 217M716 244L658 278M835 204L762 232M1124 162L1155 122M446 277L436 261M348 287L403 293M802 264L729 237M661 257L658 278M828 56L826 156M617 96L573 133M1044 153L1082 179M152 374L105 328M236 292L217 267M617 96L630 176M777 159L764 190M983 256L997 349M1234 82L1189 200M1189 200L1167 159M653 207L630 176M1075 253L1124 162M557 186L510 217M1003 88L994 42M1042 187L983 256M909 83L828 56M105 328L25 297M1108 83L1084 98M348 287L386 239M649 251L616 273M617 96L686 165M158 328L105 328M344 214L345 159M1191 159L1167 159M-33 488L-35 464M630 327L529 301M653 207L686 165M953 114L924 109M756 116L726 124M235 261L213 230M1155 122L1167 159M878 173L828 170M117 239L105 328M456 269L487 223M756 116L617 96M649 251L658 278M1234 82L1177 122M236 292L206 271M744 203L703 163M1234 82L1191 159M983 256L979 346M624 193L620 190M1075 253L1082 179M206 271L191 315M835 204L802 264M909 83L994 42M596 183L573 133M596 183L630 176M286 236L267 283M777 159L764 153M744 203L694 237M20 375L25 297M715 154L752 192M835 204L878 173M726 124L686 165M765 192L764 190M1117 115L1108 83M456 269L529 301M1004 166L983 256M703 163L752 192M1087 145L1117 115M1084 98L994 42M777 159L804 146M267 330L278 327M401 218L362 147M206 271L153 271M1117 115L1124 162M220 266L213 230M606 246L529 301M158 328L191 315M777 159L802 132M84 428L105 328M206 271L217 267M529 301L487 223M456 269L436 261M-33 488L11 443M1124 162L1189 200M158 328L152 374M922 199L980 161M777 159L808 175M425 292L358 307M992 139L987 156M278 327L358 307M344 214L386 239M1141 60L1177 122M84 428L11 443M762 232L729 237M344 214L367 206M1042 187L1035 169M456 269L442 217M1075 253L983 256M1148 112L1141 60M1084 98L1003 88M756 116L828 56M1044 153L1082 137M348 287L286 236M1117 115L1148 112M1075 253L1033 364M152 374L146 423M715 154L686 165M367 206L362 147M250 320L205 364M236 292L250 320M401 218L386 239M726 124L764 153M953 114L980 125M1177 122L1191 159M442 217L487 223M217 267L233 269M703 163L686 165M425 292L403 293M922 199L983 256M573 133L630 176M802 132L828 56M510 217L487 223M765 192L808 175M6 387L25 297M278 327L205 364M764 190L752 192M980 125L942 166M606 246L596 183M456 269L446 277M345 159L367 206M1004 166L1035 169M206 271L213 230M953 114L994 42M878 173L826 156M436 261L401 218M1004 166L987 156M808 175L828 170M1044 153L1084 98M1108 83L994 42M1044 153L1035 169M510 217L573 133M191 315L135 296M781 122L828 56M344 214L308 195M653 207L649 251M557 186L573 133M802 264L658 278M1004 166L992 139M808 175L804 146M217 267L220 266M135 296L105 328M715 154L703 163M152 374L205 364M1108 83L1136 68M1044 153L992 139M250 320L195 345M624 193L630 176M760 203L752 192M744 203L752 192M267 283L250 320M980 125L987 156M1033 364L997 349M980 125L980 161M694 237L716 244M756 116L781 122M980 161L983 256M606 246L653 207M756 116L764 153M1148 112L1155 122M-14 407L25 297M744 203L762 232M760 203L762 232M764 153L752 192M442 217L436 261M980 125L992 139M765 192L777 159M1141 60L994 42M953 114L1003 88M878 173L942 166M694 237L729 237M117 239L213 230M344 214L286 236M267 283L235 261M653 207L694 237M442 217L401 218M716 244L802 264M6 387L-14 407M6 387L11 443M345 159L308 195M716 244L729 237M1141 60L1136 68M694 237L686 165M909 83L826 156M620 190L630 176M802 264L762 232M765 192L752 192M446 277L425 292M924 109L942 166M606 246L649 251M1117 115L1082 137M1234 82L1141 60M152 374L195 345M606 246L616 273M1087 145L1124 162M236 292L267 283M1191 159L1189 200M403 293L358 307M924 109L878 173M105 328L20 375M158 328L135 296M781 122L764 153M802 132L804 146M153 271L191 315M344 214L348 287M158 328L195 345M804 146L826 156M20 375L11 443M653 207L661 257M235 261L233 269M117 239L135 296M1108 83L1141 60M1087 145L1082 179M557 186L596 183M953 114L909 83M84 428L20 375M401 218L367 206M267 330L205 364M1155 122L1177 122M835 204L828 170M694 237L703 163M1117 115L1084 98M987 156L980 161M529 301L616 273M781 122L802 132M-35 464L-14 407M760 203L835 204M-35 464L11 443M1084 98L1082 137M979 346L1033 364M153 271L117 239M153 271L135 296M653 207L624 193M1075 253L1042 187M235 261L220 266M909 83L878 173M1075 253L997 349M348 287L267 283M1004 166L980 161M1124 162L1167 159M630 176L686 165M808 175L826 156M286 236L213 230M191 315L195 345M992 139L1003 88M236 292L233 269M1082 179L1124 162M195 345L205 364M403 293L386 239M630 327L616 273M1177 122L1167 159M220 266L233 269M661 257L694 237M596 183L620 190M152 374L84 428M606 246L510 217M1087 145L1044 153M191 315L250 320M979 346L997 349M764 153L764 190M1148 112L1136 68M909 83L924 109M765 192L835 204M630 327L658 278M308 195L213 230M1117 115L1155 122M760 203L744 203M606 246L620 190M425 292L529 301M658 278L616 273M777 159L781 122M217 267L213 230M1148 112L1177 122M267 330L250 320M1042 187L1004 166M267 283L278 327M828 170L826 156M606 246L624 193M922 199L802 264M436 261L403 293M348 287L278 327M715 154L764 153M922 199L942 166M1148 112L1108 83M84 428L146 423M250 320L278 327M146 423L205 364M1042 187L1082 179M267 283L233 269M606 246L557 186M442 217L362 147M529 301L510 217M1075 253L1189 200M922 199L878 173M386 239L367 206M348 287L358 307M436 261L386 239M236 292L191 315M802 132L826 156M1044 153L1003 88M153 271L213 230"/></g><g><circle cx="760" cy="203" r="2.5" fill="#ffd86b"/><circle cx="953" cy="114" r="2.0" fill="#f5c242"/><circle cx="344" cy="214" r="2.0" fill="#fff2c4"/><circle cx="980" cy="125" r="2.5" fill="#d4a017"/><circle cx="348" cy="287" r="2.5" fill="#ffe08a"/><circle cx="286" cy="236" r="2.0" fill="#ffd86b"/><circle cx="606" cy="246" r="3.0" fill="#f5c242"/><circle cx="756" cy="116" r="2.5" fill="#fff2c4"/><circle cx="236" cy="292" r="2.0" fill="#d4a017"/><circle cx="744" cy="203" r="2.0" fill="#ffe08a"/><circle cx="6" cy="387" r="3.0" fill="#ffd86b"/><circle cx="557" cy="186" r="2.0" fill="#f5c242"/><circle cx="765" cy="192" r="2.0" fill="#fff2c4"/><circle cx="596" cy="183" r="2.0" fill="#d4a017"/><circle cx="206" cy="271" r="2.0" fill="#ffe08a"/><circle cx="217" cy="267" r="3.5" fill="#ffd86b"/><circle cx="158" cy="328" r="2.0" fill="#f5c242"/><circle cx="1087" cy="145" r="2.5" fill="#fff2c4"/><circle cx="1044" cy="153" r="3.5" fill="#d4a017"/><circle cx="909" cy="83" r="3.0" fill="#ffe08a"/><circle cx="653" cy="207" r="2.0" fill="#ffd86b"/><circle cx="1075" cy="253" r="2.5" fill="#f5c242"/><circle cx="726" cy="124" r="3.5" fill="#fff2c4"/><circle cx="456" cy="269" r="2.5" fill="#d4a017"/><circle cx="152" cy="374" r="3.0" fill="#ffe08a"/><circle cx="446" cy="277" r="2.0" fill="#ffd86b"/><circle cx="715" cy="154" r="3.0" fill="#f5c242"/><circle cx="777" cy="159" r="3.0" fill="#fff2c4"/><circle cx="153" cy="271" r="3.5" fill="#d4a017"/><circle cx="267" cy="283" r="3.0" fill="#ffe08a"/><circle cx="235" cy="261" r="2.5" fill="#ffd86b"/><circle cx="345" cy="159" r="2.0" fill="#f5c242"/><circle cx="808" cy="175" r="2.5" fill="#fff2c4"/><circle cx="1042" cy="187" r="3.0" fill="#d4a017"/><circle cx="1117" cy="115" r="2.0" fill="#ffe08a"/><circle cx="146" cy="423" r="2.0" fill="#ffd86b"/><circle cx="1148" cy="112" r="2.5" fill="#f5c242"/><circle cx="191" cy="315" r="3.0" fill="#fff2c4"/><circle cx="781" cy="122" r="3.5" fill="#d4a017"/><circle cx="442" cy="217" r="2.0" fill="#ffe08a"/><circle cx="267" cy="330" r="2.0" fill="#ffd86b"/><circle cx="1082" cy="179" r="3.0" fill="#f5c242"/><circle cx="661" cy="257" r="3.0" fill="#fff2c4"/><circle cx="922" cy="199" r="3.0" fill="#d4a017"/><circle cx="436" cy="261" r="4.5" fill="#ffe08a"/><circle cx="117" cy="239" r="4.5" fill="#ffd86b"/><circle cx="802" cy="132" r="3.5" fill="#f5c242"/><circle cx="630" cy="327" r="3.0" fill="#fff2c4"/><circle cx="401" cy="218" r="2.5" fill="#d4a017"/><circle cx="835" cy="204" r="3.0" fill="#ffe08a"/><circle cx="624" cy="193" r="2.0" fill="#ffd86b"/><circle cx="1124" cy="162" r="3.0" fill="#f5c242"/><circle cx="1155" cy="122" r="3.0" fill="#fff2c4"/><circle cx="924" cy="109" r="3.0" fill="#d4a017"/><circle cx="135" cy="296" r="2.5" fill="#ffe08a"/><circle cx="1004" cy="166" r="2.5" fill="#ffd86b"/><circle cx="764" cy="153" r="2.5" fill="#f5c242"/><circle cx="617" cy="96" r="2.0" fill="#fff2c4"/><circle cx="250" cy="320" r="3.5" fill="#d4a017"/><circle cx="425" cy="292" r="2.5" fill="#ffe08a"/><circle cx="403" cy="293" r="2.5" fill="#ffd86b"/><circle cx="694" cy="237" r="2.5" fill="#f5c242"/><circle cx="308" cy="195" r="3.0" fill="#fff2c4"/><circle cx="529" cy="301" r="2.5" fill="#d4a017"/><circle cx="620" cy="190" r="3.5" fill="#ffe08a"/><circle cx="1108" cy="83" r="3.5" fill="#ffd86b"/><circle cx="703" cy="163" r="2.5" fill="#f5c242"/><circle cx="1084" cy="98" r="2.0" fill="#fff2c4"/><circle cx="1141" cy="60" r="3.0" fill="#d4a017"/><circle cx="510" cy="217" r="4.5" fill="#ffe08a"/><circle cx="1177" cy="122" r="2.0" fill="#ffd86b"/><circle cx="992" cy="139" r="3.0" fill="#f5c242"/><circle cx="878" cy="173" r="3.5" fill="#fff2c4"/><circle cx="386" cy="239" r="4.5" fill="#d4a017"/><circle cx="220" cy="266" r="2.0" fill="#ffe08a"/><circle cx="233" cy="269" r="2.0" fill="#ffd86b"/><circle cx="1035" cy="169" r="4.5" fill="#f5c242"/><circle cx="573" cy="133" r="2.0" fill="#fff2c4"/><circle cx="804" cy="146" r="2.0" fill="#d4a017"/><circle cx="1191" cy="159" r="2.5" fill="#ffe08a"/><circle cx="764" cy="190" r="2.5" fill="#ffd86b"/><circle cx="195" cy="345" r="3.0" fill="#f5c242"/><circle cx="487" cy="223" r="2.0" fill="#fff2c4"/><circle cx="1003" cy="88" r="3.5" fill="#d4a017"/><circle cx="105" cy="328" r="2.0" fill="#ffe08a"/><circle cx="987" cy="156" r="3.0" fill="#ffd86b"/><circle cx="630" cy="176" r="2.0" fill="#f5c242"/><circle cx="20" cy="375" r="2.5" fill="#fff2c4"/><circle cx="278" cy="327" r="2.0" fill="#d4a017"/><circle cx="686" cy="165" r="2.5" fill="#ffe08a"/><circle cx="716" cy="244" r="2.5" fill="#ffd86b"/><circle cx="828" cy="170" r="3.0" fill="#f5c242"/><circle cx="358" cy="307" r="2.5" fill="#fff2c4"/><circle cx="649" cy="251" r="2.0" fill="#d4a017"/><circle cx="802" cy="264" r="4.5" fill="#ffe08a"/><circle cx="205" cy="364" r="3.5" fill="#ffd86b"/><circle cx="1189" cy="200" r="3.5" fill="#f5c242"/><circle cx="25" cy="297" r="2.0" fill="#fff2c4"/><circle cx="367" cy="206" r="2.5" fill="#d4a017"/><circle cx="762" cy="232" r="2.0" fill="#ffe08a"/><circle cx="362" cy="147" r="2.0" fill="#ffd86b"/><circle cx="980" cy="161" r="2.0" fill="#f5c242"/><circle cx="942" cy="166" r="2.5" fill="#fff2c4"/><circle cx="213" cy="230" r="2.0" fill="#d4a017"/><circle cx="983" cy="256" r="2.0" fill="#ffe08a"/><circle cx="658" cy="278" r="3.5" fill="#ffd86b"/><circle cx="979" cy="346" r="2.5" fill="#f5c242"/><circle cx="1082" cy="137" r="2.0" fill="#fff2c4"/><circle cx="1033" cy="364" r="3.0" fill="#d4a017"/><circle cx="1136" cy="68" r="2.0" fill="#ffe08a"/><circle cx="616" cy="273" r="2.5" fill="#ffd86b"/><circle cx="729" cy="237" r="2.0" fill="#f5c242"/><circle cx="1167" cy="159" r="2.5" fill="#fff2c4"/><circle cx="752" cy="192" r="3.0" fill="#d4a017"/><circle cx="994" cy="42" r="2.5" fill="#ffe08a"/><circle cx="828" cy="56" r="2.5" fill="#ffd86b"/><circle cx="997" cy="349" r="3.0" fill="#f5c242"/><circle cx="826" cy="156" r="3.5" fill="#fff2c4"/></g></svg>
                            <div class="dbx-hero-txt">
                                <p class="dbx-date"><?= dbx_e(date("l, j F Y")) ?></p>
                                <h1><?= dbx_e($dbxGreeting) ?>, <?= dbx_e($dbxName) ?></h1>
                                <p class="lead">Your portfolio at a glance: projects, skills, and every section of your site, one click away.</p>
                                <div class="dbx-btns">
                                    <a class="dbx-btn main" href="main-portfolio.php"><i class="fa-solid fa-plus"></i> Add project</a>
                                    <a class="dbx-btn soft" href="../index.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View portfolio</a>
                                </div>
                            </div>
                            <div class="dbx-me">
                                <div class="dbx-ring" style="--p:<?= (int) $dbxPct ?>" role="img" aria-label="<?= $completedWorks ?> of <?= $totalProjects ?> works completed">
                                    <div><img src="images/profile.png" alt="<?= dbx_e($dbxName) ?>"></div>
                                </div>
                                <span class="dbx-done"><b><?= $completedWorks ?> / <?= $totalProjects ?></b> works completed</span>
                            </div>
                        </section>

                        <?php if ($inProgress > 0): ?>
                            <!-- Next up -->
                            <a class="dbx-focus" href="main-portfolio.php">
                                <span class="ic"><i class="fa-solid fa-pen-ruler"></i></span>
                                <span class="tx"><small>Next up</small><b><?= $inProgress ?> project<?= $inProgress === 1 ? '' : 's' ?> still in progress</b>
                                <span class="bar" role="img" aria-label="<?= $dbxPct ?>% complete"><i style="width:<?= (int) $dbxPct ?>%"></i></span></span>
                                <span class="go">Continue editing <i class="fa-solid fa-arrow-right"></i></span>
                            </a>
                        <?php endif; ?>

                        <!-- Stats -->
                        <div class="dbx-stats">
                            <a class="dbx-stat" href="main-portfolio.php" style="--c:#f5c242;--t:rgba(245,194,66,.14)">
                                <span class="ic"><i class="fa-solid fa-diagram-project"></i></span>
                                <div><div class="num"><?= $totalProjects ?></div><h3>Total projects</h3><p><?= $inProgress ?> still in progress</p></div>
                                <span class="bar" aria-hidden="true"><i style="width:<?= (int) $dbxPct ?>%"></i></span>
                            </a>
                            <a class="dbx-stat" href="main-portfolio.php" style="--c:#ffe08a;--t:rgba(255,224,138,.14)">
                                <span class="ic"><i class="fa-solid fa-circle-check"></i></span>
                                <div><div class="num"><?= $completedWorks ?></div><h3>Completed works</h3><p><?= $dbxPct ?>% of all projects</p></div>
                                <span class="bar" aria-hidden="true"><i style="width:<?= (int) $dbxPct ?>%"></i></span>
                            </a>
                            <a class="dbx-stat" href="main-portfolio.php" style="--c:#d4a017;--t:rgba(212,160,23,.16)">
                                <span class="ic"><i class="fa-solid fa-briefcase"></i></span>
                                <div><div class="num"><?= $clientProjects ?></div><h3>Client projects</h3><p><?= $clientPct ?>% of all projects</p></div>
                                <span class="bar" aria-hidden="true"><i style="width:<?= (int) $clientPct ?>%"></i></span>
                            </a>
                            <a class="dbx-stat" href="portfolio-home.php" style="--c:#fff0b3;--t:rgba(255,240,179,.12)">
                                <span class="ic"><i class="fa-solid fa-gears"></i></span>
                                <div><div class="num"><?= $technologies ?></div><h3>Technologies</h3><p>Used across your work</p></div>
                                <span class="bar" aria-hidden="true"><i style="width:<?= (int) $skillAvg ?>%"></i></span>
                            </a>
                        </div>

                        <div class="dbx-row">
                            <!-- Project mix -->
                            <section class="dbx-panel">
                                <div class="dbx-ph"><h2>Project mix</h2><p>By type</p></div>
                                <div class="dbx-mix">
                                    <div class="dbx-donut">
                                        <svg viewBox="0 0 120 120" aria-hidden="true">
                                            <circle cx="60" cy="60" r="48" fill="none" stroke="#1f1a0d" stroke-width="14"/>
                                            <?php
                                            $c = 2 * M_PI * 48; $off = 0; $gap = $mixTotal > 1 ? 2.5 : 0;
                                            foreach ($projectMix as $m):
                                                $len = $mixTotal ? $m['count'] / $mixTotal * $c : 0;
                                                $draw = max(0, $len - $gap);
                                            ?>
                                                <circle cx="60" cy="60" r="48" fill="none" stroke="<?= dbx_e($m['color']) ?>" stroke-width="14" stroke-linecap="round"
                                                    stroke-dasharray="<?= round($draw, 2) ?> <?= round($c, 2) ?>" stroke-dashoffset="<?= round(-$off, 2) ?>"/>
                                            <?php $off += $len; endforeach; ?>
                                        </svg>
                                        <div><span class="num"><?= $mixTotal ?></span><span>projects</span></div>
                                    </div>
                                    <ul class="dbx-legend">
                                        <?php foreach ($projectMix as $m): ?>
                                            <li><i style="background:<?= dbx_e($m['color']) ?>"></i><span><?= dbx_e($m['label']) ?></span>
                                            <b><?= (int) $m['count'] ?><small><?= $mixTotal ? round($m['count'] / $mixTotal * 100) : 0 ?>%</small></b></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </section>

                            <!-- Skills -->
                            <section class="dbx-panel">
                                <div class="dbx-ph"><h2>Skills</h2><p>Shown on your portfolio</p></div>
                                <ul class="dbx-skills">
                                    <?php foreach ($skills as [$name, $pct]): ?>
                                        <li>
                                            <span><?= dbx_e($name) ?></span>
                                            <div class="tr" role="img" aria-label="<?= dbx_e($name) ?> <?= (int) $pct ?>%"><i style="width:<?= (int) $pct ?>%;--w:<?= max(1, (int) $pct) ?>"></i></div>
                                            <b><?= (int) $pct ?>%</b>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </section>
                        </div>

                        <!-- Edit your site -->
                        <section class="dbx-panel">
                            <div class="dbx-ph"><h2>Edit your site</h2><p>Jump to any section</p></div>
                            <div class="dbx-edit">
                                <?php foreach ($sections as [$href, $icon, $title, $desc]): ?>
                                    <a class="dbx-item" href="<?= dbx_e($href) ?>">
                                        <span class="ic"><i class="fa-solid <?= dbx_e($icon) ?>"></i></span>
                                        <span><b><?= dbx_e($title) ?></b><small><?= dbx_e($desc) ?></small></span>
                                        <em class="fa-solid fa-arrow-right"></em>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </section>

                    </div>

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

</body>

</html>