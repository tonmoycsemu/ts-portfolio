<?php

include('config.php');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$pgDb = isset($pdo) && $pdo instanceof PDO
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

if (!$pgDb) {
    exit('Database unavailable.');
}

if ($pgDb instanceof PDO) {
    $pgDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

function mpEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function mpSql($sql, $params = [])
{
    global $pgDb;

    if ($pgDb instanceof PDO) {
        $s = $pgDb->prepare($sql);
        $s->execute($params);

        return $s;
    }

    $s = $pgDb->prepare($sql);

    if (!$s) {
        throw new RuntimeException($pgDb->error);
    }

    if ($params) {
        $types = '';

        foreach ($params as $v) {
            $types .= is_int($v) ? 'i' : 's';
        }

        $s->bind_param($types, ...$params);
    }

    if (!$s->execute()) {
        throw new RuntimeException($s->error);
    }

    return $s;
}

function mpAll($sql, $params = [])
{
    $s = mpSql($sql, $params);

    return $s instanceof PDOStatement
        ? $s->fetchAll(PDO::FETCH_ASSOC)
        : $s->get_result()->fetch_all(MYSQLI_ASSOC);
}

function mpOne($sql, $params = [])
{
    return mpAll($sql, $params)[0] ?? null;
}

function mpLastId()
{
    global $pgDb;

    return (int)(
        $pgDb instanceof PDO
        ? $pgDb->lastInsertId()
        : $pgDb->insert_id
    );
}

function mpSafeImage($p)
{
    return $p === '' || (
        strpos($p, '..') === false &&
        preg_match(
            '~^images/[a-zA-Z0-9_./-]+\.(jpg|jpeg|png|webp)$~i',
            $p
        )
    );
}

function mpVideoUrl($p)
{
    return $p === '' || (
        filter_var($p, FILTER_VALIDATE_URL) &&
        preg_match(
            '~^https://(?:www\.)?(?:youtube\.com/watch\?|youtu\.be/|vimeo\.com/)~i',
            $p
        )
    );
}

function mpUpload($name)
{
    if (empty($_FILES[$name]['name'])) {
        return '';
    }

    $f = $_FILES[$name];

    if (
        $f['error'] !== UPLOAD_ERR_OK ||
        $f['size'] > 5 * 1024 * 1024
    ) {
        throw new RuntimeException(
            'Image upload failed or exceeds 5MB.'
        );
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);

    $ext = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ][$mime] ?? null;

    if (!$ext || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException(
            'Only genuine JPG, PNG, WEBP images accepted.'
        );
    }

    $dir = __DIR__ . '/../images/folio/';

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Cannot create upload folder.');
    }

    $file = 'portfolio-upload-' . bin2hex(random_bytes(9)) . '.' . $ext;

    if (!move_uploaded_file($f['tmp_name'], $dir . $file)) {
        throw new RuntimeException('Unable to save image.');
    }

    return 'images/folio/' . $file;
}

function mpDeleteUnusedImage($path)
{
    if (!$path) {
        return;
    }

    // Only remove images created by this upload system.
    if (!preg_match(
        '~^images/folio/portfolio-upload-[a-f0-9]{18}\.(jpg|png|webp)$~i',
        $path
    )) {
        return;
    }

    // Keep the image if another project still uses it.
    $used = mpOne(
        'SELECT id FROM portfolio_projects WHERE image=? LIMIT 1',
        [$path]
    );

    if ($used) {
        return;
    }

    $file = __DIR__ . '/../' . $path;

    if (is_file($file)) {
        unlink($file);
    }
}

if (empty($_SESSION['mp_csrf'])) {
    $_SESSION['mp_csrf'] = bin2hex(random_bytes(24));
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !hash_equals(
                $_SESSION['mp_csrf'],
                (string)($_POST['csrf'] ?? '')
            )
        ) {
            throw new RuntimeException(
                'Security token invalid. Refresh page.'
            );
        }

        $act = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);

        if ($act === 'save_category') {
            $name = trim((string)($_POST['name'] ?? ''));
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            $order = max(0, (int)($_POST['sort_order'] ?? 0));
            $status = isset($_POST['status']) ? 1 : 0;

            if (
                !$name ||
                !preg_match('/^[a-z][a-z0-9_-]{0,59}$/', $slug)
            ) {
                throw new RuntimeException(
                    'Category name and lowercase slug (e.g. web) are required.'
                );
            }

            if ($id) {
                mpSql(
                    'UPDATE portfolio_categories SET name=?,slug=?,sort_order=?,status=? WHERE id=?',
                    [$name, $slug, $order, $status, $id]
                );
            } else {
                mpSql(
                    'INSERT INTO portfolio_categories(name,slug,sort_order,status) VALUES(?,?,?,?)',
                    [$name, $slug, $order, $status]
                );
            }
        } elseif ($act === 'toggle_category' && $id) {
            mpSql(
                'UPDATE portfolio_categories SET status=1-status WHERE id=?',
                [$id]
            );
        } elseif ($act === 'delete_category' && $id) {
            mpSql(
                'DELETE FROM portfolio_categories WHERE id=?',
                [$id]
            );
        } elseif ($act === 'save_project') {
            $title = trim((string)($_POST['title'] ?? ''));
            $image = '';

            $type = ($_POST['media_type'] ?? 'image') === 'video'
                ? 'video'
                : 'image';

            $video = trim((string)($_POST['video_url'] ?? ''));
            $tag1 = trim((string)($_POST['tag_one'] ?? ''));
            $tag2 = trim((string)($_POST['tag_two'] ?? ''));
            $order = max(0, (int)($_POST['sort_order'] ?? 0));
            $status = isset($_POST['status']) ? 1 : 0;
            $special = isset($_POST['featured_layout']) ? 1 : 0;

            $old = $id
                ? mpOne(
                    'SELECT image FROM portfolio_projects WHERE id=?',
                    [$id]
                )
                : null;

            if ($id && !$old) {
                throw new RuntimeException('Project not found.');
            }

            $newUpload = mpUpload('upload_image');

            // New upload takes priority.
            // Otherwise, preserve the saved image during editing.
            if ($newUpload !== '') {
                $image = $newUpload;
            } elseif ($old && !empty($old['image'])) {
                $image = $old['image'];
            } else {
                throw new RuntimeException(
                    'Please upload a project image.'
                );
            }

            try {
                if (
                    !$title ||
                    !$image ||
                    !mpSafeImage($image) ||
                    !mpVideoUrl($video) ||
                    ($type === 'video' && $video === '')
                ) {
                    throw new RuntimeException(
                        'Title, valid image path, and valid YouTube/Vimeo URL (for videos) are required.'
                    );
                }

                if ($id) {
                    mpSql(
                        'UPDATE portfolio_projects SET title=?,image=?,media_type=?,video_url=?,tag_one=?,tag_two=?,sort_order=?,status=?,featured_layout=? WHERE id=?',
                        [
                            $title,
                            $image,
                            $type,
                            $video,
                            $tag1,
                            $tag2,
                            $order,
                            $status,
                            $special,
                            $id
                        ]
                    );
                } else {
                    mpSql(
                        'INSERT INTO portfolio_projects(title,image,media_type,video_url,tag_one,tag_two,sort_order,status,featured_layout) VALUES(?,?,?,?,?,?,?,?,?)',
                        [
                            $title,
                            $image,
                            $type,
                            $video,
                            $tag1,
                            $tag2,
                            $order,
                            $status,
                            $special
                        ]
                    );

                    $id = mpLastId();
                }

                mpSql(
                    'DELETE FROM portfolio_project_categories WHERE project_id=?',
                    [$id]
                );

                $chosen = $_POST['categories'] ?? [];

                if (!is_array($chosen)) {
                    $chosen = [];
                }

                $allowed = array_column(
                    mpAll('SELECT id FROM portfolio_categories'),
                    'id'
                );

                foreach (array_unique(array_map('intval', $chosen)) as $c) {
                    if ($c > 0 && in_array($c, $allowed)) {
                        mpSql(
                            'INSERT INTO portfolio_project_categories(project_id,category_id) VALUES(?,?)',
                            [$id, $c]
                        );
                    }
                }
            } catch (Throwable $e) {
                if ($newUpload) {
                    @unlink(__DIR__ . '/../' . $newUpload);
                }

                throw $e;
            }

            // Delete previous image after successful project update.
            if (
                $old &&
                $newUpload !== '' &&
                !empty($old['image']) &&
                $old['image'] !== $newUpload
            ) {
                mpDeleteUnusedImage($old['image']);
            }
        } elseif ($act === 'toggle_project' && $id) {
            mpSql(
                'UPDATE portfolio_projects SET status=1-status WHERE id=?',
                [$id]
            );
        } elseif ($act === 'delete_project' && $id) {
            mpSql(
                'DELETE FROM portfolio_projects WHERE id=?',
                [$id]
            );
        } elseif ($act === 'duplicate_project' && $id) {
            $p = mpOne(
                'SELECT * FROM portfolio_projects WHERE id=?',
                [$id]
            );

            if (!$p) {
                throw new RuntimeException('Project not found.');
            }

            mpSql(
                'INSERT INTO portfolio_projects(title,image,media_type,video_url,tag_one,tag_two,sort_order,status,featured_layout) VALUES(?,?,?,?,?,?,?,?,?)',
                [
                    $p['title'] . ' Copy',
                    $p['image'],
                    $p['media_type'],
                    $p['video_url'],
                    $p['tag_one'],
                    $p['tag_two'],
                    (int)$p['sort_order'] + 1,
                    0,
                    (int)$p['featured_layout']
                ]
            );

            $new = mpLastId();

            foreach (
                mpAll(
                    'SELECT category_id FROM portfolio_project_categories WHERE project_id=?',
                    [$id]
                ) as $c
            ) {
                mpSql(
                    'INSERT INTO portfolio_project_categories(project_id,category_id) VALUES(?,?)',
                    [$new, (int)$c['category_id']]
                );
            }
        } else {
            throw new RuntimeException('Invalid action.');
        }

        header('Location: main-portfolio.php?saved=1');
        exit;
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$categories = [];
$projects = [];
$projectEdit = null;
$categoryEdit = null;
$selected = [];

try {
    $categories = mpAll(
        'SELECT * FROM portfolio_categories ORDER BY sort_order,id'
    );

    $projects = mpAll(
        'SELECT p.*,GROUP_CONCAT(c.name ORDER BY c.sort_order SEPARATOR ", ") AS categories
        FROM portfolio_projects p
        LEFT JOIN portfolio_project_categories pc ON pc.project_id=p.id
        LEFT JOIN portfolio_categories c ON c.id=pc.category_id
        GROUP BY p.id
        ORDER BY p.sort_order,p.id'
    );

    $editId = (int)($_GET['edit_project'] ?? 0);

    if ($editId) {
        $projectEdit = mpOne(
            'SELECT * FROM portfolio_projects WHERE id=?',
            [$editId]
        );

        $selected = array_map(
            'intval',
            array_column(
                mpAll(
                    'SELECT category_id FROM portfolio_project_categories WHERE project_id=?',
                    [$editId]
                ),
                'category_id'
            )
        );
    }

    $editCat = (int)($_GET['edit_category'] ?? 0);

    if ($editCat) {
        $categoryEdit = mpOne(
            'SELECT * FROM portfolio_categories WHERE id=?',
            [$editCat]
        );
    }
} catch (Throwable $e) {
    $err = $e->getMessage() . ' (Import portfolio_gallery.sql first.)';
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
        .mp-switch-row {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            margin: 0;
        }

        .mp-switch {
            appearance: none !important;
            -webkit-appearance: none !important;
            display: inline-block !important;
            width: 52px !important;
            height: 26px !important;
            border: 0 !important;
            border-radius: 30px !important;
            background: #cbd5e1 !important;
            position: relative;
            cursor: pointer;
            margin: 0 !important;
            vertical-align: middle;
            transition: background .2s;
        }

        .mp-switch:before {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px #0003;
            transition: transform .2s;
        }

        .mp-switch:checked {
            background: #22c55e !important;
        }

        .mp-switch:checked:before {
            transform: translateX(26px);
        }

        .mp-switch-text {
            font-size: 15px;
            font-weight: 500;
            color: #64748b;
        }

        /* ========================================
           PORTFOLIO IMAGE LIVE PREVIEW
        ======================================== */

        .mp-image-preview-box {
            width: 100%;
            min-height: 140px;
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 12px;
        }

        .mp-image-preview-box img {
            width: 100%;
            max-width: 240px;
            height: 150px;
            object-fit: contain;
            border-radius: 5px;
        }

        #mpImagePlaceholder {
            color: #94a3b8;
            font-size: 13px;
        }

        /* MEDIA TYPE DROPDOWN */

        .mp-media-select {
            display: block !important;
            width: 100% !important;
            height: 48px !important;
            padding: 10px 14px !important;
            background: #fff !important;
            border: 1px solid #d1d5db !important;
            border-radius: 5px !important;
            color: #334155 !important;
            font-size: 14px !important;
            line-height: normal !important;
            opacity: 1 !important;
            appearance: auto !important;
            -webkit-appearance: menulist !important;
        }

        /* STATUS BADGES */

        .mp-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        .mp-status-active {
            background: #dcfce7;
            color: #15803d;
        }

        .mp-status-inactive {
            background: #e2e8f0;
            color: #64748b;
        }

        .mp-switch-text {
            transition: color .2s ease;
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
                    <h3 class="mb-3">Portfolio Gallery Management</h3>
                    <?php if ($err): ?>
                        <div class="alert alert-danger">
                            <?= mpEsc($err) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_GET['saved'])): ?>
                        <div class="alert alert-success">
                            Changes saved successfully.
                        </div>
                    <?php endif; ?>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4 class="card-title">
                                <?= $projectEdit ? 'Edit Project' : 'Add Project' ?>
                            </h4>

                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf" value="<?= mpEsc($_SESSION['mp_csrf']) ?>">
                                <input type="hidden" name="action" value="save_project">
                                <input type="hidden" name="id" value="<?= (int)($projectEdit['id'] ?? 0) ?>">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label>Project Title *</label>
                                        <input name="title" class="form-control" required value="<?= mpEsc($projectEdit['title'] ?? '') ?>">
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label>Upload Project Image (max 5 MB)</label>
                                        <input type="file" id="mpImageUpload" class="form-control" name="upload_image" accept="image/jpeg,image/png,image/webp">

                                        <div class="mp-image-preview-box mt-3">
                                            <img id="mpImagePreview" src="<?= !empty($projectEdit['image']) ? '../' . mpEsc($projectEdit['image']) : '' ?>" alt="Project Image Preview" style="<?= empty($projectEdit['image']) ? 'display:none;' : '' ?>">

                                            <span id="mpImagePlaceholder" style="<?= !empty($projectEdit['image']) ? 'display:none;' : '' ?>">No image selected
                                            </span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label>Media Type</label>
                                        <select name="media_type" class="form-control mp-media-select" id="mpMediaType">
                                            <option value="image">Image Popup</option>
                                            <option value="video" <?= ($projectEdit['media_type'] ?? '') === 'video' ? 'selected' : '' ?>>Video Popup</option>
                                        </select>
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label>Sort Order</label>
                                        <input type="number" min="0" name="sort_order" class="form-control" value="<?= (int)($projectEdit['sort_order'] ?? (count($projects) + 1)) ?>">
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label>Video URL (YouTube or Vimeo only)</label>
                                        <input name="video_url" class="form-control" value="<?= mpEsc($projectEdit['video_url'] ?? '') ?>" placeholder="https://www.youtube.com/watch?v=...">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label>First Tag</label>
                                        <input name="tag_one" class="form-control" value="<?= mpEsc($projectEdit['tag_one'] ?? '') ?>">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label>Second Tag</label>
                                        <input name="tag_two" class="form-control" value="<?= mpEsc($projectEdit['tag_two'] ?? '') ?>">
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label>Filter Categories (select multiple)</label>
                                        <div class="d-flex flex-wrap" style="gap:16px">
                                            <?php foreach ($categories as $c): ?>
                                                <label>
                                                    <input type="checkbox" name="categories[]" value="<?= (int)$c['id'] ?>"
                                                        <?= in_array((int)$c['id'], $selected) ? 'checked' : '' ?>><?= mpEsc($c['name'])
                                                        ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="mp-switch-row">
                                            <input type="checkbox" class="mp-switch" name="status" value="1" <?= !isset($projectEdit['status']) || (int)$projectEdit['status'] === 1 ? 'checked' : '' ?>>
                                            <span class="mp-switch-text"></span>
                                        </label>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label>
                                            <input type="checkbox"
                                                name="featured_layout"
                                                <?= !empty($projectEdit['featured_layout']) ? 'checked' : '' ?>>
                                            Alternate Gallery Layout (original third item)
                                        </label>
                                    </div>
                                </div>

                                <button class="btn btn-primary" type="submit">
                                    <?= $projectEdit ? 'Update' : 'Add' ?> Project
                                </button>

                                <?php if ($projectEdit): ?>
                                    <a href="main-portfolio.php" class="btn btn-light">Cancel Edit</a>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4 class="card-title">Portfolio Projects (<?= count($projects) ?>)</h4>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Image</th>
                                            <th>Project</th>
                                            <th>Type / Tags</th>
                                            <th>Categories</th>
                                            <th>Order</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($projects as $p): ?>
                                            <tr>
                                                <td>
                                                    <img style="height:48px;width:70px;object-fit:cover;border-radius:4px" src="../<?= mpEsc($p['image']) ?>"alt="">
                                                </td>
                                                <td><?= mpEsc($p['title']) ?></td>
                                                <td><?= mpEsc($p['media_type']) ?><br>
                                                    <small><?= mpEsc($p['tag_one']) ?> / <?= mpEsc($p['tag_two']) ?></small>
                                                </td>
                                                <td><?= mpEsc($p['categories'] ?? '') ?></td>
                                                <td><?= (int)$p['sort_order'] ?></td>
                                                <td>
                                                    <?php if ((int)$p['status'] === 1): ?>
                                                        <span class="mp-status-badge mp-status-active">
                                                            <i class="fa-solid fa-circle-check"></i>Active
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="mp-status-badge mp-status-inactive">
                                                            <i class="fa-solid fa-circle-xmark"></i>Inactive
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="white-space:nowrap">
                                                    <a class="btn btn-sm btn-outline-primary" href="?edit_project=<?= (int)$p['id'] ?>"><i class="fa-solid fa-pen"></i></a>

                                                    <?php foreach ([
                                                        'toggle_project' => '<i class="fa-solid fa-power-off"></i>',
                                                        'duplicate_project' => '<i class="fa-solid fa-copy"></i>',
                                                        'delete_project' => '<i class="fa-solid fa-trash"></i>'
                                                    ] as $action => $text): ?>

                                                        <form method="post" class="d-inline" onsubmit="return <?= $action === 'delete_project' ? "confirm('Delete this project?')" : 'true' ?>">
                                                            <input type="hidden" name="csrf" value="<?= mpEsc($_SESSION['mp_csrf']) ?>">
                                                            <input type="hidden" name="action" value="<?= $action ?>">
                                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">

                                                            <button class="btn btn-sm <?= $action === 'delete_project' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>" type="submit"><?= $text ?>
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

                    <div class="card">
                        <div class="card-body">
                            <h4 class="card-title">Gallery Filter Categories</h4>
                            <form method="post" class="row align-items-end">
                                <input type="hidden" name="csrf" value="<?= mpEsc($_SESSION['mp_csrf']) ?>">
                                <input type="hidden" name="action" value="save_category">
                                <input type="hidden" name="id" value="<?= (int)($categoryEdit['id'] ?? 0) ?>">

                                <div class="col-md-4 mb-3">
                                    <label>Category Name</label>
                                    <input class="form-control" name="name" required value="<?= mpEsc($categoryEdit['name'] ?? '') ?>">
                                </div>

                                <div class="col-md-3 mb-3">
                                    <label>CSS Slug (lowercase)</label>
                                    <input class="form-control" name="slug" pattern="[a-z][a-z0-9_-]*" required value="<?= mpEsc($categoryEdit['slug'] ?? '') ?>" placeholder="web">
                                </div>

                                <div class="col-md-2 mb-3">
                                    <label>Order</label>
                                    <input class="form-control" type="number" min="0" name="sort_order" value="<?= (int)($categoryEdit['sort_order'] ?? (count($categories) + 1)) ?>">
                                </div>

                                <div class="col-md-3 mb-3">
                                    <label class="mp-switch-row">
                                        <input type="checkbox" class="mp-switch" name="status" value="1"
                                            <?= !isset($categoryEdit['status']) || (int)$categoryEdit['status'] === 1 ? 'checked' : '' ?>>
                                        <span class="mp-switch-text"></span>
                                    </label>
                                </div>

                                <div class="col-12 mb-3">
                                    <button class="btn btn-success" type="submit">
                                        <?= $categoryEdit ? 'Update' : 'Add' ?> Category
                                    </button>

                                    <?php if ($categoryEdit): ?>
                                        <a class="btn btn-light" href="main-portfolio.php">Cancel</a>
                                    <?php endif; ?>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Slug</th>
                                            <th>Order</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($categories as $c): ?>
                                            <tr>
                                                <td><?= mpEsc($c['name']) ?></td>
                                                <td><?= mpEsc($c['slug']) ?></td>
                                                <td><?= (int)$c['sort_order'] ?></td>
                                                <td>
                                                    <span class="mp-status-badge <?= (int)$c['status'] === 1 ? 'mp-status-active' : 'mp-status-inactive' ?>">
                                                        <i class="fa-solid <?= (int)$c['status'] === 1 ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                                                        <?= (int)$c['status'] === 1 ? 'Active' : 'Inactive' ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <a class="btn btn-sm btn-outline-primary" href="?edit_category=<?= (int)$c['id'] ?>"><i class="fa-solid fa-pen"></i>
                                                    </a>

                                                    <?php foreach ([
                                                        'toggle_category' => '<i class="fa-solid fa-power-off"></i>',
                                                        'delete_category' => '<i class="fa-solid fa-trash"></i>'
                                                    ] as $action => $text): ?>

                                                        <form method="post" class="d-inline" onsubmit="return <?= $action === 'delete_category' ? "confirm('Delete category? Project assignments will be removed.')" : 'true' ?>">
                                                            <input type="hidden" name="csrf" value="<?= mpEsc($_SESSION['mp_csrf']) ?>">
                                                            <input type="hidden" name="action" value="<?= $action ?>">
                                                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">

                                                            <button class="btn btn-sm <?= $action === 'delete_category' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"type="submit"><?= $text ?>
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
            /* PROJECT & CATEGORY ACTIVE/INACTIVE SWITCH */

            document.querySelectorAll('.mp-switch-row').forEach(function (row) {
                const statusSwitch = row.querySelector('.mp-switch');
                const statusText = row.querySelector('.mp-switch-text');

                if (!statusSwitch || !statusText) return;

                function updateStatus() {
                    const isActive = statusSwitch.checked;

                    statusText.textContent = isActive ? 'Active' : 'Inactive';
                    statusText.style.color = isActive ? '#16a34a' : '#64748b';
                }

                updateStatus();

                statusSwitch.addEventListener('change', updateStatus);
            });

            /* PROJECT IMAGE LIVE PREVIEW */

            const imageInput = document.getElementById('mpImageUpload');
            const imagePreview = document.getElementById('mpImagePreview');
            const imagePlaceholder = document.getElementById('mpImagePlaceholder');

            if (imageInput && imagePreview && imagePlaceholder) {
                let previewUrl = null;

                imageInput.addEventListener('change', function () {
                    const file = this.files && this.files[0];

                    if (previewUrl) {
                        URL.revokeObjectURL(previewUrl);
                        previewUrl = null;
                    }

                    if (!file) {
                        imagePreview.style.display = imagePreview.getAttribute('src')
                            ? 'block' : 'none';

                        imagePlaceholder.style.display = imagePreview.getAttribute('src')
                            ? 'none' : 'block';

                        return;
                    }

                    if (!file.type.startsWith('image/')) {
                        alert('Please select a valid image.');
                        this.value = '';
                        return;
                    }

                    previewUrl = URL.createObjectURL(file);

                    imagePreview.src = previewUrl;
                    imagePreview.style.display = 'block';
                    imagePlaceholder.style.display = 'none';
                });
            }
        });
    </script>

</body>

</html>

