
<?php
require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$servicesDb = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : ((isset($conn) && $conn instanceof mysqli)
        ? $conn
        : ((isset($mysqli) && $mysqli instanceof mysqli)
            ? $mysqli
            : null));

$servicesList = [];

/* =========================================================
   LOAD SERVICES
========================================================= */

try {
    if ($servicesDb instanceof PDO) {
        $stmt = $servicesDb->query(
            'SELECT title,tag_one,tag_two,tag_three,description,price,icon,background_image
             FROM portfolio_services
             WHERE status=1
             ORDER BY sort_order ASC,id ASC'
        );
        $servicesList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($servicesDb instanceof mysqli) {
        $rs = $servicesDb->query(
            'SELECT title,tag_one,tag_two,tag_three,description,price,icon,background_image
             FROM portfolio_services
             WHERE status=1
             ORDER BY sort_order ASC,id ASC'
        );

        if ($rs) {
            $servicesList = $rs->fetch_all(MYSQLI_ASSOC);
        }
    }
} catch (Throwable $e) {
    error_log('Services loading failed: ' . $e->getMessage());
}

/* =========================================================
   HELPERS
========================================================= */

function servicesEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function servicesImage($path)
{
    $path = (string)$path;

    return ($path !== '' && strpos($path, '..') === false && preg_match('~^[A-Za-z0-9_./-]+$~', $path)) ? $path : '';
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = 'Services - Tonmoy';
$bodyClass = 'page-services';
$activePage = 'services';
require __DIR__ . '/includes/layout-top.php';

$firstServiceBg = '';

foreach ($servicesList as $serviceRow) {
    $firstServiceBg = servicesImage($serviceRow['background_image']);

    if ($firstServiceBg !== '') {
        break;
    }
}
?>

        <!-- Services -->
        <section class="services" aria-labelledby="services-title">
            <div class="services__media" data-service-media style="<?= site_bg_style($firstServiceBg) ?>">
                <a href="index.php" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to home</a>
                <h1 id="services-title">My Services</h1>
            </div>

            <?php if (!empty($servicesList)): ?>
                <ul class="service-list">
                    <?php foreach ($servicesList as $serviceIndex => $service): ?>
                        <li class="service" data-service-bg="<?= servicesEsc(servicesImage($service['background_image'])) ?>">
                            <span class="icon-tile"><i class="<?= servicesEsc($service['icon']) ?>" aria-hidden="true"></i></span>
                            <h2><?= servicesEsc($service['title']) ?></h2>
                            <?php
                            $serviceTags = [];

                            foreach (['tag_one', 'tag_two', 'tag_three'] as $tag) {
                                if (trim((string)$service[$tag]) !== '') {
                                    $serviceTags[] = $service[$tag];
                                }
                            }
                            ?>
                            <?php if ($serviceTags): ?>
                                <ul class="chips">
                                    <?php foreach ($serviceTags as $serviceTag): ?>
                                        <li><?= servicesEsc($serviceTag) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <div class="service__more">
                                <p><?= nl2br(servicesEsc($service['description'])) ?></p>
                                <?php if (trim((string)$service['price']) !== ''): ?>
                                    <div class="service__price"><?= servicesEsc($service['price']) ?></div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="service-list">
                    <p class="empty-note">No services are listed yet. Add them from the admin panel under Services.</p>
                </div>
            <?php endif; ?>
        </section>

        <?php require __DIR__ . '/includes/cta.php'; ?>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
