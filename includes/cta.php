<?php
/* =====================================================
   COMMON DYNAMIC CTA SECTION
===================================================== */

/* DATABASE CONNECTION */

$ctaDb = null;

if (isset($homeDb) && ($homeDb instanceof PDO || $homeDb instanceof mysqli)) {
    $ctaDb = $homeDb;
} elseif (isset($pdo) && $pdo instanceof PDO) {
    $ctaDb = $pdo;
} elseif (isset($conn) && $conn instanceof mysqli) {
    $ctaDb = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $ctaDb = $mysqli;
}

if (!$ctaDb) {
    require_once __DIR__ . '/../admin/config.php';

    if (isset($pdo) && $pdo instanceof PDO) {
        $ctaDb = $pdo;
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $ctaDb = $conn;
    } elseif (isset($mysqli) && $mysqli instanceof mysqli) {
        $ctaDb = $mysqli;
    }
}

/* FETCH ACTIVE CTA */

$ctaData = null;

try {
    if ($ctaDb instanceof PDO) {
        $ctaStmt = $ctaDb->query(
            "SELECT heading, button_text, button_link
             FROM home_cta_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($ctaStmt) {
            $ctaData = $ctaStmt->fetch(PDO::FETCH_ASSOC);
        }
    } elseif ($ctaDb instanceof mysqli) {
        $ctaResult = $ctaDb->query(
            "SELECT heading, button_text, button_link
             FROM home_cta_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($ctaResult) {
            $ctaData = $ctaResult->fetch_assoc();
        }
    }
} catch (Throwable $e) {
    error_log('CTA loading failed: ' . $e->getMessage());
    $ctaData = null;
}

/* SAFE OUTPUT */

if (!function_exists('cta_esc')) {
    function cta_esc($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('cta_safe_url')) {
    function cta_safe_url($url)
    {
        $url = trim((string)$url);

        if ($url === '' || $url === '#') {
            return '#';
        }

        if (preg_match('~^https?://[^\s]+$~i', $url)) {
            return $url;
        }

        if (preg_match('~^(?!/)[a-zA-Z0-9_./?#=&%-]+$~', $url)) {
            return $url;
        }

        return '#';
    }
}
?>

<?php if (!empty($ctaData)): ?>
    <section class="cta-band" aria-label="Call to action">
        <div class="wrap">
            <h2><?= cta_esc($ctaData['heading']) ?></h2>
            <a href="<?= cta_esc(cta_safe_url($ctaData['button_link'])) ?>" class="btn">
                <?= cta_esc($ctaData['button_text']) ?>
            </a>
        </div>
    </section>
<?php endif; ?>
