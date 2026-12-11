<?php
require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$contactDb = isset($pdo) && $pdo instanceof PDO
    ? $pdo
    : (isset($conn) && $conn instanceof mysqli
        ? $conn
        : (isset($mysqli) && $mysqli instanceof mysqli
            ? $mysqli
            : null));

$contactSettings = null;
$contactSocials = [];

/* =========================================================
   LOAD CONTACT DATA
========================================================= */

try {
    if ($contactDb instanceof PDO) {
        $contactSettings = $contactDb->query(
            'SELECT *
             FROM portfolio_contact_settings
             WHERE status=1
             ORDER BY id ASC
             LIMIT 1'
        )->fetch(PDO::FETCH_ASSOC);

        $contactSocials = $contactDb->query(
            'SELECT *
             FROM portfolio_contact_socials
             WHERE status=1
             ORDER BY sort_order,id'
        )->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($contactDb instanceof mysqli) {
        $r = $contactDb->query(
            'SELECT *
             FROM portfolio_contact_settings
             WHERE status=1
             ORDER BY id ASC
             LIMIT 1'
        );

        $contactSettings = $r ? $r->fetch_assoc() : null;

        $r = $contactDb->query(
            'SELECT *
             FROM portfolio_contact_socials
             WHERE status=1
             ORDER BY sort_order,id'
        );

        $contactSocials = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    }
} catch (Throwable $e) {
    error_log('Contact page load error: ' . $e->getMessage());
}

/* =========================================================
   HELPERS
========================================================= */

function pcFrontEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function pcFrontImage($v)
{
    return is_string($v)
        && strpos($v, '..') === false
        && preg_match('~^[A-Za-z0-9_./-]+$~', $v)
        ? $v
        : '';
}

function pcFrontMap($v)
{
    return is_string($v)
        && preg_match('~^https://www\.google\.com/maps(?:/embed)?\?[^\s]+$~i', $v)
        ? $v
        : 'https://www.google.com/maps?q=Bangladesh&output=embed';
}

function pcFrontLink($v)
{
    return is_string($v)
        && ($v === '#' || preg_match('~^https?://[^\s]+$~i', $v))
        ? $v
        : '#';
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = 'Contact - Tonmoy';
$bodyClass = 'page-contact';
$activePage = 'contact';
require __DIR__ . '/includes/layout-top.php';

$bannerButtonText = trim((string)($contactSettings['banner_button_text'] ?? ''));

if ($bannerButtonText === '') {
    $bannerButtonText = 'Send a message';
}
?>

        <!-- Contact banner -->
        <section class="split split--media-right split--page" aria-label="Contact introduction">
            <div class="split__body">
                <span class="tag"><?= pcFrontEsc($contactSettings['banner_subtitle'] ?? 'Reach Out') ?></span>
                <h1>
                    <?php
                    $heading = pcFrontEsc($contactSettings['banner_heading'] ?? 'My Contact Page');
                    $highlight = pcFrontEsc($contactSettings['banner_highlight'] ?? 'Contact');

                    if ($highlight !== '') {
                        $pos = stripos($heading, $highlight);

                        if ($pos !== false) {
                            $heading = substr_replace(
                                $heading,
                                '<span class="hl">' . substr($heading, $pos, strlen($highlight)) . '</span>',
                                $pos,
                                strlen($highlight)
                            );
                        }
                    }

                    echo $heading;
                    ?>
                </h1>
                <?php if (!empty($contactSettings['banner_description'])): ?>
                    <p><?= pcFrontEsc($contactSettings['banner_description']) ?></p>
                <?php endif; ?>
                <a href="#message-form" class="jump-link"><?= pcFrontEsc($bannerButtonText) ?> <i class="fa-solid fa-arrow-down" aria-hidden="true"></i></a>
            </div>
            <div class="split__media" style="<?= site_bg_style(pcFrontImage($contactSettings['banner_background'] ?? '')) ?>"></div>
        </section>

        <!-- Contact details, map and form -->
        <section class="sec" id="sec1">
            <div class="rail" aria-hidden="true"><span class="slash"></span><?= pcFrontEsc($contactSettings['section_label'] ?? 'Get in Touch') ?></div>
            <div class="wrap">
                <div>
                    <header class="sec-head">
                        <h2 class="sec-head__title"><?= pcFrontEsc($contactSettings['details_heading'] ?? 'Contact Details') ?></h2>
                        <?php if (!empty($contactSettings['details_description'])): ?>
                            <p class="sec-head__text"><?= pcFrontEsc($contactSettings['details_description']) ?></p>
                        <?php endif; ?>
                    </header>

                    <ul class="contact-cards" role="list">
                        <li class="contact-card">
                            <span class="icon-tile"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i></span>
                            <div>
                                <h3>Phone</h3>
                                <a href="tel:<?= pcFrontEsc(preg_replace('/[^0-9+]/', '', $contactSettings['phone'] ?? '')) ?>"><?= pcFrontEsc($contactSettings['phone'] ?? '') ?></a>
                            </div>
                        </li>
                        <li class="contact-card">
                            <span class="icon-tile"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span>
                            <div>
                                <h3>Location</h3>
                                <p><?= pcFrontEsc($contactSettings['location_text'] ?? '') ?></p>
                            </div>
                        </li>
                        <li class="contact-card">
                            <span class="icon-tile"><i class="fa-solid fa-envelope-open" aria-hidden="true"></i></span>
                            <div>
                                <h3>Email</h3>
                                <a href="mailto:<?= pcFrontEsc($contactSettings['email'] ?? '') ?>"><?= pcFrontEsc($contactSettings['email'] ?? '') ?></a>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="map">
                    <iframe src="<?= pcFrontEsc(pcFrontMap($contactSettings['map_url'] ?? '')) ?>" title="Map" allowfullscreen loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>

                <div class="two-col" id="message-form">
                    <div class="two-col__head">
                        <h2><?= pcFrontEsc($contactSettings['form_heading'] ?? 'Get In Touch') ?></h2>
                        <?php if (!empty($contactSettings['form_description'])): ?>
                            <p><?= pcFrontEsc($contactSettings['form_description']) ?></p>
                        <?php endif; ?>
                    </div>

                    <form action="contact-submit.php" method="post" name="contactform" id="contactform" data-ajax data-sending="Sending your message...">
                        <div class="hp-field" aria-hidden="true">
                            <label>Website <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
                        </div>

                        <div class="form-grid">
                            <div class="field">
                                <label for="name">Name</label>
                                <input type="text" name="name" id="name" required maxlength="150" autocomplete="name">
                            </div>
                            <div class="field">
                                <label for="email">Email</label>
                                <input type="email" name="email" id="email" required maxlength="190" autocomplete="email">
                            </div>
                            <div class="field">
                                <label for="phone">Phone</label>
                                <input type="tel" name="phone" id="phone" required maxlength="80" autocomplete="tel">
                            </div>
                            <div class="field">
                                <label for="subject">Subject</label>
                                <input type="text" name="subject" id="subject" required maxlength="200">
                            </div>
                            <div class="field field--full">
                                <label for="comments">Message</label>
                                <textarea name="comments" id="comments" rows="6" required maxlength="12000"></textarea>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn" id="submit">
                                Send message <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            </button>
                            <p class="form-note" id="message" data-form-note role="status" aria-live="polite"></p>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <!-- Social links -->
        <section class="cta-band" aria-label="Find me online">
            <div class="wrap">
                <h2><?= pcFrontEsc($contactSettings['cta_heading'] ?? "Let's Build Something Amazing Together") ?></h2>
                <?php if (!empty($contactSocials)): ?>
                    <ul class="social-links" aria-label="Social profiles">
                        <?php foreach ($contactSocials as $social): ?>
                            <li>
                                <a href="<?= pcFrontEsc(pcFrontLink($social['url'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= pcFrontEsc($social['platform']) ?>">
                                    <i class="<?= pcFrontEsc($social['icon']) ?>" aria-hidden="true"></i>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
