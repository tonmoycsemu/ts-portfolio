<?php

include('config.php');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$db = (isset($pdo) && $pdo instanceof PDO)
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

if (!$db) {
    exit('Database unavailable');
}

function sEsc($v)
{
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function sQuery($sql, $params = [])
{
    global $db;

    if ($db instanceof PDO) {
        $s = $db->prepare($sql);
        $s->execute($params);

        return $s;
    }

    $s = $db->prepare($sql);

    if (!$s) {
        throw new RuntimeException($db->error);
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

function sAll($sql, $params = [])
{
    $s = sQuery($sql, $params);

    return $s instanceof PDOStatement
        ? $s->fetchAll(PDO::FETCH_ASSOC)
        : $s->get_result()->fetch_all(MYSQLI_ASSOC);
}

function sOne($sql, $params = [])
{
    return sAll($sql, $params)[0] ?? null;
}

function sUpload()
{
    if (empty($_FILES['media_upload']['name'])) {
        return '';
    }

    $f = $_FILES['media_upload'];

    if (
        $f['error'] !== UPLOAD_ERR_OK ||
        $f['size'] > 5 * 1024 * 1024
    ) {
        throw new RuntimeException('Image must be under 5MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);

    $ext = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ][$mime] ?? null;

    if (!$ext || !is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException('Only JPG/PNG/WEBP accepted.');
    }

    $dir = __DIR__ . '/../images/folio/';

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Upload directory not writable.');
    }

    $path = 'portfolio-single-' . bin2hex(random_bytes(10)) . '.' . $ext;

    if (!move_uploaded_file($f['tmp_name'], $dir . $path)) {
        throw new RuntimeException('Upload failed.');
    }

    return 'images/folio/' . $path;
}

function sDeleteUnusedMediaImage($path)
{
    if (!$path) {
        return;
    }

    // Delete only images uploaded by Portfolio Single.
    if (!preg_match(
        '~^images/folio/portfolio-single-[a-f0-9]{20}\.(jpg|png|webp)$~i',
        $path
    )) {
        return;
    }

    // Do not delete an image used by another slide.
    $usedBySlide = sOne(
        'SELECT id FROM portfolio_project_media WHERE image=? LIMIT 1',
        [$path]
    );

    if ($usedBySlide) {
        return;
    }

    // Also protect images referenced by portfolio projects.
    $usedByProject = sOne(
        'SELECT id FROM portfolio_projects WHERE image=? LIMIT 1',
        [$path]
    );

    if ($usedByProject) {
        return;
    }

    $file = __DIR__ . '/../' . $path;

    if (is_file($file)) {
        @unlink($file);
    }
}

if (empty($_SESSION['single_token'])) {
    $_SESSION['single_token'] = bin2hex(random_bytes(32));
}

$err = '';

$pid = max(
    0,
    (int)($_GET['project_id'] ?? $_POST['project_id'] ?? 0)
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !hash_equals(
                $_SESSION['single_token'],
                (string)($_POST['csrf'] ?? '')
            )
        ) {
            throw new RuntimeException('Invalid security token.');
        }

        if (
            !$pid ||
            !sOne(
                'SELECT id FROM portfolio_projects WHERE id=?',
                [$pid]
            )
        ) {
            throw new RuntimeException(
                'Choose an existing gallery project.'
            );
        }

        $act = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);

        if ($act === 'details') {
            $keys = [
                'section_subtitle',
                'sidebar_title',
                'sidebar_description',
                'content_heading',
                'content_highlight',
                'content_subheading',
                'paragraph_one',
                'paragraph_two',
                'button_text',
                'button_url'
            ];

            $v = [];

            foreach ($keys as $k) {
                $v[] = trim((string)($_POST[$k] ?? ''));
            }

            if (
                $v[9] !== '' &&
                !filter_var($v[9], FILTER_VALIDATE_URL)
            ) {
                throw new RuntimeException(
                    'Project button needs a complete URL.'
                );
            }

            if (
                sOne(
                    'SELECT project_id FROM portfolio_project_details WHERE project_id=?',
                    [$pid]
                )
            ) {
                sQuery(
                    'UPDATE portfolio_project_details SET ' .
                    implode('=?,', $keys) .
                    '=? WHERE project_id=?',
                    array_merge($v, [$pid])
                );
            } else {
                sQuery(
                    'INSERT INTO portfolio_project_details(project_id,' .
                    implode(',', $keys) .
                    ') VALUES(' .
                    implode(',', array_fill(0, count($keys) + 1, '?')) .
                    ')',
                    array_merge([$pid], $v)
                );
            }
        } elseif ($act === 'media') {
            $type = ($_POST['media_type'] ?? 'image') === 'video'
                ? 'video'
                : 'image';

            $video = trim((string)($_POST['video_url'] ?? ''));

            $old = $id
                ? sOne(
                    'SELECT image FROM portfolio_project_media WHERE id=? AND project_id=?',
                    [$id, $pid]
                )
                : null;

            if ($id && !$old) {
                throw new RuntimeException('Slide not found.');
            }

            $image = sUpload();

            if (!$image && $old) {
                $image = $old['image'];
            }

            if (!$image) {
                throw new RuntimeException('Upload a slide image.');
            }

            if (
                $type === 'video' &&
                (
                    !filter_var($video, FILTER_VALIDATE_URL) ||
                    !preg_match(
                        '~^https://(?:www\\.)?(?:youtube\\.com/|youtu\\.be/|vimeo\\.com/)~i',
                        $video
                    )
                )
            ) {
                throw new RuntimeException(
                    'Valid YouTube/Vimeo URL required.'
                );
            }

            $values = [
                trim((string)($_POST['caption'] ?? '')),
                $image,
                $type,
                $video,
                max(0, (int)($_POST['sort_order'] ?? 0)),
                isset($_POST['status']) ? 1 : 0
            ];

            try {
                if ($id) {
                    sQuery(
                        'UPDATE portfolio_project_media SET caption=?,image=?,media_type=?,video_url=?,sort_order=?,status=? WHERE id=? AND project_id=?',
                        array_merge($values, [$id, $pid])
                    );
                } else {
                    sQuery(
                        'INSERT INTO portfolio_project_media(project_id,caption,image,media_type,video_url,sort_order,status) VALUES(?,?,?,?,?,?,?)',
                        array_merge([$pid], $values)
                    );
                }
            } catch (Throwable $e) {
                if (
                    $image !== '' &&
                    (!$old || $image !== $old['image'])
                ) {
                    @unlink(__DIR__ . '/../' . $image);
                }

                throw $e;
            }

            // Remove the old image after successful replacement.
            if (
                $old &&
                $image !== $old['image']
            ) {
                sDeleteUnusedMediaImage($old['image']);
            }
        } elseif ($act === 'accordion') {
            $heading = trim((string)($_POST['heading'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));

            if (!$heading || !$body) {
                throw new RuntimeException(
                    'Accordion heading and text required.'
                );
            }

            $values = [
                $heading,
                $body,
                max(0, (int)($_POST['sort_order'] ?? 0)),
                isset($_POST['status']) ? 1 : 0
            ];

            if ($id) {
                sQuery(
                    'UPDATE portfolio_project_accordions SET heading=?,body=?,sort_order=?,status=? WHERE id=? AND project_id=?',
                    array_merge($values, [$id, $pid])
                );
            } else {
                sQuery(
                    'INSERT INTO portfolio_project_accordions(project_id,heading,body,sort_order,status) VALUES(?,?,?,?,?)',
                    array_merge([$pid], $values)
                );
            }
        } elseif (
            in_array(
                $act,
                [
                    'delete_media',
                    'toggle_media',
                    'duplicate_media',
                    'delete_accordion',
                    'toggle_accordion',
                    'duplicate_accordion'
                ],
                true
            ) && $id
        ) {
            $mediaAction = str_ends_with($act, '_media');

            $table = $mediaAction
                ? 'portfolio_project_media'
                : 'portfolio_project_accordions';

            if (str_starts_with($act, 'duplicate_')) {
                $original = sOne(
            "SELECT * FROM $table WHERE id=? AND project_id=?",
                    [$id, $pid]
                );

                if (!$original) {
                    throw new RuntimeException('Item not found.');
                }

                $nextOrder = sOne(
            "SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order
             FROM $table WHERE project_id=?",
                    [$pid]
                );

                $order = (int)$nextOrder['next_order'];

                if ($mediaAction) {
                    sQuery(
                        'INSERT INTO portfolio_project_media
                        (project_id,caption,image,media_type,video_url,sort_order,status)
                        VALUES(?,?,?,?,?,?,?)',
                        [
                            $pid,
                            $original['caption'],
                            $original['image'],
                            $original['media_type'],
                            $original['video_url'],
                            $order,
                            (int)$original['status']
                        ]
                    );
                } else {
                    sQuery(
                        'INSERT INTO portfolio_project_accordions
                        (project_id,heading,body,sort_order,status)
                        VALUES(?,?,?,?,?)',
                        [
                            $pid,
                            $original['heading'],
                            $original['body'],
                            $order,
                            (int)$original['status']
                        ]
                    );
                }
            } elseif (str_starts_with($act, 'delete_')) {
                sQuery(
        "DELETE FROM $table WHERE id=? AND project_id=?",
                    [$id, $pid]
                );
            } else {
                sQuery(
        "UPDATE $table SET status=1-status
         WHERE id=? AND project_id=?",
                    [$id, $pid]
                );
            }
        } else {
            throw new RuntimeException('Unknown action.');
        }

        header(
            'Location: main-portfolio-single.php?project_id=' .
            $pid .
            '&saved=1'
        );
        exit;
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$projects = [];
$project = null;
$detail = [];
$media = [];
$acc = [];
$editMedia = null;
$editAcc = null;

try {
    $projects = sAll(
        'SELECT id,title,status FROM portfolio_projects ORDER BY sort_order,id'
    );

    if ($pid) {
        $project = sOne(
            'SELECT * FROM portfolio_projects WHERE id=?',
            [$pid]
        );

        if ($project) {
            $detail = sOne(
                'SELECT * FROM portfolio_project_details WHERE project_id=?',
                [$pid]
            ) ?? [];

            $media = sAll(
                'SELECT * FROM portfolio_project_media WHERE project_id=? ORDER BY sort_order,id',
                [$pid]
            );

            $acc = sAll(
                'SELECT * FROM portfolio_project_accordions WHERE project_id=? ORDER BY sort_order,id',
                [$pid]
            );

            $mid = (int)($_GET['edit_media'] ?? 0);
            $aid = (int)($_GET['edit_accordion'] ?? 0);

            if ($mid) {
                $editMedia = sOne(
                    'SELECT * FROM portfolio_project_media WHERE project_id=? AND id=?',
                    [$pid, $mid]
                );
            }

            if ($aid) {
                $editAcc = sOne(
                    'SELECT * FROM portfolio_project_accordions WHERE project_id=? AND id=?',
                    [$pid, $aid]
                );
            }
        }
    }
} catch (Throwable $e) {
    $err = $e->getMessage() . ' (Import portfolio_single.sql first.)';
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
        .ps-status-row {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }

        .ps-switch {
            appearance: none !important;
            -webkit-appearance: none !important;
            width: 52px !important;
            height: 26px !important;
            border-radius: 26px !important;
            border: 0 !important;
            background: #cbd5e1 !important;
            position: relative;
            cursor: pointer;
            margin: 0 !important;
        }

        .ps-switch:before {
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

        .ps-switch:checked {
            background: #22c55e !important;
        }

        .ps-switch:checked:before {
            transform: translateX(26px);
        }

        .ps-switch-text {
            font-weight: 600;
        }

        .ps-preview {
            max-width: 230px;
            max-height: 145px;
            object-fit: contain;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 6px;
            background: white;
        }

        .ps-table-img {
            height: 56px;
            width: 85px;
            object-fit: cover;
            border-radius: 5px;
        }

        /* Align status switch with form fields */
        .ps-status-field {
            display: flex;
            align-items: center;
            min-height: 10px;
            padding-top: 14px;
        }

        .ps-status-field .ps-status-row {
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 12px;
        }

        .ps-status-field .ps-switch-text {
            display: inline-block;
            min-width: 65px;
            line-height: 26px;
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
                    <h3 class="mb-4">Portfolio Single Management</h3>
                    <?php if ($err): ?>
                        <div class="alert alert-danger">
                            <?= sEsc($err) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_GET['saved'])): ?>
                        <div class="alert alert-success">Changes saved successfully.</div>
                    <?php endif; ?>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4>Select a Gallery Project</h4>
                            <form method="get">
                                <select name="project_id" class="form-control" style="height:48px;max-width:750px"
                                    onchange="this.form.submit()">
                                    <option value="">-- Select project --</option>
                                    <?php foreach ($projects as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" <?= $pid === (int)$p['id'] ? 'selected' : '' ?>>
                                            #<?= (int)$p['id'] ?> — <?= sEsc($p['title']) ?><?= $p['status'] ? '' : ' (Inactive)' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>

                    <?php if ($project): ?>
                        <div class="mb-4">
                            <a href="../portfolio-single.php?id=<?= $pid ?>" target="_blank" class="btn btn-outline-primary">Preview Single Page<i class="fa-solid fa-up-right-from-square"></i></a>
                        </div>

                        <div class="card mb-4">
                            <div class="card-body">
                                <h4 class="card-title">Project Details — <?= sEsc($project['title']) ?></h4>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= sEsc($_SESSION['single_token']) ?>">
                                    <input type="hidden" name="project_id" value="<?= $pid ?>">
                                    <input type="hidden" name="action" value="details">
                                    <div class="row">
                                        <?php foreach ([
                                            'section_subtitle' => 'Section Subtitle',
                                            'sidebar_title' => 'Sidebar Title',
                                            'content_heading' => 'Main Heading',
                                            'content_highlight' => 'Highlighted Word',
                                            'content_subheading' => 'Subheading',
                                            'button_text' => 'External Button Text',
                                            'button_url' => 'External Button URL'
                                        ] as $key => $label): ?>

                                            <div class="col-md-6 mb-3">
                                                <label><?= sEsc($label) ?></label>
                                                <input type="text" class="form-control" name="<?= sEsc($key) ?>" value="<?= sEsc($detail[$key] ?? '') ?>">
                                            </div>

                                        <?php endforeach; ?>

                                        <?php foreach ([
                                            'sidebar_description' => 'Sidebar Description',
                                            'paragraph_one' => 'First Paragraph',
                                            'paragraph_two' => 'Second Paragraph'
                                        ] as $key => $label): ?>

                                            <div class="col-12 mb-3">
                                                <label><?= sEsc($label) ?></label>
                                                <textarea name="<?= sEsc($key) ?>" class="form-control" rows="4"><?= sEsc($detail[$key] ?? '') ?></textarea>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Save Project Details</button>
                                </form>
                            </div>
                        </div>

                        <div class="card mb-4">
                            <div class="card-body">
                                <h4>Project Slider — Add / Edit Image or Video</h4>
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf" value="<?= sEsc($_SESSION['single_token']) ?>">
                                    <input type="hidden" name="project_id" value="<?= $pid ?>">
                                    <input type="hidden" name="action" value="media">
                                    <input type="hidden" name="id" value="<?= (int)($editMedia['id'] ?? 0) ?>">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label>Slide Caption</label>
                                            <input class="form-control" name="caption" value="<?= sEsc($editMedia['caption'] ?? '') ?>">
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label>Upload Slide Image (JPG/PNG/WEBP, max 5 MB)</label>
                                            <input class="form-control" id="psMediaUpload" type="file" name="media_upload" accept="image/jpeg,image/png,image/webp"<?= $editMedia ? '' : 'required' ?>
                                            >
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label>Media Type</label>
                                            <select class="form-control" name="media_type" style="height:46px">
                                                <option value="image">Image Popup</option>

                                                <option value="video"
                                                    <?= ($editMedia['media_type'] ?? '') === 'video' ? 'selected' : '' ?>>
                                                    Video Popup
                                                </option>
                                            </select>
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label>Video URL (YouTube/Vimeo; video only)</label>
                                            <input class="form-control" name="video_url" value="<?= sEsc($editMedia['video_url'] ?? '') ?>">
                                        </div>

                                        <div class="col-md-4 mb-3">
                                            <label>Sort Order</label>
                                            <input class="form-control" type="number" min="0" name="sort_order" value="<?= (int)($editMedia['sort_order'] ?? (count($media) + 1)) ?>">
                                        </div>

                                        <div class="col-md-8 mb-3 ps-status-field">
                                            <label class="ps-status-row">
                                                <input class="ps-switch" type="checkbox" name="status" value="1"
                                                    <?= !isset($editMedia['status']) || (int)$editMedia['status'] === 1 ? 'checked' : '' ?>>
                                                <span class="ps-switch-text"></span>
                                            </label>
                                        </div>

                                        <div class="col-12 mb-3" id="psPreviewContainer" style="<?= $editMedia ? '' : 'display:none;' ?>">
                                            <img id="psPreview" class="ps-preview" src="<?= $editMedia ? '../' . sEsc($editMedia['image']) : '' ?>" alt="Slide image preview">
                                        </div>
                                    </div>

                                    <button class="btn btn-success">
                                        <?= $editMedia ? '<i class="fa-solid fa-rotate"></i>Update' : '<i class="fa-solid fa-plus"></i>Add' ?> Slide
                                    </button>

                                    <?php if ($editMedia): ?>
                                        <a class="btn btn-light" href="?project_id=<?= $pid ?>"><i class="fa-solid fa-ban"></i>Cancel</a>
                                    <?php endif; ?>
                                </form>

                                <div class="table-responsive mt-4">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>Image</th>
                                                <th>Caption</th>
                                                <th>Type</th>
                                                <th>Order</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            <?php foreach ($media as $m): ?>
                                                <tr>
                                                    <td>
                                                        <img class="ps-table-img" src="../<?= sEsc($m['image']) ?>"alt="">
                                                    </td>
                                                    <td><?= sEsc($m['caption']) ?></td>
                                                    <td><?= sEsc($m['media_type']) ?></td>
                                                    <td><?= (int)$m['sort_order'] ?></td>
                                                    <td><?= $m['status'] ? 'Active' : 'Inactive' ?></td>
                                                    <td>
                                                        <a class="btn btn-sm btn-outline-primary" href="?project_id=<?= $pid ?>&edit_media=<?= (int)$m['id'] ?>"><i class="fa-solid fa-pen"></i>Edit
                                                        </a>

                                                        <?php foreach ([
                                                            'duplicate_media' => '<i class="fa-solid fa-copy"></i>Duplicate',
                                                            'toggle_media' => '<i class="fa-solid fa-power-off"></i>Toggle',
                                                            'delete_media' => '<i class="fa-solid fa-trash"></i>Delete'
                                                        ] as $act => $title): ?>

                                                            <form class="d-inline" method="post" onsubmit="return confirm(&quot;Proceed with this action?&quot;)">
                                                                <input type="hidden" name="csrf" value="<?= sEsc($_SESSION['single_token']) ?>">
                                                                <input type="hidden" name="project_id" value="<?= $pid ?>">
                                                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                                                <input type="hidden" name="action" value="<?= $act ?>">
                                                                <button class="btn btn-sm <?= $act === 'delete_media' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"><?= $title ?>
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
                                <h4>Accordion Items</h4>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= sEsc($_SESSION['single_token']) ?>">
                                    <input type="hidden" name="project_id" value="<?= $pid ?>">
                                    <input type="hidden" name="action" value="accordion">
                                    <input type="hidden" name="id" value="<?= (int)($editAcc['id'] ?? 0) ?>">
                                    <div class="row">
                                        <div class="col-md-8 mb-3">
                                            <label>Accordion Heading</label>
                                            <input required class="form-control" name="heading" value="<?= sEsc($editAcc['heading'] ?? '') ?>">
                                        </div>

                                        <div class="col-md-4 mb-3">
                                            <label>Sort Order</label>
                                            <input type="number" min="0" class="form-control" name="sort_order" value="<?= (int)($editAcc['sort_order'] ?? (count($acc) + 1)) ?>">
                                        </div>

                                        <div class="col-12 mb-3">
                                            <label>Accordion Content</label>
                                            <textarea name="body" class="form-control" rows="5"required><?= sEsc($editAcc['body'] ?? '') ?></textarea>
                                        </div>

                                        <div class="col-12 mb-3">
                                            <label class="ps-status-row">
                                                <input type="checkbox" class="ps-switch" name="status" value="1" <?= !isset($editAcc['status']) || (int)$editAcc['status'] === 1 ? 'checked' : '' ?>>
                                                <span class="ps-switch-text"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <button class="btn btn-success">
                                        <?= $editAcc ? '<i class="fa-solid fa-rotate"></i>Update' : '<i class="fa-solid fa-plus"></i>Add' ?> Accordion
                                    </button>

                                    <?php if ($editAcc): ?>
                                        <a href="?project_id=<?= $pid ?>" class="btn btn-light"><i class="fa-solid fa-ban"></i>Cancel</a>
                                    <?php endif; ?>
                                </form>

                                <div class="table-responsive mt-4">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>Heading</th>
                                                <th>Details</th>
                                                <th>Order</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            <?php foreach ($acc as $a): ?>
                                                <tr>
                                                    <td><?= sEsc($a['heading']) ?></td>
                                                    <td style="min-width:300px;max-width:500px;white-space:normal;">
                                                        <details>
                                                            <summary style="cursor:pointer;color:#2563eb;">
                                                                <?= sEsc(mb_strimwidth($a['body'], 0, 100, '...')) ?>
                                                                <span style="font-weight:600;">Show More</span>
                                                            </summary>
                                                            <div style="margin-top:10px;white-space:pre-wrap;line-height:1.6;">
                                    <?= sEsc($a['body']) ?>
                                  </div>
                                                        </details>
                                                    </td>

                                                    <td><?= (int)$a['sort_order'] ?></td>
                                                    <td><?= $a['status'] ? 'Active' : 'Inactive' ?></td>

                                                    <td>
                                                        <a class="btn btn-sm btn-outline-primary" href="?project_id=<?= $pid ?>&edit_accordion=<?= (int)$a['id'] ?>"><i class="fa-solid fa-pen"></i>Edit
                                                        </a>

                                                        <?php foreach ([
                                                            'duplicate_accordion' => '<i class="fa-solid fa-copy"></i> Duplicate',
                                                            'toggle_accordion' => '<i class="fa-solid fa-power-off"></i> Toggle',
                                                            'delete_accordion' => '<i class="fa-solid fa-trash"></i> Delete'
                                                        ] as $act => $title): ?>

                                                            <form method="post" class="d-inline" onsubmit="return confirm(&quot;Proceed with this action?&quot;)">
                                                                <input type="hidden" name="csrf" value="<?= sEsc($_SESSION['single_token']) ?>">
                                                                <input type="hidden" name="project_id" value="<?= $pid ?>">
                                                                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                                                <input type="hidden" name="action" value="<?= $act ?>">

                                                                <button class="btn btn-sm <?= $act === 'delete_accordion' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"><?= $title ?>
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

        document.querySelectorAll('.ps-status-row').forEach(function (row) {
            const toggle = row.querySelector('.ps-switch');
            const statusText = row.querySelector('.ps-switch-text');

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

        document.addEventListener('DOMContentLoaded', function () {
            const uploadInput = document.getElementById('psMediaUpload');
            const preview = document.getElementById('psPreview');
            const container = document.getElementById('psPreviewContainer');

            if (!uploadInput || !preview || !container) return;

            uploadInput.addEventListener('change', function () {
                const file = this.files && this.files[0];

                if (file) {
                    preview.src = URL.createObjectURL(file);
                    container.style.display = 'block';
                }
            });
        });
    </script>

</body>

</html>

