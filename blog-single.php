<?php
require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$db = isset($pdo) && $pdo instanceof PDO
    ? $pdo
    : (isset($conn) && $conn instanceof mysqli
        ? $conn
        : (isset($mysqli) && $mysqli instanceof mysqli ? $mysqli : null));

if (!$db) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

if ($db instanceof PDO) {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

/* =========================================================
   HELPERS
========================================================= */

function bssEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function bssRows($sql, $args = [])
{
    global $db;

    $stmt = $db->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('Query prepare failed.');
    }

    if ($stmt instanceof PDOStatement) {
        $stmt->execute($args);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($args) {
        $types = '';

        foreach ($args as $arg) {
            $types .= is_int($arg) ? 'i' : 's';
        }

        $stmt->bind_param($types, ...$args);
    }

    if (!$stmt->execute()) {
        throw new RuntimeException('Query failed.');
    }

    if ($stmt->field_count === 0) {
        $stmt->close();

        return [];
    }

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function bssOne($sql, $args = [])
{
    return bssRows($sql, $args)[0] ?? null;
}

function bssDate($date)
{
    $t = strtotime((string)$date);

    return $t ? date('d M Y, h:i a', $t) : '';
}

function bssVal($row, $keys, $default = '')
{
    foreach ($keys as $key) {
        if (!empty($row[$key])) {
            return $row[$key];
        }
    }

    return $default;
}

/* =========================================================
   SESSION AND CSRF TOKEN
========================================================= */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['blog_single_csrf'])) {
    $_SESSION['blog_single_csrf'] = bin2hex(random_bytes(32));
}

/* =========================================================
   LOAD POST DATA
========================================================= */

$postId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$postId = $postId && $postId > 0 ? $postId : 0;

$post = $postId
    ? bssOne(
        'SELECT *
         FROM blog_posts
         WHERE id=? AND status=1',
        [$postId]
    )
    : null;

$details = $post
    ? bssOne(
        'SELECT *
         FROM blog_post_details
         WHERE post_id=? AND status=1',
        [$postId]
    )
    : null;

if (!$post || !$details) {
    http_response_code(404);
    $notFound = true;
} else {
    $notFound = false;
}

$settings = bssOne('SELECT * FROM blog_settings WHERE id=1') ?? [];
$cta = bssOne('SELECT * FROM blog_cta_settings WHERE id=1') ?? [];

$slides = $notFound
    ? []
    : bssRows(
        'SELECT image
         FROM blog_post_media
         WHERE post_id=? AND status=1
         ORDER BY sort_order,id',
        [$postId]
    );

$recent = bssRows(
    'SELECT id,title,featured_image,created_at
     FROM blog_posts
     WHERE status=1
     ORDER BY created_at DESC,id DESC
     LIMIT 4'
);

$neighbors = bssRows(
    'SELECT id,title
     FROM blog_posts
     WHERE status=1
     ORDER BY sort_order,id'
);

/* =========================================================
   PREVIOUS / NEXT NAVIGATION
========================================================= */

$prev = null;
$next = null;
$idx = null;

foreach ($neighbors as $i => $n) {
    if ((int)$n['id'] === $postId) {
        $idx = $i;
        break;
    }
}

if ($idx !== null) {
    $prev = $neighbors[$idx - 1] ?? null;
    $next = $neighbors[$idx + 1] ?? null;
}

/* =========================================================
   COMMENTS
========================================================= */

$comments = $notFound
    ? []
    : bssRows(
        "SELECT id,parent_id,commenter_name,comment_text,created_at
         FROM blog_comments
         WHERE post_id=? AND status='approved'
         ORDER BY created_at,id",
        [$postId]
    );

$approvedIds = array_fill_keys(array_column($comments, 'id'), true);
$commentError = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'submit_comment'
) {
    if ($notFound) {
        http_response_code(404);
        $commentError = 'Post unavailable.';
    } elseif (!hash_equals(
        $_SESSION['blog_single_csrf'],
        (string)($_POST['csrf'] ?? '')
    )) {
        $commentError = 'Session expired. Refresh and retry.';
    } elseif (!empty($_POST['website'])) {
        $commentError = 'Unable to submit comment.';
    } elseif (
        !empty($_SESSION['blog_comment_last']) &&
        time() - $_SESSION['blog_comment_last'] < 30
    ) {
        $commentError = 'Please wait 30 seconds before posting another comment.';
    } else {
        $name = trim((string)($_POST['commenter_name'] ?? ''));
        $email = trim((string)($_POST['commenter_email'] ?? ''));
        $text = trim((string)($_POST['comment_text'] ?? ''));

        // Reply feature disabled — all new comments are top-level.
        $parent = 0;

        if (
            $name === '' ||
            mb_strlen($name) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 255 ||
            $text === '' ||
            mb_strlen($text) > 5000
        ) {
            $commentError = 'Please provide your name, a valid email and a comment (maximum 5000 characters).';
        } elseif ($parent && !isset($approvedIds[$parent])) {
            $commentError = 'The comment you are replying to is unavailable.';
        } else {
            try {
                bssRows(
                    'INSERT INTO blog_comments
                        (post_id,parent_id,commenter_name,commenter_email,comment_text,status)
                     VALUES (?,?,?,?,?,\'pending\')',
                    [$postId, $parent ?: null, $name, $email, $text]
                );

                $_SESSION['blog_comment_last'] = time();

                header('Location: blog-single.php?id=' . $postId . '&comment=pending#comments');
                exit;
            } catch (Throwable $e) {
                $commentError = 'Could not save comment. Please try again.';
            }
        }
    }
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = (!$notFound ? $post['title'] . ' - ' : 'Post not found - ') . 'Tonmoy';
$bodyClass = 'page-post';
$activePage = 'blog';
require __DIR__ . '/includes/layout-top.php';
?>

        <!-- Post header -->
        <header class="page-intro">
            <div class="wrap">
                <a href="blog.php" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>All posts</a>
                <?php if ($notFound): ?>
                    <h1>Post not found</h1>
                    <p>This post was removed or is not published yet.</p>
                    <div class="btn-row"><a href="blog.php" class="btn">Open the blog</a></div>
                <?php else: ?>
                    <h1 class="post-heading"><?= bssEsc($post['title']) ?></h1>
                    <?php if (!empty($post['created_at'])): ?>
                        <p><time datetime="<?= bssEsc(date('c', strtotime($post['created_at']))) ?>"><?= bssEsc(bssDate($post['created_at'])) ?></time></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </header>

        <!-- Post content, comments and sidebar -->
        <section class="sec sec--after-intro" aria-label="Post">
            <div class="rail" aria-hidden="true"><span class="slash"></span><?= bssEsc($settings['single_background_text'] ?? 'Blog Details') ?></div>
            <div class="wrap">
                <div class="blog-layout">
                    <div>
                        <?php if (!$notFound): ?>
                            <article>
                                <div class="post__media">
                                    <?php
                                    $postImages = [];

                                    if (!$slides && !empty($post['featured_image'])) {
                                        $postImages[] = $post['featured_image'];
                                    } else {
                                        foreach ($slides as $slide) {
                                            $postImages[] = $slide['image'];
                                        }
                                    }
                                    ?>
                                    <?php if (count($postImages) > 1): ?>
                                        <div class="carousel" data-carousel>
                                            <ul class="carousel__track" data-track role="list" tabindex="0" aria-label="Post images">
                                                <?php foreach ($postImages as $postImage): ?>
                                                    <li class="frame"><img src="<?= bssEsc($postImage) ?>" alt="<?= bssEsc($post['title']) ?>"></li>
                                                <?php endforeach; ?>
                                            </ul>
                                            <div class="carousel__nav">
                                                <div class="counter"><span data-current>01</span><span class="slash" aria-hidden="true"></span><span data-total><?= str_pad((string)count($postImages), 2, '0', STR_PAD_LEFT) ?></span></div>
                                                <button class="arrow-btn" type="button" data-prev aria-label="Previous image"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                                                <button class="arrow-btn" type="button" data-next aria-label="Next image"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                                            </div>
                                        </div>
                                    <?php elseif ($postImages): ?>
                                        <div class="frame"><img src="<?= bssEsc($postImages[0]) ?>" alt="<?= bssEsc($post['title']) ?>"></div>
                                    <?php endif; ?>
                                </div>

                                <div class="post__body article-text">
                                    <?php if (!empty($details['content_heading'])): ?>
                                        <h2><?= bssEsc($details['content_heading']) ?></h2>
                                    <?php endif; ?>
                                    <?php if (!empty($details['paragraph_one'])): ?>
                                        <p><?= nl2br(bssEsc($details['paragraph_one'])) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($details['blockquote'])): ?>
                                        <blockquote><p><?= nl2br(bssEsc($details['blockquote'])) ?></p></blockquote>
                                    <?php endif; ?>
                                    <?php if (!empty($details['paragraph_two'])): ?>
                                        <p><?= nl2br(bssEsc($details['paragraph_two'])) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($details['paragraph_three'])): ?>
                                        <p><?= nl2br(bssEsc($details['paragraph_three'])) ?></p>
                                    <?php endif; ?>
                                </div>
                            </article>

                            <section id="comments" class="comments" aria-labelledby="comments-title">
                                <h2 id="comments-title" class="comments__title">Comments <span>(<?= count($comments) ?>)</span></h2>

                                <?php if ($comments): ?>
                                    <ul class="comment-list">
                                        <?php foreach ($comments as $comment): ?>
                                            <li class="comment<?= !empty($comment['parent_id']) ? ' comment--reply' : '' ?>">
                                                <span class="comment__avatar"><i class="fa-solid fa-user" aria-hidden="true"></i></span>
                                                <div>
                                                    <cite class="comment__name"><?= bssEsc($comment['commenter_name']) ?></cite>
                                                    <time datetime="<?= bssEsc(date('c', strtotime($comment['created_at']))) ?>"><?= bssEsc(bssDate($comment['created_at'])) ?></time>
                                                    <p><?= nl2br(bssEsc($comment['comment_text'])) ?></p>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="empty-note empty-note--tight">No comments yet. Write the first one below.</p>
                                <?php endif; ?>

                                <div id="respond" class="reply-box">
                                    <h3>Leave a comment</h3>

                                    <?php if (isset($_GET['comment']) && $_GET['comment'] === 'pending'): ?>
                                        <p class="notice" role="status">Comment sent. It will appear here after approval.</p>
                                    <?php endif; ?>
                                    <?php if ($commentError): ?>
                                        <p class="notice notice--error" role="alert"><?= bssEsc($commentError) ?></p>
                                    <?php endif; ?>

                                    <form id="add-comment" method="post" action="blog-single.php?id=<?= $postId ?>#respond">
                                        <input type="hidden" name="action" value="submit_comment">
                                        <input type="hidden" name="csrf" value="<?= bssEsc($_SESSION['blog_single_csrf']) ?>">
                                        <div class="hp-field" aria-hidden="true">
                                            <label>Website <input name="website" tabindex="-1" autocomplete="off"></label>
                                        </div>

                                        <div class="form-grid">
                                            <div class="field">
                                                <label for="commenter_name">Name</label>
                                                <input id="commenter_name" name="commenter_name" type="text" required maxlength="150" autocomplete="name">
                                            </div>
                                            <div class="field">
                                                <label for="commenter_email">Email (not published)</label>
                                                <input id="commenter_email" name="commenter_email" type="email" required maxlength="255" autocomplete="email">
                                            </div>
                                            <div class="field field--full">
                                                <label for="comment_text">Comment</label>
                                                <textarea id="comment_text" name="comment_text" rows="5" required maxlength="5000"></textarea>
                                            </div>
                                        </div>

                                        <div class="form-actions">
                                            <button type="submit" class="btn">Post comment</button>
                                        </div>
                                    </form>
                                </div>
                            </section>
                        <?php endif; ?>

                        <nav class="pager" aria-label="More posts">
                            <div>
                                <?php if ($prev): ?>
                                    <a href="blog-single.php?id=<?= (int)$prev['id'] ?>" class="pager__link">
                                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                                        <span><small>Previous post</small><strong><?= bssEsc($prev['title']) ?></strong></span>
                                    </a>
                                <?php else: ?>
                                    <a href="blog.php" class="pager__link">
                                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                                        <span><small>Back to</small><strong>All posts</strong></span>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="pager__mid">
                                <?= $idx === null ? 'Blog' : 'Post ' . ($idx + 1) . ' of ' . count($neighbors) ?>
                            </div>
                            <div>
                                <?php if ($next): ?>
                                    <a href="blog-single.php?id=<?= (int)$next['id'] ?>" class="pager__link pager__link--next">
                                        <span><small>Next post</small><strong><?= bssEsc($next['title']) ?></strong></span>
                                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </nav>
                    </div>

                    <aside class="sidebar" aria-label="Blog sidebar">
                        <div class="widget author">
                            <h2 class="widget__title">About the author</h2>
                            <?php $authorImage = bssVal($settings, ['author_image', 'author_photo', 'about_author_image'], ''); ?>
                            <?php if ($authorImage !== ''): ?>
                                <img src="<?= bssEsc($authorImage) ?>" alt="">
                            <?php endif; ?>
                            <h3><?= bssEsc(bssVal($settings, ['author_name', 'about_author_name'], 'Tonmoy Singha')) ?></h3>
                            <p><?= bssEsc(bssVal($settings, ['author_description', 'author_bio', 'about_author_description'], '')) ?></p>
                            <ul class="author__links" aria-label="Author profiles">
                                <?php
                                $authorSocials = [
                                    'Facebook'  => $settings['facebook_url'] ?? '',
                                    'Instagram' => $settings['instagram_url'] ?? '',
                                    'Twitter'   => $settings['twitter_url'] ?? ''
                                ];

                                foreach ($authorSocials as $platform => $url):
                                    $url = trim((string)$url);
                                    $validUrl = filter_var($url, FILTER_VALIDATE_URL)
                                        && in_array(
                                            strtolower((string)parse_url($url, PHP_URL_SCHEME)),
                                            ['http', 'https'],
                                            true
                                        );

                                    if (!$validUrl) {
                                        continue;
                                    }
                                ?>
                                    <li><a href="<?= bssEsc($url) ?>" target="_blank" rel="noopener noreferrer"><?= bssEsc($platform) ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <?php if ($recent): ?>
                            <div class="widget">
                                <h2 class="widget__title">Latest posts</h2>
                                <ul class="mini-posts">
                                    <?php foreach ($recent as $recentPost): ?>
                                        <li class="mini-post">
                                            <img src="<?= bssEsc($recentPost['featured_image']) ?>" alt="" loading="lazy">
                                            <div>
                                                <a href="blog-single.php?id=<?= (int)$recentPost['id'] ?>"><?= bssEsc($recentPost['title']) ?></a>
                                                <time datetime="<?= bssEsc(date('c', strtotime($recentPost['created_at']))) ?>"><?= bssEsc(bssDate($recentPost['created_at'])) ?></time>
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
        <?php if (!empty($cta['status'])): ?>
            <section class="cta-band" aria-label="Call to action">
                <div class="wrap">
                    <h2><?= bssEsc($cta['heading'] ?? '') ?></h2>
                    <a href="<?= bssEsc($cta['button_url'] ?? 'contacts.php') ?>" class="btn"><?= bssEsc($cta['button_text'] ?? 'Get In Touch') ?></a>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
