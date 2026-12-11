
<?php
require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$portfolioDb = isset($pdo) && $pdo instanceof PDO
    ? $pdo
    : (
        (isset($conn) && $conn instanceof mysqli)
            ? $conn
            : (
                (isset($mysqli) && $mysqli instanceof mysqli)
                    ? $mysqli
                    : null
            )
    );

$portfolioCategories = [];
$portfolioProjects = [];

/* =========================================================
   HELPERS
========================================================= */

function pgEscape($v)
{
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function pgImage($p)
{
    $p = (string)$p;

    return preg_match(
        '~^images/[a-zA-Z0-9_./-]+\.(?:jpg|jpeg|png|webp)$~i',
        $p
    ) && strpos($p, '..') === false
        ? $p
        : '';
}

function pgVideo($p)
{
    return filter_var($p, FILTER_VALIDATE_URL) &&
        preg_match(
            '~^https://(?:www\.)?(?:youtube\.com/watch\?|youtu\.be/|vimeo\.com/)~i',
            $p
        )
            ? $p
            : '';
}

/* =========================================================
   LOAD PORTFOLIO DATA
========================================================= */

try {
    if ($portfolioDb instanceof PDO) {
        $portfolioCategories = $portfolioDb->query(
            'SELECT id,name,slug
             FROM portfolio_categories
             WHERE status=1
             ORDER BY sort_order,id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $portfolioProjects = $portfolioDb->query(
            'SELECT p.*,
                GROUP_CONCAT(
                    c.slug
                    ORDER BY c.sort_order
                    SEPARATOR " "
                ) AS category_classes
             FROM portfolio_projects p
             LEFT JOIN portfolio_project_categories pc
                ON pc.project_id=p.id
             LEFT JOIN portfolio_categories c
                ON c.id=pc.category_id AND c.status=1
             WHERE p.status=1
             GROUP BY p.id
             ORDER BY p.sort_order,p.id'
        )->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($portfolioDb instanceof mysqli) {
        $r = $portfolioDb->query(
            'SELECT id,name,slug
             FROM portfolio_categories
             WHERE status=1
             ORDER BY sort_order,id'
        );

        if ($r) {
            $portfolioCategories = $r->fetch_all(MYSQLI_ASSOC);
        }

        $r = $portfolioDb->query(
            'SELECT p.*,
                GROUP_CONCAT(
                    c.slug
                    ORDER BY c.sort_order
                    SEPARATOR " "
                ) AS category_classes
             FROM portfolio_projects p
             LEFT JOIN portfolio_project_categories pc
                ON pc.project_id=p.id
             LEFT JOIN portfolio_categories c
                ON c.id=pc.category_id AND c.status=1
             WHERE p.status=1
             GROUP BY p.id
             ORDER BY p.sort_order,p.id'
        );

        if ($r) {
            $portfolioProjects = $r->fetch_all(MYSQLI_ASSOC);
        }
    }
} catch (Throwable $e) {
    error_log('Portfolio page: ' . $e->getMessage());
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = 'Portfolio - Tonmoy';
$bodyClass = 'page-portfolio';
$activePage = 'portfolio';
require __DIR__ . '/includes/layout-top.php';
?>

        <!-- Page intro and filters -->
        <header class="page-intro">
            <div class="wrap">
                <a href="index.php" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to home</a>
                <h1>Portfolio</h1>

                <?php if (!empty($portfolioProjects)): ?>
                    <div class="filter-bar" data-filter-bar role="group" aria-label="Filter projects by category">
                        <button type="button" class="filter-btn" data-filter="*" aria-pressed="true">All</button>
                        <?php foreach ($portfolioCategories as $category): ?>
                            <button type="button" class="filter-btn" data-filter="<?= pgEscape($category['slug']) ?>" aria-pressed="false"><?= pgEscape($category['name']) ?></button>
                        <?php endforeach; ?>
                        <span class="filter-count" data-filter-count aria-live="polite"><?= str_pad((string)count($portfolioProjects), 2, '0', STR_PAD_LEFT) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <!-- Project grid -->
        <section class="wrap" aria-label="Projects">
            <?php if (!empty($portfolioProjects)): ?>
                <ul class="work-grid" role="list">
                    <?php foreach ($portfolioProjects as $project):
                        $img = pgImage($project['image']);
                        $isVideo = ($project['media_type'] === 'video' && pgVideo($project['video_url']));
                        $media = (($project['media_type'] === 'video') ? pgVideo($project['video_url']) : '') ?: $img;
                        $classes = trim((string)($project['category_classes'] ?? ''));
                    ?>
                        <li class="work-tile<?= !empty($project['featured_layout']) ? ' work-tile--wide' : '' ?>" data-cats="<?= pgEscape($classes) ?>">
                            <?php if ($img !== ''): ?>
                                <img src="<?= pgEscape($img) ?>" alt="" loading="lazy">
                            <?php endif; ?>

                            <?php if ($media !== ''): ?>
                                <a href="<?= pgEscape($media) ?>" class="zoom-btn" data-lightbox data-alt="<?= pgEscape($project['title']) ?>" aria-label="<?= $isVideo ? 'Play video' : 'Enlarge image' ?>: <?= pgEscape($project['title']) ?>">
                                    <i class="fa-solid <?= $isVideo ? 'fa-play' : 'fa-expand' ?>" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>

                            <div class="work-tile__info">
                                <h2><a href="portfolio-single.php?id=<?= (int)$project['id'] ?>"><?= pgEscape($project['title']) ?></a></h2>
                                <?php
                                $projectTags = [];

                                foreach (['tag_one', 'tag_two'] as $tag) {
                                    if (trim((string)$project[$tag]) !== '') {
                                        $projectTags[] = $project[$tag];
                                    }
                                }
                                ?>
                                <?php if ($projectTags): ?>
                                    <ul class="chips">
                                        <?php foreach ($projectTags as $projectTag): ?>
                                            <li><?= pgEscape($projectTag) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="empty-note">No projects are published yet. Add one from the admin panel under Main Portfolio.</p>
            <?php endif; ?>
        </section>

        <?php require __DIR__ . '/includes/cta.php'; ?>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
