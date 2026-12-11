<?php
include('config.php');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$dbBlog = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : ((isset($conn) && $conn instanceof mysqli)
        ? $conn
        : ((isset($mysqli) && $mysqli instanceof mysqli) ? $mysqli : null));

if (!$dbBlog) {
    exit('Database unavailable');
}

function blogEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function blogSql($sql, $params = [])
{
    global $dbBlog;

    $s = $dbBlog->prepare($sql);

    if (!$s) {
        throw new RuntimeException('SQL prepare failed');
    }

    if ($dbBlog instanceof PDO) {
        $s->execute($params);
        return $s;
    }

    if ($params) {
        $t = '';

        foreach ($params as $v) {
            $t .= is_int($v) ? 'i' : 's';
        }

        $s->bind_param($t, ...$params);
    }

    if (!$s->execute()) {
        throw new RuntimeException($s->error);
    }

    return $s;
}

function blogAll($sql, $params = [])
{
    $s = blogSql($sql, $params);

    return $s instanceof PDOStatement
        ? $s->fetchAll(PDO::FETCH_ASSOC)
        : $s->get_result()->fetch_all(MYSQLI_ASSOC);
}

function blogOne($sql, $params = [])
{
    return blogAll($sql, $params)[0] ?? null;
}

function blogUpload($key)
{
    if (empty($_FILES[$key]['name'])) {
        return '';
    }

    $f = $_FILES[$key];

    if (
        $f['error'] !== UPLOAD_ERR_OK ||
        $f['size'] > 5 * 1024 * 1024 ||
        $f['size'] <= 0
    ) {
        throw new RuntimeException('Upload an image under 5 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);

    $ext = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ][$mime] ?? null;

    if (!$ext || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException('JPG, PNG or WEBP only.');
    }

    $dir = __DIR__ . '/../images/blog/';

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Cannot create blog image directory.');
    }

    $name = 'blog-' . bin2hex(random_bytes(12)) . '.' . $ext;

    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        throw new RuntimeException('Image upload failed.');
    }

    return 'images/blog/' . $name;
}

function blogDeleteOldImage($oldPath, $newPath)
{
    $oldPath = (string) $oldPath;
    $newPath = (string) $newPath;

    if ($oldPath === '' || $oldPath === $newPath) {
        return;
    }

    $prefix = 'images/blog/';

    // Only delete images from the managed blog folder.
    if (strpos($oldPath, $prefix) !== 0) {
        return;
    }

    $fileName = substr($oldPath, strlen($prefix));

    // Prevent deleting files outside the upload directory.
    if (
        $fileName === '' ||
        basename($fileName) !== $fileName ||
        !preg_match('/^blog-[a-f0-9]{24}\.(jpg|png|webp)$/', $fileName)
    ) {
        return;
    }
    // Check whether this image is still used anywhere.
    foreach ([
        ['blog_settings', 'hero_background'],
        ['blog_settings', 'author_image'],
        ['blog_posts', 'featured_image'],
        ['blog_post_media', 'image']
    ] as $ref) {
        $row = blogOne(
            "SELECT COUNT(*) AS total FROM {$ref[0]} WHERE {$ref[1]}=?",
            [$oldPath]
        );

        if ((int)($row['total'] ?? 0) > 0) {
            return;
        }
    }
    $filePath = __DIR__ . '/../images/blog/' . $fileName;

    if (is_file($filePath)) {
        unlink($filePath);
    }
}

if (empty($_SESSION['blog_csrf'])) {
    $_SESSION['blog_csrf'] = bin2hex(random_bytes(32));
}

$blogError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['blog_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Invalid form token.');
        }

        $action = (string)($_POST['action'] ?? '');
        $id = max(0, (int)($_POST['id'] ?? 0));

        if ($action === 'blog_cta') {
            $heading = trim((string)($_POST['cta_heading'] ?? ''));
            $buttonText = trim((string)($_POST['cta_button_text'] ?? ''));
            $buttonUrl = trim((string)($_POST['cta_button_url'] ?? ''));
            $status = isset($_POST['cta_status']) ? 1 : 0;

            if ($heading === '' || $buttonText === '') {
                throw new RuntimeException('CTA heading and button text required.');
            }

            if (
                $buttonUrl === '' ||
                !preg_match(
                    '~^(?:https?://[^\s]+|/[a-zA-Z0-9/_?&=%#.-]+|[a-zA-Z0-9_-]+\.php(?:[?#][^\s]*)?)$~i',
                    $buttonUrl
                )
            ) {
                throw new RuntimeException('Invalid CTA button URL.');
            }

            blogSql(
                'INSERT INTO blog_cta_settings
                (id, heading, button_text, button_url, status)
                VALUES (1, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                heading=VALUES(heading),
                button_text=VALUES(button_text),
                button_url=VALUES(button_url),
                status=VALUES(status)',
                [$heading, $buttonText, $buttonUrl, $status]
            );
        } elseif ($action === 'settings') {
            $fields = [
                'hero_heading',
                'hero_description',
                'hero_label',
                'author_name',
                'author_description',
                'facebook_url',
                'instagram_url',
                'twitter_url',
                'single_background_text'
            ];

            $values = [];

            foreach ($fields as $k) {
                $values[] = trim((string)($_POST[$k] ?? ''));
            }

            foreach (['facebook_url', 'instagram_url', 'twitter_url'] as $key) {
                $v = trim((string)($_POST[$key] ?? ''));

                if ($v !== '' && !filter_var($v, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException('Social links must be full URLs.');
                }
            }

            $old = blogOne('SELECT * FROM blog_settings WHERE id=1');

            $bg = blogUpload('hero_upload')
                ?: ($old['hero_background'] ?? 'images/bg/27.jpg');

            $avatar = blogUpload('author_upload')
                ?: ($old['author_image'] ?? 'images/avatar/7.jpg');

            $values[] = $bg;
            $values[] = $avatar;

            blogSql(
                'UPDATE blog_settings SET
                    hero_heading=?,
                    hero_description=?,
                    hero_label=?,
                    author_name=?,
                    author_description=?,
                    facebook_url=?,
                    instagram_url=?,
                    twitter_url=?,
                    single_background_text=?,
                    hero_background=?,
                    author_image=?
                 WHERE id=1',
                $values
            );

            // Delete replaced Hero and Author images after database update.
            if ($old) {
                if ($bg !== ($old['hero_background'] ?? '')) {
                    blogDeleteOldImage($old['hero_background'] ?? '', $bg);
                }

                if ($avatar !== ($old['author_image'] ?? '')) {
                    blogDeleteOldImage($old['author_image'] ?? '', $avatar);
                }
            }
        } elseif ($action === 'post') {
            $old = $id
                ? blogOne('SELECT * FROM blog_posts WHERE id=?', [$id])
                : null;

            if ($id && !$old) {
                throw new RuntimeException('Post not found.');
            }

            $title = trim((string)($_POST['title'] ?? ''));

            if ($title === '') {
                throw new RuntimeException('Post title is required.');
            }

            $image = blogUpload('featured_upload')
                ?: ($old['featured_image'] ?? '');

            if (!$image) {
                throw new RuntimeException('Upload a featured image.');
            }

            $values = [
                $title,
                trim((string)($_POST['subtitle'] ?? '')),
                trim((string)($_POST['excerpt'] ?? '')),
                $image,
                max(0, (int)($_POST['sort_order'] ?? 0)),
                isset($_POST['status']) ? 1 : 0
            ];

            if ($id) {
                blogSql(
                    'UPDATE blog_posts SET title=?,subtitle=?,excerpt=?,featured_image=?,sort_order=?,status=? WHERE id=?',
                    array_merge($values, [$id])
                );
            } else {
                blogSql(
                    'INSERT INTO blog_posts(title,subtitle,excerpt,featured_image,sort_order,status) VALUES(?,?,?,?,?,?)',
                    $values
                );
            }

            // Remove old featured image after successful replacement.
            if (
                $old &&
                $image !== ($old['featured_image'] ?? '')
            ) {
                blogDeleteOldImage(
                    $old['featured_image'] ?? '',
                    $image
                );
            }
        } elseif (in_array($action, ['duplicate_post', 'toggle_post', 'delete_post'], true) && $id) {
            $old = blogOne('SELECT * FROM blog_posts WHERE id=?', [$id]);

            if (!$old) {
                throw new RuntimeException('Post not found.');
            }

            if ($action === 'delete_post') {
                blogSql('DELETE FROM blog_posts WHERE id=?', [$id]);
            } elseif ($action === 'toggle_post') {
                blogSql('UPDATE blog_posts SET status=1-status WHERE id=?', [$id]);
            } else {
                $next = (int)(blogOne(
                    'SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM blog_posts'
                )['n']);

                blogSql(
                    'INSERT INTO blog_posts(title,subtitle,excerpt,featured_image,sort_order,status) VALUES(?,?,?,?,?,?)',
                    [
                        $old['title'],
                        $old['subtitle'],
                        $old['excerpt'],
                        $old['featured_image'],
                        $next,
                        (int)$old['status']
                    ]
                );

                $new = (int)(blogOne(
                    'SELECT MAX(id) AS n FROM blog_posts'
                )['n']);

                foreach (
                    blogAll(
                        'SELECT image,sort_order FROM blog_post_media WHERE post_id=? ORDER BY sort_order,id',
                        [$id]
                    ) as $slide
                ) {
                    blogSql(
                        'INSERT INTO blog_post_media(post_id,image,sort_order) VALUES(?,?,?)',
                        [
                            $new,
                            $slide['image'],
                            (int)$slide['sort_order']
                        ]
                    );
                }
            }
        } elseif ($action === 'slide') {
            $postId = (int)($_POST['post_id'] ?? 0);

            if (!blogOne('SELECT id FROM blog_posts WHERE id=?', [$postId])) {
                throw new RuntimeException('Select a blog post.');
            }

            $old = $id
                ? blogOne(
                    'SELECT * FROM blog_post_media WHERE id=? AND post_id=?',
                    [$id, $postId]
                )
                : null;

            if ($id && !$old) {
                throw new RuntimeException('Slide not found.');
            }

            $image = blogUpload('slide_upload')
                ?: ($old['image'] ?? '');

            if (!$image) {
                throw new RuntimeException('Choose a slide image.');
            }

            $order = max(0, (int)($_POST['sort_order'] ?? 0));

            if ($id) {
                blogSql(
                    'UPDATE blog_post_media SET image=?,sort_order=? WHERE id=? AND post_id=?',
                    [$image, $order, $id, $postId]
                );
            } else {
                blogSql(
                    'INSERT INTO blog_post_media(post_id,image,sort_order) VALUES(?,?,?)',
                    [$postId, $image, $order]
                );
            }
            // Delete old slide image after successful replacement.
            if (
                $old &&
                $image !== ($old['image'] ?? '')
            ) {
                blogDeleteOldImage(
                    $old['image'] ?? '',
                    $image
                );
            }
        } elseif (in_array($action, ['delete_slide', 'duplicate_slide'], true) && $id) {
            $postId = (int)($_POST['post_id'] ?? 0);

            $old = blogOne(
                'SELECT * FROM blog_post_media WHERE id=? AND post_id=?',
                [$id, $postId]
            );

            if (!$old) {
                throw new RuntimeException('Slide not found.');
            }

            if ($action === 'delete_slide') {
                blogSql(
                    'DELETE FROM blog_post_media WHERE id=? AND post_id=?',
                    [$id, $postId]
                );
            } else {
                $next = (int)blogOne(
                    'SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM blog_post_media WHERE post_id=?',
                    [$postId]
                )['n'];

                blogSql(
                    'INSERT INTO blog_post_media(post_id,image,sort_order) VALUES(?,?,?)',
                    [$postId, $old['image'], $next]
                );
            }
        } else {
            throw new RuntimeException('Unknown action.');
        }

        $redirect = 'portfolio-blog.php?saved=1';

        if (isset($postId) && $postId) {
            $redirect .= '&post_id=' . $postId;
        }

        header('Location: ' . $redirect);
        exit;
    } catch (Throwable $e) {
        $blogError = $e->getMessage();
    }
}

$blogCta = [];

try {
    $blogCta = blogOne(
        'SELECT * FROM blog_cta_settings WHERE id=1'
    ) ?? [];

    $settings = blogOne(
        'SELECT * FROM blog_settings WHERE id=1'
    ) ?? [];

    $posts = blogAll(
        'SELECT * FROM blog_posts ORDER BY sort_order,id'
    );

    $editPost = isset($_GET['edit'])
        ? blogOne(
            'SELECT * FROM blog_posts WHERE id=?',
            [(int)$_GET['edit']]
        )
        : null;

    $selectedPost = max(
        0,
        (int)($_GET['post_id'] ?? ($editPost['id'] ?? 0))
    );

    $slides = $selectedPost
        ? blogAll(
            'SELECT * FROM blog_post_media WHERE post_id=? ORDER BY sort_order,id',
            [$selectedPost]
        )
        : [];

    $editSlide = isset($_GET['edit_slide'])
        ? blogOne(
            'SELECT * FROM blog_post_media WHERE id=? AND post_id=?',
            [(int)$_GET['edit_slide'], $selectedPost]
        )
        : null;
} catch (Throwable $e) {
    $blogError = $e->getMessage() . ' (Import blog_DYNAMIC.sql first.)';

    $settings = [];
    $posts = [];
    $editPost = null;
    $selectedPost = 0;
    $slides = [];
    $editSlide = null;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Tonmoy | Portfolio Admin</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        .blog-preview {
            display: block;
            max-width: 210px;
            max-height: 130px;
            object-fit: contain;
            margin-top: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 4px;
        }

        .blog-table-image {
            width: 82px;
            height: 56px;
            object-fit: cover;
            border-radius: 4px;
        }

        .blog-switch-row {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
        }

        .blog-switch {
            appearance: none;
            -webkit-appearance: none;
            width: 52px;
            height: 26px;
            background: #cbd5e1;
            border-radius: 26px;
            border: 0;
            position: relative;
            cursor: pointer;
            margin: 0;
        }

        .blog-switch:before {
            content: "";
            position: absolute;
            top: 2px;
            left: 2px;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #fff;
            transition: transform .2s;
        }

        .blog-switch:checked {
            background: #22c55e;
        }

        .blog-switch:checked:before {
            transform: translateX(26px);
        }

        .blog-status-text {
            font-weight: 600;
        }

        .blog-state.on {
            color: #16a34a;
            font-weight: 600;
        }

        .blog-state.off {
            color: #64748b;
            font-weight: 600;
        }
    </style>

    <!-- Pastel mesh theme -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700&family=Manrope:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="css/admin-theme.css">
</head>
<body>
    <div class="container-scroller">
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo me-5" href="index.php">
                    <img src="images/logo.png" class="me-2" alt="logo"/>
                </a>
                <a class="navbar-brand brand-logo-mini" href="index.php">
                    <img src="images/logo-mini.png" alt="logo"/>
                </a>
            </div>

            <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
                <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                    <span class="fa-solid fa-bars"></span>
                </button>
                <ul class="navbar-nav navbar-nav-right">
                    <li class="nav-item">
                        <a class="tp-viewsite" href="../index.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i><span>View site</span></a>
                    </li>
                    <li class="nav-item nav-profile dropdown">
                        <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
                        </div>
                    </li>
                </ul>
                <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
                    <span class="fa-solid fa-bars"></span>
                </button>
            </div>
        </nav>

        <div class="container-fluid page-body-wrapper">
            <nav class="sidebar sidebar-offcanvas" id="sidebar">
                <ul class="nav" id="sidebarMenu">

                    <!-- Dashboard -->
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">
                            <i class="fa-solid fa-gauge-high menu-icon"></i>
                            <span class="menu-title">Dashboard</span>
                        </a>
                    </li>

                    <!-- Portfolio Home -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-home.php">
                            <i class="fa-solid fa-house menu-icon"></i>
                            <span class="menu-title">Portfolio Home</span>
                        </a>
                    </li>

                    <!-- Main Admin Portfolio -->
                    <li class="nav-item">
                        <a class="nav-link" href="main-portfolio.php">
                            <i class="fa-solid fa-briefcase menu-icon"></i>
                            <span class="menu-title">Portfolio</span>
                        </a>
                    </li>

                    <!-- Main Admin Portfolio Single -->
                    <li class="nav-item">
                        <a class="nav-link" href="main-portfolio-single.php">
                            <i class="fa-solid fa-file-lines menu-icon"></i>
                            <span class="menu-title">Portfolio Single</span>
                        </a>
                    </li>

                    <!-- Portfolio Services -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-services.php">
                            <i class="fa-solid fa-layer-group menu-icon"></i>
                            <span class="menu-title">Portfolio Services</span>
                        </a>
                    </li>

                    <!-- Portfolio Contact -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-contact.php">
                            <i class="fa-solid fa-address-book menu-icon"></i>
                            <span class="menu-title">Portfolio Contact</span>
                        </a>
                    </li>

                    <!-- Portfolio Blog -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-blog.php">
                            <i class="fa-solid fa-newspaper menu-icon"></i>
                            <span class="menu-title">Portfolio Blog</span>
                        </a>
                    </li>

                    <!-- Portfolio Blog Single -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-blog-single.php">
                            <i class="fa-solid fa-file-pen menu-icon"></i>
                            <span class="menu-title">Portfolio Blog Single</span>
                        </a>
                    </li>

                    <!-- Portfolio Footer -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-footer.php">
                            <i class="fa-solid fa-shoe-prints menu-icon"></i>
                            <span class="menu-title">Portfolio Footer</span>
                        </a>
                    </li>

                    <!-- Portfolio Header Social -->
                    <li class="nav-item">
                        <a class="nav-link" href="portfolio-header-social.php">
                            <i class="fa-solid fa-share-nodes menu-icon"></i>
                            <span class="menu-title">Portfolio Header Social</span>
                        </a>
                    </li>

                    <!-- Logout -->
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fa-solid fa-right-from-bracket menu-icon"></i>
                            <span class="menu-title">Logout</span>
                        </a>
                    </li>

                </ul>
            </nav>

            <div class="main-panel">
                <div class="content-wrapper">
                    <h3 class="mb-4">Portfolio Blog Management</h3>
                    <?php if ($blogError): ?>
                        <div class="alert alert-danger">
                            <?= blogEsc($blogError) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_GET['saved'])): ?>
                        <div class="alert alert-success">Changes saved successfully.</div>
                    <?php endif; ?>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4><i class="fa-solid fa-blog"></i><i class="fa-solid fa-user-pen"></i> Blog Hero &amp; Author Settings</h4>
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf" value="<?= blogEsc($_SESSION['blog_csrf']) ?>">
                                <input type="hidden" name="action" value="settings">
                                <div class="row">
                                    <?php foreach ([
                                        'hero_heading' => 'Hero Heading',
                                        'hero_description' => 'Hero Description',
                                        'hero_label' => 'Hero Label',
                                        'author_name' => 'Author Name',
                                        'author_description' => 'Author Description',
                                        'facebook_url' => 'Facebook URL',
                                        'instagram_url' => 'Instagram URL',
                                        'twitter_url' => 'Twitter URL',
                                        'single_background_text' => 'Blog Single Background Text'
                                    ] as $key => $label): ?>

                                        <div class="<?= $key === 'single_background_text' ? 'col-12' : 'col-md-6' ?> mb-3">
                                            <label><?= blogEsc($label) ?></label>
                                            <?php if (str_contains($key, 'description')): ?>
                                                <textarea class="form-control" name="<?= $key ?>" rows="3"><?= blogEsc($settings[$key] ?? '') ?></textarea>
                                            <?php else: ?>
                                                <input class="form-control" name="<?= $key ?>" value="<?= blogEsc($settings[$key] ?? '') ?>">
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>

                                    <!-- Hero Background and Author Image -->
                                    <div class="col-12 mb-3">
                                        <div class="row">

                                            <!-- Hero Background -->
                                            <div class="col-md-6 mb-3">
                                                <label>Hero Background (max 5 MB)</label>

                                                <input
                                                    type="file"
                                                    class="form-control blog-upload"
                                                    name="hero_upload"
                                                    accept="image/jpeg,image/png,image/webp"
                                                >

                                                <img
                                                    class="blog-preview"
                                                    src="../<?= blogEsc($settings['hero_background'] ?? '') ?>"
                                                    alt="Hero Background"
                                                >
                                            </div>

                                            <!-- Author Image -->
                                            <div class="col-md-6 mb-3">
                                                <label>Author Image (max 5 MB)</label>

                                                <input
                                                    type="file"
                                                    class="form-control blog-upload"
                                                    name="author_upload"
                                                    accept="image/jpeg,image/png,image/webp"
                                                >

                                                <img
                                                    class="blog-preview"
                                                    src="../<?= blogEsc($settings['author_image'] ?? '') ?>"
                                                    alt="Author Image"
                                                >
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-floppy-disk"></i>Save Blog Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Blog CTA Settings Start -->
                    <div class="card mb-4">
                        <div class="card-body">

                            <h4 class="card-title">
                                <i class="fa-solid fa-bullhorn"></i>
                                Blog CTA Settings
                            </h4>

                            <form method="post">

                                <input type="hidden"
                                    name="csrf"
                                    value="<?= blogEsc($_SESSION['blog_csrf']) ?>">

                                <input type="hidden"
                                    name="action"
                                    value="blog_cta">

                                <div class="row">

                                    <div class="col-12 mb-3">
                                        <label>CTA Heading</label>
                                        <input
                                            type="text"
                                            name="cta_heading"
                                            class="form-control"
                                            required
                                            value="<?= blogEsc($blogCta['heading'] ?? '') ?>"
                                        >
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label>Button Text</label>
                                        <input
                                            type="text"
                                            name="cta_button_text"
                                            class="form-control"
                                            required
                                            value="<?= blogEsc($blogCta['button_text'] ?? '') ?>"
                                        >
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label>Button URL</label>
                                        <input
                                            type="text"
                                            name="cta_button_url"
                                            class="form-control"
                                            required
                                            value="<?= blogEsc($blogCta['button_url'] ?? '') ?>"
                                        >
                                    </div>

                                    <div class="col-12 mb-3">
                                        <label class="blog-switch-row">
                                            <input
                                                type="checkbox"
                                                class="blog-switch"
                                                name="cta_status"
                                                value="1"
                                                <?= (int)($blogCta['status'] ?? 1) === 1
                                                    ? 'checked' : '' ?>
                                            >
                                            <span class="blog-status-text"></span>
                                        </label>
                                    </div>

                                </div>

                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    Save Blog CTA
                                </button>

                            </form>
                        </div>
                    </div>
                    <!-- Blog CTA Settings End -->

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4><?= $editPost ? '<i class="fa-solid fa-pen"></i>Edit Blog Post' : '<i class="fa-solid fa-plus"></i>Add Blog Post' ?></h4>
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf" value="<?= blogEsc($_SESSION['blog_csrf']) ?>">
                                <input type="hidden" name="action" value="post">
                                <input type="hidden" name="id" value="<?= (int)($editPost['id'] ?? 0) ?>">

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label>Post Title *</label>
                                        <input required class="form-control" name="title" value="<?= blogEsc($editPost['title'] ?? '') ?>">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label>Post Subtitle</label>
                                        <input class="form-control" name="subtitle" value="<?= blogEsc($editPost['subtitle'] ?? '') ?>">
                                    </div>

                                    <div class="col-12 mb-3">
                                        <label>Excerpt / Blog Listing Description</label>
                                        <textarea rows="5" name="excerpt" class="form-control"><?= blogEsc($editPost['excerpt'] ?? '') ?></textarea>
                                    </div>

                                    <div class="col-md-8 mb-3">
                                        <label>Featured Image (max 5 MB)</label>
                                        <input type="file" class="form-control blog-upload" name="featured_upload" accept="image/jpeg,image/png,image/webp"<?= $editPost ? '' : 'required' ?>>

                                        <?php if (!empty($editPost['featured_image'])): ?>
                                            <img class="blog-preview" src="../<?= blogEsc($editPost['featured_image']) ?>"alt="Featured">
                                        <?php endif; ?>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label>Sort Order</label>
                                        <input type="number" min="0" name="sort_order" class="form-control" value="<?= (int)($editPost['sort_order'] ?? (count($posts) + 1)) ?>">
                                    </div>

                                    <div class="col-12 mb-3">
                                        <label class="blog-switch-row">
                                            <input type="checkbox" class="blog-switch" name="status" value="1" <?= !isset($editPost['status']) || (int)$editPost['status'] === 1 ? 'checked' : '' ?>>
                                            <span class="blog-status-text"></span>
                                        </label>
                                    </div>
                                </div>

                                <button class="btn btn-success" type="submit">
                                    <?= $editPost ? '<i class="fa-solid fa-rotate"></i>Update Post' : '<i class="fa-solid fa-plus"></i>Add Post' ?>
                                </button>

                                <?php if ($editPost): ?>
                                    <a class="btn btn-light" href="portfolio-blog.php"><i class="fa-solid fa-ban"></i>Cancel</a>
                                <?php endif; ?>
                            </form>

                            <div class="table-responsive mt-4">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Image</th>
                                            <th>Title</th>
                                            <th>Subtitle</th>
                                            <th>Order</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($posts as $post): ?>
                                            <tr>
                                                <td>
                                                    <img class="blog-table-image" src="../<?= blogEsc($post['featured_image']) ?>" alt="">
                                                </td>
                                                <td>
                                                    <?= blogEsc($post['title']) ?>
                                                    <small>(ID <?= (int)$post['id'] ?>)</small>
                                                </td>
                                                <td><?= blogEsc($post['subtitle']) ?></td>
                                                <td><?= (int)$post['sort_order'] ?></td>
                                                <td>
                                                    <span class="blog-state <?= $post['status'] ? 'on' : 'off' ?>">
                                                        <?= $post['status'] ? 'Active' : 'Inactive' ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <a class="btn btn-sm btn-outline-primary" href="?edit=<?= (int)$post['id'] ?>">
                                                        <i class="fa-solid fa-pen"></i>Edit
                                                    </a>

                                                    <a class="btn btn-sm btn-outline-info" href="?post_id=<?= (int)$post['id'] ?>">
                                                        <i class="fa-regular fa-images"></i>Images
                                                    </a>

                                                    <?php foreach ([
                                                        'duplicate_post' => '<i class="fa-solid fa-copy"></i>Duplicate',
                                                        'toggle_post' => '<i class="fa-solid fa-power-off"></i>Toggle',
                                                        'delete_post' => '<i class="fa-solid fa-trash"></i>Delete'
                                                    ] as $act => $label): ?>

                                                        <form method="post" class="d-inline" onsubmit="return confirm('<?= $act === 'delete_post' ? 'Delete this post permanently?' : 'Proceed with this action?' ?>')">
                                                            <input type="hidden" name="csrf" value="<?= blogEsc($_SESSION['blog_csrf']) ?>">
                                                            <input type="hidden" name="action" value="<?= $act ?>">
                                                            <input type="hidden" name="id" value="<?= (int)$post['id'] ?>">

                                                            <button class="btn btn-sm <?= $act === 'delete_post' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"><?= $label ?>
                                                            </button>
                                                        </form>
                                                    <?php endforeach; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4><i class="fa-regular fa-images"></i> Blog Post Slider Images</h4>
                            <form method="get" class="mb-3">
                                <label>Select Post</label>
                                <select class="form-control" name="post_id" onchange="this.form.submit()" style="padding: 15px; font-size: 15px;">
                                    <option value="0">-- Select a post --</option>
                                    <?php foreach ($posts as $post): ?>
                                        <option value="<?= (int)$post['id'] ?>" <?= $selectedPost === (int)$post['id'] ? 'selected' : '' ?>>
                                            #<?= (int)$post['id'] ?> — <?= blogEsc($post['title']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>

                            <?php if ($selectedPost): ?>
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf" value="<?= blogEsc($_SESSION['blog_csrf']) ?>">
                                    <input type="hidden" name="action" value="slide">
                                    <input type="hidden" name="id" value="<?= (int)($editSlide['id'] ?? 0) ?>">
                                    <input type="hidden" name="post_id" value="<?= $selectedPost ?>">
                                    <div class="row">
                                        <div class="col-md-8 mb-3">
                                            <label>Upload Slide Image</label>

                                            <input
                                                class="form-control blog-upload"
                                                type="file"
                                                name="slide_upload"
                                                accept="image/jpeg,image/png,image/webp"
                                                <?= $editSlide ? '' : 'required' ?>
                                            >

                                            <?php if ($editSlide): ?>
                                                <img
                                                    class="blog-preview"
                                                    src="../<?= blogEsc($editSlide['image']) ?>"
                                                    alt="Slide Image">
                                            <?php endif; ?>
                                        </div>

                                        <div class="col-md-4 mb-3">
                                            <label>Sort Order</label>

                                            <input
                                                class="form-control"
                                                type="number"
                                                min="0"
                                                name="sort_order"
                                                value="<?= (int)($editSlide['sort_order'] ?? (count($slides) + 1)) ?>">
                                        </div>
                                    </div>

                                    <button class="btn btn-success">
                                        <?= $editSlide ? '<i class="fa-solid fa-rotate"></i>Update Slide' : '<i class="fa-solid fa-plus"></i>Add Slide' ?>
                                    </button>

                                    <?php if ($editSlide): ?>
                                        <a class="btn btn-light" href="?post_id=<?= $selectedPost ?>"><i class="fa-solid fa-ban"></i>Cancel</a>
                                    <?php endif; ?>
                                </form>

                                <div class="table-responsive mt-4">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>Image</th>
                                                <th>Order</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            <?php foreach ($slides as $slide): ?>
                                                <tr>
                                                    <td>
                                                        <img class="blog-table-image" src="../<?= blogEsc($slide['image']) ?>" alt="">
                                                    </td>
                                                    <td><?= (int)$slide['sort_order'] ?></td>
                                                    <td>
                                                        <a class="btn btn-sm btn-outline-primary" href="?post_id=<?= $selectedPost  ?>&edit_slide=<?= (int)$slide['id'] ?>"><i class="fa-solid fa-pen"></i>Edit</a>

                                                        <?php foreach ([
                                                            'duplicate_slide' => '<i class="fa-solid fa-copy"></i>Duplicate',
                                                            'delete_slide' => '<i class="fa-solid fa-trash"></i>Delete'
                                                        ] as $act => $label): ?>

                                                            <form method="post" class="d-inline" onsubmit="return confirm('<?= $act === 'delete_slide' ? 'Delete slide?' : 'Duplicate slide?' ?>')">
                                                                <input type="hidden" name="csrf" value="<?= blogEsc($_SESSION['blog_csrf']) ?>">
                                                                <input type="hidden" name="action" value="<?= $act ?>">
                                                                <input type="hidden" name="post_id" value="<?= $selectedPost ?>">
                                                                <input type="hidden" name="id" value="<?= (int)$slide['id'] ?>">

                                                                <button class="btn btn-sm <?= $act === 'delete_slide' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"><?= $label ?>
                                                                </button>
                                                            </form>
                                                        <?php endforeach; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="vendors/base/vendor.bundle.base.js"></script>
    <script src="vendors/chart.js/Chart.min.js"></script>
    <script src="js/jquery.cookie.js" type="text/javascript"></script>
    <script src="js/off-canvas.js"></script>
    <script src="js/hoverable-collapse.js"></script>
    <script src="js/template.js"></script>
    <script src="js/todolist.js"></script>
    <script src="js/dashboard.js"></script>
    <script src="js/bootstrap.bundle.min.js"></script>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener("click", function (e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute("href");
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains("show");

                    document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
                        if (menu !== targetMenu) {
                            menu.classList.remove("show");
                        }
                    });

                    document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
                        if (item !== link) {
                            item.setAttribute("aria-expanded", "false");
                        }
                    });

                    if (isOpen) {
                        targetMenu.classList.remove("show");
                        this.setAttribute("aria-expanded", "false");
                    } else {
                        targetMenu.classList.add("show");
                        this.setAttribute("aria-expanded", "true");
                    }
                });
            });
        });

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.blog-switch-row').forEach(function (row) {
                const toggle = row.querySelector('.blog-switch');
                const statusText = row.querySelector('.blog-status-text');

                if (!toggle || !statusText) return;

                function updateStatusText() {
                    const active = toggle.checked;

                    statusText.textContent = active ? 'Active' : 'Inactive';

                    statusText.style.setProperty(
                        'color',
                        active ? '#16a34a' : '#64748b',
                        'important'
                    );
                }

                updateStatusText();

                toggle.addEventListener('change', updateStatusText);
            });
        });

    </script>

</body>

</html>

