
<?php
require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$singleDb = (isset($pdo) && $pdo instanceof PDO)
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

/* =========================================================
   HELPERS
========================================================= */

function psEsc($v)
{
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function psAll($sql, $params = [])
{
    global $singleDb;

    if ($singleDb instanceof PDO) {
        $q = $singleDb->prepare($sql);
        $q->execute($params);

        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($singleDb instanceof mysqli) {
        $q = $singleDb->prepare($sql);

        if (!$q) {
            throw new RuntimeException($singleDb->error);
        }

        if ($params) {
            $types = '';

            foreach ($params as $v) {
                $types .= is_int($v) ? 'i' : 's';
            }

            $q->bind_param($types, ...$params);
        }

        $q->execute();

        return $q->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    throw new RuntimeException('Database connection unavailable');
}

function psSafeImage($s)
{
    return (
        is_string($s) &&
        preg_match(
            '~^images/[a-zA-Z0-9_./-]+\\.(?:jpg|jpeg|png|webp)$~i',
            $s
        ) &&
        strpos($s, '..') === false
    ) ? $s : '';
}

function psSafeUrl($s)
{
    return is_string($s) &&
        preg_match(
            '~^https?://[^\\s<>"\']+$~i',
            $s
        )
            ? $s
            : '#';
}

/* =========================================================
   REQUEST
========================================================= */

$projectId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
) ?: 0;

$project = null;
$detail = [];
$slides = [];
$accordions = [];
$previous = null;
$next = null;

/* =========================================================
   LOAD PROJECT DATA
========================================================= */

try {
    if ($projectId) {
        $project = psAll(
            'SELECT *
             FROM portfolio_projects
             WHERE id=? AND status=1',
            [$projectId]
        )[0] ?? null;
    }

    if ($project) {
        $detail = psAll(
            'SELECT *
             FROM portfolio_project_details
             WHERE project_id=?',
            [$projectId]
        )[0] ?? [];

        $slides = psAll(
            'SELECT *
             FROM portfolio_project_media
             WHERE project_id=? AND status=1
             ORDER BY sort_order,id',
            [$projectId]
        );

        $accordions = psAll(
            'SELECT *
             FROM portfolio_project_accordions
             WHERE project_id=? AND status=1
             ORDER BY sort_order,id',
            [$projectId]
        );

        if (!$slides && psSafeImage($project['image'])) {
            $slides = [
                [
                    'caption' => $project['title'],
                    'image' => $project['image'],
                    'media_type' => $project['media_type'],
                    'video_url' => $project['video_url']
                ]
            ];
        }

        $previous = psAll(
            'SELECT id,title
             FROM portfolio_projects
             WHERE status=1
             AND (
                 sort_order < ?
                 OR (sort_order = ? AND id < ?)
             )
             ORDER BY sort_order DESC,id DESC
             LIMIT 1',
            [
                (int)$project['sort_order'],
                (int)$project['sort_order'],
                $projectId
            ]
        )[0] ?? null;

        $next = psAll(
            'SELECT id,title
             FROM portfolio_projects
             WHERE status=1
             AND (
                 sort_order > ?
                 OR (sort_order = ? AND id > ?)
             )
             ORDER BY sort_order ASC,id ASC
             LIMIT 1',
            [
                (int)$project['sort_order'],
                (int)$project['sort_order'],
                $projectId
            ]
        )[0] ?? null;
    }
} catch (Throwable $e) {
    error_log('Portfolio Single: ' . $e->getMessage());
}

if (!$project) {
    http_response_code(404);
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = ($project ? $project['title'] . ' - ' : 'Project not found - ') . 'Tonmoy';
$bodyClass = 'page-project';
$activePage = 'portfolio';
require __DIR__ . '/includes/layout-top.php';
?>

        <?php if ($project): ?>
            <!-- Project images -->
            <section class="project-hero" aria-label="Project images">
                <?php
                $visibleSlides = [];

                foreach ($slides as $slide) {
                    if (psSafeImage($slide['image'])) {
                        $visibleSlides[] = $slide;
                    }
                }
                ?>
                <div class="carousel" data-carousel data-centre>
                    <?php if ($visibleSlides): ?>
                        <ul class="carousel__track" data-track role="list" tabindex="0" aria-label="Project images">
                            <?php foreach ($visibleSlides as $slide):
                                $slideImage = psSafeImage($slide['image']);
                                $slideCaption = $slide['caption'] ?: $project['title'];
                                $video = (
                                    $slide['media_type'] === 'video' &&
                                    psSafeUrl($slide['video_url']) !== '#'
                                );
                            ?>
                                <li class="shot" data-caption="<?= psEsc($slideCaption) ?>">
                                    <img src="<?= psEsc($slideImage) ?>" alt="<?= psEsc($slideCaption) ?>">
                                    <a href="<?= psEsc($video ? psSafeUrl($slide['video_url']) : $slideImage) ?>" class="zoom-btn" data-lightbox data-alt="<?= psEsc($slideCaption) ?>" aria-label="<?= $video ? 'Play video' : 'Enlarge image' ?>: <?= psEsc($slideCaption) ?>">
                                        <i class="fa-solid <?= $video ? 'fa-play' : 'fa-expand' ?>" aria-hidden="true"></i>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <div class="wrap project-hero__bar">
                        <div>
                            <h1><?= psEsc($project['title']) ?></h1>
                            <?php if (count($visibleSlides) > 1): ?>
                                <p data-caption-target aria-live="polite"><?= psEsc($visibleSlides[0]['caption'] ?: $project['title']) ?></p>
                            <?php endif; ?>
                        </div>

                        <?php if (count($visibleSlides) > 1): ?>
                            <div class="carousel__nav">
                                <div class="counter"><span data-current>01</span><span class="slash" aria-hidden="true"></span><span data-total><?= str_pad((string)count($visibleSlides), 2, '0', STR_PAD_LEFT) ?></span></div>
                                <button class="arrow-btn" type="button" data-prev aria-label="Previous image"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                                <button class="arrow-btn" type="button" data-next aria-label="Next image"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Project details -->
            <section class="sec" aria-label="Project details">
                <div class="rail" aria-hidden="true"><span class="slash"></span><?= psEsc(!empty($detail['section_subtitle']) ? $detail['section_subtitle'] : 'Project Details') ?></div>
                <div class="wrap">
                    <div class="detail-grid">
                        <aside class="detail-aside">
                            <h2><?= psEsc($detail['sidebar_title'] ?? 'Project Details') ?></h2>
                            <?php if (!empty($detail['sidebar_description'])): ?>
                                <p><?= psEsc($detail['sidebar_description']) ?></p>
                            <?php endif; ?>
                        </aside>

                        <div class="detail-main">
                            <h2>
                                <?= psEsc(($detail['content_heading'] ?? '') ?: $project['title']) ?>
                                <?php if (!empty($detail['content_highlight'])): ?>
                                    <span class="hl"><?= psEsc($detail['content_highlight']) ?></span>
                                <?php endif; ?>
                            </h2>

                            <?php if (!empty($detail['content_subheading'])): ?>
                                <h3><?= psEsc($detail['content_subheading']) ?></h3>
                            <?php endif; ?>

                            <?php foreach (['paragraph_one', 'paragraph_two'] as $f): ?>
                                <?php if (!empty($detail[$f])): ?>
                                    <p><?= nl2br(psEsc($detail[$f])) ?></p>
                                <?php endif; ?>
                            <?php endforeach; ?>

                            <?php if ($accordions): ?>
                                <div class="accordion">
                                    <?php foreach ($accordions as $i => $a): ?>
                                        <details<?= $i === 0 ? ' open' : '' ?>>
                                            <summary><?= psEsc($a['heading']) ?></summary>
                                            <div class="accordion__body">
                                                <p><?= nl2br(psEsc($a['body'])) ?></p>
                                            </div>
                                        </details>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (
                                !empty($detail['button_url']) &&
                                psSafeUrl($detail['button_url']) !== '#'
                            ): ?>
                                <div class="btn-row">
                                    <a href="<?= psEsc(psSafeUrl($detail['button_url'])) ?>" target="_blank" rel="noopener noreferrer" class="btn">
                                        <?= psEsc($detail['button_text'] ?: 'View project') ?>
                                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <nav class="pager" aria-label="More projects">
                        <div>
                            <?php if ($previous): ?>
                                <a href="portfolio-single.php?id=<?= (int)$previous['id'] ?>" class="pager__link">
                                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                                    <span><small>Previous project</small><strong><?= psEsc($previous['title']) ?></strong></span>
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="pager__mid"><a href="portfolio.php">All projects</a></div>
                        <div>
                            <?php if ($next): ?>
                                <a href="portfolio-single.php?id=<?= (int)$next['id'] ?>" class="pager__link pager__link--next">
                                    <span><small>Next project</small><strong><?= psEsc($next['title']) ?></strong></span>
                                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </nav>
                </div>
            </section>
        <?php else: ?>
            <!-- Project not found -->
            <header class="page-intro">
                <div class="wrap">
                    <a href="portfolio.php" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>All projects</a>
                    <h1>Project not found</h1>
                    <p>This project was removed or is not published. Pick another one from the portfolio.</p>
                    <div class="btn-row"><a href="portfolio.php" class="btn">Open portfolio</a></div>
                </div>
            </header>
            <div class="sec"></div>
        <?php endif; ?>

        <?php require __DIR__ . '/includes/cta.php'; ?>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
