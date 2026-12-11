
<?php
include('config.php');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$bsDb = isset($pdo) && $pdo instanceof PDO
    ? $pdo
    : (isset($conn) && $conn instanceof mysqli
        ? $conn
        : (isset($mysqli) && $mysqli instanceof mysqli ? $mysqli : null));

if (!$bsDb) {
    exit('Database unavailable.');
}

if ($bsDb instanceof PDO) {
    $bsDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

function bsEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function bsSql($sql, $params = [])
{
    global $bsDb;

    $stmt = $bsDb->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('SQL prepare failed: ' . $bsDb->error);
    }

    if ($stmt instanceof PDOStatement) {
        $stmt->execute($params);
        return $stmt;
    }

    if ($params) {
        $types = '';

        foreach ($params as $v) {
            $types .= is_int($v) ? 'i' : 's';
        }

        $stmt->bind_param($types, ...$params);
    }

    if (!$stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }

    return $stmt;
}

function bsAll($sql, $params = [])
{
    $stmt = bsSql($sql, $params);

    $rows = $stmt instanceof PDOStatement
        ? $stmt->fetchAll(PDO::FETCH_ASSOC)
        : $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }

    return $rows;
}

function bsOne($sql, $params = [])
{
    return bsAll($sql, $params)[0] ?? null;
}

function bsLastId()
{
    global $bsDb;

    return (int)($bsDb instanceof PDO ? $bsDb->lastInsertId() : $bsDb->insert_id);
}

function bsUpload($field)
{
    if (empty($_FILES[$field]['name'])) {
        return '';
    }

    $f = $_FILES[$field];

    if (
        $f['error'] !== UPLOAD_ERR_OK ||
        $f['size'] <= 0 ||
        $f['size'] > 5 * 1024 * 1024
    ) {
        throw new RuntimeException('Image must be JPG, PNG or WEBP, under 5 MB.');
    }

    if (!is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException('Invalid image upload.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);

    $ext = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ][$mime] ?? null;

    if (!$ext) {
        throw new RuntimeException('Only JPG, PNG or WEBP images allowed.');
    }

    $dir = __DIR__ . '/../images/blog/';

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Upload folder not writable.');
    }

    $name = 'blog-single-' . bin2hex(random_bytes(10)) . '.' . $ext;

    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        throw new RuntimeException('Failed to save image.');
    }

    return 'images/blog/' . $name;
}

if (empty($_SESSION['bs_csrf'])) {
    $_SESSION['bs_csrf'] = bin2hex(random_bytes(32));
}

$bsError = '';
$postId = max(0, (int)($_GET['post_id'] ?? $_POST['post_id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['bs_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Invalid security token; refresh the page.');
        }

        $action = (string)($_POST['action'] ?? '');
        $id = max(0, (int)($_POST['id'] ?? 0));

        if ($action === 'save_details') {
            if (!$postId || !bsOne('SELECT id FROM blog_posts WHERE id=?', [$postId])) {
                throw new RuntimeException('Choose a valid blog post.');
            }

            $fields = [
                'content_heading',
                'paragraph_one',
                'blockquote',
                'paragraph_two',
                'paragraph_three'
            ];

            $values = [];

            foreach ($fields as $field) {
                $values[] = trim((string)($_POST[$field] ?? ''));
            }

            if ($values[0] === '') {
                throw new RuntimeException('Content heading is required.');
            }

            $status = isset($_POST['status']) ? 1 : 0;

            bsSql(
                'INSERT INTO blog_post_details (post_id,content_heading,paragraph_one,blockquote,paragraph_two,paragraph_three,status)
                VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE
                content_heading=VALUES(content_heading), paragraph_one=VALUES(paragraph_one),
                blockquote=VALUES(blockquote), paragraph_two=VALUES(paragraph_two),
                paragraph_three=VALUES(paragraph_three), status=VALUES(status)',
                array_merge([$postId], $values, [$status])
            );
        } elseif ($action === 'toggle_details') {
            if (!$postId) {
                throw new RuntimeException('Choose a blog post.');
            }

            bsSql(
                'UPDATE blog_post_details SET status=1-status WHERE post_id=?',
                [$postId]
            );
        } elseif ($action === 'toggle_post') {
            if (!$postId) {
                throw new RuntimeException('Choose a blog post.');
            }

            bsSql(
                'UPDATE blog_posts SET status=1-status WHERE id=?',
                [$postId]
            );
        } elseif ($action === 'duplicate_post') {
            $source = bsOne('SELECT * FROM blog_posts WHERE id=?', [$postId]);

            if (!$source) {
                throw new RuntimeException('Source post not found.');
            }

            $sourceDetails = bsOne(
                'SELECT * FROM blog_post_details WHERE post_id=?',
                [$postId]
            );

            $sourceMedia = bsAll(
                'SELECT * FROM blog_post_media WHERE post_id=? ORDER BY sort_order,id',
                [$postId]
            );

            $next = (int)(bsOne(
                'SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM blog_posts'
            )['n']);

            global $bsDb;

            $bsDb instanceof PDO
                ? $bsDb->beginTransaction()
                : $bsDb->begin_transaction();

            try {
                bsSql(
                    'INSERT INTO blog_posts (title,subtitle,excerpt,featured_image,sort_order,status)
                    VALUES (?,?,?,?,?,0)',
                    [
                        $source['title'] . ' Copy',
                        $source['subtitle'],
                        $source['excerpt'],
                        $source['featured_image'],
                        $next
                    ]
                );

                $newId = bsLastId();

                if ($sourceDetails) {
                    bsSql(
                        'INSERT INTO blog_post_details (post_id,content_heading,paragraph_one,blockquote,paragraph_two,paragraph_three,status)
                        VALUES (?,?,?,?,?,?,?)',
                        [
                            $newId,
                            $sourceDetails['content_heading'],
                            $sourceDetails['paragraph_one'],
                            $sourceDetails['blockquote'],
                            $sourceDetails['paragraph_two'],
                            $sourceDetails['paragraph_three'],
                            (int)$sourceDetails['status']
                        ]
                    );
                }

                foreach ($sourceMedia as $slide) {
                    bsSql(
                        'INSERT INTO blog_post_media (post_id,image,sort_order,status) VALUES (?,?,?,?)',
                        [$newId, $slide['image'], (int)$slide['sort_order'], (int)$slide['status']]
                    );
                }

                $bsDb->commit();
            } catch (Throwable $e) {
                if ($bsDb instanceof PDO) {
                    $bsDb->rollBack();
                } else {
                    $bsDb->rollback();
                }

                throw $e;
            }

            header('Location: portfolio-blog-single.php?post_id=' . $newId . '&saved=1');
            exit;
        } elseif ($action === 'delete_post') {
            if (!$postId || !bsOne('SELECT id FROM blog_posts WHERE id=?', [$postId])) {
                throw new RuntimeException('Blog post not found.');
            }

            if ($bsDb instanceof PDO) {
                $bsDb->beginTransaction();
            } else {
                $bsDb->begin_transaction();
            }

            try {
                bsSql('DELETE FROM blog_comments WHERE post_id=?', [$postId]);
                bsSql('DELETE FROM blog_post_details WHERE post_id=?', [$postId]);
                bsSql('DELETE FROM blog_post_media WHERE post_id=?', [$postId]);
                bsSql('DELETE FROM blog_posts WHERE id=?', [$postId]);
                $bsDb->commit();
            } catch (Throwable $e) {
                if ($bsDb instanceof PDO) {
                    $bsDb->rollBack();
                } else {
                    $bsDb->rollback();
                }

                throw $e;
            }
            header('Location: portfolio-blog-single.php?saved=1');
            exit;
        } elseif ($action === 'featured_image') {
            if (!bsOne('SELECT id FROM blog_posts WHERE id=?', [$postId])) {
                throw new RuntimeException('Post not found.');
            }

            $image = bsUpload('featured_upload');

            if (!$image) {
                throw new RuntimeException('Choose a featured image.');
            }

            bsSql(
                'UPDATE blog_posts SET featured_image=? WHERE id=?',
                [$image, $postId]
            );
        } elseif ($action === 'media') {
            if (!bsOne('SELECT id FROM blog_posts WHERE id=?', [$postId])) {
                throw new RuntimeException('Post not found.');
            }

            $old = $id
                ? bsOne('SELECT * FROM blog_post_media WHERE id=? AND post_id=?', [$id, $postId])
                : null;

            if ($id && !$old) {
                throw new RuntimeException('Slide not found.');
            }

            $image = bsUpload('media_upload') ?: ($old['image'] ?? '');

            if ($image === '') {
                throw new RuntimeException('Choose a slide image.');
            }

            $order = max(0, (int)($_POST['sort_order'] ?? 0));

            if ($old) {
                bsSql(
                    'UPDATE blog_post_media SET image=?,sort_order=? WHERE id=? AND post_id=?',
                    [$image, $order, $id, $postId]
                );
            } else {
                bsSql(
                    'INSERT INTO blog_post_media (post_id,image,sort_order,status) VALUES (?,?,?,1)',
                    [$postId, $image, $order]
                );
            }
        } elseif (in_array($action, ['duplicate_media', 'toggle_media', 'delete_media'], true)) {
            $old = bsOne(
                'SELECT * FROM blog_post_media WHERE id=? AND post_id=?',
                [$id, $postId]
            );

            if (!$old) {
                throw new RuntimeException('Slide not found.');
            }

            if ($action === 'toggle_media') {
                bsSql('UPDATE blog_post_media SET status=1-status WHERE id=? AND post_id=?', [$id, $postId]);
            } elseif ($action === 'delete_media') {
                bsSql(
                    'DELETE FROM blog_post_media WHERE id=? AND post_id=?',
                    [$id, $postId]
                );
            } else {
                $next = (int)(bsOne(
                    'SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM blog_post_media WHERE post_id=?',
                    [$postId]
                )['n']);

                bsSql(
                    'INSERT INTO blog_post_media (post_id,image,sort_order,status) VALUES (?,?,?,?)',
                    [$postId, $old['image'], $next, (int)$old['status']]
                );
            }
        } elseif ($action === 'delete_details') {
            if (!$postId) {
                throw new RuntimeException('Choose a post.');
            }

            bsSql(
                'DELETE FROM blog_post_details WHERE post_id=?',
                [$postId]
            );
        } elseif (in_array($action, [
            'approve_comment',
            'reject_comment',
            'pending_comment',
            'delete_comment',
            'edit_comment'
        ], true)) {
            if (!$postId || !$id) {
                throw new RuntimeException('Invalid comment selection.');
            }

            $comment = bsOne(
                'SELECT id FROM blog_comments WHERE id=? AND post_id=?',
                [$id, $postId]
            );

            if (!$comment) {
                throw new RuntimeException('Comment not found for this post.');
            }

            if ($action === 'delete_comment') {
                // Keep discussion replies, but make them top-level before deleting parent.
                bsSql(
                    'UPDATE blog_comments SET parent_id=NULL WHERE parent_id=? AND post_id=?',
                    [$id, $postId]
                );

                bsSql(
                    'DELETE FROM blog_comments WHERE id=? AND post_id=?',
                    [$id, $postId]
                );
            } elseif ($action === 'edit_comment') {
                $name = trim((string)($_POST['commenter_name'] ?? ''));
                $email = trim((string)($_POST['commenter_email'] ?? ''));
                $body = trim((string)($_POST['comment_text'] ?? ''));

                if (
                    $name === '' ||
                    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                    $body === ''
                ) {
                    throw new RuntimeException(
                        'Name, valid email and comment text are required.'
                    );
                }

                if (
                    mb_strlen($name) > 150 ||
                    mb_strlen($email) > 255 ||
                    mb_strlen($body) > 5000
                ) {
                    throw new RuntimeException('Comment exceeds allowed length.');
                }

                bsSql(
                    'UPDATE blog_comments SET commenter_name=?,commenter_email=?,comment_text=? WHERE id=? AND post_id=?',
                    [$name, $email, $body, $id, $postId]
                );
            } else {
                $newStatus = [
                    'approve_comment' => 'approved',
                    'reject_comment' => 'rejected',
                    'pending_comment' => 'pending'
                ][$action];

                bsSql(
                    'UPDATE blog_comments SET status=? WHERE id=? AND post_id=?',
                    [$newStatus, $id, $postId]
                );
            }
        } else {
            throw new RuntimeException('Unknown action.');
        }

        header('Location: portfolio-blog-single.php?post_id=' . $postId . '&saved=1');
        exit;
    } catch (Throwable $e) {
        $bsError = $e->getMessage();
    }
}

$posts = [];
$details = null;
$comments = [];
$post = null;
$media = [];
$editMedia = null;

try {
    $posts = bsAll(
        'SELECT id,title,featured_image,status FROM blog_posts ORDER BY sort_order,id'
    );

    if ($postId) {
        if (!bsOne('SELECT id FROM blog_posts WHERE id=?', [$postId])) {
            throw new RuntimeException('Blog post not found.');
        }

        $post = bsOne(
            'SELECT * FROM blog_posts WHERE id=?',
            [$postId]
        );

        $details = bsOne(
            'SELECT * FROM blog_post_details WHERE post_id=?',
            [$postId]
        );

        $media = bsAll(
            'SELECT * FROM blog_post_media WHERE post_id=? ORDER BY sort_order,id',
            [$postId]
        );

        if (!empty($_GET['edit_media'])) {
            $editMedia = bsOne(
                'SELECT * FROM blog_post_media WHERE id=? AND post_id=?',
                [(int)$_GET['edit_media'], $postId]
            );
        }

        $comments = bsAll(
            'SELECT * FROM blog_comments WHERE post_id=? ORDER BY created_at DESC,id DESC',
            [$postId]
        );
    }
} catch (Throwable $e) {
    $bsError = $e->getMessage();
}

$editComment = null;

if ($postId && !empty($_GET['edit_comment'])) {
    foreach ($comments as $c) {
        if ((int)$c['id'] === (int)$_GET['edit_comment']) {
            $editComment = $c;
            break;
        }
    }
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
        .bs-switch-row {
            display: inline-flex;
            gap: 12px;
            align-items: center;
            cursor: pointer;
        }

        .bs-switch {
            appearance: none;
            -webkit-appearance: none;
            position: relative;
            width: 52px;
            height: 26px;
            border: 0;
            border-radius: 20px;
            background: #cbd5e1;
            cursor: pointer;
            margin: 0;
        }

        .bs-switch:before {
            content: "";
            position: absolute;
            left: 2px;
            top: 2px;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: white;
            transition: transform .2s;
        }

        .bs-switch:checked {
            background: #22c55e;
        }

        .bs-switch:checked:before {
            transform: translateX(26px);
        }

        .bs-switch-text {
            font-weight: 600;
        }

        .bs-thumb {
            width: 85px;
            height: 58px;
            object-fit: cover;
            border-radius: 5px;
        }

        .bs-preview {
            max-width: 220px;
            max-height: 150px;
            object-fit: contain;
            margin-top: 10px;
            border: 1px solid #ddd;
            padding: 5px;
        }

        .bs-action-cell {
            min-width: 390px;
            white-space: nowrap;
        }
        .bs-action-cell .btn {
            margin: 2px 1px;
        }
        .bs-state {
            font-weight: 600;
        }

        .bs-approved {
            color: #15803d;
        }

        .bs-pending {
            color: #b45309;
        }

        .bs-rejected {
            color: #64748b;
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
                    <img src="images/logo.png" class="me-2" alt="logo" />
                </a>

                <a class="navbar-brand brand-logo-mini" href="index.php">
                    <img src="images/logo-mini.png" alt="logo" />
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
                    <h3 class="mb-4">Portfolio Blog Single Management</h3>

                    <?php if ($bsError): ?>
                        <div class="alert alert-danger">
                            <?= bsEsc($bsError) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_GET['saved'])): ?>
                        <div class="alert alert-success">
                            Changes saved successfully.
                        </div>
                    <?php endif; ?>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4>Select Blog Post</h4>

                            <form method="get">
                                <select
                                    class="form-control"
                                    name="post_id"
                                    onchange="this.form.submit()"
                                    style="height:50px;padding:10px;font-size:15px"
                                >
                                    <option value="0">-- Choose a post --</option>

                                    <?php foreach ($posts as $p): ?>
                                        <option
                                            value="<?= (int)$p['id'] ?>"
                                            <?= (int)$p['id'] === $postId ? 'selected' : '' ?>
                                        >
                                            #<?= (int)$p['id'] ?> — <?= bsEsc($p['title']) ?><?= (int)$p['status'] ? '' : ' (Inactive)' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>

                    <div class="card mb-4" id="bs-all-posts">
                        <div class="card-body">
                            <h4><i class="fa-solid fa-blog"></i> All Blog Posts (<?= count($posts) ?>)</h4>
                            <p class="text-muted">Edit opens this post's details. Image Edit lets you replace its Featured Image. Deleting a post also deletes its details, slides and comments.</p>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead><tr><th>Image / View</th><th>Blog Post</th><th>Post Status</th><th>Actions</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($posts as $item): ?>
                                            <tr>
                                                <td>
                                                    <?php if (!empty($item['featured_image'])): ?>
                                                        <a href="../<?= bsEsc($item['featured_image']) ?>" target="_blank" rel="noopener">
                                                        <img class="bs-thumb" src="../<?= bsEsc($item['featured_image']) ?>" alt="Featured image"></a>
                                                        <a href="../<?= bsEsc($item['featured_image']) ?>" target="_blank" rel="noopener">View</a>
                                                    <?php endif; ?>
                                                </td>
                                                <td>#<?= (int)$item['id'] ?> — <?= bsEsc($item['title']) ?></td>
                                                <td>
                                                    <strong style="color:<?= (int)$item['status'] ? '#15803d' : '#64748b' ?>"><?= (int)$item['status'] ? 'Active' : 'Inactive' ?></strong>
                                                </td>
                                                <td class="bs-action-cell">
                                                    <a class="btn btn-sm btn-outline-primary" href="?post_id=<?= (int)$item['id'] ?>#bs-details">
                                                        <i class="fa-solid fa-pen"></i> Edit
                                                    </a>

                                                    <a class="btn btn-sm btn-outline-info" href="?post_id=<?= (int)$item['id'] ?>&amp;edit_feature=1#bs-feature-editor">
                                                        <i class="fa-solid fa-crop-simple"></i>Image Edit
                                                    </a>

                                                    <?php foreach ([
                                                        'toggle_post'=>'Toggle',
                                                        'duplicate_post'=>'Duplicate',
                                                        'delete_post'=>'Delete']
                                                        as $act => $caption): ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('<?= $act === 'delete_post' ? 'Permanently delete this blog post and all related data?' : 'Proceed with this action?' ?>')">

                                                            <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                                            <input type="hidden" name="post_id" value="<?= (int)$item['id'] ?>">

                                                            <input type="hidden" name="action" value="<?= bsEsc($act) ?>">

                                                            <button type="submit" class="btn btn-sm <?= $act === 'delete_post' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>">
                                                                <?php if ($act === 'toggle_post'): ?>
                                                                    <i class="fa-solid fa-power-off"></i> Toggle
                                                                <?php elseif ($act === 'duplicate_post'): ?>
                                                                    <i class="fa-solid fa-copy"></i> Duplicate
                                                                <?php elseif ($act === 'delete_post'): ?>
                                                                    <i class="fa-solid fa-trash"></i> Delete
                                                                <?php endif; ?>

                                                            </button>
                                                        </form>
                                                    <?php endforeach; ?>
                                                </td>
                                            </tr>
                                            <?php if ($postId === (int)$item['id'] && !empty($_GET['edit_feature'])): ?>
                                                <tr id="bs-feature-editor"><td colspan="4">
                                                        <h5>Replace Featured Image — Post #<?= $postId ?></h5>
                                                        <form method="post" enctype="multipart/form-data">
                                                            <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                                            <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                            <input type="hidden" name="action" value="featured_image">
                                                            <input type="file" class="form-control bs-image-input" name="featured_upload" accept="image/jpeg,image/png,image/webp" required>
                                                            <img class="bs-preview bs-live-preview" style="display:none" alt="New image preview">
                                                            <div class="mt-3">
                                                                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Save Featured Image</button>
                                                                <a class="btn btn-light" href="?post_id=<?= $postId ?>#bs-all-posts"><i class="fa-solid fa-ban"></i>Cancel</a>
                                                            </div>
                                                        </form>
                                                </td></tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <?php if ($postId && bsOne('SELECT id FROM blog_posts WHERE id=?', [$postId])): ?>
                        <div class="card mb-4" id="bs-details">
                            <div class="card-body">
                                <h4><i class="fa-solid fa-blog"></i> Blog Single — <?= $details ? 'Edit' : 'Add' ?> Details</h4>

                                <p class="text-muted">
                                    Post #<?= $postId ?> — নিচে Featured Image এবং Slider Images-ও Manage করতে পারবে। পরিবর্তনগুলো Blog Listing-এও দেখা যাবে।
                                </p>

                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                    <input type="hidden" name="post_id" value="<?= $postId ?>">
                                    <input type="hidden" name="action" value="save_details">

                                    <div class="row">
                                        <div class="col-md-12 mb-3">
                                            <label>Content Heading *</label>
                                            <input
                                                class="form-control"
                                                required
                                                maxlength="255"
                                                name="content_heading"
                                                value="<?= bsEsc($details['content_heading'] ?? '') ?>"
                                            >
                                        </div>

                                        <?php foreach ([
                                            'paragraph_one' => 'Paragraph 1',
                                            'blockquote' => 'Blockquote',
                                            'paragraph_two' => 'Paragraph 2',
                                            'paragraph_three' => 'Paragraph 3'
                                        ] as $name => $label): ?>
                                            <div class="col-md-12 mb-3">
                                                <label><?= bsEsc($label) ?></label>
                                                <textarea
                                                    class="form-control"
                                                    name="<?= $name ?>"
                                                    rows="5"
                                                ><?= bsEsc($details[$name] ?? '') ?></textarea>
                                            </div>
                                        <?php endforeach; ?>

                                        <div class="col-12 mb-3">
                                            <label class="bs-switch-row">
                                                <input
                                                    type="checkbox"
                                                    class="bs-switch"
                                                    name="status"
                                                    value="1"
                                                    <?= (int)($details['status'] ?? 1) === 1 ? 'checked' : '' ?>
                                                >
                                                <span class="bs-switch-text"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary">
                                        <i class="fa-solid fa-floppy-disk"></i> Save Details
                                    </button>
                                </form>

                                <?php if ($details): ?>
                                    <form method="post" class="d-inline-block mt-3 me-2" onsubmit="return confirm('Toggle the single-page details status?')">
                                        <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                        <input type="hidden" name="action" value="toggle_details">
                                        <button class="btn btn-outline-secondary"><i class="fa-solid fa-power-off"></i>Toggle Details</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($details): ?>
                                    <form
                                        method="post"
                                        class="mt-3"
                                        onsubmit="return confirm('Delete this post\'s single-page details? The blog post itself will be kept.')"
                                    >
                                        <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                        <input type="hidden" name="action" value="delete_details">

                                        <button type="submit" class="btn btn-outline-danger">
                                            <i class="fa-solid fa-trash"></i> Delete Details Only
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="card mb-4">
                            <div class="card-body">
                                <h4><i class="fa-solid fa-images"></i> Blog Single — Slider Images (<?= count($media) ?>)</h4>

                                <p class="text-muted">
                                    এই Images একই blog_post_media Table থেকে আসে; Blog Listing-এর Slider-ও পরিবর্তিত হবে।
                                </p>

                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                    <input type="hidden" name="post_id" value="<?= $postId ?>">
                                    <input type="hidden" name="action" value="media">
                                    <input type="hidden" name="id" value="<?= (int)($editMedia['id'] ?? 0) ?>">

                                    <div class="row">
                                        <div class="col-md-8 mb-3">
                                            <label><?= $editMedia ? 'Update' : 'Upload' ?> Slide Image</label>

                                            <input
                                                type="file"
                                                class="form-control bs-image-input"
                                                name="media_upload"
                                                accept="image/jpeg,image/png,image/webp"
                                                <?= $editMedia ? '' : 'required' ?>
                                            >

                                            <?php if ($editMedia): ?>
                                                <img
                                                    class="bs-preview"
                                                    src="../<?= bsEsc($editMedia['image']) ?>"
                                                    alt="Editing image"
                                                >
                                            <?php endif; ?>

                                            <img
                                                class="bs-preview bs-live-preview"
                                                style="display:none"
                                                alt="New image preview"
                                            >
                                        </div>

                                        <div class="col-md-4 mb-3">
                                            <label>Sort Order</label>
                                            <input
                                                type="number"
                                                min="0"
                                                class="form-control"
                                                name="sort_order"
                                                value="<?= (int)($editMedia['sort_order'] ?? (count($media) + 1)) ?>"
                                            >
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-success">
                                        <?= $editMedia ? '<i class="fa-solid fa-rotate"></i>Update Slide' : '<i class="fa-solid fa-plus"></i>Add Slide' ?>
                                    </button>

                                    <?php if ($editMedia): ?>
                                        <a href="?post_id=<?= $postId ?>" class="btn btn-light">
                                            <i class="fa-solid fa-ban"></i>Cancel Edit
                                        </a>
                                    <?php endif; ?>
                                </form>

                                <div class="table-responsive mt-4">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>Image / View</th>
                                                <th>Order</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            <?php foreach ($media as $slide): ?>
                                                <tr>
                                                    <td>
                                                        <a
                                                            href="../<?= bsEsc($slide['image']) ?>"
                                                            target="_blank"
                                                            rel="noopener"
                                                        >
                                                            <img
                                                                class="bs-thumb"
                                                                src="../<?= bsEsc($slide['image']) ?>"
                                                                alt="Slide"
                                                            >
                                                        </a>

                                                        <a
                                                            href="../<?= bsEsc($slide['image']) ?>"
                                                            target="_blank"
                                                            rel="noopener"
                                                        >
                                                            View
                                                        </a>
                                                    </td>

                                                    <td>
                                                        <?= (int)$slide['sort_order'] ?>
                                                    </td>

                                                    <td><?= (int)$slide['status'] ? 'Active' : 'Inactive' ?></td>
                                                    <td>
                                                        <a
                                                            class="btn btn-sm btn-outline-primary"
                                                            href="?post_id=<?= $postId ?>&amp;edit_media=<?= (int)$slide['id'] ?>"
                                                        >
                                                            <i class="fa-solid fa-pen"></i>Edit
                                                        </a>

                                                        <?php foreach ([
                                                            'toggle_media' => '<i class="fa-solid fa-power-off"></i>Toggle',
                                                            'duplicate_media' => '<i class="fa-solid fa-copy"></i>Duplicate',
                                                            'delete_media' => '<i class="fa-solid fa-trash"></i>Delete'
                                                        ] as $act => $label): ?>
                                                            <form
                                                                method="post"
                                                                class="d-inline"
                                                                onsubmit="return confirm('<?= $act === 'delete_media' ? 'Delete this slide?' : 'Proceed with this action?' ?>')"
                                                            >
                                                                <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                                                <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                                <input type="hidden" name="id" value="<?= (int)$slide['id'] ?>">
                                                                <input type="hidden" name="action" value="<?= $act ?>">

                                                                <button
                                                                    type="submit"
                                                                    class="btn btn-sm <?= $act === 'delete_media' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"
                                                                >
                                                                    <?= $label ?>
                                                                </button>
                                                            </form>
                                                        <?php endforeach; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>

                                            <?php if (!$media): ?>
                                                <tr>
                                                    <td colspan="4">No slides yet.</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-4">
                            <div class="card-body">
                                <h4><i class="fa-solid fa-comment-dots"></i> Blog Comments (<?= count($comments) ?>)</h4>

                                <p class="text-muted">
                                    Visitor comments will appear here after STEP 3 enables frontend submission. Pending comments are hidden from public view.
                                </p>

                                <?php if ($editComment): ?>
                                    <div class="border rounded p-3 mb-4">
                                        <h5>Edit Comment #<?= (int)$editComment['id'] ?></h5>

                                        <form method="post">
                                            <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                            <input type="hidden" name="post_id" value="<?= $postId ?>">
                                            <input type="hidden" name="id" value="<?= (int)$editComment['id'] ?>">
                                            <input type="hidden" name="action" value="edit_comment">

                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Name</label>
                                                    <input
                                                        class="form-control"
                                                        name="commenter_name"
                                                        maxlength="150"
                                                        required
                                                        value="<?= bsEsc($editComment['commenter_name']) ?>"
                                                    >
                                                </div>

                                                <div class="col-md-6 mb-3">
                                                    <label>Email</label>
                                                    <input
                                                        type="email"
                                                        class="form-control"
                                                        name="commenter_email"
                                                        maxlength="255"
                                                        required
                                                        value="<?= bsEsc($editComment['commenter_email']) ?>"
                                                    >
                                                </div>

                                                <div class="col-12 mb-3">
                                                    <label>Comment</label>
                                                    <textarea
                                                        class="form-control"
                                                        name="comment_text"
                                                        maxlength="5000"
                                                        rows="4"
                                                        required
                                                    ><?= bsEsc($editComment['comment_text']) ?></textarea>
                                                </div>
                                            </div>

                                            <button type="submit" class="btn btn-primary">
                                                Update Comment
                                            </button>

                                            <a class="btn btn-light" href="?post_id=<?= $postId ?>">
                                                Cancel
                                            </a>
                                        </form>
                                    </div>
                                <?php endif; ?>

                                <div class="table-responsive">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Visitor</th>
                                                <th>Comment</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            <?php foreach ($comments as $c): ?>
                                                <tr>
                                                    <td>
                                                        #<?= (int)$c['id'] ?>
                                                        <?= $c['parent_id']
                                                            ? '<div class="text-muted">Reply to #' . (int)$c['parent_id'] . '</div>'
                                                            : '' ?>
                                                    </td>

                                                    <td>
                                                        <?= bsEsc($c['commenter_name']) ?>
                                                        <div>
                                                            <small><?= bsEsc($c['commenter_email']) ?></small>
                                                        </div>
                                                    </td>

                                                    <td style="min-width:250px;max-width:400px;white-space:normal;overflow-wrap:anywhere">
                                                        <?= nl2br(bsEsc($c['comment_text'])) ?>
                                                    </td>

                                                    <td>
                                                        <?= bsEsc($c['created_at']) ?>
                                                    </td>

                                                    <td>
                                                        <span class="bs-state bs-<?= bsEsc($c['status']) ?>">
                                                            <?= bsEsc(ucfirst($c['status'])) ?>
                                                        </span>
                                                    </td>

                                                    <td style="min-width:240px">
                                                        <a
                                                            class="btn btn-sm btn-outline-primary"
                                                            href="?post_id=<?= $postId ?>&amp;edit_comment=<?= (int)$c['id'] ?>"
                                                        >
                                                            Edit
                                                        </a>

                                                        <?php foreach ([
                                                            'approve_comment' => 'Approve',
                                                            'pending_comment' => 'Pending',
                                                            'reject_comment' => 'Reject',
                                                            'delete_comment' => 'Delete'
                                                        ] as $act => $label): ?>
                                                            <form
                                                                method="post"
                                                                class="d-inline"
                                                                onsubmit="<?= $act === 'delete_comment'
                                                                    ? 'return confirm(&quot;Delete this comment?&quot;)'
                                                                    : 'return true' ?>"
                                                            >
                                                                <input type="hidden" name="csrf" value="<?= bsEsc($_SESSION['bs_csrf']) ?>">
                                                                <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                                                <input type="hidden" name="action" value="<?= $act ?>">

                                                                <button
                                                                    type="submit"
                                                                    class="btn btn-sm <?= $act === 'delete_comment' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"
                                                                >
                                                                    <?= $label ?>
                                                                </button>
                                                            </form>
                                                        <?php endforeach; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>

                                            <?php if (!$comments): ?>
                                                <tr>
                                                    <td colspan="6" class="text-muted">
                                                        No comments yet.
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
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
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.bs-image-input').forEach(function (input) {
                input.addEventListener('change', function () {
                    const preview = input.parentElement.querySelector('.bs-live-preview')
                        || input.closest('form').querySelector('.bs-live-preview');

                    if (!preview) return;

                    const file = input.files && input.files[0];

                    if (!file) {
                        preview.style.display = 'none';
                        return;
                    }

                    preview.src = URL.createObjectURL(file);
                    preview.style.display = 'block';
                });
            });

            document.querySelectorAll('.bs-switch-row').forEach(function (row) {
                const input = row.querySelector('.bs-switch');
                const label = row.querySelector('.bs-switch-text');

                if (!input || !label) return;

                function draw() {
                    label.textContent = input.checked ? 'Active' : 'Inactive';
                    label.style.color = input.checked ? '#16a34a' : '#64748b';
                }

                draw();
                input.addEventListener('change', draw);
            });
        });
    </script>
</body>

</html>
