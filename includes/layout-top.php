<?php
/* =====================================================
   SHARED PAGE TOP: <head>, header, menu
   Set these before including (all optional):
   $pageTitle, $pageDescription, $bodyClass, $activePage
===================================================== */

$pageTitle = $pageTitle ?? 'Tonmoy - Personal Portfolio';
$pageDescription = $pageDescription ?? 'Personal portfolio of Tonmoy Singha: projects, services, experience and blog.';
$bodyClass = $bodyClass ?? '';
$activePage = $activePage ?? '';

/* Name shown in the page loader. Change it here if needed. */
$siteOwnerName = $siteOwnerName ?? 'Tonmoy';

if (!function_exists('site_esc')) {
    function site_esc($value)
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Builds a safe inline background-image style from a stored image path. */
if (!function_exists('site_bg_style')) {
    function site_bg_style($path)
    {
        $path = trim(str_replace(['"', '\\', "\r", "\n", '(', ')'], '', (string)$path));

        if ($path === '') {
            return '';
        }

        return site_esc('background-image:url("' . $path . '")');
    }
}

$siteNav = [
    'home'      => ['index.php', 'Home'],
    'portfolio' => ['portfolio.php', 'Portfolio'],
    'services'  => ['services.php', 'Services'],
    'blog'      => ['blog.php', 'Blog'],
    'contact'   => ['contacts.php', 'Contact'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= site_esc($pageTitle) ?></title>
    <meta name="description" content="<?= site_esc($pageDescription) ?>">
    <meta name="robots" content="index, follow">
    <script>document.documentElement.classList.add('js', 'is-loading');</script>
    <link rel="preload" href="vendor/fonts/chakra-petch-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="css/site.css">
    <link rel="icon" href="images/favicon.png">
</head>
<body class="<?= site_esc($bodyClass) ?>">
    <div class="preloader" data-preloader aria-hidden="true">
        <span class="preloader__half preloader__half--a"></span>
        <span class="preloader__half preloader__half--b"></span>
        <div class="preloader__inner">
            <img class="preloader__mark" src="images/logo.png" alt="" width="64" height="64">
            <div class="preloader__name">
                <span class="preloader__outline"><?= site_esc($siteOwnerName) ?></span>
                <span class="preloader__fill"><?= site_esc($siteOwnerName) ?></span>
                <span class="preloader__slash"></span>
            </div>
            <div class="preloader__bar"><span></span><b data-preloader-count>0%</b></div>
        </div>
    </div>

    <a class="skip-link" href="#content">Skip to content</a>

    <header class="site-header" data-header>
        <a class="brand" href="index.php">
            <img src="images/logo.png" alt="Tonmoy, home" width="46" height="46">
        </a>

        <nav class="main-nav" aria-label="Main">
            <ul>
                <?php foreach ($siteNav as $navKey => $navItem): ?>
                    <li>
                        <a href="<?= site_esc($navItem[0]) ?>"<?= $navKey === $activePage ? ' class="is-current" aria-current="page"' : '' ?>><?= site_esc($navItem[1]) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <div class="site-header__tools">
            <?php require __DIR__ . '/header-social.php'; ?>

            <button class="icon-btn" type="button" data-share-open aria-haspopup="dialog">
                <i class="fa-solid fa-share-nodes" aria-hidden="true"></i>
                <span>Share</span>
            </button>

            <button class="menu-btn" type="button" data-menu-open aria-controls="site-menu" aria-expanded="false">
                <span class="menu-btn__lines" aria-hidden="true"></span>
                <span>Menu</span>
            </button>
        </div>
    </header>

    <div class="menu-scrim" data-menu-close></div>
    <div class="menu-panel" id="site-menu" data-menu inert aria-label="Menu">
        <div class="menu-panel__top">
            <a class="menu-panel__logo" href="index.php"><img src="images/logo2.png" alt="Tonmoy"></a>
            <button class="close-btn" type="button" data-menu-close aria-label="Close menu">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <nav aria-label="Menu">
            <ul>
                <?php foreach ($siteNav as $navKey => $navItem): ?>
                    <li>
                        <a href="<?= site_esc($navItem[0]) ?>"<?= $navKey === $activePage ? ' class="is-current" aria-current="page"' : '' ?>>
                            <?= site_esc($navItem[1]) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <?php if (!empty($headerSocialLinks)): ?>
            <ul class="social-links" aria-label="Social profiles">
                <?php foreach ($headerSocialLinks as $menuSocial): ?>
                    <?php
                    $menuSocialUrl = trim((string)$menuSocial['link_url']);

                    if (
                        !filter_var($menuSocialUrl, FILTER_VALIDATE_URL) ||
                        !in_array(strtolower((string)parse_url($menuSocialUrl, PHP_URL_SCHEME)), ['http', 'https'], true)
                    ) {
                        continue;
                    }
                    ?>
                    <li>
                        <a href="<?= site_esc($menuSocialUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= site_esc($menuSocial['platform_name']) ?>">
                            <i class="<?= site_esc($menuSocial['icon_class']) ?>" aria-hidden="true"></i>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <main id="content">
