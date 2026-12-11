<?php
/* ==========================================
   DYNAMIC HEADER SOCIAL LINKS
========================================== */

$headerSocialDb = null;
$headerSocialLinks = [];

if (isset($homeDb) && ($homeDb instanceof PDO || $homeDb instanceof mysqli)) {
    $headerSocialDb = $homeDb;
} elseif (isset($pdo) && $pdo instanceof PDO) {
    $headerSocialDb = $pdo;
} elseif (isset($conn) && $conn instanceof mysqli) {
    $headerSocialDb = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $headerSocialDb = $mysqli;
}

if (!$headerSocialDb) {
    require_once __DIR__ . '/../admin/config.php';

    if (isset($pdo) && $pdo instanceof PDO) {
        $headerSocialDb = $pdo;
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $headerSocialDb = $conn;
    } elseif (isset($mysqli) && $mysqli instanceof mysqli) {
        $headerSocialDb = $mysqli;
    }
}

/* ==========================================
   LOAD SOCIAL LINKS
========================================== */

try {
    $sql = "SELECT platform_name, icon_class, link_url
            FROM header_social_links
            WHERE status = 1
            ORDER BY sort_order ASC, id ASC";

    if ($headerSocialDb instanceof PDO) {
        $stmt = $headerSocialDb->query($sql);
        $headerSocialLinks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($headerSocialDb instanceof mysqli) {
        $result = $headerSocialDb->query($sql);

        if ($result) {
            $headerSocialLinks = $result->fetch_all(MYSQLI_ASSOC);
        }
    }
} catch (Throwable $e) {
    error_log('Header social links: ' . $e->getMessage());
}

/* ==========================================
   HELPERS
========================================== */

if (!function_exists('headerSocialEsc')) {
    function headerSocialEsc($value)
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}
?>

<?php if (!empty($headerSocialLinks)): ?>
    <ul class="social-links" aria-label="Social profiles">
        <?php foreach ($headerSocialLinks as $social): ?>
            <?php
            $url = trim((string)$social['link_url']);

            if (
                !filter_var($url, FILTER_VALIDATE_URL) ||
                !in_array(
                    strtolower((string)parse_url($url, PHP_URL_SCHEME)),
                    ['http', 'https'],
                    true
                )
            ) {
                continue;
            }
            ?>
            <li>
                <a href="<?= headerSocialEsc($url) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= headerSocialEsc($social['platform_name']) ?>">
                    <i class="<?= headerSocialEsc($social['icon_class']) ?>" aria-hidden="true"></i>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
