<?php
require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$blogDb = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : ((isset($conn) && $conn instanceof mysqli)
        ? $conn
        : ((isset($mysqli) && $mysqli instanceof mysqli) ? $mysqli : null));

/* =========================================================
   HELPERS
========================================================= */

function bEsc($x)
{
    return htmlspecialchars((string)($x ?? ''), ENT_QUOTES, 'UTF-8');
}

function bRows($sql, $args = [])
{
    global $blogDb;

    if ($blogDb instanceof PDO) {
        $s = $blogDb->prepare($sql);
        $s->execute($args);

        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    $s = $blogDb->prepare($sql);

    if (!$s) {
        throw new RuntimeException($blogDb->error);
    }

    if ($args) {
        $types = '';

        foreach ($args as $v) {
            $types .= is_int($v) ? 'i' : 's';
        }

        $s->bind_param($types, ...$args);
    }

    $s->execute();

    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);

    $s->close();

    return $r;
}

if (!$blogDb) {
    http_response_code(500);
    exit('Database unavailable');
}

/* =========================================================
   LOAD BLOG DATA
========================================================= */

try {
    $settings = bRows('SELECT * FROM blog_settings WHERE id=1')[0] ?? [];
    $blogCta = bRows('SELECT * FROM blog_cta_settings WHERE id=1')[0] ?? [];
    $perPage = 3;
    $page = max(1, (int)($_GET['page'] ?? 1));

    $total = (int)(
        bRows('SELECT COUNT(*) AS n FROM blog_posts WHERE status=1')[0]['n'] ?? 0
    );

    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $posts = bRows(
        'SELECT *
         FROM blog_posts
         WHERE status=1
         ORDER BY sort_order,id
         LIMIT '
        . $perPage . ' OFFSET ' . $offset
    );

    $recent = bRows(
        'SELECT *
         FROM blog_posts
         WHERE status=1
         ORDER BY created_at DESC,id DESC
         LIMIT 4'
    );

    $postMedia = [];

    foreach ($posts as $post) {
        $postMedia[(int)$post['id']] = bRows(
            'SELECT image
             FROM blog_post_media
             WHERE post_id=?
             ORDER BY sort_order,id',
            [(int)$post['id']]
        );
    }
} catch (Throwable $e) {
    http_response_code(500);
    exit('Blog database error. Import blog_DYNAMIC.sql first.');
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = 'Blog - Tonmoy';
$bodyClass = 'page-blog';
$activePage = 'blog';
require __DIR__ . '/includes/layout-top.php';
?>

        <!-- Blog banner -->
        <section class="split split--media-right split--page" aria-label="Blog introduction">
            <div class="split__body">
                <span class="tag"><?= bEsc($settings['hero_label'] ?? 'My Blog') ?></span>
                <?php
                $heroHeading = trim($settings['hero_heading'] ?? 'My Last news and Updates');
                $formattedHeading = bEsc($heroHeading);

                $formattedHeading = preg_replace(
                    '/\bLAST NEWS\b/i',
                    '<span class="hl">$0</span>',
                    $formattedHeading
                );

                $formattedHeading = preg_replace(
                    '/\s+UPDATES\b/i',
                    '<br>UPDATES',
                    $formattedHeading
                );
                ?>
                <h1><?= $formattedHeading ?></h1>
                <?php if (!empty($settings['hero_description'])): ?>
                    <p><?= bEsc($settings['hero_description']) ?></p>
                <?php endif; ?>
                <a href="#posts" class="jump-link">Read the posts <i class="fa-solid fa-arrow-down" aria-hidden="true"></i></a>
            </div>
            <div class="split__media" style="<?= site_bg_style($settings['hero_background'] ?? '') ?>"></div>
        </section>

        <!-- Posts and sidebar -->
        <section class="sec" id="posts">
            <div class="rail" aria-hidden="true"><span class="slash"></span>Blog</div>
            <div class="wrap">
                <div class="blog-layout">
                    <div>
                        <?php foreach ($posts as $post): ?>
                            <?php
                            $url = 'blog-single.php?id=' . (int)$post['id'];
                            $slides = $postMedia[(int)$post['id']] ?? [];
                            ?>
                            <article class="post">
                                <h2 class="post__title"><a href="<?= bEsc($url) ?>"><?= bEsc($post['title']) ?></a></h2>

                                <div class="post__media">
                                    <?php if (count($slides) > 1): ?>
                                        <div class="carousel" data-carousel>
                                            <ul class="carousel__track" data-track role="list" tabindex="0" aria-label="Images for <?= bEsc($post['title']) ?>">
                                                <?php foreach ($slides as $slide): ?>
                                                    <li class="frame"><img src="<?= bEsc($slide['image']) ?>" alt="" loading="lazy"></li>
                                                <?php endforeach; ?>
                                            </ul>
                                            <div class="carousel__nav">
                                                <div class="counter"><span data-current>01</span><span class="slash" aria-hidden="true"></span><span data-total><?= str_pad((string)count($slides), 2, '0', STR_PAD_LEFT) ?></span></div>
                                                <button class="arrow-btn" type="button" data-prev aria-label="Previous image"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                                                <button class="arrow-btn" type="button" data-next aria-label="Next image"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                                            </div>
                                        </div>
                                    <?php elseif (!empty($slides[0]['image']) || !empty($post['featured_image'])): ?>
                                        <div class="frame"><img src="<?= bEsc($slides[0]['image'] ?? $post['featured_image']) ?>" alt="" loading="lazy"></div>
                                    <?php endif; ?>
                                </div>

                                <div class="post__body">
                                    <?php if (!empty($post['subtitle'])): ?>
                                        <h3><a href="<?= bEsc($url) ?>"><?= bEsc($post['subtitle']) ?></a></h3>
                                    <?php endif; ?>
                                    <p><?= nl2br(bEsc($post['excerpt'])) ?></p>
                                    <a href="<?= bEsc($url) ?>" class="btn">Read post<span class="visually-hidden">: <?= bEsc($post['title']) ?></span></a>
                                </div>
                            </article>
                        <?php endforeach; ?>

                        <?php if (!$posts): ?>
                            <p class="empty-note">No posts are published yet. New posts added in the admin panel will show here.</p>
                        <?php endif; ?>

                        <?php if ($pages > 1): ?>
                            <nav class="pager" aria-label="Blog pages">
                                <div>
                                    <?php if ($page > 1): ?>
                                        <a href="blog.php?page=<?= $page - 1 ?>#posts" class="pager__link">
                                            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                                            <span><small>Newer</small><strong>Previous page</strong></span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <div class="pager__mid">Page <?= $page ?> of <?= $pages ?></div>
                                <div>
                                    <?php if ($page < $pages): ?>
                                        <a href="blog.php?page=<?= $page + 1 ?>#posts" class="pager__link pager__link--next">
                                            <span><small>Older</small><strong>Next page</strong></span>
                                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </nav>
                        <?php endif; ?>
                    </div>

                    <aside class="sidebar" aria-label="Blog sidebar">
                        <div class="widget author">
                            <h2 class="widget__title">About the author</h2>
                            <?php if (!empty($settings['author_image'])): ?>
                                <img src="<?= bEsc($settings['author_image']) ?>" alt="">
                            <?php endif; ?>
                            <h3><?= bEsc($settings['author_name'] ?? '') ?></h3>
                            <p><?= bEsc($settings['author_description'] ?? '') ?></p>
                            <ul class="author__links" aria-label="Author profiles">
                                <li>
                                    <a href="<?= bEsc($settings['facebook_url'] ?? '#') ?>" target="_blank" rel="noopener">Facebook</a>
                                </li>
                                <li>
                                    <a href="<?= bEsc($settings['instagram_url'] ?? '#') ?>" target="_blank" rel="noopener">Instagram</a>
                                </li>
                                <li>
                                    <a href="<?= bEsc($settings['twitter_url'] ?? '#') ?>" target="_blank" rel="noopener">Twitter</a>
                                </li>
                            </ul>
                        </div>

                        <?php if ($recent): ?>
                            <div class="widget">
                                <h2 class="widget__title">Latest posts</h2>
                                <ul class="mini-posts">
                                    <?php foreach ($recent as $recentPost): ?>
                                        <li class="mini-post">
                                            <img src="<?= bEsc($recentPost['featured_image']) ?>" alt="" loading="lazy">
                                            <div>
                                                <a href="blog-single.php?id=<?= (int)$recentPost['id'] ?>"><?= bEsc($recentPost['title']) ?></a>
                                                <time datetime="<?= bEsc(date('c', strtotime($recentPost['created_at']))) ?>"><?= bEsc(date('d M Y', strtotime($recentPost['created_at']))) ?></time>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </aside>
                </div>
            </div>
        </section>

        <!-- Call to action -->
        <?php if (!empty($blogCta['status'])): ?>
            <section class="cta-band" aria-label="Call to action">
                <div class="wrap">
                    <h2><?= bEsc($blogCta['heading']) ?></h2>
                    <a href="<?= bEsc($blogCta['button_url']) ?>" class="btn"><?= bEsc($blogCta['button_text']) ?></a>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
