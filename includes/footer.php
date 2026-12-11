<?php
/* =====================================================
   COMMON DYNAMIC FOOTER - DATABASE CONNECTION
===================================================== */

$footerDb = null;

if (isset($homeDb) && ($homeDb instanceof PDO || $homeDb instanceof mysqli)) {
    $footerDb = $homeDb;
} elseif (isset($pdo) && $pdo instanceof PDO) {
    $footerDb = $pdo;
} elseif (isset($conn) && $conn instanceof mysqli) {
    $footerDb = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $footerDb = $mysqli;
}

if (!$footerDb) {
    require_once __DIR__ . '/../admin/config.php';

    if (isset($pdo) && $pdo instanceof PDO) {
        $footerDb = $pdo;
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $footerDb = $conn;
    } elseif (isset($mysqli) && $mysqli instanceof mysqli) {
        $footerDb = $mysqli;
    }
}

/* =====================================================
   FOOTER DATA
===================================================== */

$footerData = null;
$footerSocialLinks = [];

try {
    if ($footerDb instanceof PDO) {
        $footerStmt = $footerDb->query(
            "SELECT *
             FROM footer_settings
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($footerStmt) {
            $footerData = $footerStmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($footerData) {
            $socialStmt = $footerDb->query(
                "SELECT platform_name, icon, link_url
                 FROM footer_social_links
                 WHERE status = 1
                 ORDER BY sort_order ASC, id ASC"
            );

            if ($socialStmt) {
                $footerSocialLinks = $socialStmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } elseif ($footerDb instanceof mysqli) {
        $footerResult = $footerDb->query(
            "SELECT *
             FROM footer_settings
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($footerResult) {
            $footerData = $footerResult->fetch_assoc();
        }

        if ($footerData) {
            $socialResult = $footerDb->query(
                "SELECT platform_name, icon, link_url
                 FROM footer_social_links
                 WHERE status = 1
                 ORDER BY sort_order ASC, id ASC"
            );

            if ($socialResult) {
                $footerSocialLinks = $socialResult->fetch_all(MYSQLI_ASSOC);
            }
        }
    }
} catch (Throwable $e) {
    error_log('Footer data loading failed: ' . $e->getMessage());
    $footerData = null;
    $footerSocialLinks = [];
}

/* =====================================================
   COMMON HELPER FUNCTIONS
===================================================== */

if (!function_exists('home_esc')) {
    function home_esc($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('footer_safe_url')) {
    function footer_safe_url($url)
    {
        $url = trim((string)$url);

        if ($url === '' || $url === '#') {
            return '#';
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return '#';
        }

        if (preg_match('~^(//|\\\\)~', $url)) {
            return '#';
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) {
            return preg_match('~^https?://~i', $url)
                ? $url
                : '#';
        }

        return $url;
    }
}

/* =====================================================
   FOOTER VARIABLES
===================================================== */

$footerBrand = trim((string)($footerData['brand_name'] ?? ''));
$footerWordmark = trim($footerBrand, " .") !== '' ? trim($footerBrand, " .") : 'Tonmoy';
$footerNav = $siteNav ?? [
    'home'      => ['index.php', 'Home'],
    'portfolio' => ['portfolio.php', 'Portfolio'],
    'services'  => ['services.php', 'Services'],
    'blog'      => ['blog.php', 'Blog'],
    'contact'   => ['contacts.php', 'Contact'],
];
?>
<?php if ($footerData): ?>
    <footer class="site-footer">
        <div class="footer-fx" aria-hidden="true">
            <span class="footer-fx__slashes"></span>
            <span class="footer-fx__glow"></span>
            <span class="footer-fx__glow footer-fx__glow--two"></span>
        </div>

        <div class="wrap footer-top">
            <a class="footer-brand" href="index.php">
                <img src="images/logo.png" alt="" width="72" height="72">
                <span><?= home_esc($footerBrand) ?></span>
            </a>

            <div class="footer-reach">
                <?php if (!empty($footerData['email'])): ?>
                    <a class="footer-reach__mail" href="mailto:<?= home_esc($footerData['email']) ?>"><?= home_esc($footerData['email']) ?></a>
                <?php endif; ?>
                <?php if (!empty($footerData['phone'])): ?>
                    <a class="footer-reach__phone" href="tel:<?= home_esc(preg_replace('/[^0-9+]/', '', $footerData['phone'])) ?>">
                        <i class="fa-solid fa-phone" aria-hidden="true"></i><?= home_esc($footerData['phone']) ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="wrap footer-grid">
            <div class="footer-col">
                <h2>
                    <span><?= home_esc($footerData['about_number'] ?? '01.') ?></span>
                    <?= home_esc($footerData['about_heading'] ?? 'About Me') ?>
                </h2>
                <p><?= nl2br(home_esc($footerData['about_description'] ?? '')) ?></p>

                <a href="<?= home_esc(footer_safe_url($footerData['portfolio_button_link'] ?? 'portfolio.php')) ?>" class="btn btn--ghost">
                    <?= home_esc($footerData['portfolio_button_text'] ?? 'My Portfolio') ?>
                </a>

                <?php if (!empty($footerSocialLinks)): ?>
                    <ul class="footer-social" aria-label="Social profiles">
                        <?php foreach ($footerSocialLinks as $social): ?>
                            <li>
                                <a href="<?= home_esc(footer_safe_url($social['link_url'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= home_esc($social['platform_name'] ?? '') ?>">
                                    <i class="<?= home_esc($social['icon'] ?? '') ?>" aria-hidden="true"></i>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <nav class="footer-col footer-links" aria-label="Footer">
                <h2>Pages</h2>
                <ul>
                    <?php foreach ($footerNav as $footerNavItem): ?>
                        <li><a href="<?= home_esc($footerNavItem[0]) ?>"><?= home_esc($footerNavItem[1]) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <div class="footer-col">
                <h2>
                    <span><?= home_esc($footerData['contact_number'] ?? '02.') ?></span>
                    <?= home_esc($footerData['contact_heading'] ?? 'Subscribe / Contacts') ?>
                </h2>
                <p><?= nl2br(home_esc($footerData['subscribe_description'] ?? '')) ?></p>

                <form class="subscribe" id="subscribe" action="subscribe.php" method="post" data-ajax data-sending="Subscribing...">
                    <div class="subscribe__row">
                        <label class="visually-hidden" for="subscribe-email">Email address</label>
                        <input
                            name="email"
                            id="subscribe-email"
                            placeholder="Your email"
                            spellcheck="false"
                            type="email"
                            maxlength="254"
                            autocomplete="email"
                            required
                        >
                        <button type="submit" class="btn">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            Subscribe
                        </button>
                    </div>

                    <label class="consent">
                        <input type="checkbox" name="subscribe_consent" value="1" required>
                        <span>I agree to receive email updates.</span>
                    </label>

                    <p class="form-note" data-form-note role="status" aria-live="polite"></p>
                </form>

                <?php if (!empty($footerData['address'])): ?>
                    <p class="footer-address">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <?= home_esc($footerData['address']) ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <div class="footer-wordmark" aria-hidden="true"><span><?= home_esc($footerWordmark) ?></span></div>

        <div class="subfooter">
            <div class="wrap">
                <p><?= home_esc($footerData['copyright_text'] ?? '') ?></p>
                <a href="#content" class="to-top" aria-label="Back to top">
                    <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </footer>

    <a class="contact-fab" data-contact-fab href="<?= home_esc(footer_safe_url($footerData['contact_button_link'] ?? 'contacts.php')) ?>">
        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
        <span><?= home_esc($footerData['contact_button_text'] ?? 'Get in Touch') ?></span>
    </a>
<?php endif; ?>
