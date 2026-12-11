
<?php

include('config.php');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

/* Database Connection */
$svcDb = (isset($pdo) && $pdo instanceof PDO)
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

if (!$svcDb) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

if ($svcDb instanceof PDO) {
    $svcDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

/* Helper Functions */
function svcEsc($v)
{
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function svcQuery($db, $sql, $params = [])
{
    if ($db instanceof PDO) {
        $st = $db->prepare($sql);
        $st->execute($params);

        return $st;
    }

    $st = $db->prepare($sql);

    if (!$st) {
        throw new RuntimeException($db->error);
    }

    if ($params) {
        $types = '';

        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : 's';
        }

        $st->bind_param($types, ...$params);
    }

    if (!$st->execute()) {
        throw new RuntimeException($st->error);
    }

    return $st;
}

function svcAll($db, $sql, $params = [])
{
    $st = svcQuery($db, $sql, $params);

    return $db instanceof PDO
        ? $st->fetchAll(PDO::FETCH_ASSOC)
        : $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

function svcOne($db, $sql, $params = [])
{
    $rows = svcAll($db, $sql, $params);

    return $rows[0] ?? null;
}

/* Upload Service Image */
function svcUploadImage($key)
{
    if (
        !isset($_FILES[$key]) ||
        $_FILES[$key]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return '';
    }

    $file = $_FILES[$key];

    if (
        $file['error'] !== UPLOAD_ERR_OK ||
        $file['size'] <= 0 ||
        $file['size'] > 5 * 1024 * 1024
    ) {
        throw new RuntimeException('Upload an image under 5 MB.');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Invalid image upload.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))
        ->file($file['tmp_name']);

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $ext = $extensions[$mime] ?? null;

    if (!$ext || !getimagesize($file['tmp_name'])) {
        throw new RuntimeException('JPG, PNG or WEBP only.');
    }

    $directory = __DIR__ . '/../images/uploads/services/';

    if (!is_dir($directory) &&
        !mkdir($directory, 0755, true)) {
            throw new RuntimeException('Cannot create upload folder.');
        }

    $filename = 'service-' . bin2hex(random_bytes(12)) . '.' . $ext;

    if (!move_uploaded_file(
        $file['tmp_name'],
        $directory . $filename
    )) {
        throw new RuntimeException('Image upload failed.');
    }

    return 'images/uploads/services/' . $filename;
}

/* Delete an unused old Service Image */
function svcDeleteOldImage($db, $oldPath, $newPath = '')
{
    $oldPath = (string)$oldPath;

    if ($oldPath === '' || $oldPath === $newPath) {
        return;
    }

    $prefix = 'images/uploads/services/';

    if (strpos($oldPath, $prefix) !== 0) {
        return;
    }

    $filename = substr($oldPath, strlen($prefix));

    if (!preg_match(
        '/^service-[a-f0-9]{24}\.(jpg|png|webp)$/',
        $filename
    )) {
        return;
    }

    // Keep images still used by another service.
    $used = svcOne(
        $db,
        'SELECT COUNT(*) AS total
         FROM portfolio_services
         WHERE background_image=?',
        [$oldPath]
    );

    if ((int)($used['total'] ?? 0) > 0) {
        return;
    }

    $fullPath = __DIR__ . '/../' . $prefix . $filename;

    if (is_file($fullPath)) {
        unlink($fullPath);
    }
}

/* CSRF Token */
if (empty($_SESSION['services_csrf'])) {
    $_SESSION['services_csrf'] = bin2hex(random_bytes(32));
}

$svcError = '';

/* Handle Form Submission */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !hash_equals(
                $_SESSION['services_csrf'],
                (string)($_POST['csrf'] ?? '')
            )
        ) {
            throw new RuntimeException(
                'Invalid form token. Refresh and retry.'
            );
        }

        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);

        /* Save Service */
        if ($action === 'save') {
            $data = [];

            foreach (
                [
                    'title',
                    'tag_one',
                    'tag_two',
                    'tag_three',
                    'description',
                    'price',
                    'icon',
                ] as $field
            ) {
                $data[$field] = trim(
                    (string)($_POST[$field] ?? '')
                );
            }

            if (
                $data['title'] === ''
                || $data['description'] === ''
            ) {
                throw new RuntimeException(
                    'Title and description are required.'
                );
            }

            foreach (
                [
                    'title' => 200,
                    'tag_one' => 100,
                    'tag_two' => 100,
                    'tag_three' => 100,
                    'price' => 100,
                    'icon' => 150,
                ] as $f => $limit
            ) {
                if (mb_strlen($data[$f]) > $limit) {
                    throw new RuntimeException($f . ' is too long.');
                }
            }

            $order = max(0, (int)($_POST['sort_order'] ?? 0));
            $status = isset($_POST['status']) ? 1 : 0;

            // Fetch existing service when editing.
            $old = null;

            if ($id > 0) {
                $old = svcOne(
                    $svcDb,
                    'SELECT * FROM portfolio_services WHERE id=?',
                    [$id]
                );

                if (!$old) {
                    throw new RuntimeException('Service not found.');
                }
            }

            // Upload new image, or keep existing one.
            $uploadedImage = svcUploadImage('service_image');

            $image = $uploadedImage
                ?: ($old['background_image'] ?? '');

            if ($image === '') {
                throw new RuntimeException('Please upload a service image.');
            }

            // Keep the existing SQL field order.
            $values = [
                $data['title'],
                $data['tag_one'],
                $data['tag_two'],
                $data['tag_three'],
                $data['description'],
                $data['price'],
                $data['icon'],
                $image
            ];

            try {
                if ($id > 0) {
                    svcQuery(
                        $svcDb,
                        'UPDATE portfolio_services
                         SET title=?, tag_one=?, tag_two=?, tag_three=?,
                             description=?, price=?, icon=?, background_image=?,
                             sort_order=?, status=?
                         WHERE id=?',
                        array_merge($values, [$order, $status, $id])
                    );
                } else {
                    svcQuery(
                        $svcDb,
                        'INSERT INTO portfolio_services
                         (title, tag_one, tag_two, tag_three, description,
                          price, icon, background_image, sort_order, status)
                         VALUES (?,?,?,?,?,?,?,?,?,?)',
                        array_merge($values, [$order, $status])
                    );
                }
            } catch (Throwable $e) {
                // Do not leave a newly uploaded file if database saving fails.
                if ($uploadedImage !== '') {
                    svcDeleteOldImage($svcDb, $uploadedImage);
                }

                throw $e;
            }

            // Delete the previous image only after database update.
            if (
                $old &&
                $uploadedImage !== '' &&
                $image !== ($old['background_image'] ?? '')
            ) {
                svcDeleteOldImage(
                    $svcDb,
                    $old['background_image'] ?? '',
                    $image
                );
            }

            /* Toggle, Delete or Duplicate Service */
        } elseif (
            $id > 0
            && in_array($action, ['toggle', 'delete', 'duplicate'], true)
        ) {
            $old = svcOne(
                $svcDb,
                'SELECT * FROM portfolio_services WHERE id=?',
                [$id]
            );

            if (!$old) {
                throw new RuntimeException('Service not found.');
            }

            if ($action === 'toggle') {
                svcQuery(
                    $svcDb,
                    'UPDATE portfolio_services SET status=? WHERE id=?',
                    [(int)!$old['status'], $id]
                );
            } elseif ($action === 'delete') {
                svcQuery(
                    $svcDb,
                    'DELETE FROM portfolio_services WHERE id=?',
                    [$id]
                );

                svcDeleteOldImage(
                    $svcDb,
                    $old['background_image'] ?? ''
                );
            } else {
                svcQuery(
                    $svcDb,
                    'INSERT INTO portfolio_services
                     (title, tag_one, tag_two, tag_three, description,
                      price, icon, background_image, sort_order, status)
                     VALUES(?,?,?,?,?,?,?,?,?,?)',
                    [
                        $old['title'] . ' (Copy)',
                        $old['tag_one'],
                        $old['tag_two'],
                        $old['tag_three'],
                        $old['description'],
                        $old['price'],
                        $old['icon'],
                        $old['background_image'],
                        (int)$old['sort_order'] + 1,
                        0
                    ]
                );
            }
        } else {
            throw new RuntimeException('Unknown action.');
        }

        header('Location: portfolio-services.php?done=1');
        exit;
    } catch (Throwable $e) {
        $svcError = $e->getMessage();
    }
}

/* Fetch Service List and Edit Data */
$serviceList = [];
$editService = null;

try {
    $serviceList = svcAll(
        $svcDb,
        'SELECT * FROM portfolio_services ORDER BY sort_order ASC, id ASC'
    );

    $editId = (int)($_GET['edit'] ?? 0);

    if ($editId) {
        $editService = svcOne(
            $svcDb,
            'SELECT * FROM portfolio_services WHERE id=?',
            [$editId]
        );
    }
} catch (Throwable $e) {
    $svcError = $e->getMessage() . ' (Did you import the SQL first?)';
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
        /* =========================================
           PORTFOLIO SERVICES - STATUS SWITCH
        ========================================= */

        .service-status-control {
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 26px;
        }

        /* Switch background */
        .service-status-input {
            appearance: none !important;
            -webkit-appearance: none !important;

            position: relative;
            width: 52px !important;
            height: 26px !important;

            margin: 0 !important;
            padding: 0 !important;

            background: #cbd5e1 !important;
            border: none !important;
            border-radius: 999px !important;

            cursor: pointer;
            outline: none !important;
            box-shadow: none !important;

            transition: background 0.2s ease;
            flex-shrink: 0;
        }

        /* White circle */
        .service-status-input::before {
            content: "";
            position: absolute;

            width: 22px;
            height: 22px;

            top: 2px;
            left: 2px;

            background: #ffffff;
            border-radius: 50%;
            box-shadow: 0 1px 3px rgba(0,0,0,0.2);

            transition: transform 0.2s ease;
        }

        /* Active: Green */
        .service-status-input:checked {
            background: #22c55e !important;
        }

        /* Move circle to right */
        .service-status-input:checked::before {
            transform: translateX(26px);
        }

        /* Keyboard accessibility */
        .service-status-input:focus-visible {
            outline: 2px solid #15803d !important;
            outline-offset: 3px;
        }

        /* Label */
        .service-status-label {
            margin: 0 !important;
            font-size: 15px;
            font-weight: 400;
            color: #222;
            cursor: pointer;
        }

        /* Dynamic Active / Inactive text */
        .service-status-label {
            display: inline-flex;
            align-items: center;
            margin: 0 !important;
            cursor: pointer;
            font-size: 15px;
            font-weight: 500;
        }

        #serviceStatusText {
            color: #16a34a;
            transition: color 0.2s ease;
        }

        #serviceStatusText.is-inactive {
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
                    <div class="row">
                        <div class="col-12">
                            <h3 class="mb-3">Portfolio Services Management</h3>
                            <?php if (isset($_GET['done'])): ?>
                                <div class="alert alert-success">
                                    Changes saved successfully.
                                </div>
                            <?php endif; ?>

                            <?php if ($svcError): ?>
                                <div class="alert alert-danger">
                                    <?= svcEsc($svcError) ?>
                                </div>
                            <?php endif; ?>

                            <!-- Service Form -->
                            <div class="card mb-4">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <?= $editService
                                            ? 'Edit Service #' . (int)$editService['id']
                                            : 'Add New Service' ?>
                                    </h4>

                                    <form method="post" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf" value="<?= svcEsc($_SESSION['services_csrf']) ?>">
                                        <input type="hidden" name="action" value="save">
                                        <input type="hidden" name="id" value="<?= (int)($editService['id'] ?? 0) ?>">

                                        <div class="row">
                                            <?php
                                            foreach (
                                                [
                                                    'title' => 'Service Title',
                                                    'tag_one' => 'Tag 1',
                                                    'tag_two' => 'Tag 2',
                                                    'tag_three' => 'Tag 3',
                                                    'price' => 'Price Label',
                                                    'icon' => 'Font Awesome Icon Class',
                                                ] as $field => $label
                                            ):
                                            ?>

                                                <div class="col-md-6 mb-3">
                                                    <label for="svc-<?= $field ?>"><?= $label ?></label>
                                                    <input class="form-control" id="svc-<?= $field ?>" name="<?= $field ?>"
                                                        value="<?= svcEsc($editService[$field] ?? '') ?>" <?= $field === 'title' ? 'required' : '' ?>>
                                                </div>

                                            <?php endforeach; ?>

                                            <!-- Service Image Upload -->
                                            <div class="col-md-6 mb-3">

                                                <label for="serviceImage">
                                                    Service Background Image (max 5 MB)
                                                </label>

                                                <input
                                                    type="file"
                                                    class="form-control"
                                                    id="serviceImage"
                                                    name="service_image"
                                                    accept="image/jpeg,image/png,image/webp"
                                                >

                                                <div class="mt-3">
                                                    <img
                                                        id="serviceImagePreview"
                                                        src="<?= !empty($editService['background_image'])
                                                            ? '../' . svcEsc($editService['background_image'])
                                                            : '' ?>"
                                                        alt="Service Image Preview"
                                                        style="
                                                            max-width: 180px;
                                                            max-height: 260px;
                                                            width: auto;
                                                            height: auto;
                                                            object-fit: contain;
                                                            border: 1px solid #ddd;
                                                            border-radius: 6px;
                                                            padding: 5px;
                                    <?= empty($editService['background_image'])
                                        ? 'display:none;'
                                        : '' ?>
                                                        "
                                                    >
                                                </div>

                                            </div>

                                            <div class="col-md-6 mb-3">
                                                <label for="svc-order">Sort Order</label>
                                                <input class="form-control" type="number" min="0" id="svc-order" name="sort_order" value="<?= (int)($editService['sort_order'] ?? 0) ?>">
                                            </div>

                                            <div class="col-12 mb-3">
                                                <label for="svc-description">Description</label>
                                                <textarea class="form-control" id="svc-description" name="description" rows="4" required><?= svcEsc($editService['description'] ?? '') ?></textarea>
                                            </div>

                                            <div class="col-12 mb-3">
                                                <div class="service-status-control">
                                                    <input type="checkbox" id="serviceStatus" name="status" value="1" class="service-status-input" <?= (!isset($editService) || !empty($editService['status'])) ? 'checked' : '' ?>>

                                                    <label for="serviceStatus" class="service-status-label">
                                                        <span id="serviceStatusText">Active</span>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <button type="submit" class="btn btn-primary">
                                            <?= $editService ? 'Update Service' : 'Add Service' ?>
                                        </button>
                                        <a href="portfolio-services.php" class="btn btn-outline-secondary">
                                            Clear / New
                                        </a>
                                    </form>
                                </div>
                            </div>

                            <!-- Current Services Table -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">Current Services</h4>
                                    <div class="table-responsive">
                                        <table class="table table-bordered">
                                            <thead>
                                                <tr>
                                                    <th>ID</th>
                                                    <th>Sort</th>
                                                    <th>Title</th>
                                                    <th>Tags</th>
                                                    <th>Price</th>
                                                    <th>Icon</th>
                                                    <th>Image</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>

                                            <tbody>
                                                <?php foreach ($serviceList as $item): ?>
                                                    <tr>
                                                        <td><?= (int)$item['id'] ?></td>
                                                        <td><?= (int)$item['sort_order'] ?></td>
                                                        <td><?= svcEsc($item['title']) ?></td>
                                                        <td>
                                                            <?= svcEsc(
                                                                implode(
                                                                    ' / ',
                                                                    array_filter(
                                                                        [
                                                                            $item['tag_one'],
                                                                            $item['tag_two'],
                                                                            $item['tag_three']
                                                                        ]
                                                                    )
                                                                )
                                                            ) ?>
                                                        </td>

                                                        <td><?= svcEsc($item['price']) ?></td>
                                                        <td><?= svcEsc($item['icon']) ?></td>

                                                        <td>
                                                            <?php if (!empty($item['background_image'])): ?>

                                                                <a
                                                                    href="../<?= svcEsc($item['background_image']) ?>"
                                                                    target="_blank"
                                                                    rel="noopener"
                                                                >
                                                                    <img
                                                                        src="../<?= svcEsc($item['background_image']) ?>"
                                                                        alt="Service Image"
                                                                        style="
                                                                            width: 65px;
                                                                            height: 85px;
                                                                            object-fit: cover;
                                                                            border-radius: 5px;
                                                                        "
                                                                    >
                                                                </a>

                                                            <?php else: ?>
                                                                No Image
                                                            <?php endif; ?>
                                                        </td>

                                                        <td><?= $item['status'] ? 'Active' : 'Inactive' ?></td>
                                                        <td style="min-width:160px">
                                                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:5px">
                                                                <a class="btn btn-sm btn-primary" href="?edit=<?= (int)$item['id'] ?>">
                                                                    <i class="fa-solid fa-pen"></i>
                                                                </a>

                                                                <!-- Toggle Status -->
                                                                <form method="post">
                                                                    <input type="hidden" name="csrf" value="<?= svcEsc($_SESSION['services_csrf']) ?>">
                                                                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                                    <button class="btn btn-sm btn-warning w-100" name="action" value="toggle">
                                                                        <i class="fa-solid fa-power-off"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- Duplicate Service -->
                                                                <form method="post">
                                                                    <input type="hidden" name="csrf" value="<?= svcEsc($_SESSION['services_csrf']) ?>">
                                                                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                                    <button class="btn btn-sm btn-info w-100"name="action" value="duplicate">
                                                                        <i class="fa-solid fa-copy"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- Delete Service -->
                                                                <form method="post" onsubmit="return confirm('Delete this service permanently?')">
                                                                    <input type="hidden" name="csrf" value="<?= svcEsc($_SESSION['services_csrf']) ?>">
                                                                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                                    <button class="btn btn-sm btn-danger w-100" name="action" value="delete">
                                                                        <i class="fa-solid fa-trash"></i>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <?php if (!$serviceList): ?>
                                                    <tr>
                                                        <td colspan="9">
                                                            No services yet. Import SQL or add a service.
                                                        </td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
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
            const statusSwitch = document.getElementById('serviceStatus');
            const statusText = document.getElementById('serviceStatusText');

            if (!statusSwitch || !statusText) return;

            function updateServiceStatus() {
                const isActive = statusSwitch.checked;

                statusText.textContent = isActive ? 'Active' : 'Inactive';
                statusText.classList.toggle('is-inactive', !isActive);
            }

            // Set correct status when Edit form loads
            updateServiceStatus();

            // Update text when switch changes
            statusSwitch.addEventListener('change', updateServiceStatus);
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const imageInput = document.getElementById('serviceImage');
            const imagePreview = document.getElementById('serviceImagePreview');

            if (!imageInput || !imagePreview) return;

            imageInput.addEventListener('change', function () {
                const file = this.files[0];

                if (!file) return;

                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    alert('Please select a JPG, PNG or WEBP image.');
                    this.value = '';
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    alert('Image must be under 5 MB.');
                    this.value = '';
                    return;
                }

                const reader = new FileReader();

                reader.onload = function (event) {
                    imagePreview.src = event.target.result;
                    imagePreview.style.display = 'block';
                };

                reader.readAsDataURL(file);
            });
        });
    </script>

</body>

</html>

