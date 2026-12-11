
<?php
include('config.php');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$db = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : ((isset($conn) && $conn instanceof mysqli)
        ? $conn
        : ((isset($mysqli) && $mysqli instanceof mysqli)
            ? $mysqli
            : null));

if (!$db) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

if ($db instanceof PDO) {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

function pcEsc($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function pcQuery($sql, $params = [])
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

function pcAll($sql, $params = [])
{
    $s = pcQuery($sql, $params);

    return $s instanceof PDOStatement
        ? $s->fetchAll(PDO::FETCH_ASSOC)
        : $s->get_result()->fetch_all(MYSQLI_ASSOC);
}

function pcOne($sql, $params = [])
{
    return pcAll($sql, $params)[0] ?? null;
}

function pcSafeLink($v)
{
    return $v === '#' || preg_match('~^https?://[^\s]+$~i', $v);
}

if (empty($_SESSION['pc_csrf'])) {
    $_SESSION['pc_csrf'] = bin2hex(random_bytes(32));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['pc_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Invalid security token. Reload page.');
        }

        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);

        if ($action === 'settings') {
            $fields = [
                'banner_heading',
                'banner_highlight',
                'banner_description',
                'banner_background',
                'banner_subtitle',
                'banner_button_text',
                'section_label',
                'details_heading',
                'details_description',
                'phone',
                'location_text',
                'email',
                'map_url',
                'form_heading',
                'form_description',
                'cta_heading'
            ];

            $v = [];

            foreach ($fields as $f) {
                $v[$f] = trim((string)($_POST[$f] ?? ''));
            }

            // Preserve the existing image when no new file is uploaded.
            $currentContact = pcOne(
                'SELECT banner_background FROM portfolio_contact_settings ORDER BY id ASC LIMIT 1'
            );

            $v['banner_background'] = $currentContact['banner_background'] ?? '';

            if (
                isset($_FILES['banner_image']) &&
                $_FILES['banner_image']['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                $file = $_FILES['banner_image'];

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Image upload failed. Please try again.');
                }

                if ($file['size'] > 5 * 1024 * 1024 || $file['size'] <= 0) {
                    throw new RuntimeException('Image size must be under 5 MB.');
                }

                if (!is_uploaded_file($file['tmp_name'])) {
                    throw new RuntimeException('Invalid uploaded file.');
                }

                $mime = (new finfo(FILEINFO_MIME_TYPE))
                    ->file($file['tmp_name']);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowed[$mime]) || !getimagesize($file['tmp_name'])) {
                    throw new RuntimeException('Only valid JPG, PNG and WebP images are allowed.');
                }

                $uploadDir = dirname(__DIR__) . '/images/uploads/contact/';

                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                    throw new RuntimeException('Unable to create image upload directory.');
                }

                $fileName = 'contact-banner-' . bin2hex(random_bytes(12))
                    . '.' . $allowed[$mime];

                $destination = $uploadDir . $fileName;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    throw new RuntimeException('Unable to save uploaded image.');
                }

                $v['banner_background'] = 'images/uploads/contact/' . $fileName;
            }

            foreach (['banner_heading', 'details_heading', 'phone', 'email', 'cta_heading'] as $f) {
                if ($v[$f] === '') {
                    throw new RuntimeException($f . ' is required.');
                }
            }

            if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid contact email.');
            }

            if (
                $v['banner_background'] !== '' &&
                (
                    strpos($v['banner_background'], '..') !== false ||
                    !preg_match('~^[A-Za-z0-9_./-]+$~', $v['banner_background'])
                )
            ) {
                throw new RuntimeException('Background must be a relative image path.');
            }

            if (
                !preg_match('~^https://www\.google\.com/maps\?[^\s]+$~i', $v['map_url']) &&
                !preg_match('~^https://www\.google\.com/maps/embed\?[^\s]+$~i', $v['map_url'])
            ) {
                throw new RuntimeException('Use a Google Maps embed URL (https://www.google.com/maps?...&output=embed).');
            }

            $status = isset($_POST['status']) ? 1 : 0;

            $old = pcOne('SELECT id FROM portfolio_contact_settings ORDER BY id ASC LIMIT 1');

            if ($old) {
                pcQuery(
                    'UPDATE portfolio_contact_settings SET ' . implode('=?,', $fields) . '=?,status=? WHERE id=?',
                    array_merge(array_values($v), [$status, (int)$old['id']])
                );
            } else {
                pcQuery(
                    'INSERT INTO portfolio_contact_settings(' . implode(',', $fields) . ',status) VALUES (' . implode(',', array_fill(0, count($fields) + 1, '?')) . ')',
                    array_merge(array_values($v), [$status])
                );
            }

            // Delete the previous contact banner after successful DB save.
            $oldImagePath = $currentContact['banner_background'] ?? '';
            $newImagePath = $v['banner_background'] ?? '';

            $uploadPrefix = 'images/uploads/contact/';

            if (
                $oldImagePath !== '' &&
                $oldImagePath !== $newImagePath &&
                strpos($oldImagePath, $uploadPrefix) === 0
            ) {
                $oldFileName = substr(
                    $oldImagePath,
                    strlen($uploadPrefix)
                );

                if (
                    $oldFileName !== '' &&
                    basename($oldFileName) === $oldFileName
                ) {
                    $oldFile = dirname(__DIR__)
                        . '/images/uploads/contact/'
                        . $oldFileName;

                    if (is_file($oldFile)) {
                        unlink($oldFile);
                    }
                }
            }
        } elseif ($action === 'social_save') {
            $platform = trim((string)($_POST['platform'] ?? ''));
            $icon = trim((string)($_POST['icon'] ?? ''));
            $url = trim((string)($_POST['url'] ?? ''));
            $sort = max(0, (int)($_POST['sort_order'] ?? 0));
            $status = isset($_POST['status']) ? 1 : 0;

            if ($platform === '' || $icon === '' || !pcSafeLink($url)) {
                throw new RuntimeException('Provide platform, icon and a valid https URL (or #).');
            }

            if ($id) {
                pcQuery(
                    'UPDATE portfolio_contact_socials SET platform=?,icon=?,url=?,sort_order=?,status=? WHERE id=?',
                    [$platform, $icon, $url, $sort, $status, $id]
                );
            } else {
                pcQuery(
                    'INSERT INTO portfolio_contact_socials(platform,icon,url,sort_order,status) VALUES(?,?,?,?,?)',
                    [$platform, $icon, $url, $sort, $status]
                );
            }
        } elseif ($action === 'social_toggle' && $id) {
            pcQuery(
                'UPDATE portfolio_contact_socials SET status=IF(status=1,0,1) WHERE id=?',
                [$id]
            );
        } elseif ($action === 'social_delete' && $id) {
            pcQuery(
                'DELETE FROM portfolio_contact_socials WHERE id=?',
                [$id]
            );
        } elseif ($action === 'message_toggle' && $id) {
            pcQuery(
                'UPDATE portfolio_contact_messages SET is_read=IF(is_read=1,0,1) WHERE id=?',
                [$id]
            );
        } elseif ($action === 'message_delete' && $id) {
            pcQuery(
                'DELETE FROM portfolio_contact_messages WHERE id=?',
                [$id]
            );
        } else {
            throw new RuntimeException('Unknown action.');
        }

        header('Location: portfolio-contact.php?done=1');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$settings = null;
$socials = [];
$messages = [];
$socialEdit = null;

try {
    $settings = pcOne(
        'SELECT * FROM portfolio_contact_settings ORDER BY id ASC LIMIT 1'
    );

    $socials = pcAll(
        'SELECT * FROM portfolio_contact_socials ORDER BY sort_order ASC,id ASC'
    );

    $messages = pcAll(
        'SELECT * FROM portfolio_contact_messages ORDER BY created_at DESC,id DESC LIMIT 200'
    );

    if ((int)($_GET['edit_social'] ?? 0) > 0) {
        $socialEdit = pcOne(
            'SELECT * FROM portfolio_contact_socials WHERE id=?',
            [(int)$_GET['edit_social']]
        );
    }
} catch (Throwable $e) {
    $error = $e->getMessage() . ' (Import the SQL first.)';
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
        .switch-row {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }

        .pc-switch {
            appearance: none !important;
            -webkit-appearance: none !important;
            width: 52px !important;
            height: 26px !important;
            position: relative;
            background: #cbd5e1 !important;
            border: 0 !important;
            border-radius: 20px !important;
            cursor: pointer;
            transition: background .2s;
            margin: 0 !important;
        }

        .pc-switch:before {
            content: "";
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

        .pc-switch:checked {
            background: #22c55e !important;
        }

        .pc-switch:checked:before {
            transform: translateX(26px);
        }

        .pc-switch:focus-visible {
            outline: 2px solid #166534 !important;
            outline-offset: 2px;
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
                    <h3 class="mb-4">Portfolio Contact Management</h3>
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= pcEsc($error) ?></div>
                    <?php endif; ?>

                    <?php if (isset($_GET['done'])): ?>
                        <div class="alert alert-success">Changes saved successfully.</div>
                    <?php endif; ?>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4 class="card-title mb-3">Contact Page Settings & CTA</h4>
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf" value="<?= pcEsc($_SESSION['pc_csrf']) ?>">
                                <input type="hidden" name="action" value="settings">
                                <div class="row">
                                    <?php
                                    $fields = [
                                        'banner_heading' => 'Banner Heading',
                                        'banner_highlight' => 'Banner Highlight Word',
                                        'banner_description' => 'Banner Description',
                                        'banner_background' => 'Banner Background Image (relative path)',
                                        'banner_subtitle' => 'Banner Subtitle',
                                        'banner_button_text' => 'Banner Scroll Button',
                                        'section_label' => 'Contact Section Label',
                                        'details_heading' => 'Details Heading',
                                        'details_description' => 'Details Description',
                                        'phone' => 'Phone',
                                        'location_text' => 'Location',
                                        'email' => 'Email',
                                        'map_url' => 'Google Map Embed URL',
                                        'form_heading' => 'Contact Form Heading',
                                        'form_description' => 'Contact Form Description',
                                        'cta_heading' => 'Bottom CTA Heading'
                                    ];

                                    ?>
                                    <?php foreach ($fields as $key => $caption): ?>
                                        <div class="col-md-<?= in_array($key, ['banner_description', 'details_description', 'form_description', 'banner_background'], true) ? 12 : 6 ?> mb-3">

                                            <?php if ($key === 'banner_background'): ?>

                                                <label for="pc_banner_image" class="form-label">
                                                    Banner Background Image
                                                </label>

                                                <input
                                                    type="file"
                                                    class="form-control"
                                                    id="pc_banner_image"
                                                    name="banner_image"
                                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                                >

                                                <small class="text-muted d-block mt-2">
                                                    JPG, PNG or WebP. Maximum size: 5 MB.
                                                    Leave empty to keep the current image.
                                                </small>

                                                <div class="mt-3">
                                                    <img
                                                        id="pcBannerPreview"
                                                        src="<?= !empty($settings['banner_background']) ? '../' . pcEsc($settings['banner_background']) : '' ?>"
                                                        alt="Banner Background Preview"
                                                        style="max-width:450px;width:100%;height:230px;object-fit:cover;border:1px solid #ddd;border-radius:6px;<?= empty($settings['banner_background']) ? 'display:none;' : '' ?>"
                                                    >
                                                </div>

                                            <?php else: ?>

                                                <label for="pc_<?= pcEsc($key) ?>" class="form-label">
                                                    <?= pcEsc($caption) ?>
                                                </label>

                                                <?php if (in_array($key, ['banner_description', 'details_description', 'form_description'], true)): ?>

                                                    <textarea
                                                        class="form-control"
                                                        rows="3"
                                                        id="pc_<?= pcEsc($key) ?>"
                                                        name="<?= pcEsc($key) ?>"
                                                    ><?= pcEsc($settings[$key] ?? '') ?></textarea>

                                                <?php else: ?>

                                                    <input
                                                        class="form-control"
                                                        id="pc_<?= pcEsc($key) ?>"
                                                        name="<?= pcEsc($key) ?>"
                                                        value="<?= pcEsc($settings[$key] ?? '') ?>"
                                                    >

                                                <?php endif; ?>

                                            <?php endif; ?>

                                        </div>
                                    <?php endforeach; ?>

                                    <div class="col-12 mb-3">
                                        <label class="switch-row">
                                            <input class="pc-switch" type="checkbox" id="pcPageStatus" name="status" value="1" <?= !isset($settings['status']) || $settings['status'] ? 'checked' : '' ?>>
                                            <span id="pcPageStatusLabel">Active</span>
                                        </label>
                                    </div>
                                </div>
                                <button class="btn btn-primary" type="submit">Save Contact Settings</button>
                            </form>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-body">
                            <h4 class="card-title">Bottom CTA Social Links</h4>
                            <form method="post" class="row align-items-end mb-4">
                                <input type="hidden" name="csrf" value="<?= pcEsc($_SESSION['pc_csrf']) ?>">
                                <input type="hidden" name="action" value="social_save">
                                <input type="hidden" name="id" value="<?= (int)($socialEdit['id'] ?? 0) ?>">

                                <?php foreach (['platform' => 'Platform', 'icon' => 'Font Awesome Icon Class', 'url' => 'URL', 'sort_order' => 'Sort Order'] as $key => $label): ?>
                                    <div class="col-md-3 mb-2">
                                        <label><?= pcEsc($label) ?></label>
                                        <input class="form-control" name="<?= pcEsc($key) ?>" value="<?= pcEsc($socialEdit[$key] ?? ($key === 'sort_order' ? '0' : '')) ?>" <?= $key === 'platform' ? 'required' : '' ?>>
                                    </div>
                                <?php endforeach; ?>

                                <div class="col-12 mb-2">
                                    <label class="switch-row">
                                        <input class="pc-switch" type="checkbox" id="pcSocialStatus" name="status" value="1" <?= !isset($socialEdit['status']) || $socialEdit['status'] ? 'checked' : '' ?>>
                                        <span id="pcSocialStatusLabel">Active</span>
                                    </label>
                                </div>

                                <div class="col-12">
                                    <button class="btn btn-success" type="submit">
                                        <?= $socialEdit ? 'Update' : 'Add' ?> Social Link
                                    </button>

                                    <?php if ($socialEdit): ?>
                                        <a href="portfolio-contact.php" class="btn btn-light">Cancel Edit</a>
                                    <?php endif; ?>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Platform</th>
                                            <th>Icon</th>
                                            <th>URL</th>
                                            <th>Order</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($socials as $social): ?>
                                            <tr>
                                                <td><?= pcEsc($social['platform']) ?></td>
                                                <td>
                                                    <i class="<?= pcEsc($social['icon']) ?>"></i>
                                                    <?= pcEsc($social['icon']) ?>
                                                </td>
                                                <td><?= pcEsc($social['url']) ?></td>
                                                <td><?= (int)$social['sort_order'] ?></td>
                                                <td><?= $social['status'] ? 'Active' : 'Inactive' ?></td>

                                                <td>
                                                    <a class="btn btn-sm btn-outline-primary" href="?edit_social=<?= (int)$social['id'] ?>"><i class="fa-solid fa-pen"></i></a>

                                                    <?php foreach (['social_toggle' => '<i class="fa-solid fa-power-off"></i>', 'social_delete' => '<i class="fa-solid fa-trash"></i>'] as $action => $label): ?>
                                                        <form method="post" class="d-inline" onsubmit="return <?= $action === 'social_delete' ? 'confirm(\'Delete this link?\')' : 'true' ?>">
                                                            <input type="hidden" name="csrf" value="<?= pcEsc($_SESSION['pc_csrf']) ?>">
                                                            <input type="hidden" name="action" value="<?= $action ?>">
                                                            <input type="hidden" name="id" value="<?= (int)$social['id'] ?>">

                                                            <button class="btn btn-sm <?= $action === 'social_delete' ? 'btn-outline-danger' : 'btn-outline-secondary' ?>" type="submit">
                                                                <?= $label ?>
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
                            <h4 class="card-title">Visitor Messages (latest 200)</h4>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Name / Email / Phone</th>
                                            <th>Subject</th>
                                            <th>Message</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($messages as $msg): ?>
                                            <tr>
                                                <td><?= pcEsc($msg['created_at']) ?></td>
                                                <td>
                                                    <?= pcEsc($msg['sender_name']) ?>
                                                    <div><?= pcEsc($msg['sender_email']) ?></div>
                                                    <div><?= pcEsc($msg['sender_phone']) ?></div>
                                                </td>
                                                <td><?= pcEsc($msg['subject']) ?></td>
                                                <td style="white-space:pre-wrap;max-width:340px"><?= pcEsc($msg['message']) ?></td>

                                                <!-- Message Status -->
                                                <td>
                                                    <?php if ((int)$msg['is_read'] === 1): ?>
                                                        <span class="pc-msg-badge pc-msg-read">
                                                            <i class="fa-solid fa-check-double"></i>
                                                            Read
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="pc-msg-badge pc-msg-unread">
                                                            <i class="fa-solid fa-envelope"></i>
                                                            Unread
                                                        </span>
                                                    <?php endif; ?>
                                                </td>

                                                <!-- Message Actions -->
                                                <td>
                                                    <div class="d-flex align-items-center" style="gap:8px;">
                                                        <!-- Mark as Read / Unread -->
                                                        <form method="post" class="d-inline">
                                                            <input type="hidden" name="csrf" value="<?= pcEsc($_SESSION['pc_csrf']) ?>">
                                                            <input type="hidden" name="action" value="message_toggle">
                                                            <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
                                                            <button type="submit" class="btn btn-sm <?= (int)$msg['is_read'] === 1 ? 'btn-outline-secondary' : 'btn-outline-success' ?>">

                                                                <?php if ((int)$msg['is_read'] === 1): ?>
                                                                    <i class="fa-solid fa-envelope"></i>
                                                                    Mark as Unread
                                                                <?php else: ?>
                                                                    <i class="fa-solid fa-check-double"></i>
                                                                    Mark as Read
                                                                <?php endif; ?>
                                                            </button>
                                                        </form>

                                                        <!-- Delete Message -->
                                                        <form method="post" class="d-inline"
                                                            onsubmit="return confirm('Delete this message?')">
                                                            <input type="hidden" name="csrf" value="<?= pcEsc($_SESSION['pc_csrf']) ?>">
                                                            <input type="hidden" name="action" value="message_delete">
                                                            <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                                <i class="fa-solid fa-trash"></i>Delete
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <?php if (!$messages): ?>
                                    <p class="mt-3">No messages yet.</p>
                                <?php endif; ?>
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
            function setupStatusSwitch(switchId, textId) {
                const statusSwitch = document.getElementById(switchId);
                const statusText = document.getElementById(textId);

                if (!statusSwitch || !statusText) return;

                function updateStatus() {
                    const isActive = statusSwitch.checked;

                    statusText.textContent = isActive ? 'Active' : 'Inactive';
                    statusText.style.color = isActive ? '#16a34a' : '#64748b';
                }

                // Show correct status on page load
                updateStatus();

                // Update instantly when switched
                statusSwitch.addEventListener('change', updateStatus);
            }

            // Contact Page Settings
            setupStatusSwitch('pcPageStatus', 'pcPageStatusLabel');

            // CTA Social Links
            setupStatusSwitch('pcSocialStatus', 'pcSocialStatusLabel');
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const input = document.getElementById('pc_banner_image');
            const preview = document.getElementById('pcBannerPreview');

            if (!input || !preview) return;

            let previewUrl = null;

            input.addEventListener('change', function () {
                if (previewUrl) {
                    URL.revokeObjectURL(previewUrl);
                    previewUrl = null;
                }

                const file = this.files[0];

                if (!file) return;

                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    alert('Please select a JPG, PNG or WebP image.');
                    this.value = '';
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    alert('Image size must be under 5 MB.');
                    this.value = '';
                    return;
                }

                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
                preview.style.display = 'block';
            });
        });
    </script>

</body>

</html>

