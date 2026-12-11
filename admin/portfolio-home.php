<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

/* =========================================================
   HOME PAGE > HERO SLIDER
   Full CRUD:
   Create / Read / Update / Delete
   Duplicate / Active-Inactive / Drag-Drop Reorder
   Search / Status Filter / Image Preview
   POST + CSRF protection
   ========================================================= */

$db = null;
$dbType = null;

if (isset($pdo) && $pdo instanceof PDO) {
    $db = $pdo;
    $dbType = 'pdo';
} elseif (isset($conn) && $conn instanceof mysqli) {
    $db = $conn;
    $dbType = 'mysqli';
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $db = $mysqli;
    $dbType = 'mysqli';
}

if (!$db) {
    die("Database connection not found. Please check config.php");
}

/* -------------------------
   Helpers
------------------------- */

function esc($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect_home($query = '')
{
    header("Location: portfolio-home.php" . ($query ? '?' . $query : ''));
    exit();
}

function db_exec($sql, $params = [])
{
    global $db, $dbType;

    if ($dbType === 'pdo') {
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare failed.");
        }
        $stmt->execute($params);
        return $stmt;
    }

    $stmt = $db->prepare($sql);

    if (!$stmt) {
        throw new Exception($db->error);
    }

    if (!empty($params)) {
        $types = '';

        foreach ($params as $param) {
            if (is_int($param)) {
                $types .= 'i';
            } elseif (is_float($param)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
        }

        $stmt->bind_param($types, ...$params);
    }

    if (!$stmt->execute()) {
        throw new Exception($stmt->error);
    }

    return $stmt;
}

function db_all($sql, $params = [])
{
    global $db, $dbType;

    $stmt = db_exec($sql, $params);

    if ($dbType === 'pdo') {
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $result = $stmt->get_result();

    return $result
        ? $result->fetch_all(MYSQLI_ASSOC)
        : [];
}

function db_one($sql, $params = [])
{
    $rows = db_all($sql, $params);
    return $rows[0] ?? null;
}

function db_last_insert_id()
{
    global $db, $dbType;

    if ($dbType === 'pdo') {
        return (int)$db->lastInsertId();
    }

    return (int)$db->insert_id;
}

/* -------------------------
   CSRF
------------------------- */

if (empty($_SESSION['home_slider_csrf'])) {
    $_SESSION['home_slider_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['home_slider_csrf'];

function verify_csrf()
{
    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['home_slider_csrf']) ||
        !hash_equals($_SESSION['home_slider_csrf'], $_POST['csrf_token'])
    ) {
        throw new Exception("Security verification failed. Please refresh and try again.");
    }
}

/* -------------------------
   Image upload
------------------------- */

function upload_slider_image($fieldName, $oldImage = null)
{
    if (empty($_FILES[$fieldName]['name'])) {
        return (string)$oldImage;
    }

    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Image upload failed.");
    }

    if ($_FILES[$fieldName]['size'] > 5 * 1024 * 1024) {
        throw new Exception("Image must be 5MB or smaller.");
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $tmp = $_FILES[$fieldName]['tmp_name'];

    if (!is_uploaded_file($tmp)) {
        throw new Exception("Invalid image upload.");
    }

    $mime = function_exists('finfo_open')
        ? (function () use ($tmp) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $tmp) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            return $mime;
        })()
        : mime_content_type($tmp);

    if (!isset($allowed[$mime])) {
        throw new Exception("Only JPG, PNG and WEBP images are allowed.");
    }

    $uploadDir = __DIR__ . '/../images/bg/';

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new Exception("Unable to create image upload directory.");
    }

    $extension = $allowed[$mime];

    $fileName = 'home-slider-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $extension;

    $destination = $uploadDir . $fileName;

    if (!move_uploaded_file($tmp, $destination)) {
        throw new Exception("Unable to save uploaded image.");
    }

    /*
     * Return new path first. The old image is removed only after
     * the database update succeeds.
     */
    return [
        'path' => 'images/bg/' . $fileName,
        'new_file' => $destination
    ];
}

function delete_slider_image($image)
{
    if (!$image) {
        return;
    }

    $file = __DIR__ . '/../' . ltrim($image, '/');

    if (is_file($file)) {
        @unlink($file);
    }
}

function copy_slider_image($image)
{
    if (!$image) {
        return '';
    }

    $source = __DIR__ . '/../' . ltrim($image, '/');

    if (!is_file($source)) {
        return '';
    }

    $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extension, $allowed, true)) {
        return '';
    }

    $uploadDir = __DIR__ . '/../images/bg/';

    $fileName = 'home-slider-copy-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $extension;
    $destination = $uploadDir . $fileName;

    if (!copy($source, $destination)) {
        throw new Exception("Unable to duplicate slider image.");
    }

    return 'images/bg/' . $fileName;
}

/* =========================================================
   ABOUT IMAGE UPLOAD
========================================================= */

function upload_about_image($fieldName, $oldImage = null)
{
    if (empty($_FILES[$fieldName]['name'])) {
        return (string)$oldImage;
    }

    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("About image upload failed.");
    }

    if ($_FILES[$fieldName]['size'] > 5 * 1024 * 1024) {
        throw new Exception("Image must be 5MB or smaller.");
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $tmp = $_FILES[$fieldName]['tmp_name'];

    if (!is_uploaded_file($tmp)) {
        throw new Exception("Invalid image upload.");
    }

    $mime = function_exists('finfo_open')
        ? (function () use ($tmp) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            $mime = $finfo
                ? finfo_file($finfo, $tmp)
                : '';

            if ($finfo) {
                finfo_close($finfo);
            }

            return $mime;
        })()
        : mime_content_type($tmp);

    if (!isset($allowed[$mime])) {
        throw new Exception(
            "Only JPG, PNG and WEBP images are allowed."
        );
    }

    $uploadDir = __DIR__ . '/../images/bg/';

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new Exception(
            "Unable to create image upload directory."
        );
    }

    $extension = $allowed[$mime];

    $fileName =
        'about-' .
        date('YmdHis') .
        '-' .
        bin2hex(random_bytes(5)) .
        '.' .
        $extension;

    $destination = $uploadDir . $fileName;

    if (!move_uploaded_file($tmp, $destination)) {
        throw new Exception(
            "Unable to save About image."
        );
    }

    return [
        'path' => 'images/bg/' . $fileName,
        'new_file' => $destination
    ];
}

/* =========================================================
   EXPERIENCE IMAGE UPLOAD
========================================================= */

function upload_experience_image($fieldName, $oldImage = null)
{
    if (empty($_FILES[$fieldName]['name'])) {
        return (string)$oldImage;
    }

    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Experience image upload failed.");
    }

    if ($_FILES[$fieldName]['size'] > 5 * 1024 * 1024) {
        throw new Exception("Image must be 5MB or smaller.");
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $tmp = $_FILES[$fieldName]['tmp_name'];

    if (!is_uploaded_file($tmp)) {
        throw new Exception("Invalid image upload.");
    }

    $mime = function_exists('finfo_open')
        ? (function () use ($tmp) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            $mime = $finfo
                ? finfo_file($finfo, $tmp)
                : '';

            if ($finfo) {
                finfo_close($finfo);
            }

            return $mime;
        })()
        : mime_content_type($tmp);

    if (!isset($allowed[$mime])) {
        throw new Exception(
            "Only JPG, PNG and WEBP images are allowed."
        );
    }

    $uploadDir = __DIR__ . '/../images/all/';

    if (
        !is_dir($uploadDir) &&
        !mkdir($uploadDir, 0755, true)
    ) {
        throw new Exception(
            "Unable to create experience image directory."
        );
    }

    $extension = $allowed[$mime];

    $fileName =
        'experience-' .
        date('YmdHis') .
        '-' .
        bin2hex(random_bytes(5)) .
        '.' .
        $extension;

    $destination =
        $uploadDir . $fileName;

    if (!move_uploaded_file($tmp, $destination)) {
        throw new Exception(
            "Unable to save experience image."
        );
    }

    return [
        'path' =>
        'images/all/' . $fileName,

        'new_file' =>
        $destination
    ];
}

/* =========================================================
   EXPERIENCE IMAGE DELETE
========================================================= */

function delete_experience_image($image)
{
    if (!$image) {
        return;
    }

    /*
     * Only delete images uploaded by this CRUD.
     * Existing images like images/all/4.jpg
     * and images/all/6.jpg must NOT be deleted.
     */

    $fileName = basename($image);

    if (strpos($fileName, 'experience-') !== 0) {
        return;
    }

    $file =
        __DIR__ .
        '/../' .
        ltrim($image, '/');

    if (is_file($file)) {
        @unlink($file);
    }
}

/* =========================================================
   EXPERIENCE IMAGE DUPLICATE
========================================================= */

function copy_experience_image($image)
{
    if (!$image) {
        return '';
    }

    $source =
        __DIR__ .
        '/../' .
        ltrim($image, '/');

    if (!is_file($source)) {
        return '';
    }

    $extension =
        strtolower(
            pathinfo(
                $source,
                PATHINFO_EXTENSION
            )
        );

    if (!in_array(
        $extension,
        ['jpg', 'jpeg', 'png', 'webp'],
        true
    )) {
        return '';
    }

    $uploadDir =
        __DIR__ . '/../images/all/';

    $fileName =
        'experience-copy-' .
        date('YmdHis') .
        '-' .
        bin2hex(random_bytes(5)) .
        '.' .
        $extension;

    $destination =
        $uploadDir . $fileName;

    if (!copy($source, $destination)) {
        throw new Exception(
            "Unable to duplicate experience image."
        );
    }

    return 'images/all/' . $fileName;
}

/* =========================================================
   VIDEO SECTION IMAGE UPLOAD
========================================================= */

function upload_video_image($fieldName, $oldImage = null)
{
    if (empty($_FILES[$fieldName]['name'])) {
        return (string)$oldImage;
    }

    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Video image upload failed.");
    }

    if ($_FILES[$fieldName]['size'] > 5 * 1024 * 1024) {
        throw new Exception("Image must be 5MB or smaller.");
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $tmp = $_FILES[$fieldName]['tmp_name'];

    if (!is_uploaded_file($tmp)) {
        throw new Exception("Invalid image upload.");
    }

    $mime = function_exists('finfo_open')
        ? (function () use ($tmp) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            $mime = $finfo
                ? finfo_file($finfo, $tmp)
                : '';

            if ($finfo) {
                finfo_close($finfo);
            }

            return $mime;
        })()
        : mime_content_type($tmp);

    if (!isset($allowed[$mime])) {
        throw new Exception(
            "Only JPG, PNG and WEBP images are allowed."
        );
    }

    $uploadDir = __DIR__ . '/../images/all/';

    if (
        !is_dir($uploadDir) &&
        !mkdir($uploadDir, 0755, true)
    ) {
        throw new Exception(
            "Unable to create video image directory."
        );
    }

    $fileName =
        'video-section-' .
        date('YmdHis') .
        '-' .
        bin2hex(random_bytes(5)) .
        '.' .
        $allowed[$mime];

    $destination = $uploadDir . $fileName;

    if (!move_uploaded_file($tmp, $destination)) {
        throw new Exception(
            "Unable to save video section image."
        );
    }

    return [
        'path' => 'images/all/' . $fileName,
        'new_file' => $destination
    ];
}

/* =========================================================
   VIDEO SECTION IMAGE DELETE
========================================================= */

function delete_video_image($image)
{
    if (!$image) {
        return;
    }

    $fileName = basename($image);

    if (strpos($fileName, 'video-section-') !== 0) {
        return;
    }

    $file = __DIR__ . '/../' . ltrim($image, '/');

    if (is_file($file)) {
        @unlink($file);
    }
}

/* Facts Background Image Upload */
function upload_facts_image($fieldName)
{
    if (
        !isset($_FILES[$fieldName]) ||
        $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    $file = $_FILES[$fieldName];

    if (
        $file['error'] !== UPLOAD_ERR_OK ||
        $file['size'] <= 0 ||
        $file['size'] > 5 * 1024 * 1024
    ) {
        throw new Exception('Facts image must be under 5 MB.');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new Exception('Invalid Facts image upload.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))
        ->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (
        !isset($allowed[$mime]) ||
        !getimagesize($file['tmp_name'])
    ) {
        throw new Exception('Only JPG, PNG and WEBP images are allowed.');
    }

    $directory = __DIR__ . '/../images/uploads/facts/';

    if (!is_dir($directory) &&
        !mkdir($directory, 0755, true) &&
        !is_dir($directory)) {
            throw new Exception('Unable to create Facts upload directory.');
        }

    $filename = 'facts-' . bin2hex(random_bytes(12))
        . '.' . $allowed[$mime];

    $fullPath = $directory . $filename;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        throw new Exception('Facts image upload failed.');
    }

    return [
        'path' => 'images/uploads/facts/' . $filename,
        'new_file' => $fullPath
    ];
}

/* Delete only a previous Facts-managed image */
function delete_facts_image($image)
{
    $prefix = 'images/uploads/facts/';
    $image = (string)$image;

    if (strpos($image, $prefix) !== 0) {
        return;
    }

    $filename = substr($image, strlen($prefix));

    if (!preg_match(
        '/^facts-[a-f0-9]{24}\.(jpg|png|webp)$/',
        $filename
    )) {
        return;
    }

    $file = __DIR__ . '/../images/uploads/facts/' . $filename;

    if (is_file($file)) {
        unlink($file);
    }
}

/* -------------------------
   Actions
------------------------- */

$message = '';
$error = '';

try {
    /* =========================================================
     ABOUT FEATURES CRUD
  ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_about_feature']) ||
            isset($_POST['delete_about_feature']) ||
            isset($_POST['toggle_about_feature']) ||
            isset($_POST['duplicate_about_feature'])
        )
    ) {
        verify_csrf();

        /* =========================
           DELETE FEATURE
        ========================= */

        if (isset($_POST['delete_about_feature'])) {
            $featureId = (int)($_POST['feature_id'] ?? 0);

            if ($featureId <= 0) {
                throw new Exception("Invalid feature.");
            }

            db_exec(
                "DELETE FROM home_about_features WHERE id = ?",
                [$featureId]
            );

            redirect_home('msg=feature_deleted');
        }

        /* =========================
       DUPLICATE FEATURE
    ========================= */

        if (isset($_POST['duplicate_about_feature'])) {
            $featureId = (int)($_POST['feature_id'] ?? 0);

            if ($featureId <= 0) {
                throw new Exception("Invalid feature.");
            }

            $feature = db_one(
                "SELECT *
                 FROM home_about_features
                 WHERE id = ?",
                [$featureId]
            );

            if (!$feature) {
                throw new Exception("Feature not found.");
            }

            db_exec(
                "INSERT INTO home_about_features
                (
                    about_id,
                    icon,
                    title,
                    description,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?)",
                [
                    (int)$feature['about_id'],
                    $feature['icon'],
                    $feature['title'] . ' Copy',
                    $feature['description'],
                    (int)$feature['sort_order'] + 1,
                    (int)$feature['status']
                ]
            );

            redirect_home('msg=feature_duplicated');
        }
        /* =========================
           TOGGLE FEATURE STATUS
        ========================= */

        if (isset($_POST['toggle_about_feature'])) {
            $featureId = (int)($_POST['feature_id'] ?? 0);

            if ($featureId <= 0) {
                throw new Exception("Invalid feature.");
            }

            db_exec(
                "UPDATE home_about_features
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$featureId]
            );

            redirect_home('msg=feature_status');
        }

        /* =========================
           CREATE / UPDATE FEATURE
        ========================= */

        if (isset($_POST['save_about_feature'])) {
            $featureId = (int)($_POST['feature_id'] ?? 0);
            $aboutId = (int)($_POST['about_id'] ?? 0);

            $icon = trim($_POST['feature_icon'] ?? '');
            $title = trim($_POST['feature_title'] ?? '');
            $description = trim($_POST['feature_description'] ?? '');
            $sortOrder = max(0, (int)($_POST['feature_sort_order'] ?? 0));
            $status = isset($_POST['feature_status']) ? 1 : 0;

            if ($aboutId <= 0) {
                throw new Exception("Please save About section first.");
            }

            if ($icon === '') {
                throw new Exception("Feature icon is required.");
            }

            if ($title === '') {
                throw new Exception("Feature title is required.");
            }

            if ($description === '') {
                throw new Exception("Feature description is required.");
            }

            /* UPDATE */

            if ($featureId > 0) {
                $featureExists = db_one(
                    "SELECT id
                     FROM home_about_features
                     WHERE id = ? AND about_id = ?",
                    [
                        $featureId,
                        $aboutId
                    ]
                );

                if (!$featureExists) {
                    throw new Exception("Feature not found.");
                }

                db_exec(
                    "UPDATE home_about_features
                     SET icon = ?,
                         title = ?,
                         description = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ? AND about_id = ?",
                    [
                        $icon,
                        $title,
                        $description,
                        $sortOrder,
                        $status,
                        $featureId,
                        $aboutId
                    ]
                );

                redirect_home('msg=feature_updated');
            }

            /* CREATE */

            db_exec(
                "INSERT INTO home_about_features
                (
                    about_id,
                    icon,
                    title,
                    description,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $aboutId,
                    $icon,
                    $title,
                    $description,
                    $sortOrder,
                    $status
                ]
            );

            redirect_home('msg=feature_created');
        }
    }

    /* =========================================================
       HOME FACTS CRUD
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_home_fact']) ||
            isset($_POST['delete_home_fact']) ||
            isset($_POST['toggle_home_fact']) ||
            isset($_POST['duplicate_home_fact'])
        )
    ) {
        verify_csrf();

        /* =========================
           DELETE FACT
        ========================= */

        if (isset($_POST['delete_home_fact'])) {
            $factId = (int)($_POST['fact_id'] ?? 0);

            if ($factId <= 0) {
                throw new Exception("Invalid fact.");
            }

            db_exec(
                "DELETE FROM home_facts WHERE id = ?",
                [$factId]
            );

            redirect_home('msg=fact_deleted');
        }

        /* =========================
           TOGGLE FACT STATUS
        ========================= */

        if (isset($_POST['toggle_home_fact'])) {
            $factId = (int)($_POST['fact_id'] ?? 0);

            if ($factId <= 0) {
                throw new Exception("Invalid fact.");
            }

            db_exec(
                "UPDATE home_facts
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$factId]
            );

            redirect_home('msg=fact_status');
        }

        /* =========================
           DUPLICATE FACT
        ========================= */

        if (isset($_POST['duplicate_home_fact'])) {
            $factId = (int)($_POST['fact_id'] ?? 0);

            if ($factId <= 0) {
                throw new Exception("Invalid fact.");
            }

            $fact = db_one(
                "SELECT *
                 FROM home_facts
                 WHERE id = ?",
                [$factId]
            );

            if (!$fact) {
                throw new Exception("Fact not found.");
            }

            $factCount = (int)(
                db_one(
                    "SELECT COUNT(*) AS total
                     FROM home_facts"
                )['total'] ?? 0
            );

            if ($factCount >= 4) {
                throw new Exception("Maximum 4 facts are allowed.");
            }

            db_exec(
                "INSERT INTO home_facts
                (
                    title,
                    value,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?)",
                [
                    $fact['title'] . ' Copy',
                    $fact['value'],
                    (int)$fact['sort_order'] + 1,
                    (int)$fact['status']
                ]
            );

            redirect_home('msg=fact_duplicated');
        }

        /* =========================
           CREATE / UPDATE FACT
        ========================= */

        if (isset($_POST['save_home_fact'])) {
            $factId = (int)($_POST['fact_id'] ?? 0);

            $title = trim(
                $_POST['fact_title'] ?? ''
            );

            $value = trim(
                $_POST['fact_value'] ?? ''
            );

            $sortOrder = max(
                0,
                (int)($_POST['fact_sort_order'] ?? 0)
            );

            $status = isset($_POST['fact_status'])
                ? 1
                : 0;

            if ($title === '') {
                throw new Exception("Fact title is required.");
            }

            if ($value === '') {
                throw new Exception("Fact value is required.");
            }

            /* UPDATE */

            if ($factId > 0) {
                $factExists = db_one(
                    "SELECT id
                     FROM home_facts
                     WHERE id = ?",
                    [$factId]
                );

                if (!$factExists) {
                    throw new Exception("Fact not found.");
                }

                db_exec(
                    "UPDATE home_facts
                     SET title = ?,
                         value = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $title,
                        $value,
                        $sortOrder,
                        $status,
                        $factId
                    ]
                );

                redirect_home('msg=fact_updated');
            }

            /* CREATE */

            $factCount = (int)(
                db_one(
                    "SELECT COUNT(*) AS total
                     FROM home_facts"
                )['total'] ?? 0
            );

            if ($factCount >= 4) {
                throw new Exception("Maximum 4 facts are allowed.");
            }

            db_exec(
                "INSERT INTO home_facts
                (
                    title,
                    value,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?)",
                [
                    $title,
                    $value,
                    $sortOrder,
                    $status
                ]
            );

            redirect_home('msg=fact_created');
        }
    }

    /* =========================================================
       HOME FACTS SECTION CONTENT SAVE + IMAGE
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_home_facts_section'])
    ) {
        verify_csrf();

        $heading = trim($_POST['facts_heading'] ?? '');
        $description = trim($_POST['facts_description'] ?? '');
        $status = isset($_POST['facts_status']) ? 1 : 0;

        if ($heading === '') {
            throw new Exception('Facts section heading is required.');
        }

        if ($description === '') {
            throw new Exception('Facts section description is required.');
        }

        // Fetch current content and existing image.
        $existingSection = db_one(
            "SELECT *
             FROM home_facts_section
             ORDER BY id ASC
             LIMIT 1"
        );

        $oldImage = $existingSection['background_image'] ?? '';

        // A new image is optional when updating text.
        $uploadedFacts = upload_facts_image('facts_background_image');

        $newImage = $uploadedFacts
            ? $uploadedFacts['path']
            : $oldImage;

        try {
            if ($existingSection) {
                db_exec(
                    "UPDATE home_facts_section
                     SET heading = ?,
                         description = ?,
                         background_image = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $heading,
                        $description,
                        $newImage,
                        $status,
                        (int)$existingSection['id']
                    ]
                );
            } else {
                db_exec(
                    "INSERT INTO home_facts_section
                     (heading, description, background_image, status)
                     VALUES (?, ?, ?, ?)",
                    [
                        $heading,
                        $description,
                        $newImage,
                        $status
                    ]
                );
            }
        } catch (Throwable $e) {
            // Remove newly uploaded file if database save fails.
            if ($uploadedFacts && !empty($uploadedFacts['new_file'])) {
                if (is_file($uploadedFacts['new_file'])) {
                    unlink($uploadedFacts['new_file']);
                }
            }

            throw $e;
        }

        // Database save succeeded. Remove replaced managed image.
        if (
            $uploadedFacts &&
            $oldImage !== '' &&
            $oldImage !== $newImage
        ) {
            delete_facts_image($oldImage);
        }

        redirect_home('msg=facts_section_saved');
    }

    /* =========================================================
     ABOUT SECTION SAVE
  ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_about'])
    ) {
        verify_csrf();

        $aboutId = (int)($_POST['about_id'] ?? 0);

        $smallTitle = trim(
            $_POST['small_title'] ?? ''
        );

        $heading = trim(
            $_POST['about_heading'] ?? ''
        );

        $description = trim(
            $_POST['about_description'] ?? ''
        );

        $buttonText = trim(
            $_POST['button_text'] ?? 'My Portfolio'
        );

        $buttonLink = trim(
            $_POST['button_link'] ?? 'portfolio.php'
        );

        $status = isset($_POST['about_status'])
            ? 1
            : 0;

        if ($heading === '') {
            throw new Exception(
                "About heading is required."
            );
        }

        if ($description === '') {
            throw new Exception(
                "About description is required."
            );
        }

        /* Get old About data */

        $oldAbout = null;

        if ($aboutId > 0) {
            $oldAbout = db_one(
                "SELECT *
                 FROM home_about
                 WHERE id = ?",
                [$aboutId]
            );
        } else {
            $oldAbout = db_one(
                "SELECT *
                 FROM home_about
                 ORDER BY id ASC
                 LIMIT 1"
            );

            if ($oldAbout) {
                $aboutId = (int)$oldAbout['id'];
            }
        }

        $aboutImage = $oldAbout['image'] ?? null;

        $uploadedAbout = null;

        /* New image */

        if (!empty($_FILES['about_image']['name'])) {
            $uploadedAbout = upload_about_image(
                'about_image',
                $aboutImage
            );

            $aboutImage = $uploadedAbout['path'];
        }

        try {
            /* UPDATE */

            if ($aboutId > 0) {
                db_exec(
                    "UPDATE home_about
                     SET small_title = ?,
                         heading = ?,
                         description = ?,
                         image = ?,
                         button_text = ?,
                         button_link = ?,
                         status = ?
                     WHERE id = ?",

                    [
                        $smallTitle,
                        $heading,
                        $description,
                        $aboutImage,
                        $buttonText,
                        $buttonLink,
                        $status,
                        $aboutId
                    ]
                );
            }

            /* CREATE */

            else {
                db_exec(
                    "INSERT INTO home_about
                    (
                        small_title,
                        heading,
                        description,
                        image,
                        button_text,
                        button_link,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)",

                    [
                        $smallTitle,
                        $heading,
                        $description,
                        $aboutImage,
                        $buttonText,
                        $buttonLink,
                        $status
                    ]
                );
            }
        } catch (Throwable $aboutError) {
            if (
                $uploadedAbout &&
                !empty($uploadedAbout['new_file'])
            ) {
                @unlink(
                    $uploadedAbout['new_file']
                );
            }

            throw $aboutError;
        }

        /* Delete old image after successful update */

        if (
            $uploadedAbout &&
            !empty($oldAbout['image'])
        ) {
            delete_slider_image(
                $oldAbout['image']
            );
        }

        redirect_home('msg=about_saved');
    }

    /* =========================================================
   HOME EXPERIENCE SECTION SAVE
========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_experience_section'])
    ) {
        verify_csrf();

        $sectionLabel = trim($_POST['experience_section_label'] ?? '');
        $smallTitle   = trim($_POST['experience_small_title'] ?? '');
        $heading      = trim($_POST['experience_heading'] ?? '');
        $description  = trim($_POST['experience_description'] ?? '');
        $resumeText   = trim($_POST['experience_resume_text'] ?? '');
        $resumeLink   = trim($_POST['experience_resume_link'] ?? '');
        $status       = isset($_POST['experience_section_status']) ? 1 : 0;

        if ($heading === '') {
            throw new Exception("Experience section heading is required.");
        }

        if ($description === '') {
            throw new Exception("Experience section description is required.");
        }

        $existingSection = db_one(
            "SELECT id
             FROM home_experience_section
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($existingSection) {
            db_exec(
                "UPDATE home_experience_section
                 SET section_label = ?,
                     small_title = ?,
                     heading = ?,
                     description = ?,
                     resume_text = ?,
                     resume_link = ?,
                     status = ?
                 WHERE id = ?",
                [
                    $sectionLabel,
                    $smallTitle,
                    $heading,
                    $description,
                    $resumeText,
                    $resumeLink,
                    $status,
                    (int)$existingSection['id']
                ]
            );
        } else {
            db_exec(
                "INSERT INTO home_experience_section
                 (
                     section_label,
                     small_title,
                     heading,
                     description,
                     resume_text,
                     resume_link,
                     status
                 )
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $sectionLabel,
                    $smallTitle,
                    $heading,
                    $description,
                    $resumeText,
                    $resumeLink,
                    $status
                ]
            );
        }

        redirect_home('msg=experience_section_saved');
    }

    /* =========================================================
       HOME EXPERIENCE CRUD
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_experience']) ||
            isset($_POST['delete_experience']) ||
            isset($_POST['toggle_experience']) ||
            isset($_POST['duplicate_experience'])
        )
    ) {
        verify_csrf();

        /* =========================
           DELETE
        ========================= */

        if (isset($_POST['delete_experience'])) {
            $experienceId = (int)($_POST['experience_id'] ?? 0);

            if ($experienceId <= 0) {
                throw new Exception("Invalid experience.");
            }

            $experience = db_one(
                "SELECT image
                 FROM home_experiences
                 WHERE id = ?",
                [$experienceId]
            );

            if (!$experience) {
                throw new Exception("Experience not found.");
            }

            db_exec(
                "DELETE FROM home_experiences
                 WHERE id = ?",
                [$experienceId]
            );

            delete_experience_image($experience['image'] ?? '');

            redirect_home('msg=experience_deleted');
        }

        /* =========================
           TOGGLE STATUS
        ========================= */

        if (isset($_POST['toggle_experience'])) {
            $experienceId = (int)($_POST['experience_id'] ?? 0);

            if ($experienceId <= 0) {
                throw new Exception("Invalid experience.");
            }

            db_exec(
                "UPDATE home_experiences
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$experienceId]
            );

            redirect_home('msg=experience_status');
        }

        /* =========================
           DUPLICATE
        ========================= */

        if (isset($_POST['duplicate_experience'])) {
            $experienceId = (int)($_POST['experience_id'] ?? 0);

            if ($experienceId <= 0) {
                throw new Exception("Invalid experience.");
            }

            $experience = db_one(
                "SELECT *
                 FROM home_experiences
                 WHERE id = ?",
                [$experienceId]
            );

            if (!$experience) {
                throw new Exception("Experience not found.");
            }

            $newImage = '';

            if (!empty($experience['image'])) {
                $newImage = copy_experience_image($experience['image']);
            }

            if (!empty($experience['image']) && $newImage === '') {
                throw new Exception(
                    "The original experience image could not be duplicated."
                );
            }

            try {
                db_exec(
                    "INSERT INTO home_experiences
                     (
                         company,
                         period,
                         icon,
                         image,
                         job_title,
                         description,
                         responsibilities,
                         details_text,
                         details_link,
                         sort_order,
                         status
                     )
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $experience['company'],
                        $experience['period'],
                        $experience['icon'],
                        $newImage,
                        $experience['job_title'],
                        $experience['description'],
                        $experience['responsibilities'],
                        $experience['details_text'],
                        $experience['details_link'],
                        (int)$experience['sort_order'] + 1,
                        (int)$experience['status']
                    ]
                );
            } catch (Throwable $duplicateError) {
                if ($newImage !== '') {
                    delete_experience_image($newImage);
                }

                throw $duplicateError;
            }

            redirect_home('msg=experience_duplicated');
        }

        /* =========================
           CREATE / UPDATE
        ========================= */

        if (isset($_POST['save_experience'])) {
            $experienceId = (int)($_POST['experience_id'] ?? 0);

            $company = trim($_POST['experience_company'] ?? '');
            $period = trim($_POST['experience_period'] ?? '');
            $icon = trim($_POST['experience_icon'] ?? '');
            $jobTitle = trim($_POST['experience_job_title'] ?? '');
            $description = trim($_POST['experience_description'] ?? '');
            $responsibilities = trim($_POST['experience_responsibilities'] ?? '');
            $detailsText = trim($_POST['experience_details_text'] ?? '');
            $detailsLink = trim($_POST['experience_details_link'] ?? '');
            $sortOrder = max(
                0,
                (int)($_POST['experience_sort_order'] ?? 0)
            );
            $status = isset($_POST['experience_status']) ? 1 : 0;

            if ($company === '') {
                throw new Exception("Company is required.");
            }

            if ($period === '') {
                throw new Exception("Period is required.");
            }

            if ($jobTitle === '') {
                throw new Exception("Job title is required.");
            }

            if ($description === '') {
                throw new Exception("Experience description is required.");
            }

            /* =========================
               UPDATE
            ========================= */

            if ($experienceId > 0) {
                $oldExperience = db_one(
                    "SELECT *
                     FROM home_experiences
                     WHERE id = ?",
                    [$experienceId]
                );

                if (!$oldExperience) {
                    throw new Exception("Experience not found.");
                }

                $image = $oldExperience['image'] ?? '';
                $uploadedExperience = null;

                /* NEW IMAGE */

                if (!empty($_FILES['experience_image']['name'])) {
                    $uploadedExperience = upload_experience_image(
                        'experience_image',
                        $image
                    );

                    $image = $uploadedExperience['path'];
                }

                try {
                    db_exec(
                        "UPDATE home_experiences
                         SET company = ?,
                             period = ?,
                             icon = ?,
                             image = ?,
                             job_title = ?,
                             description = ?,
                             responsibilities = ?,
                             details_text = ?,
                             details_link = ?,
                             sort_order = ?,
                             status = ?
                         WHERE id = ?",
                        [
                            $company,
                            $period,
                            $icon,
                            $image,
                            $jobTitle,
                            $description,
                            $responsibilities,
                            $detailsText,
                            $detailsLink,
                            $sortOrder,
                            $status,
                            $experienceId
                        ]
                    );
                } catch (Throwable $updateError) {
                    if (
                        $uploadedExperience &&
                        !empty($uploadedExperience['new_file'])
                    ) {
                        @unlink($uploadedExperience['new_file']);
                    }

                    throw $updateError;
                }

                /* DELETE OLD IMAGE ONLY AFTER DB SUCCESS */

                if (
                    $uploadedExperience &&
                    !empty($oldExperience['image'])
                ) {
                    delete_experience_image(
                        $oldExperience['image']
                    );
                }

                redirect_home('msg=experience_updated');
            }

            /* =========================
               CREATE
            ========================= */

            if (empty($_FILES['experience_image']['name'])) {
                throw new Exception(
                    "Experience image is required."
                );
            }

            $uploadedExperience = upload_experience_image(
                'experience_image'
            );

            $image = $uploadedExperience['path'];

            try {
                db_exec(
                    "INSERT INTO home_experiences
                     (
                         company,
                         period,
                         icon,
                         image,
                         job_title,
                         description,
                         responsibilities,
                         details_text,
                         details_link,
                         sort_order,
                         status
                     )
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $company,
                        $period,
                        $icon,
                        $image,
                        $jobTitle,
                        $description,
                        $responsibilities,
                        $detailsText,
                        $detailsLink,
                        $sortOrder,
                        $status
                    ]
                );
            } catch (Throwable $insertError) {
                if (!empty($uploadedExperience['new_file'])) {
                    @unlink($uploadedExperience['new_file']);
                }

                throw $insertError;
            }

            redirect_home('msg=experience_created');
        }
    }

    /* =========================================================
       HOME PROCESS SECTION SAVE + CRUD
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_process_section']) ||
            isset($_POST['save_process_step']) ||
            isset($_POST['delete_process_step']) ||
            isset($_POST['toggle_process_step']) ||
            isset($_POST['duplicate_process_step']) ||
            isset($_POST['reorder_process_steps'])
        )
    ) {
        verify_csrf();

        /* =====================================================
           SAVE PROCESS SECTION
        ===================================================== */

        if (isset($_POST['save_process_section'])) {
            $sectionLabel = trim($_POST['process_section_label'] ?? '');
            $smallTitle = trim($_POST['process_small_title'] ?? '');
            $heading = trim($_POST['process_heading'] ?? '');
            $headingHighlight = trim($_POST['process_heading_highlight'] ?? '');
            $description = trim($_POST['process_description'] ?? '');
            $serviceText = trim($_POST['process_service_text'] ?? '');
            $serviceButtonText = trim($_POST['process_service_button_text'] ?? '');
            $serviceLink = trim($_POST['process_service_link'] ?? '');
            $status = isset($_POST['process_section_status']) ? 1 : 0;

            if ($heading === '') {
                throw new Exception('Process section heading is required.');
            }

            if ($description === '') {
                throw new Exception('Process section description is required.');
            }

            $existing = db_one(
                "SELECT id
                 FROM home_process_section
                 ORDER BY id ASC
                 LIMIT 1"
            );

            if ($existing) {
                db_exec(
                    "UPDATE home_process_section
                     SET section_label = ?,
                         small_title = ?,
                         heading = ?,
                         heading_highlight = ?,
                         description = ?,
                         service_text = ?,
                         service_button_text = ?,
                         service_link = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $sectionLabel,
                        $smallTitle,
                        $heading,
                        $headingHighlight,
                        $description,
                        $serviceText,
                        $serviceButtonText,
                        $serviceLink,
                        $status,
                        (int)$existing['id']
                    ]
                );
            } else {
                db_exec(
                    "INSERT INTO home_process_section
                    (
                        section_label,
                        small_title,
                        heading,
                        heading_highlight,
                        description,
                        service_text,
                        service_button_text,
                        service_link,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $sectionLabel,
                        $smallTitle,
                        $heading,
                        $headingHighlight,
                        $description,
                        $serviceText,
                        $serviceButtonText,
                        $serviceLink,
                        $status
                    ]
                );
            }

            redirect_home('msg=process_section_saved');
        }

        /* =====================================================
           DELETE PROCESS STEP
        ===================================================== */

        if (isset($_POST['delete_process_step'])) {
            $stepId = (int)($_POST['process_step_id'] ?? 0);

            if ($stepId <= 0) {
                throw new Exception('Invalid process step.');
            }

            db_exec(
                "DELETE FROM home_process_steps
                 WHERE id = ?",
                [$stepId]
            );

            redirect_home('msg=process_step_deleted');
        }

        /* =====================================================
           TOGGLE PROCESS STEP
        ===================================================== */

        if (isset($_POST['toggle_process_step'])) {
            $stepId = (int)($_POST['process_step_id'] ?? 0);

            if ($stepId <= 0) {
                throw new Exception('Invalid process step.');
            }

            db_exec(
                "UPDATE home_process_steps
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$stepId]
            );

            redirect_home('msg=process_step_status');
        }

        /* =====================================================
           DUPLICATE PROCESS STEP
        ===================================================== */

        if (isset($_POST['duplicate_process_step'])) {
            $stepId = (int)($_POST['process_step_id'] ?? 0);

            if ($stepId <= 0) {
                throw new Exception('Invalid process step.');
            }

            $step = db_one(
                "SELECT *
                 FROM home_process_steps
                 WHERE id = ?",
                [$stepId]
            );

            if (!$step) {
                throw new Exception('Process step not found.');
            }

            db_exec(
                "INSERT INTO home_process_steps
                (
                    icon,
                    title,
                    small_title,
                    description,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $step['icon'],
                    $step['title'] . ' Copy',
                    $step['small_title'],
                    $step['description'],
                    (int)$step['sort_order'] + 1,
                    (int)$step['status']
                ]
            );

            redirect_home('msg=process_step_duplicated');
        }

        /* =====================================================
           CREATE / UPDATE PROCESS STEP
        ===================================================== */

        if (isset($_POST['save_process_step'])) {
            $stepId = (int)($_POST['process_step_id'] ?? 0);

            $icon = trim($_POST['process_step_icon'] ?? '');
            $title = trim($_POST['process_step_title'] ?? '');
            $smallTitle = trim($_POST['process_step_small_title'] ?? '');
            $description = trim($_POST['process_step_description'] ?? '');

            $sortOrder = max(
                0,
                (int)($_POST['process_step_sort_order'] ?? 0)
            );

            $status = isset($_POST['process_step_status']) ? 1 : 0;

            if ($icon === '') {
                throw new Exception('Process step icon is required.');
            }

            if ($title === '') {
                throw new Exception('Process step title is required.');
            }

            if ($smallTitle === '') {
                throw new Exception('Process step small title is required.');
            }

            if ($description === '') {
                throw new Exception('Process step description is required.');
            }

            /* UPDATE */

            if ($stepId > 0) {
                db_exec(
                    "UPDATE home_process_steps
                     SET icon = ?,
                         title = ?,
                         small_title = ?,
                         description = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $icon,
                        $title,
                        $smallTitle,
                        $description,
                        $sortOrder,
                        $status,
                        $stepId
                    ]
                );

                redirect_home('msg=process_step_updated');
            }

            /* CREATE */

            db_exec(
                "INSERT INTO home_process_steps
                (
                    icon,
                    title,
                    small_title,
                    description,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $icon,
                    $title,
                    $smallTitle,
                    $description,
                    $sortOrder,
                    $status
                ]
            );

            redirect_home('msg=process_step_created');
        }

        /* =====================================================
           DRAG & DROP REORDER
        ===================================================== */

        if (isset($_POST['reorder_process_steps'])) {
            $order = $_POST['order'] ?? [];

            if (!is_array($order)) {
                throw new Exception('Invalid process step order.');
            }

            foreach ($order as $position => $id) {
                $stepId = (int)$id;
                $newOrder = (int)$position + 1;

                if ($stepId > 0) {
                    db_exec(
                        "UPDATE home_process_steps
                         SET sort_order = ?
                         WHERE id = ?",
                        [
                            $newOrder,
                            $stepId
                        ]
                    );
                }
            }

            header(
                'Content-Type: application/json; charset=utf-8'
            );

            echo json_encode([
                'success' => true,
                'message' => 'Process step order saved.'
            ]);

            exit();
        }
    }

    /* =========================================================
       HOME EDUCATION SECTION SAVE + CRUD
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_education_section']) ||
            isset($_POST['save_education']) ||
            isset($_POST['delete_education']) ||
            isset($_POST['toggle_education']) ||
            isset($_POST['duplicate_education']) ||
            isset($_POST['reorder_educations'])
        )
    ) {
        verify_csrf();

        /* =====================================================
           SAVE EDUCATION SECTION
        ===================================================== */

        if (isset($_POST['save_education_section'])) {
            $sectionLabel = trim(
                $_POST['education_section_label'] ?? ''
            );

            $smallTitle = trim(
                $_POST['education_small_title'] ?? ''
            );

            $heading = trim(
                $_POST['education_heading'] ?? ''
            );

            $headingHighlight = trim(
                $_POST['education_heading_highlight'] ?? ''
            );

            $description = trim(
                $_POST['education_description'] ?? ''
            );

            $status = isset(
                $_POST['education_section_status']
            ) ? 1 : 0;

            if ($heading === '') {
                throw new Exception(
                    'Education section heading is required.'
                );
            }

            if ($description === '') {
                throw new Exception(
                    'Education section description is required.'
                );
            }

            $existingSection = db_one(
                "SELECT id
                 FROM home_education_section
                 ORDER BY id ASC
                 LIMIT 1"
            );

            /* UPDATE */

            if ($existingSection) {
                db_exec(
                    "UPDATE home_education_section
                     SET section_label = ?,
                         small_title = ?,
                         heading = ?,
                         heading_highlight = ?,
                         description = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $sectionLabel,
                        $smallTitle,
                        $heading,
                        $headingHighlight,
                        $description,
                        $status,
                        (int)$existingSection['id']
                    ]
                );
            }

            /* CREATE */

            else {
                db_exec(
                    "INSERT INTO home_education_section
                    (
                        section_label,
                        small_title,
                        heading,
                        heading_highlight,
                        description,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?)",
                    [
                        $sectionLabel,
                        $smallTitle,
                        $heading,
                        $headingHighlight,
                        $description,
                        $status
                    ]
                );
            }

            redirect_home(
                'msg=education_section_saved'
            );
        }

        /* =====================================================
           DELETE EDUCATION
        ===================================================== */

        if (isset($_POST['delete_education'])) {
            $educationId = (int)(
                $_POST['education_id'] ?? 0
            );

            if ($educationId <= 0) {
                throw new Exception(
                    'Invalid education.'
                );
            }

            $education = db_one(
                "SELECT id
                 FROM home_educations
                 WHERE id = ?",
                [$educationId]
            );

            if (!$education) {
                throw new Exception(
                    'Education not found.'
                );
            }

            db_exec(
                "DELETE FROM home_educations
                 WHERE id = ?",
                [$educationId]
            );

            redirect_home(
                'msg=education_deleted'
            );
        }

        /* =====================================================
           TOGGLE EDUCATION STATUS
        ===================================================== */

        if (isset($_POST['toggle_education'])) {
            $educationId = (int)(
                $_POST['education_id'] ?? 0
            );

            if ($educationId <= 0) {
                throw new Exception(
                    'Invalid education.'
                );
            }

            db_exec(
                "UPDATE home_educations
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$educationId]
            );

            redirect_home(
                'msg=education_status'
            );
        }

        /* =====================================================
           DUPLICATE EDUCATION
        ===================================================== */

        if (isset($_POST['duplicate_education'])) {
            $educationId = (int)(
                $_POST['education_id'] ?? 0
            );

            if ($educationId <= 0) {
                throw new Exception(
                    'Invalid education.'
                );
            }

            $education = db_one(
                "SELECT *
                 FROM home_educations
                 WHERE id = ?",
                [$educationId]
            );

            if (!$education) {
                throw new Exception(
                    'Education not found.'
                );
            }

            db_exec(
                "INSERT INTO home_educations
                (
                    icon,
                    qualification,
                    period,
                    location,
                    extra_value,
                    institution,
                    description,
                    details_text,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $education['icon'],
                    $education['qualification'] . ' Copy',
                    $education['period'],
                    $education['location'],
                    $education['extra_value'],
                    $education['institution'],
                    $education['description'],
                    $education['details_text'],
                    (int)$education['sort_order'] + 1,
                    (int)$education['status']
                ]
            );

            redirect_home(
                'msg=education_duplicated'
            );
        }

        /* =====================================================
           CREATE / UPDATE EDUCATION
        ===================================================== */

        if (isset($_POST['save_education'])) {
            $educationId = (int)(
                $_POST['education_id'] ?? 0
            );

            $icon = trim(
                $_POST['education_icon'] ?? ''
            );

            $qualification = trim(
                $_POST['education_qualification'] ?? ''
            );

            $period = trim(
                $_POST['education_period'] ?? ''
            );

            $location = trim(
                $_POST['education_location'] ?? ''
            );

            $extraValue = trim(
                $_POST['education_extra_value'] ?? ''
            );

            $institution = trim(
                $_POST['education_institution'] ?? ''
            );

            $description = trim(
                $_POST['education_description_item'] ?? ''
            );

            $detailsText = trim(
                $_POST['education_details_text'] ?? ''
            );

            $sortOrder = max(
                0,
                (int)(
                    $_POST['education_sort_order'] ?? 0
                )
            );

            $status = isset(
                $_POST['education_status']
            ) ? 1 : 0;

            /* VALIDATION */

            if ($icon === '') {
                throw new Exception(
                    'Education icon is required.'
                );
            }

            if ($qualification === '') {
                throw new Exception(
                    'Qualification is required.'
                );
            }

            if ($period === '') {
                throw new Exception(
                    'Education period is required.'
                );
            }

            if ($location === '') {
                throw new Exception(
                    'Education location is required.'
                );
            }

            if ($institution === '') {
                throw new Exception(
                    'Institution is required.'
                );
            }

            if ($description === '') {
                throw new Exception(
                    'Education description is required.'
                );
            }

            /* =================================================
               UPDATE
            ================================================= */

            if ($educationId > 0) {
                $existingEducation = db_one(
                    "SELECT id
                     FROM home_educations
                     WHERE id = ?",
                    [$educationId]
                );

                if (!$existingEducation) {
                    throw new Exception(
                        'Education not found.'
                    );
                }

                db_exec(
                    "UPDATE home_educations
                     SET icon = ?,
                         qualification = ?,
                         period = ?,
                         location = ?,
                         extra_value = ?,
                         institution = ?,
                         description = ?,
                         details_text = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $icon,
                        $qualification,
                        $period,
                        $location,
                        $extraValue,
                        $institution,
                        $description,
                        $detailsText,
                        $sortOrder,
                        $status,
                        $educationId
                    ]
                );

                redirect_home(
                    'msg=education_updated'
                );
            }

            /* =================================================
               CREATE
            ================================================= */

            db_exec(
                "INSERT INTO home_educations
                (
                    icon,
                    qualification,
                    period,
                    location,
                    extra_value,
                    institution,
                    description,
                    details_text,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $icon,
                    $qualification,
                    $period,
                    $location,
                    $extraValue,
                    $institution,
                    $description,
                    $detailsText,
                    $sortOrder,
                    $status
                ]
            );

            redirect_home(
                'msg=education_created'
            );
        }

        /* =====================================================
           DRAG & DROP REORDER
        ===================================================== */

        if (isset($_POST['reorder_educations'])) {
            $order = $_POST['order'] ?? [];

            if (!is_array($order)) {
                throw new Exception(
                    'Invalid education order.'
                );
            }

            foreach ($order as $position => $id) {
                $educationId = (int)$id;

                $newOrder = (int)$position + 1;

                if ($educationId > 0) {
                    db_exec(
                        "UPDATE home_educations
                         SET sort_order = ?
                         WHERE id = ?",
                        [
                            $newOrder,
                            $educationId
                        ]
                    );
                }
            }

            header(
                'Content-Type: application/json; charset=utf-8'
            );

            echo json_encode([
                'success' => true,
                'message' => 'Education order saved.'
            ]);

            exit();
        }
    }

    /* =========================================================
       HOME VIDEO SECTION CRUD
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_video_section']) ||
            isset($_POST['delete_video_section']) ||
            isset($_POST['toggle_video_section'])
        )
    ) {
        verify_csrf();

        /* =========================
           DELETE
        ========================= */

        if (isset($_POST['delete_video_section'])) {
            $videoId = (int)($_POST['video_id'] ?? 0);

            if ($videoId <= 0) {
                throw new Exception("Invalid video section.");
            }

            $video = db_one(
                "SELECT image
                 FROM home_video_section
                 WHERE id = ?",
                [$videoId]
            );

            if (!$video) {
                throw new Exception("Video section not found.");
            }

            db_exec(
                "DELETE FROM home_video_section
                 WHERE id = ?",
                [$videoId]
            );

            delete_video_image(
                $video['image'] ?? ''
            );

            redirect_home('msg=video_deleted');
        }

        /* =========================
           TOGGLE STATUS
        ========================= */

        if (isset($_POST['toggle_video_section'])) {
            $videoId = (int)($_POST['video_id'] ?? 0);

            if ($videoId <= 0) {
                throw new Exception("Invalid video section.");
            }

            db_exec(
                "UPDATE home_video_section
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$videoId]
            );

            redirect_home('msg=video_status');
        }

        /* =========================
           CREATE / UPDATE
        ========================= */

        if (isset($_POST['save_video_section'])) {
            $videoId = (int)($_POST['video_id'] ?? 0);

            $videoLink = trim(
                $_POST['video_link'] ?? ''
            );

            $heading = trim(
                $_POST['video_heading'] ?? ''
            );

            $description = trim(
                $_POST['video_description'] ?? ''
            );

            $buttonText = trim(
                $_POST['video_button_text'] ?? ''
            );

            $buttonLink = trim(
                $_POST['video_button_link'] ?? ''
            );

            $status = isset(
                $_POST['video_status']
            ) ? 1 : 0;

            if ($videoLink === '') {
                throw new Exception(
                    "Video link is required."
                );
            }

            if ($heading === '') {
                throw new Exception(
                    "Video heading is required."
                );
            }

            if ($description === '') {
                throw new Exception(
                    "Video description is required."
                );
            }

            /* =========================
               UPDATE
            ========================= */

            if ($videoId > 0) {
                $oldVideo = db_one(
                    "SELECT *
                     FROM home_video_section
                     WHERE id = ?",
                    [$videoId]
                );

                if (!$oldVideo) {
                    throw new Exception(
                        "Video section not found."
                    );
                }

                $image =
                    $oldVideo['image'] ?? '';

                $uploadedVideoImage = null;

                if (
                    !empty(
                        $_FILES['video_image']['name']
                    )
                ) {
                    $uploadedVideoImage =
                        upload_video_image(
                            'video_image',
                            $image
                        );

                    $image =
                        $uploadedVideoImage['path'];
                }

                try {
                    db_exec(
                        "UPDATE home_video_section
                         SET image = ?,
                             video_link = ?,
                             heading = ?,
                             description = ?,
                             button_text = ?,
                             button_link = ?,
                             status = ?
                         WHERE id = ?",
                        [
                            $image,
                            $videoLink,
                            $heading,
                            $description,
                            $buttonText,
                            $buttonLink,
                            $status,
                            $videoId
                        ]
                    );
                } catch (Throwable $updateError) {
                    if (
                        $uploadedVideoImage &&
                        !empty(
                            $uploadedVideoImage['new_file']
                        )
                    ) {
                        @unlink(
                            $uploadedVideoImage['new_file']
                        );
                    }

                    throw $updateError;
                }

                if (
                    $uploadedVideoImage &&
                    !empty($oldVideo['image'])
                ) {
                    delete_video_image(
                        $oldVideo['image']
                    );
                }

                redirect_home(
                    'msg=video_updated'
                );
            }

            /* =========================
               CREATE
            ========================= */

            if (
                empty(
                    $_FILES['video_image']['name']
                )
            ) {
                throw new Exception(
                    "Video image is required."
                );
            }

            $uploadedVideoImage =
                upload_video_image(
                    'video_image'
                );

            $image =
                $uploadedVideoImage['path'];

            try {
                db_exec(
                    "INSERT INTO home_video_section
                     (
                         image,
                         video_link,
                         heading,
                         description,
                         button_text,
                         button_link,
                         status
                     )
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [
                        $image,
                        $videoLink,
                        $heading,
                        $description,
                        $buttonText,
                        $buttonLink,
                        $status
                    ]
                );
            } catch (Throwable $insertError) {
                if (
                    !empty(
                        $uploadedVideoImage['new_file']
                    )
                ) {
                    @unlink(
                        $uploadedVideoImage['new_file']
                    );
                }

                throw $insertError;
            }

            redirect_home(
                'msg=video_created'
            );
        }
    }

    /* =========================================================
       EXPERIENCE DRAG-DROP REORDER
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['reorder_experiences'])
    ) {
        verify_csrf();

        $order = $_POST['order'] ?? [];

        if (!is_array($order)) {
            throw new Exception("Invalid experience order.");
        }

        foreach ($order as $position => $id) {
            $experienceId = (int)$id;
            $newOrder = (int)$position + 1;

            if ($experienceId > 0) {
                db_exec(
                    "UPDATE home_experiences
                     SET sort_order = ?
                     WHERE id = ?",
                    [
                        $newOrder,
                        $experienceId
                    ]
                );
            }
        }

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'success' => true,
            'message' => 'Experience order saved.'
        ]);

        exit();
    }

    /* CREATE / UPDATE */

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_slider'])) {
        verify_csrf();

        $id = (int)($_POST['id'] ?? 0);

        $categoryOne = trim($_POST['category_one'] ?? '');
        $categoryTwo = trim($_POST['category_two'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $projectLink = trim($_POST['project_link'] ?? 'portfolio.php');
        $sortOrder = max(0, (int)($_POST['sort_order'] ?? 0));
        $status = isset($_POST['status']) ? 1 : 0;

        if ($categoryOne === '') {
            throw new Exception("Category One is required.");
        }

        if ($title === '') {
            throw new Exception("Slider title is required.");
        }

        if ($projectLink === '') {
            $projectLink = 'portfolio.php';
        }

        /* UPDATE */

        if ($id > 0) {
            $old = db_one(
                "SELECT * FROM home_sliders WHERE id = ?",
                [$id]
            );

            if (!$old) {
                throw new Exception("Slider not found.");
            }

            $uploaded = null;
            $image = $old['image'];

            if (!empty($_FILES['image']['name'])) {
                $uploaded = upload_slider_image('image', $old['image']);
                $image = $uploaded['path'];
            }

            try {
                db_exec(
                    "UPDATE home_sliders
                     SET category_one = ?,
                         category_two = ?,
                         title = ?,
                         project_link = ?,
                         image = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $categoryOne,
                        $categoryTwo !== '' ? $categoryTwo : null,
                        $title,
                        $projectLink,
                        $image,
                        $sortOrder,
                        $status,
                        $id
                    ]
                );
            } catch (Throwable $updateError) {
                if ($uploaded && !empty($uploaded['new_file'])) {
                    @unlink($uploaded['new_file']);
                }

                throw $updateError;
            }

            if ($uploaded) {
                delete_slider_image($old['image']);
            }

            redirect_home('msg=updated');
        }

        /* CREATE */

        if (empty($_FILES['image']['name'])) {
            throw new Exception("Hero slider image is required.");
        }

        $uploaded = upload_slider_image('image');
        $image = $uploaded['path'];

        try {
            db_exec(
                "INSERT INTO home_sliders
                (
                    category_one,
                    category_two,
                    title,
                    project_link,
                    image,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $categoryOne,
                    $categoryTwo !== '' ? $categoryTwo : null,
                    $title,
                    $projectLink,
                    $image,
                    $sortOrder,
                    $status
                ]
            );
        } catch (Throwable $insertError) {
            if (!empty($uploaded['new_file'])) {
                @unlink($uploaded['new_file']);
            }

            throw $insertError;
        }

        redirect_home('msg=created');
    }

    /* DELETE */

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_slider'])) {
        verify_csrf();

        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            throw new Exception("Invalid slider.");
        }

        $row = db_one(
            "SELECT image FROM home_sliders WHERE id = ?",
            [$id]
        );

        if (!$row) {
            throw new Exception("Slider not found.");
        }

        db_exec(
            "DELETE FROM home_sliders WHERE id = ?",
            [$id]
        );

        delete_slider_image($row['image']);

        redirect_home('msg=deleted');
    }

    /* TOGGLE STATUS */

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_slider'])) {
        verify_csrf();

        $id = (int)($_POST['id'] ?? 0);

        db_exec(
            "UPDATE home_sliders
             SET status = IF(status = 1, 0, 1)
             WHERE id = ?",
            [$id]
        );

        redirect_home('msg=status');
    }

    /* DUPLICATE */

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['duplicate_slider'])) {
        verify_csrf();

        $id = (int)($_POST['id'] ?? 0);

        $row = db_one(
            "SELECT *
             FROM home_sliders
             WHERE id = ?",
            [$id]
        );

        if (!$row) {
            throw new Exception("Slider not found.");
        }

        $newImage = copy_slider_image($row['image']);

        if ($newImage === '') {
            throw new Exception("The original slider image could not be duplicated.");
        }

        try {
            db_exec(
                "INSERT INTO home_sliders
                (
                    category_one,
                    category_two,
                    title,
                    project_link,
                    image,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $row['category_one'],
                    $row['category_two'],
                    $row['title'] . ' Copy',
                    $row['project_link'],
                    $newImage,
                    (int)$row['sort_order'] + 1,
                    (int)$row['status']
                ]
            );
        } catch (Throwable $duplicateError) {
            delete_slider_image($newImage);

            throw $duplicateError;
        }

        redirect_home('msg=duplicated');
    }

    /* DRAG-DROP REORDER */

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reorder_sliders'])) {
        verify_csrf();

        $order = $_POST['order'] ?? [];

        if (!is_array($order)) {
            throw new Exception("Invalid slider order.");
        }

        foreach ($order as $position => $id) {
            $sliderId = (int)$id;
            $newOrder = (int)$position + 1;

            if ($sliderId > 0) {
                db_exec(
                    "UPDATE home_sliders
                     SET sort_order = ?
                     WHERE id = ?",
                    [$newOrder, $sliderId]
                );
            }
        }

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'success' => true,
            'message' => 'Slider order saved.'
        ]);

        exit();
    }

    /* =========================================================
       HOME FEATURED SECTION SAVE
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_featured_section'])
    ) {
        verify_csrf();

        $sectionLabel = trim(
            $_POST['featured_section_label'] ?? ''
        );

        $smallTitle = trim(
            $_POST['featured_small_title'] ?? ''
        );

        $description = trim(
            $_POST['featured_section_description'] ?? ''
        );

        $buttonText = trim(
            $_POST['featured_button_text'] ?? ''
        );

        $buttonLink = trim(
            $_POST['featured_button_link'] ?? ''
        );

        $status = isset(
            $_POST['featured_section_status']
        ) ? 1 : 0;

        /* VALIDATION */

        if ($smallTitle === '') {
            throw new Exception(
                'Featured section title is required.'
            );
        }

        if ($description === '') {
            throw new Exception(
                'Featured section description is required.'
            );
        }

        if ($buttonText === '') {
            throw new Exception(
                'Featured section button text is required.'
            );
        }

        if ($buttonLink === '') {
            $buttonLink = 'portfolio.php';
        }

        /* CHECK EXISTING SECTION */

        $existingSection = db_one(
            "SELECT id
             FROM home_featured_section
             ORDER BY id ASC
             LIMIT 1"
        );

        /* UPDATE */

        if ($existingSection) {
            db_exec(
                "UPDATE home_featured_section
                 SET section_label = ?,
                     small_title = ?,
                     description = ?,
                     button_text = ?,
                     button_link = ?,
                     status = ?
                 WHERE id = ?",
                [
                    $sectionLabel,
                    $smallTitle,
                    $description,
                    $buttonText,
                    $buttonLink,
                    $status,
                    (int)$existingSection['id']
                ]
            );
        }

        /* CREATE */

        else {
            db_exec(
                "INSERT INTO home_featured_section
                (
                    section_label,
                    small_title,
                    description,
                    button_text,
                    button_link,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $sectionLabel,
                    $smallTitle,
                    $description,
                    $buttonText,
                    $buttonLink,
                    $status
                ]
            );
        }

        redirect_home(
            'msg=featured_section_saved'
        );
    }

    /* =========================================================
       HOME FEATURED SECTION SAVE END
    ========================================================= */

    /* =========================================================
       HOME FEATURED PROJECTS CRUD
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_featured_project']) ||
            isset($_POST['delete_featured_project']) ||
            isset($_POST['toggle_featured_project']) ||
            isset($_POST['duplicate_featured_project']) ||
            isset($_POST['reorder_featured_projects'])
        )
    ) {
        verify_csrf();

        /* =====================================================
           DELETE FEATURED PROJECT
        ===================================================== */

        if (isset($_POST['delete_featured_project'])) {
            $projectId =
                (int)($_POST['featured_project_id'] ?? 0);

            if ($projectId <= 0) {
                throw new Exception(
                    'Invalid featured project.'
                );
            }

            $project = db_one(
                "SELECT image
                 FROM home_featured_projects
                 WHERE id = ?",
                [$projectId]
            );

            if (!$project) {
                throw new Exception(
                    'Featured project not found.'
                );
            }

            db_exec(
                "DELETE FROM home_featured_projects
                 WHERE id = ?",
                [$projectId]
            );

            /*
             * Delete only images uploaded by
             * this Featured Project CRUD.
             */
            if (!empty($project['image'])) {
                $fileName =
                    basename($project['image']);

                if (
                    strpos(
                        $fileName,
                        'featured-project-'
                    ) === 0
                ) {
                    $file =
                        __DIR__ .
                        '/../' .
                        ltrim(
                            $project['image'],
                            '/'
                        );

                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }

            redirect_home(
                'msg=featured_project_deleted'
            );
        }

        /* =====================================================
           TOGGLE STATUS
        ===================================================== */

        if (isset($_POST['toggle_featured_project'])) {
            $projectId =
                (int)($_POST['featured_project_id'] ?? 0);

            if ($projectId <= 0) {
                throw new Exception(
                    'Invalid featured project.'
                );
            }

            db_exec(
                "UPDATE home_featured_projects
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$projectId]
            );

            redirect_home(
                'msg=featured_project_status'
            );
        }

        /* =====================================================
           DUPLICATE FEATURED PROJECT
        ===================================================== */

        if (
            isset(
                $_POST['duplicate_featured_project']
            )
        ) {
            $projectId =
                (int)($_POST['featured_project_id'] ?? 0);

            if ($projectId <= 0) {
                throw new Exception(
                    'Invalid featured project.'
                );
            }

            $project = db_one(
                "SELECT *
                 FROM home_featured_projects
                 WHERE id = ?",
                [$projectId]
            );

            if (!$project) {
                throw new Exception(
                    'Featured project not found.'
                );
            }

            $newImage = '';

            /*
             * Copy image
             */
            if (!empty($project['image'])) {
                $source =
                    __DIR__ .
                    '/../' .
                    ltrim(
                        $project['image'],
                        '/'
                    );

                if (is_file($source)) {
                    $extension =
                        strtolower(
                            pathinfo(
                                $source,
                                PATHINFO_EXTENSION
                            )
                        );

                    if (
                        in_array(
                            $extension,
                            [
                                'jpg',
                                'jpeg',
                                'png',
                                'webp'
                            ],
                            true
                        )
                    ) {
                        $uploadDir =
                            __DIR__ .
                            '/../images/all/';

                        if (
                            !is_dir($uploadDir) &&
                            !mkdir(
                                $uploadDir,
                                0755,
                                true
                            )
                        ) {
                            throw new Exception(
                                'Unable to create image directory.'
                            );
                        }

                        $fileName =
                            'featured-project-copy-' .
                            date('YmdHis') .
                            '-' .
                            bin2hex(
                                random_bytes(5)
                            ) .
                            '.' .
                            $extension;

                        $destination =
                            $uploadDir .
                            $fileName;

                        if (
                            !copy(
                                $source,
                                $destination
                            )
                        ) {
                            throw new Exception(
                                'Unable to duplicate project image.'
                            );
                        }

                        $newImage =
                            'images/all/' .
                            $fileName;
                    }
                }
            }

            try {
                db_exec(
                    "INSERT INTO home_featured_projects
                    (
                        category_one,
                        category_two,
                        title,
                        project_link,
                        image,
                        popup_link,
                        popup_type,
                        sort_order,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $project['category_one'],
                        $project['category_two'],
                        $project['title'] . ' Copy',
                        $project['project_link'],
                        $newImage,
                        $project['popup_link'],
                        $project['popup_type'],
                        (int)$project['sort_order'] + 1,
                        (int)$project['status']
                    ]
                );
            } catch (Throwable $duplicateError) {
                if ($newImage !== '') {
                    $newFile =
                        __DIR__ .
                        '/../' .
                        ltrim(
                            $newImage,
                            '/'
                        );

                    if (is_file($newFile)) {
                        @unlink($newFile);
                    }
                }

                throw $duplicateError;
            }

            redirect_home(
                'msg=featured_project_duplicated'
            );
        }

        /* =====================================================
           CREATE / UPDATE FEATURED PROJECT
        ===================================================== */

        if (isset($_POST['save_featured_project'])) {
            $projectId =
                (int)(
                    $_POST['featured_project_id']
                    ?? 0
                );

            $categoryOne =
                trim(
                    $_POST['featured_category_one']
                    ?? ''
                );

            $categoryTwo =
                trim(
                    $_POST['featured_category_two']
                    ?? ''
                );

            $title =
                trim(
                    $_POST['featured_title']
                    ?? ''
                );

            $projectLink =
                trim(
                    $_POST['featured_project_link']
                    ?? ''
                );

            $popupLink =
                trim(
                    $_POST['featured_popup_link']
                    ?? ''
                );

            $popupType =
                trim(
                    $_POST['featured_popup_type']
                    ?? 'image'
                );

            $sortOrder =
                max(
                    0,
                    (int)(
                        $_POST['featured_sort_order']
                        ?? 0
                    )
                );

            $status =
                isset(
                    $_POST['featured_status']
                )
                ? 1
                : 0;

            /* VALIDATION */

            if ($categoryOne === '') {
                throw new Exception(
                    'Category One is required.'
                );
            }

            if ($title === '') {
                throw new Exception(
                    'Featured project title is required.'
                );
            }

            if ($projectLink === '') {
                $projectLink =
                    'portfolio.php';
            }

            if (
                !in_array(
                    $popupType,
                    ['image', 'video'],
                    true
                )
            ) {
                $popupType =
                    'image';
            }

            /* =================================================
               UPDATE
            ================================================= */

            if ($projectId > 0) {
                $oldProject =
                    db_one(
                        "SELECT *
                         FROM home_featured_projects
                         WHERE id = ?",
                        [$projectId]
                    );

                if (!$oldProject) {
                    throw new Exception(
                        'Featured project not found.'
                    );
                }

                $image =
                    $oldProject['image']
                    ?? '';

                $uploadedProject =
                    null;

                /* NEW IMAGE */

                if (
                    !empty(
                        $_FILES[
                            'featured_image'
                        ]['name']
                    )
                ) {
                    if (
                        $_FILES[
                            'featured_image'
                        ]['error']
                        !== UPLOAD_ERR_OK
                    ) {
                        throw new Exception(
                            'Featured project image upload failed.'
                        );
                    }

                    if (
                        $_FILES[
                            'featured_image'
                        ]['size']
                        > 5 * 1024 * 1024
                    ) {
                        throw new Exception(
                            'Image must be 5MB or smaller.'
                        );
                    }

                    $allowed = [

                        'image/jpeg'
                        => 'jpg',

                        'image/png'
                        => 'png',

                        'image/webp'
                        => 'webp'
                    ];

                    $tmp =
                        $_FILES[
                            'featured_image'
                        ]['tmp_name'];

                    if (
                        !is_uploaded_file(
                            $tmp
                        )
                    ) {
                        throw new Exception(
                            'Invalid image upload.'
                        );
                    }

                    $finfo =
                        finfo_open(
                            FILEINFO_MIME_TYPE
                        );

                    $mime =
                        $finfo
                        ? finfo_file(
                            $finfo,
                            $tmp
                        )
                        : '';

                    if ($finfo) {
                        finfo_close($finfo);
                    }

                    if (
                        !isset(
                            $allowed[$mime]
                        )
                    ) {
                        throw new Exception(
                            'Only JPG, PNG and WEBP images are allowed.'
                        );
                    }

                    $uploadDir =
                        __DIR__ .
                        '/../images/all/';

                    if (
                        !is_dir($uploadDir) &&
                        !mkdir(
                            $uploadDir,
                            0755,
                            true
                        )
                    ) {
                        throw new Exception(
                            'Unable to create image directory.'
                        );
                    }

                    $fileName =
                        'featured-project-' .
                        date('YmdHis') .
                        '-' .
                        bin2hex(
                            random_bytes(5)
                        ) .
                        '.' .
                        $allowed[$mime];

                    $destination =
                        $uploadDir .
                        $fileName;

                    if (
                        !move_uploaded_file(
                            $tmp,
                            $destination
                        )
                    ) {
                        throw new Exception(
                            'Unable to save project image.'
                        );
                    }

                    $uploadedProject = [

                        'path' =>
                        'images/all/' .
                        $fileName,

                        'new_file' =>
                        $destination
                    ];

                    $image =
                        $uploadedProject['path'];
                }

                // Automatically use the project image for image popup.
                if ($popupType === 'image') {
                    $popupLink = $image;
                }
                try {
                    db_exec(
                        "UPDATE home_featured_projects
                         SET category_one = ?,
                             category_two = ?,
                             title = ?,
                             project_link = ?,
                             image = ?,
                             popup_link = ?,
                             popup_type = ?,
                             sort_order = ?,
                             status = ?
                         WHERE id = ?",
                        [
                            $categoryOne,

                            $categoryTwo !== ''
                            ? $categoryTwo
                            : null,

                            $title,

                            $projectLink,

                            $image,

                            $popupLink !== ''
                            ? $popupLink
                            : null,

                            $popupType,

                            $sortOrder,

                            $status,

                            $projectId
                        ]
                    );
                } catch (Throwable $updateError) {
                    if (
                        $uploadedProject &&
                        !empty(
                            $uploadedProject[
                                'new_file'
                            ]
                        )
                    ) {
                        @unlink(
                            $uploadedProject[
                                'new_file'
                            ]
                        );
                    }

                    throw $updateError;
                }

                /*
                 * Delete old uploaded image
                 * after successful DB update.
                 */
                if (
                    $uploadedProject &&
                    !empty(
                        $oldProject['image']
                    )
                ) {
                    $oldFileName =
                        basename(
                            $oldProject['image']
                        );

                    if (
                        strpos(
                            $oldFileName,
                            'featured-project-'
                        ) === 0
                    ) {
                        $oldFile =
                            __DIR__ .
                            '/../' .
                            ltrim(
                                $oldProject['image'],
                                '/'
                            );

                        if (
                            is_file(
                                $oldFile
                            )
                        ) {
                            @unlink(
                                $oldFile
                            );
                        }
                    }
                }

                redirect_home(
                    'msg=featured_project_updated'
                );
            }

            /* =================================================
               CREATE
            ================================================= */

            if (
                empty(
                    $_FILES[
                        'featured_image'
                    ]['name']
                )
            ) {
                throw new Exception(
                    'Featured project image is required.'
                );
            }

            if (
                $_FILES[
                    'featured_image'
                ]['error']
                !== UPLOAD_ERR_OK
            ) {
                throw new Exception(
                    'Featured project image upload failed.'
                );
            }

            if (
                $_FILES[
                    'featured_image'
                ]['size']
                > 5 * 1024 * 1024
            ) {
                throw new Exception(
                    'Image must be 5MB or smaller.'
                );
            }

            $allowed = [

                'image/jpeg'
                => 'jpg',

                'image/png'
                => 'png',

                'image/webp'
                => 'webp'
            ];

            $tmp =
                $_FILES[
                    'featured_image'
                ]['tmp_name'];

            if (
                !is_uploaded_file(
                    $tmp
                )
            ) {
                throw new Exception(
                    'Invalid image upload.'
                );
            }

            $finfo =
                finfo_open(
                    FILEINFO_MIME_TYPE
                );

            $mime =
                $finfo
                ? finfo_file(
                    $finfo,
                    $tmp
                )
                : '';

            if ($finfo) {
                finfo_close($finfo);
            }

            if (
                !isset(
                    $allowed[$mime]
                )
            ) {
                throw new Exception(
                    'Only JPG, PNG and WEBP images are allowed.'
                );
            }

            $uploadDir =
                __DIR__ .
                '/../images/all/';

            if (
                !is_dir($uploadDir) &&
                !mkdir(
                    $uploadDir,
                    0755,
                    true
                )
            ) {
                throw new Exception(
                    'Unable to create image directory.'
                );
            }

            $fileName =
                'featured-project-' .
                date('YmdHis') .
                '-' .
                bin2hex(
                    random_bytes(5)
                ) .
                '.' .
                $allowed[$mime];

            $destination =
                $uploadDir .
                $fileName;

            if (
                !move_uploaded_file(
                    $tmp,
                    $destination
                )
            ) {
                throw new Exception(
                    'Unable to save project image.'
                );
            }

            $image =
                'images/all/' .
                $fileName;

            // Automatically use the uploaded image for popup.
            if ($popupType === 'image') {
                $popupLink = $image;
            }

            try {
                db_exec(
                    "INSERT INTO home_featured_projects
                    (
                        category_one,
                        category_two,
                        title,
                        project_link,
                        image,
                        popup_link,
                        popup_type,
                        sort_order,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $categoryOne,

                        $categoryTwo !== ''
                        ? $categoryTwo
                        : null,

                        $title,

                        $projectLink,

                        $image,

                        $popupLink !== ''
                        ? $popupLink
                        : null,

                        $popupType,

                        $sortOrder,

                        $status
                    ]
                );
            } catch (Throwable $insertError) {
                @unlink(
                    $destination
                );

                throw $insertError;
            }

            redirect_home(
                'msg=featured_project_created'
            );
        }

        /* =====================================================
           DRAG & DROP REORDER
        ===================================================== */

        if (
            isset(
                $_POST[
                    'reorder_featured_projects'
                ]
            )
        ) {
            $order =
                $_POST['order']
                ?? [];

            if (!is_array($order)) {
                throw new Exception(
                    'Invalid featured project order.'
                );
            }

            foreach (
                $order as $position => $id
            ) {
                $projectId =
                    (int)$id;

                $newOrder =
                    (int)$position + 1;

                if ($projectId > 0) {
                    db_exec(
                        "UPDATE home_featured_projects
                         SET sort_order = ?
                         WHERE id = ?",
                        [
                            $newOrder,
                            $projectId
                        ]
                    );
                }
            }

            header(
                'Content-Type: application/json; charset=utf-8'
            );

            echo json_encode([

                'success' => true,

                'message' =>
                'Featured project order saved.'
            ]);

            exit();
        }
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

/* -------------------------
   Messages
------------------------- */

if (isset($_GET['msg'])) {
    $messages = [
        'created'          => 'Slider added successfully.',
        'updated'          => 'Slider updated successfully.',
        'deleted'          => 'Slider deleted successfully.',
        'status'           => 'Slider status updated.',
        'duplicated'       => 'Slider duplicated successfully.',
        'about_saved'      => 'About section saved successfully.',
        'facts_section_saved' => 'Facts section saved successfully.',
        'feature_created'  => 'About feature added successfully.',
        'feature_updated'  => 'About feature updated successfully.',
        'feature_deleted'  => 'About feature deleted successfully.',
        'feature_status'   => 'About feature status updated.',
        'feature_duplicated' => 'About feature duplicated successfully.',
        'fact_created'     => 'Fact added successfully.',
        'fact_updated'     => 'Fact updated successfully.',
        'fact_deleted'     => 'Fact deleted successfully.',
        'fact_status'      => 'Fact status updated.',
        'fact_duplicated'  => 'Fact duplicated successfully.',
        'experience_section_saved' => 'Experience section saved successfully.',
        'experience_created' => 'Experience added successfully.',
        'experience_updated' => 'Experience updated successfully.',
        'experience_deleted' => 'Experience deleted successfully.',
        'experience_status' => 'Experience status updated.',
        'experience_duplicated' => 'Experience duplicated successfully.',
        'video_created' => 'Video section added successfully.',
        'video_updated' => 'Video section updated successfully.',
        'video_deleted' => 'Video section deleted successfully.',
        'video_status'  => 'Video section status updated.',
        'process_section_saved' => 'Process section saved successfully.',
        'process_step_created' => 'Process step added successfully.',
        'process_step_updated' => 'Process step updated successfully.',
        'process_step_deleted' => 'Process step deleted successfully.',
        'process_step_status' => 'Process step status updated.',
        'process_step_duplicated' => 'Process step duplicated successfully.',
        'education_section_saved' => 'Education section saved successfully.',
        'education_created' => 'Education added successfully.',
        'education_updated' => 'Education updated successfully.',
        'education_deleted' => 'Education deleted successfully.',
        'education_status' => 'Education status updated.',
        'education_duplicated' => 'Education duplicated successfully.',
        'skill_group_created' =>  'Skill group added successfully.',
        'skill_group_updated' => 'Skill group updated successfully.',
        'skill_group_deleted' => 'Skill group deleted successfully.',
        'skill_group_status' => 'Skill group status updated.',
        'skill_group_duplicated' => 'Skill group and all skills duplicated successfully.',
        'skills_section_saved' => 'Skills section saved successfully.',
        'skill_created' => 'Skill added successfully.',
        'skill_updated' => 'Skill updated successfully.',
        'skill_deleted' => 'Skill deleted successfully.',
        'skill_status' => 'Skill status updated.',
        'skill_duplicated' => 'Skill duplicated successfully.',
        'featured_section_saved' => 'Featured Projects section saved successfully.',
        'testimonials_section_saved' => 'Testimonials section saved successfully.',
        'testimonial_created' => 'Testimonial added successfully.',
        'testimonial_updated' => 'Testimonial updated successfully.',
        'testimonial_deleted' => 'Testimonial deleted successfully.',
        'testimonial_status' => 'Testimonial status updated.',
        'client_logo_created' => 'Client logo added successfully.',
        'client_logo_updated' => 'Client logo updated successfully.',
        'client_logo_deleted' => 'Client logo deleted successfully.',
        'client_logo_status' => 'Client logo status updated.',
        'home_cta_saved' => 'CTA section saved successfully.',
        'client_logo_duplicated' => 'Client logo duplicated successfully.',
    ];

    $message = $messages[$_GET['msg']] ?? '';
}

/* -------------------------
   Edit
------------------------- */

$editId = (int)($_GET['edit'] ?? 0);

$editSlider = $editId
    ? db_one(
        "SELECT * FROM home_sliders WHERE id = ?",
        [$editId]
    )
    : null;

/* -------------------------
   Search / Filter
------------------------- */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status_filter'] ?? 'all';

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        title LIKE ?
        OR category_one LIKE ?
        OR category_two LIKE ?
    )";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($statusFilter === 'active') {
    $where[] = "status = 1";
} elseif ($statusFilter === 'hidden') {
    $where[] = "status = 0";
}

$sql = "SELECT *
        FROM home_sliders";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY sort_order ASC, id ASC";

$sliders = db_all($sql, $params);

$totalSliders = (int)(db_one(
    "SELECT COUNT(*) AS total FROM home_sliders"
)['total'] ?? 0);

$activeSliders = (int)(db_one(
    "SELECT COUNT(*) AS total FROM home_sliders WHERE status = 1"
)['total'] ?? 0);

$hiddenSliders = $totalSliders - $activeSliders;

/* =========================================================
   ABOUT DATA
========================================================= */

$about = db_one(
    "SELECT *
     FROM home_about
     ORDER BY id ASC
     LIMIT 1"
);

$aboutFeatures = [];

if ($about) {
    $aboutFeatures = db_all(
        "SELECT *
         FROM home_about_features
         WHERE about_id = ?
         ORDER BY sort_order ASC, id ASC",
        [
            (int)$about['id']
        ]
    );
}

/* =========================================================
   HOME FACTS SECTION DATA
========================================================= */

$homeFactsSection = db_one(
    "SELECT *
     FROM home_facts_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME FACTS DATA
========================================================= */

$homeFacts = db_all(
    "SELECT *
     FROM home_facts
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME FACT EDIT
========================================================= */

$editFactId = (int)($_GET['fact_edit'] ?? 0);

$editFact = null;

if ($editFactId > 0) {
    $editFact = db_one(
        "SELECT *
         FROM home_facts
         WHERE id = ?",
        [$editFactId]
    );
}

/* -------------------------
   ABOUT FEATURE EDIT
------------------------- */

$editFeatureId = (int)($_GET['feature_edit'] ?? 0);

$editFeature = null;

if ($editFeatureId > 0 && $about) {
    $editFeature = db_one(
        "SELECT *
         FROM home_about_features
         WHERE id = ? AND about_id = ?",
        [
            $editFeatureId,
            (int)$about['id']
        ]
    );
}

/* =========================================================
   HOME EXPERIENCE SECTION DATA
========================================================= */

$homeExperienceSection = db_one(
    "SELECT *
     FROM home_experience_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME EXPERIENCES DATA
========================================================= */

$homeExperiences = db_all(
    "SELECT *
     FROM home_experiences
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME EXPERIENCE EDIT
========================================================= */

$editExperienceId = (int)(
    $_GET['experience_edit'] ?? 0
);

$editExperience = null;

if ($editExperienceId > 0) {
    $editExperience = db_one(
        "SELECT *
         FROM home_experiences
         WHERE id = ?",
        [$editExperienceId]
    );
}

/* =========================================================
   HOME PROCESS SECTION DATA
========================================================= */

$homeProcessSection = db_one(
    "SELECT *
     FROM home_process_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME PROCESS STEPS DATA
========================================================= */

$homeProcessSteps = db_all(
    "SELECT *
     FROM home_process_steps
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME PROCESS STEP EDIT
========================================================= */

$editProcessStepId = (int)(
    $_GET['process_step_edit'] ?? 0
);

$editProcessStep = null;

if ($editProcessStepId > 0) {
    $editProcessStep = db_one(
        "SELECT *
         FROM home_process_steps
         WHERE id = ?",
        [$editProcessStepId]
    );
}

/* =========================================================
   HOME VIDEO SECTION DATA
========================================================= */

$homeVideoSection = db_one(
    "SELECT *
     FROM home_video_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME VIDEO SECTION EDIT
========================================================= */

$editVideoId = (int)(
    $_GET['video_edit'] ?? 0
);

$editVideo = null;

if ($editVideoId > 0) {
    $editVideo = db_one(
        "SELECT *
         FROM home_video_section
         WHERE id = ?",
        [$editVideoId]
    );
}

/* =========================================================
   HOME EDUCATION SECTION DATA
========================================================= */

$homeEducationSection = db_one(
    "SELECT *
     FROM home_education_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME EDUCATIONS DATA
========================================================= */

$homeEducations = db_all(
    "SELECT *
     FROM home_educations
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME EDUCATION EDIT
========================================================= */

$editEducationId = (int)(
    $_GET['education_edit'] ?? 0
);

$editEducation = null;

if ($editEducationId > 0) {
    $editEducation = db_one(
        "SELECT *
         FROM home_educations
         WHERE id = ?",
        [$editEducationId]
    );
}

/* =========================================================
   HOME SKILLS SECTION SAVE + CRUD
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (
        isset($_POST['save_skills_section']) ||
        isset($_POST['save_skill_group']) ||
        isset($_POST['save_skill']) ||
        isset($_POST['delete_skill_group']) ||
        isset($_POST['delete_skill']) ||
        isset($_POST['toggle_skill_group']) ||
        isset($_POST['duplicate_skill_group']) ||
        isset($_POST['toggle_skill']) ||
        isset($_POST['duplicate_skill']) ||
        isset($_POST['reorder_skill_groups']) ||
        isset($_POST['reorder_skills'])
    )
) {
    verify_csrf();

    /* =====================================================
   SAVE SKILLS SECTION
===================================================== */

    if (isset($_POST['save_skills_section'])) {
        $sectionLabel = trim(
            $_POST['skills_section_label'] ?? ''
        );

        $smallTitle = trim(
            $_POST['skills_small_title'] ?? ''
        );

        $heading = trim(
            $_POST['skills_heading'] ?? ''
        );

        $headingHighlight = trim(
            $_POST['skills_heading_highlight'] ?? ''
        );

        $description = trim(
            $_POST['skills_description'] ?? ''
        );

        $status = isset(
            $_POST['skills_section_status']
        ) ? 1 : 0;

        if ($heading === '') {
            throw new Exception(
                'Skills section heading is required.'
            );
        }

        if ($description === '') {
            throw new Exception(
                'Skills section description is required.'
            );
        }

        /* GET EXISTING SECTION */

        $existing = db_one(
            "SELECT *
             FROM home_skills_section
             ORDER BY id ASC
             LIMIT 1"
        );

        /* KEEP OLD IMAGE */

        $image = $existing['image'] ?? null;

        $uploadedSkills = null;

        /* NEW IMAGE UPLOAD */

        if (!empty($_FILES['skills_image']['name'])) {
            $uploadedSkills = upload_slider_image(
                'skills_image'
            );

            $image = $uploadedSkills['path'];
        }

        /* UPDATE */

        if ($existing) {
            try {
                db_exec(
                    "UPDATE home_skills_section
                     SET section_label = ?,
                         small_title = ?,
                         heading = ?,
                         heading_highlight = ?,
                         description = ?,
                         image = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $sectionLabel,
                        $smallTitle,
                        $heading,
                        $headingHighlight,
                        $description,
                        $image,
                        $status,
                        (int)$existing['id']
                    ]
                );
            } catch (Throwable $skillsError) {
                /* DELETE NEW IMAGE IF DATABASE UPDATE FAILS */

                if (
                    $uploadedSkills &&
                    !empty($uploadedSkills['new_file'])
                ) {
                    @unlink(
                        $uploadedSkills['new_file']
                    );
                }

                throw $skillsError;
            }
        } else {
            /* CREATE */

            db_exec(
                "INSERT INTO home_skills_section
                (
                    section_label,
                    small_title,
                    heading,
                    heading_highlight,
                    description,
                    image,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $sectionLabel,
                    $smallTitle,
                    $heading,
                    $headingHighlight,
                    $description,
                    $image,
                    $status
                ]
            );
        }

        /* DELETE OLD IMAGE AFTER SUCCESSFUL UPDATE */

        if (
            $existing &&
            $uploadedSkills &&
            !empty($existing['image'])
        ) {
            delete_slider_image(
                $existing['image']
            );
        }
        redirect_home(
            'msg=skills_section_saved'
        );
    }

    /* =====================================================
       SAVE / UPDATE SKILL GROUP
    ===================================================== */

    if (isset($_POST['save_skill_group'])) {
        $groupId = (int)(
            $_POST['skill_group_id'] ?? 0
        );

        $groupName = trim(
            $_POST['skill_group_name'] ?? ''
        );

        $groupNumber = max(
            1,
            (int)(
                $_POST['skill_group_number'] ?? 1
            )
        );

        $groupDescription = trim(
            $_POST['skill_group_description'] ?? ''
        );

        $layoutType = $_POST['skill_group_layout'] ?? 'pie';

        $sortOrder = max(
            0,
            (int)(
                $_POST['skill_group_sort_order'] ?? 0
            )
        );

        $status = isset(
            $_POST['skill_group_status']
        ) ? 1 : 0;

        if ($groupName === '') {
            throw new Exception(
                'Skill group name is required.'
            );
        }

        if ($groupDescription === '') {
            throw new Exception(
                'Skill group description is required.'
            );
        }

        if (!in_array(
            $layoutType,
            ['pie', 'bar'],
            true
        )) {
            $layoutType = 'pie';
        }

        /* UPDATE */

        if ($groupId > 0) {
            $groupExists = db_one(
                "SELECT id
                 FROM home_skill_groups
                 WHERE id = ?",
                [$groupId]
            );

            if (!$groupExists) {
                throw new Exception(
                    'Skill group not found.'
                );
            }

            db_exec(
                "UPDATE home_skill_groups
                 SET group_name = ?,
                     group_number = ?,
                     description = ?,
                     layout_type = ?,
                     sort_order = ?,
                     status = ?
                 WHERE id = ?",
                [
                    $groupName,
                    $groupNumber,
                    $groupDescription,
                    $layoutType,
                    $sortOrder,
                    $status,
                    $groupId
                ]
            );

            redirect_home(
                'msg=skill_group_updated'
            );
        }

        /* CREATE */

        db_exec(
            "INSERT INTO home_skill_groups
            (
                group_name,
                group_number,
                description,
                layout_type,
                sort_order,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?)",
            [
                $groupName,
                $groupNumber,
                $groupDescription,
                $layoutType,
                $sortOrder,
                $status
            ]
        );

        redirect_home(
            'msg=skill_group_created'
        );
    }

    /* =====================================================
   DELETE SKILL GROUP + ALL ITS SKILLS
===================================================== */

    if (isset($_POST['delete_skill_group'])) {
        $groupId = (int)(
            $_POST['skill_group_id'] ?? 0
        );

        if ($groupId <= 0) {
            throw new Exception(
                'Invalid skill group.'
            );
        }

        /* DELETE ALL SKILLS OF THIS GROUP FIRST */

        db_exec(
            "DELETE FROM home_skills
             WHERE group_id = ?",
            [$groupId]
        );

        /* THEN DELETE THE GROUP */

        db_exec(
            "DELETE FROM home_skill_groups
             WHERE id = ?",
            [$groupId]
        );

        redirect_home(
            'msg=skill_group_deleted'
        );
    }

    /* =====================================================
       TOGGLE SKILL GROUP
    ===================================================== */

    if (isset($_POST['toggle_skill_group'])) {
        $groupId = (int)(
            $_POST['skill_group_id'] ?? 0
        );

        if ($groupId <= 0) {
            throw new Exception(
                'Invalid skill group.'
            );
        }

        db_exec(
            "UPDATE home_skill_groups
             SET status = IF(status = 1, 0, 1)
             WHERE id = ?",
            [$groupId]
        );

        redirect_home(
            'msg=skill_group_status'
        );
    }

    /* =====================================================
   DUPLICATE SKILL GROUP + ALL SKILLS
===================================================== */

    if (isset($_POST['duplicate_skill_group'])) {
        $groupId = (int)(
            $_POST['skill_group_id'] ?? 0
        );

        if ($groupId <= 0) {
            throw new Exception(
                'Invalid skill group.'
            );
        }

        /* GET ORIGINAL GROUP */

        $group = db_one(
            "SELECT *
             FROM home_skill_groups
             WHERE id = ?",
            [$groupId]
        );

        if (!$group) {
            throw new Exception(
                'Skill group not found.'
            );
        }

        /* CREATE DUPLICATE GROUP */

        $nextGroupNumber = (int)(
            db_one(
                "SELECT COALESCE(MAX(group_number), 0) + 1 AS next_number
                 FROM home_skill_groups"
            )['next_number'] ?? 1
        );

        $nextGroupSortOrder = (int)(
            db_one(
                "SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order
                 FROM home_skill_groups"
            )['next_order'] ?? 1
        );

        db_exec(
            "INSERT INTO home_skill_groups
            (
                group_name,
                group_number,
                description,
                layout_type,
                sort_order,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?)",
            [
                $group['group_name'] . ' Copy',
                $nextGroupNumber,
                $group['description'],
                $group['layout_type'],
                $nextGroupSortOrder,
                $group['status']
            ]
        );

        /* GET NEW GROUP ID */

        $newGroupId = db_last_insert_id();

        if ($newGroupId <= 0) {
            throw new Exception(
                'Duplicate skill group could not be created.'
            );
        }

        /* GET ALL SKILLS FROM ORIGINAL GROUP */

        $skillsToCopy = db_all(
            "SELECT *
             FROM home_skills
             WHERE group_id = ?
             ORDER BY sort_order ASC, id ASC",
            [$groupId]
        );

        /* COPY ALL SKILLS */

        foreach ($skillsToCopy as $skill) {
            db_exec(
                "INSERT INTO home_skills
                (
                    group_id,
                    skill_name,
                    percentage,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?)",
                [
                    $newGroupId,
                    $skill['skill_name'],
                    $skill['percentage'],
                    $skill['sort_order'],
                    $skill['status']
                ]
            );
        }

        redirect_home(
            'msg=skill_group_duplicated'
        );
    }

    /* =====================================================
       SAVE / UPDATE SKILL
    ===================================================== */

    if (isset($_POST['save_skill'])) {
        $skillId = (int)(
            $_POST['skill_id'] ?? 0
        );

        $groupId = (int)(
            $_POST['skill_group_id'] ?? 0
        );

        $skillName = trim(
            $_POST['skill_name'] ?? ''
        );

        $percentage = (int)(
            $_POST['skill_percentage'] ?? 0
        );

        $sortOrder = max(
            0,
            (int)(
                $_POST['skill_sort_order'] ?? 0
            )
        );

        $status = isset(
            $_POST['skill_status']
        ) ? 1 : 0;

        if ($groupId <= 0) {
            throw new Exception(
                'Please select a skill group.'
            );
        }

        $groupExistsForSkill = db_one(
            "SELECT id
             FROM home_skill_groups
             WHERE id = ?",
            [$groupId]
        );

        if (!$groupExistsForSkill) {
            throw new Exception(
                'Selected skill group was not found.'
            );
        }

        if ($skillName === '') {
            throw new Exception(
                'Skill name is required.'
            );
        }

        if ($percentage < 0 || $percentage > 100) {
            throw new Exception(
                'Skill percentage must be between 0 and 100.'
            );
        }

        /* UPDATE */

        if ($skillId > 0) {
            $skillExists = db_one(
                "SELECT id
                 FROM home_skills
                 WHERE id = ?",
                [$skillId]
            );

            if (!$skillExists) {
                throw new Exception(
                    'Skill not found.'
                );
            }

            db_exec(
                "UPDATE home_skills
                 SET group_id = ?,
                     skill_name = ?,
                     percentage = ?,
                     sort_order = ?,
                     status = ?
                 WHERE id = ?",
                [
                    $groupId,
                    $skillName,
                    $percentage,
                    $sortOrder,
                    $status,
                    $skillId
                ]
            );

            redirect_home(
                'msg=skill_updated'
            );
        }

        /* CREATE */

        db_exec(
            "INSERT INTO home_skills
            (
                group_id,
                skill_name,
                percentage,
                sort_order,
                status
            )
            VALUES (?, ?, ?, ?, ?)",
            [
                $groupId,
                $skillName,
                $percentage,
                $sortOrder,
                $status
            ]
        );

        redirect_home(
            'msg=skill_created'
        );
    }

    /* =====================================================
       DELETE SKILL
    ===================================================== */

    if (isset($_POST['delete_skill'])) {
        $skillId = (int)(
            $_POST['skill_id'] ?? 0
        );

        if ($skillId <= 0) {
            throw new Exception(
                'Invalid skill.'
            );
        }

        db_exec(
            "DELETE FROM home_skills
             WHERE id = ?",
            [$skillId]
        );

        redirect_home(
            'msg=skill_deleted'
        );
    }

    /* =====================================================
       TOGGLE SKILL STATUS
    ===================================================== */

    if (isset($_POST['toggle_skill'])) {
        $skillId = (int)(
            $_POST['skill_id'] ?? 0
        );

        if ($skillId <= 0) {
            throw new Exception(
                'Invalid skill.'
            );
        }

        db_exec(
            "UPDATE home_skills
             SET status = IF(status = 1, 0, 1)
             WHERE id = ?",
            [$skillId]
        );

        redirect_home(
            'msg=skill_status'
        );
    }

    /* =====================================================
       DUPLICATE SKILL
    ===================================================== */

    if (isset($_POST['duplicate_skill'])) {
        $skillId = (int)(
            $_POST['skill_id'] ?? 0
        );

        if ($skillId <= 0) {
            throw new Exception(
                'Invalid skill.'
            );
        }

        $skill = db_one(
            "SELECT *
             FROM home_skills
             WHERE id = ?",
            [$skillId]
        );

        if (!$skill) {
            throw new Exception(
                'Skill not found.'
            );
        }

        db_exec(
            "INSERT INTO home_skills
            (
                group_id,
                skill_name,
                percentage,
                sort_order,
                status
            )
            VALUES (?, ?, ?, ?, ?)",
            [
                $skill['group_id'],
                $skill['skill_name'] . ' Copy',
                $skill['percentage'],
                ((int)$skill['sort_order']) + 1,
                $skill['status']
            ]
        );

        redirect_home(
            'msg=skill_duplicated'
        );
    }

    /* =====================================================
       REORDER GROUPS
    ===================================================== */

    if (isset($_POST['reorder_skill_groups'])) {
        $order = $_POST['order'] ?? [];

        if (!is_array($order)) {
            throw new Exception(
                'Invalid skill group order.'
            );
        }

        foreach ($order as $position => $id) {
            $groupId = (int)$id;

            if ($groupId <= 0) {
                continue;
            }

            db_exec(
                "UPDATE home_skill_groups
                 SET sort_order = ?
                 WHERE id = ?",
                [
                    ((int)$position) + 1,
                    $groupId
                ]
            );
        }

        header(
            'Content-Type: application/json; charset=utf-8'
        );

        echo json_encode([
            'success' => true,
            'message' => 'Skill group order saved.'
        ]);

        exit();
    }

    /* =====================================================
       REORDER SKILLS
    ===================================================== */

    if (isset($_POST['reorder_skills'])) {
        $order = $_POST['order'] ?? [];

        if (!is_array($order)) {
            throw new Exception(
                'Invalid skill order.'
            );
        }

        foreach ($order as $position => $id) {
            $skillId = (int)$id;

            if ($skillId <= 0) {
                continue;
            }

            db_exec(
                "UPDATE home_skills
                 SET sort_order = ?
                 WHERE id = ?",
                [
                    ((int)$position) + 1,
                    $skillId
                ]
            );
        }

        header(
            'Content-Type: application/json; charset=utf-8'
        );

        echo json_encode([
            'success' => true,
            'message' => 'Skill order saved.'
        ]);

        exit();
    }
}

/* =========================================================
   HOME SKILLS SECTION DATA
========================================================= */

$homeSkillsSection = db_one(
    "SELECT *
     FROM home_skills_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME SKILL GROUPS
========================================================= */

$homeSkillGroups = db_all(
    "SELECT *
     FROM home_skill_groups
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME SKILLS
========================================================= */

$homeSkills = db_all(
    "SELECT
        s.*,
        g.group_name,
        g.layout_type
     FROM home_skills s
     INNER JOIN home_skill_groups g
        ON g.id = s.group_id
     ORDER BY
        g.sort_order ASC,
        s.sort_order ASC,
        s.id ASC"
);

/* =========================================================
   EDIT SKILL GROUP
========================================================= */

$editSkillGroupId = (int)(
    $_GET['skill_group_edit'] ?? 0
);

$editSkillGroup = null;

if ($editSkillGroupId > 0) {
    $editSkillGroup = db_one(
        "SELECT *
         FROM home_skill_groups
         WHERE id = ?",
        [$editSkillGroupId]
    );
}

/* =========================================================
   EDIT SKILL
========================================================= */

$editSkillId = (int)(
    $_GET['skill_edit'] ?? 0
);

$editSkill = null;

if ($editSkillId > 0) {
    $editSkill = db_one(
        "SELECT *
         FROM home_skills
         WHERE id = ?",
        [$editSkillId]
    );
}

/* =========================================================
   HOME FEATURED SECTION DATA
========================================================= */

$homeFeaturedSection = db_one(
    "SELECT *
     FROM home_featured_section
     ORDER BY id ASC
     LIMIT 1"
);

/* =========================================================
   HOME FEATURED PROJECTS DATA
========================================================= */

$homeFeaturedProjects = db_all(
    "SELECT *
     FROM home_featured_projects
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME FEATURED PROJECT EDIT
========================================================= */

$editFeaturedProjectId = (int)(
    $_GET['featured_project_edit'] ?? 0
);

$editFeaturedProject = null;

if ($editFeaturedProjectId > 0) {
    $editFeaturedProject = db_one(
        "SELECT *
         FROM home_featured_projects
         WHERE id = ?",
        [$editFeaturedProjectId]
    );
}
try {
    /* =========================================================
       HOME TESTIMONIALS SECTION SAVE
    ========================================================= */

    if (
        false &&
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_testimonials_section'])
    ) {
        verify_csrf();

        $sectionLabel = trim(
            $_POST['testimonials_section_label'] ?? ''
        );

        $smallTitle = trim(
            $_POST['testimonials_small_title'] ?? ''
        );

        $heading = trim(
            $_POST['testimonials_heading'] ?? ''
        );

        $headingHighlight = trim(
            $_POST['testimonials_heading_highlight'] ?? ''
        );

        $description = trim(
            $_POST['testimonials_description'] ?? ''
        );

        $status = isset($_POST['testimonials_section_status'])
            ? 1 : 0;

        if ($sectionLabel === '' || $heading === '') {
            throw new Exception(
                'Section label and heading are required.'
            );
        }

        $existing = db_one(
            "SELECT id
             FROM home_testimonials_section
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($existing) {
            db_exec(
                "UPDATE home_testimonials_section
                 SET section_label = ?,
                     small_title = ?,
                     heading = ?,
                     heading_highlight = ?,
                     description = ?,
                     status = ?
                 WHERE id = ?",
                [
                    $sectionLabel,
                    $smallTitle,
                    $heading,
                    $headingHighlight,
                    $description,
                    $status,
                    (int)$existing['id']
                ]
            );
        } else {
            db_exec(
                "INSERT INTO home_testimonials_section
                 (
                     section_label,
                     small_title,
                     heading,
                     heading_highlight,
                     description,
                     status
                 )
                 VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $sectionLabel,
                    $smallTitle,
                    $heading,
                    $headingHighlight,
                    $description,
                    $status
                ]
            );
        }

        redirect_home('msg=testimonials_section_saved');
    }

    /* =========================================================
       HOME TESTIMONIALS CRUD
    ========================================================= */

    if (
        false &&
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_testimonial']) ||
            isset($_POST['delete_testimonial']) ||
            isset($_POST['toggle_testimonial']) ||
            isset($_POST['duplicate_testimonial']) ||
            isset($_POST['reorder_testimonials'])
        )
    ) {
        verify_csrf();

        /* =====================================================
           DELETE TESTIMONIAL
        ===================================================== */

        if (isset($_POST['delete_testimonial'])) {
            $testimonialId = (int)(
                $_POST['testimonial_id'] ?? 0
            );

            if ($testimonialId <= 0) {
                throw new Exception(
                    "Invalid testimonial."
                );
            }

            db_exec(
                "DELETE FROM home_testimonials
                 WHERE id = ?",
                [$testimonialId]
            );

            redirect_home(
                'msg=testimonial_deleted'
            );
        }

        /* =====================================================
           TOGGLE STATUS
        ===================================================== */

        if (isset($_POST['toggle_testimonial'])) {
            $testimonialId = (int)(
                $_POST['testimonial_id'] ?? 0
            );

            if ($testimonialId <= 0) {
                throw new Exception(
                    "Invalid testimonial."
                );
            }

            db_exec(
                "UPDATE home_testimonials
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$testimonialId]
            );

            redirect_home(
                'msg=testimonial_status'
            );
        }

        /* =====================================================
           DUPLICATE TESTIMONIAL
        ===================================================== */

        if (isset($_POST['duplicate_testimonial'])) {
            $testimonialId = (int)(
                $_POST['testimonial_id'] ?? 0
            );

            if ($testimonialId <= 0) {
                throw new Exception(
                    "Invalid testimonial."
                );
            }

            $testimonial = db_one(
                "SELECT *
                 FROM home_testimonials
                 WHERE id = ?",
                [$testimonialId]
            );

            if (!$testimonial) {
                throw new Exception(
                    "Testimonial not found."
                );
            }

            db_exec(
                "INSERT INTO home_testimonials
                (
                    client_name,
                    client_type,
                    avatar,
                    rating,
                    review,
                    link_text,
                    link_url,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $testimonial['client_name'] . ' Copy',
                    $testimonial['client_type'],
                    $testimonial['avatar'],
                    (int)$testimonial['rating'],
                    $testimonial['review'],
                    $testimonial['link_text'],
                    $testimonial['link_url'],
                    (int)$testimonial['sort_order'] + 1,
                    (int)$testimonial['status']
                ]
            );

            redirect_home(
                'msg=testimonial_duplicated'
            );
        }

        /* =====================================================
           CREATE / UPDATE TESTIMONIAL
        ===================================================== */

        if (isset($_POST['save_testimonial'])) {
            $testimonialId = (int)(
                $_POST['testimonial_id'] ?? 0
            );

            $clientName = trim(
                $_POST['client_name'] ?? ''
            );

            $clientType = trim(
                $_POST['client_type'] ?? ''
            );

            $avatar = trim(
                $_POST['avatar'] ?? ''
            );

            $rating = (int)(
                $_POST['rating'] ?? 5
            );

            $review = trim(
                $_POST['review'] ?? ''
            );

            $linkText = trim(
                $_POST['link_text'] ?? ''
            );

            $linkUrl = trim(
                $_POST['link_url'] ?? ''
            );

            $sortOrder = max(
                0,
                (int)($_POST['sort_order'] ?? 0)
            );

            $status = isset(
                $_POST['testimonial_status']
            ) ? 1 : 0;

            if ($clientName === '') {
                throw new Exception(
                    "Client name is required."
                );
            }

            if ($review === '') {
                throw new Exception(
                    "Review is required."
                );
            }

            if ($rating < 1 || $rating > 5) {
                throw new Exception(
                    "Rating must be between 1 and 5."
                );
            }

            /* UPDATE */

            if ($testimonialId > 0) {
                $existing = db_one(
                    "SELECT id
                     FROM home_testimonials
                     WHERE id = ?",
                    [$testimonialId]
                );

                if (!$existing) {
                    throw new Exception(
                        "Testimonial not found."
                    );
                }

                db_exec(
                    "UPDATE home_testimonials
                     SET client_name = ?,
                         client_type = ?,
                         avatar = ?,
                         rating = ?,
                         review = ?,
                         link_text = ?,
                         link_url = ?,
                         sort_order = ?,
                         status = ?
                     WHERE id = ?",
                    [
                        $clientName,
                        $clientType,
                        $avatar,
                        $rating,
                        $review,
                        $linkText,
                        $linkUrl,
                        $sortOrder,
                        $status,
                        $testimonialId
                    ]
                );

                redirect_home(
                    'msg=testimonial_updated'
                );
            }

            /* CREATE */

            db_exec(
                "INSERT INTO home_testimonials
                (
                    client_name,
                    client_type,
                    avatar,
                    rating,
                    review,
                    link_text,
                    link_url,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $clientName,
                    $clientType,
                    $avatar,
                    $rating,
                    $review,
                    $linkText,
                    $linkUrl,
                    $sortOrder,
                    $status
                ]
            );

            redirect_home(
                'msg=testimonial_created'
            );
        }

        /* =====================================================
           DRAG & DROP REORDER
        ===================================================== */

        if (isset($_POST['reorder_testimonials'])) {
            $order = $_POST['order'] ?? [];

            if (!is_array($order)) {
                throw new Exception(
                    "Invalid testimonial order."
                );
            }

            foreach ($order as $position => $id) {
                $testimonialId = (int)$id;

                if ($testimonialId <= 0) {
                    continue;
                }

                db_exec(
                    "UPDATE home_testimonials
                     SET sort_order = ?
                     WHERE id = ?",
                    [
                        ((int)$position) + 1,
                        $testimonialId
                    ]
                );
            }

            header(
                'Content-Type: application/json; charset=utf-8'
            );

            echo json_encode([
                'success' => true,
                'message' => 'Testimonial order saved.'
            ]);

            exit();
        }
    }

    /* =========================================================
       HOME CLIENT LOGOS CRUD
    ========================================================= */

    if (
        false &&
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        (
            isset($_POST['save_client_logo']) ||
            isset($_POST['delete_client_logo']) ||
            isset($_POST['toggle_client_logo']) ||
            isset($_POST['duplicate_client_logo'])
        )
    ) {
        verify_csrf();

        $logoId = (int)($_POST['client_logo_id'] ?? 0);

        /* DELETE */

        if (isset($_POST['delete_client_logo'])) {
            if ($logoId <= 0) {
                throw new Exception('Invalid logo ID.');
            }

            db_exec(
                "DELETE FROM home_client_logos WHERE id = ?",
                [$logoId]
            );

            redirect_home('msg=client_logo_deleted');
        }

        /* ACTIVE / INACTIVE */

        if (isset($_POST['toggle_client_logo'])) {
            if ($logoId <= 0) {
                throw new Exception('Invalid logo ID.');
            }

            db_exec(
                "UPDATE home_client_logos
                 SET status = IF(status = 1, 0, 1)
                 WHERE id = ?",
                [$logoId]
            );

            redirect_home('msg=client_logo_status');
        }

        /* =========================
       DUPLICATE CLIENT LOGO
    ========================= */

        if (isset($_POST['duplicate_client_logo'])) {
            if ($logoId <= 0) {
                throw new Exception('Invalid client logo ID.');
            }

            $originalLogo = db_one(
                "SELECT *
                 FROM home_client_logos
                 WHERE id = ?",
                [$logoId]
            );

            if (!$originalLogo) {
                throw new Exception('Client logo not found.');
            }

            db_exec(
                "INSERT INTO home_client_logos
                 (name, image, link_url, sort_order, status)
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $originalLogo['name'] . ' Copy',
                    $originalLogo['image'],
                    $originalLogo['link_url'],
                    (int)$originalLogo['sort_order'] + 1,
                    (int)$originalLogo['status']
                ]
            );

            redirect_home('msg=client_logo_duplicated');
        }

        /* CREATE / UPDATE */

        if (isset($_POST['save_client_logo'])) {
            $logoName = trim($_POST['client_logo_name'] ?? '');
            $logoImage = trim($_POST['client_logo_image'] ?? '');
            $logoLink = trim($_POST['client_logo_link'] ?? '#');
            $logoOrder = max(0, (int)($_POST['client_logo_order'] ?? 0));
            $logoStatus = isset($_POST['client_logo_status']) ? 1 : 0;

            if ($logoName === '') {
                throw new Exception('Client name is required.');
            }

            if ($logoLink === '') {
                $logoLink = '#';
            }

            if (
                $logoLink !== '#' &&
                !preg_match('~^https?://[^[:space:]]+$~i', $logoLink) &&
                !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_./?=&%#-]*$~', $logoLink)
            ) {
                throw new Exception('Invalid client URL.');
            }

            /* IMAGE UPLOAD */

            $newUploadedFile = null;

            if (!empty($_FILES['client_logo_file']['name'])) {
                $file = $_FILES['client_logo_file'];

                if (
                    $file['error'] !== UPLOAD_ERR_OK ||
                    $file['size'] > 5 * 1024 * 1024 ||
                    !is_uploaded_file($file['tmp_name'])
                ) {
                    throw new Exception('Invalid image upload. Maximum 5MB.');
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowed[$mime])) {
                    throw new Exception('Only JPG, PNG and WEBP allowed.');
                }

                $uploadDir = __DIR__ . '/../images/clients/';

                if (
                    !is_dir($uploadDir) &&
                    !mkdir($uploadDir, 0755, true)
                ) {
                    throw new Exception('Upload folder creation failed.');
                }

                $fileName = 'client-logo-' .
                    bin2hex(random_bytes(12)) .
                    '.' . $allowed[$mime];

                $destination = $uploadDir . $fileName;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    throw new Exception('Image upload failed.');
                }

                $newUploadedFile = $destination;
                $logoImage = 'images/clients/' . $fileName;
            }

            if (
                $logoImage === '' ||
                !preg_match(
                    '~^images/clients/[a-zA-Z0-9_.-]+$~',
                    $logoImage
                )
            ) {
                if ($newUploadedFile) {
                    @unlink($newUploadedFile);
                }

                throw new Exception(
                    'Provide a valid image inside images/clients/.'
                );
            }

            try {
                if ($logoId > 0) {
                    $existingLogo = db_one(
                        "SELECT id FROM home_client_logos WHERE id = ?",
                        [$logoId]
                    );

                    if (!$existingLogo) {
                        throw new Exception('Logo not found.');
                    }

                    db_exec(
                        "UPDATE home_client_logos
                         SET name = ?,
                             image = ?,
                             link_url = ?,
                             sort_order = ?,
                             status = ?
                         WHERE id = ?",
                        [
                            $logoName,
                            $logoImage,
                            $logoLink,
                            $logoOrder,
                            $logoStatus,
                            $logoId
                        ]
                    );
                } else {
                    db_exec(
                        "INSERT INTO home_client_logos
                         (name, image, link_url, sort_order, status)
                         VALUES (?, ?, ?, ?, ?)",
                        [
                            $logoName,
                            $logoImage,
                            $logoLink,
                            $logoOrder,
                            $logoStatus
                        ]
                    );
                }
            } catch (Throwable $logoError) {
                if ($newUploadedFile) {
                    @unlink($newUploadedFile);
                }

                throw $logoError;
            }

            redirect_home(
                $logoId > 0
                ? 'msg=client_logo_updated'
                : 'msg=client_logo_created'
            );
        }
    }

    /* =========================================================
       HOME CTA SECTION SAVE
    ========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_home_cta'])
    ) {
        verify_csrf();

        $heading = trim(
            $_POST['cta_heading'] ?? ''
        );

        $buttonText = trim(
            $_POST['cta_button_text'] ?? ''
        );

        $buttonLink = trim(
            $_POST['cta_button_link'] ?? ''
        );

        $status = isset(
            $_POST['cta_status']
        ) ? 1 : 0;

        if ($heading === '') {
            throw new Exception(
                "CTA heading is required."
            );
        }

        if ($buttonText === '') {
            throw new Exception(
                "CTA button text is required."
            );
        }

        if ($buttonLink === '') {
            $buttonLink = 'contacts.php';
        }

        /* FIND EXISTING CTA */

        $existingCta = db_one(
            "SELECT id
             FROM home_cta_section
             ORDER BY id ASC
             LIMIT 1"
        );

        /* UPDATE */

        if ($existingCta) {
            db_exec(
                "UPDATE home_cta_section
                 SET heading = ?,
                     button_text = ?,
                     button_link = ?,
                     status = ?
                 WHERE id = ?",
                [
                    $heading,
                    $buttonText,
                    $buttonLink,
                    $status,
                    (int)$existingCta['id']
                ]
            );
        }

        /* CREATE */

        else {
            db_exec(
                "INSERT INTO home_cta_section
                (
                    heading,
                    button_text,
                    button_link,
                    status
                )
                VALUES (?, ?, ?, ?)",
                [
                    $heading,
                    $buttonText,
                    $buttonLink,
                    $status
                ]
            );
        }

        redirect_home(
            'msg=home_cta_saved'
        );
    }

    /* END OF NEW CRUD ACTIONS */
} catch (Throwable $e) {
    $error = $e->getMessage();
}

/* =========================================================
   HOME TESTIMONIALS SECTION DATA
========================================================= */

$homeTestimonialsSection = db_one(
    "SELECT *
     FROM home_testimonials_section
     ORDER BY id ASC
     LIMIT 1"
);
/* =========================================================
   HOME TESTIMONIALS DATA
========================================================= */

$homeTestimonials = db_all(
    "SELECT *
     FROM home_testimonials
     ORDER BY sort_order ASC, id ASC"
);

/* =========================================================
   HOME TESTIMONIAL EDIT
========================================================= */

$editTestimonialId = (int)(
    $_GET['testimonial_edit'] ?? 0
);

$editTestimonial = null;

if ($editTestimonialId > 0) {
    $editTestimonial = db_one(
        "SELECT *
         FROM home_testimonials
         WHERE id = ?",
        [$editTestimonialId]
    );
}

/* =========================================================
   HOME CLIENT LOGOS DATA
========================================================= */

$homeClientLogos = db_all(
    "SELECT *
     FROM home_client_logos
     ORDER BY sort_order ASC, id ASC"
);

/* EDIT CLIENT LOGO */

$editClientLogoId = (int)(
    $_GET['client_logo_edit'] ?? 0
);

$editClientLogo = null;

if ($editClientLogoId > 0) {
    $editClientLogo = db_one(
        "SELECT *
         FROM home_client_logos
         WHERE id = ?",
        [$editClientLogoId]
    );
}

/* =========================================================
   HOME CTA SECTION DATA
========================================================= */

$homeCtaSection = db_one(
    "SELECT *
     FROM home_cta_section
     ORDER BY id ASC
     LIMIT 1"
);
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
           CRUD ACTION BUTTONS
           Matches the compact 4-button action UI
        ========================================= */

        .crud-actions {
            white-space: nowrap;
            vertical-align: middle !important;
        }

        .crud-actions > a.btn, .crud-actions > form {
            display: inline-flex !important;
            vertical-align: middle;
            margin: 0 2px 0 0 !important;
        }

        .crud-actions > a.btn:last-child, .crud-actions > form:last-child {
            margin-right: 0 !important;
        }

        .crud-actions .crud-btn, .crud-actions > a.btn, .crud-actions > form > .crud-btn {
            width: 68px;
            height: 72px;
            min-width: 68px;
            padding: 0 !important;
            margin: 0 !important;
            border-radius: 3px !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            line-height: 1;
            box-sizing: border-box;
        }

        .crud-actions > form {
            width: 68px;
            height: 72px;
        }

        .crud-actions .crud-btn i, .crud-actions > a.btn i {
            font-size: 22px;
            line-height: 1;
        }

        .crud-actions .crud-edit {
            color: #2589f5 !important;
            border-color: #2589f5 !important;
            background: transparent !important;
        }

        .crud-actions .crud-toggle {
            color: #f5a000 !important;
            border-color: #f5a000 !important;
            background: transparent !important;
        }

        .crud-actions .crud-duplicate {
            color: #5b9df9 !important;
            border-color: #5b9df9 !important;
            background: transparent !important;
        }

        .crud-actions .crud-delete {
            color: #ff3b3b !important;
            border-color: #ff3b3b !important;
            background: transparent !important;
        }

        .crud-actions .crud-btn:hover, .crud-actions > a.btn:hover {
            color: #fff !important;
        }

        @media (max-width: 768px) {
            .crud-actions .crud-btn,
            .crud-actions > a.btn,
            .crud-actions > form,
            .crud-actions > form > .crud-btn {
                width: 54px;
                min-width: 54px;
                height: 58px;
            }
        }

        /* =========================================
           TABLE BADGES
        ========================================= */

        .table .badge.badge-light {
            color: #000 !important;
            background-color: #f8f9fa !important;
        }

        .table .badge.badge-success, .table .badge.badge-secondary {
            color: #000 !important;
        }

        /* =========================================
           HERO SLIDER SEARCH / FILTER
        ========================================= */

        .col-lg-7 .card .card-body > form.mb-4 {
            margin-top: 20px;
            margin-bottom: 25px !important;
        }

        /* Search row */
        .col-lg-7 .card .card-body > form.mb-4 .row {
            display: flex;
            align-items: center;
            margin-left: -10px;
            margin-right: -10px;
        }

        /* Columns */
        .col-lg-7 .card .card-body > form.mb-4 .row > div {
            padding-left: 10px;
            padding-right: 10px;
        }

        /* Search input */
        .col-lg-7 .card .card-body > form.mb-4 input[name="search"] {
            width: 100%;
            height: 56px;
            padding: 0 18px;
            border: 1px solid #d5d9e0;
            border-radius: 3px;
            background: #fff;
            color: #333;
            font-size: 16px;
            box-sizing: border-box;
            outline: none;
        }

        .col-lg-7 .card .card-body > form.mb-4 input[name="search"]:focus {
            border-color: #2589f5;
            box-shadow: 0 0 0 2px rgba(37, 137, 245, 0.08);
        }

        .col-lg-7 .card .card-body > form.mb-4 input[name="search"]::placeholder {
            color: #b8bcc5;
        }

        /* Status select */
        .col-lg-7 .card .card-body > form.mb-4 select[name="status_filter"] {
            width: 100%;
            height: 56px;
            padding: 0 14px;
            border: 1px solid #d5d9e0;
            border-radius: 3px;
            background-color: #fff;
            color: #555;
            font-size: 16px;
            outline: none;
            box-sizing: border-box;
        }

        .col-lg-7 .card .card-body > form.mb-4 select[name="status_filter"]:focus {
            border-color: #2589f5;
            box-shadow: 0 0 0 2px rgba(37, 137, 245, 0.08);
        }

        /* Search button */
        .col-lg-7 .card .card-body > form.mb-4 button[type="submit"] {
            width: 100%;
            height: 56px;
            padding: 0 20px;
            border: none;
            border-radius: 3px;
            background: #2589f5;
            color: #fff;
            font-size: 16px;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .col-lg-7 .card .card-body > form.mb-4 button[type="submit"]:hover {
            background: #1478e3;
        }

        /* =========================================
           MOBILE
        ========================================= */

        @media (max-width: 767px) {
            .col-lg-7 .card .card-body > form.mb-4 .row {
                display: block;
            }

            .col-lg-7 .card .card-body > form.mb-4 .row > div {
                width: 100%;
                margin-bottom: 12px;
            }

            .col-lg-7 .card .card-body > form.mb-4 input[name="search"],
            .col-lg-7 .card .card-body > form.mb-4 select[name="status_filter"],
            .col-lg-7 .card .card-body > form.mb-4 button[type="submit"] {
                width: 100%;
                height: 52px;
            }
        }

        /* =========================================
           EXPERIENCE TABLE
        ========================================= */

        #experienceTable {
            width: 100%;
            min-width: 1000px;
            table-layout: auto;
        }

        #experienceTable th, #experienceTable td {
            vertical-align: middle;
            white-space: normal;
        }

        #experienceTable th:first-child, #experienceTable td:first-child {
            width: 40px;
            min-width: 40px;
            text-align: center;
        }

        #experienceTable th:nth-child(2), #experienceTable td:nth-child(2) {
            width: 110px;
            min-width: 110px;
        }

        #experienceTable th:nth-child(3), #experienceTable td:nth-child(3) {
            width: 220px;
            min-width: 220px;
        }

        #experienceTable th:nth-child(4), #experienceTable td:nth-child(4) {
            width: 280px;
            min-width: 280px;
        }

        #experienceTable th:nth-child(5), #experienceTable td:nth-child(5) {
            width: 150px;
            min-width: 150px;
        }

        #experienceTable th:nth-child(6), #experienceTable td:nth-child(6) {
            width: 90px;
            min-width: 90px;
            text-align: center;
        }

        #experienceTable th:nth-child(7), #experienceTable td:nth-child(7) {
            width: 180px;
            min-width: 180px;
            white-space: nowrap;
        }
        /* =========================================
           ALL STATUS TOGGLE SWITCHES
        ========================================= */

        #sliderStatus,
        #aboutStatus,
        #featureStatus,
        #factStatus,
        #factsStatus,
        #experienceStatus,
        #experienceSectionStatus,
        #videoStatus,
        #processSectionStatus,
        #processStepStatus,
        #educationSectionStatus,
        #educationStatus,
        #skillsSectionStatus,
        #skillGroupStatus,
        #skillStatus,
        #featureStatus,
        #featured_status,
        #factStatus,
        #featuredSectionStatus,
        #testimonialStatus,
        #ctaStatus,
        #testimonialsSectionStatus,
        #clientLogoStatus {
            position: relative !important;
            appearance: none !important;
            -webkit-appearance: none !important;

            width: 42px !important;
            height: 22px !important;

            margin: 0 10px 0 0 !important;
            padding: 0 !important;

            background: #cbd5e1 !important;
            border: 0 !important;
            border-radius: 999px !important;

            cursor: pointer;
            vertical-align: middle;

            box-shadow: none !important;
            outline: none !important;

            transition: background .2s ease;
        }

        /* Toggle knob */
        #sliderStatus::before,
        #aboutStatus::before,
        #featureStatus::before,
        #factStatus::before,
        #factsStatus::before,
        #experienceStatus::before,
        #experienceSectionStatus::before,
        #videoStatus::before,
        #processSectionStatus::before,
        #processStepStatus::before,
        #educationSectionStatus::before,
        #educationStatus::before,
        #skillsSectionStatus::before,
        #skillGroupStatus::before,
        #skillStatus::before,
        #featureStatus::before,
        #featured_status::before,
        #factStatus::before,
        #featuredSectionStatus::before,
        #testimonialStatus::before,
        #ctaStatus::before,
        #testimonialsSectionStatus:before,
        #clientLogoStatus:before {
            content: "";

            position: absolute;

            width: 18px;
            height: 18px;

            top: 2px;
            left: 2px;

            background: #fff;
            border-radius: 50%;

            box-shadow: 0 1px 3px rgba(0,0,0,.25);

            transition: transform .2s ease;
        }

        /* ON */
        #sliderStatus:checked,
        #aboutStatus:checked,
        #featureStatus:checked,
        #factStatus:checked,
        #factsStatus:checked,
        #experienceStatus:checked,
        #experienceSectionStatus:checked,
        #videoStatus:checked,
        #processSectionStatus:checked,
        #processStepStatus:checked,
        #educationSectionStatus:checked,
        #educationStatus:checked,
        #skillsSectionStatus:checked,
        #skillGroupStatus:checked,
        #skillStatus:checked,
        #featureStatus:checked,
        #featured_status:checked,
        #factStatus:checked,
        #featuredSectionStatus:checked,
        #testimonialStatus:checked,
        #ctaStatus:checked,
        #testimonialsSectionStatus:checked,
        #clientLogoStatus:checked {
            background: #22c55e !important;
        }

        /* Move knob when ON */
        #sliderStatus:checked::before,
        #aboutStatus:checked::before,
        #featureStatus:checked::before,
        #factStatus:checked::before,
        #factsStatus:checked::before,
        #experienceStatus:checked::before,
        #experienceSectionStatus:checked::before,
        #videoStatus:checked::before,
        #processSectionStatus:checked::before,
        #processStepStatus:checked::before,
        #educationSectionStatus:checked::before,
        #educationStatus:checked::before,
        #skillsSectionStatus:checked::before,
        #skillGroupStatus:checked::before,
        #skillStatus:checked::before,
        #featureStatus:checked::before,
        #featured_status:checked::before,
        #factStatus:checked::before,
        #featuredSectionStatus:checked::before,
        #testimonialStatus:checked::before,
        #ctaStatus:checked::before,
        #testimonialsSectionStatus:checked::before,
        #clientLogoStatus:checked::before {
            transform: translateX(20px);
        }

        /* Status row */
        .form-check:has( #sliderStatus, #aboutStatus, #featureStatus, #factStatus, #factsStatus, #experienceStatus, #experienceSectionStatus, #videoStatus, #processSectionStatus, #processStepStatus, #educationSectionStatus, #educationStatus, #skillsSectionStatus, #skillGroupStatus, #skillStatus, #featureStatus, #featured_status, #factStatus, #featuredSectionStatus, #testimonialStatus, #ctaStatus, #testimonialsSectionStatus, #clientLogoStatus ) {
            padding-left: 0 !important;
            margin: 0 !important;

            display: flex !important;
            align-items: center !important;

            min-height: 24px;
        }

        /* Active label */
        #sliderStatus + .form-check-label,
        #aboutStatus + .form-check-label,
        #featureStatus + .form-check-label,
        #factStatus + .form-check-label,
        #factsStatus + .form-check-label,
        #experienceStatus + .form-check-label,
        #experienceSectionStatus + .form-check-label,
        #videoStatus + .form-check-label,
        #processSectionStatus + .form-check-label,
        #processStepStatus + .form-check-label,
        #educationSectionStatus + .form-check-label,
        #educationStatus + .form-check-label,
        #skillsSectionStatus + .form-check-label,
        #skillGroupStatus + .form-check-label,
        #skillStatus + .form-check-label,
        #featureStatus + .form-check-label,
        #featured_status + .form-check-label,
        #factStatus + .form-check-label,
        #featuredSectionStatus + .form-check-label,
        #testimonialStatus + .form-check-label,
        #ctaStatus + .form-check-label,
        #testimonialsSectionStatus + .form-check-label,
        #clientLogoStatus + .form-check-label {
            margin: 0 !important;
            padding: 0 !important;

            line-height: 22px !important;

            cursor: pointer;
            vertical-align: middle;
        }

        /* =========================================
           HOME SKILLS - LAYOUT FIX
        ========================================= */

        /* Force the complete Skills Groups card to remain visible.
           Overrides fixed-height/overflow rules from the admin theme. */
        #homeSkillsSection .skill-groups-column,
        #homeSkillsSection .skill-groups-card,
        #homeSkillsSection .skill-groups-body {
            height: auto !important;
            max-height: none !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #homeSkillsSection .skill-groups-card form, #homeSkillsSection .skill-groups-card .row {
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }

        #homeSkillsSection {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: flex-start !important;
        }

        #homeSkillsSection > .col-lg-5, #homeSkillsSection > .col-lg-7 {
            position: relative !important;
            height: auto !important;
            max-height: none !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #homeSkillsSection > .col-lg-5 > .card, #homeSkillsSection > .col-lg-7 > .card {
            position: relative !important;
            height: auto !important;
            max-height: none !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #homeSkillsSection > .col-lg-5 > .card > .card-body,
        #homeSkillsSection > .col-lg-7 > .card > .card-body {
            position: relative !important;
            height: auto !important;
            max-height: none !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #homeSkillsSection .form-group {
            position: relative !important;
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }

        #homeSkillsSection .row {
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }

        #homeSkillsSection .table-responsive {
            height: auto !important;
            max-height: none !important;
            overflow-x: auto !important;
            overflow-y: visible !important;
        }
    </style>

    <style id="skill-groups-clean-layout">
        #homeSkillsSection {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: flex-start !important;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #homeSkillsSection > .skill-groups-column {
            position: relative !important;
            display: block !important;
            align-self: flex-start !important;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #skillGroupsPanel {
            position: relative !important;
            display: block !important;
            width: 100% !important;
            height: auto !important;
            min-height: 700px !important;
            max-height: none !important;
            overflow: visible !important;
            box-sizing: border-box !important;
        }

        #skillGroupsPanel .skill-groups-body {
            position: relative !important;
            display: block !important;
            width: 100% !important;
            height: auto !important;
            min-height: 698px !important;
            max-height: none !important;
            overflow: visible !important;
            box-sizing: border-box !important;
            padding: 30px 25px !important;
        }

        #skillGroupsPanel .skill-group-editor-form {
            display: block !important;
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            overflow: visible !important;
        }

        #skillGroupsPanel .skill-group-grid {
            display: grid !important;
            grid-template-columns: minmax(0, 2fr) minmax(100px, .8fr) minmax(100px, .8fr) !important;
            gap: 18px !important;
            width: 100% !important;
            height: auto !important;
            overflow: visible !important;
        }

        #skillGroupsPanel .skill-field {
            display: block !important;
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
            margin-bottom: 20px !important;
        }

        #skillGroupsPanel .skill-field label {
            display: block !important;
            width: 100% !important;
            margin-bottom: 8px !important;
            line-height: 1.4 !important;
        }

        #skillGroupsPanel .skill-field .form-control {
            display: block !important;
            width: 100% !important;
            min-width: 0 !important;
            height: 44px !important;
            box-sizing: border-box !important;
        }

        #skillGroupsPanel .skill-field textarea.form-control {
            height: auto !important;
            min-height: 110px !important;
            resize: vertical !important;
        }

        #skillGroupsPanel .skill-group-status-row {
            display: flex !important;
            align-items: center !important;
            gap: 18px !important;
            width: 100% !important;
            min-height: 35px !important;
            margin: 8px 0 22px !important;
        }

        #skillGroupsPanel .skill-status-title {
            margin: 0 !important;
            line-height: 1.4 !important;
        }

        #skillGroupsPanel .skill-status-check {
            display: flex !important;
            align-items: center !important;
            padding: 0 !important;
            margin: 0 !important;
            min-height: 24px !important;
        }

        #skillGroupsPanel .skill-status-check .form-check-input {
            position: static !important;
            margin: 0 8px 0 0 !important;
        }

        #skillGroupsPanel .skill-status-check .form-check-label {
            margin: 0 !important;
            padding: 0 !important;
        }

        #skillGroupsPanel .skill-group-submit-row {
            display: flex !important;
            align-items: center !important;
            flex-wrap: wrap !important;
            min-height: 45px !important;
            margin-bottom: 5px !important;
        }

        #skillGroupsPanel hr {
            display: block !important;
            width: 100% !important;
            margin: 25px 0 !important;
            clear: both !important;
        }

        #skillGroupsPanel .skill-groups-table-wrap {
            display: block !important;
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            overflow-x: auto !important;
            overflow-y: visible !important;
        }

        #skillGroupsPanel .skill-groups-table {
            width: 100% !important;
            height: auto !important;
            min-width: 650px !important;
            margin-bottom: 0 !important;
        }

        #skillGroupsPanel .skill-groups-table th, #skillGroupsPanel .skill-groups-table td {
            vertical-align: middle !important;
        }

        #skillGroupsPanel .crud-actions {
            display: flex !important;
            align-items: center !important;
            flex-wrap: nowrap !important;
            gap: 4px !important;
            white-space: nowrap !important;
        }

        #skillGroupsPanel .crud-actions form {
            display: inline-flex !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        #skillGroupsPanel .crud-actions .crud-btn {
            width: 68px !important;
            height: 72px !important;
            min-width: 68px !important;
            padding: 0 !important;
            margin: 0 !important;
            border-radius: 3px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 22px !important;
            line-height: 1 !important;
            box-sizing: border-box !important;
        }

        #skillGroupsPanel .crud-actions .crud-btn i {
            font-size: 22px !important;
            line-height: 1 !important;
        }

        /* Never allow an ancestor of this section to create the old clipping. */
        #homeSkillsSection,
        #homeSkillsSection > .skill-groups-column,
        #homeSkillsSection #skillGroupsPanel,
        #homeSkillsSection #skillGroupsPanel .skill-groups-body {
            max-height: none !important;
        }

        @media (max-width: 991px) {
            #skillGroupsPanel {
                min-height: 0 !important;
            }

            #skillGroupsPanel .skill-groups-body {
                min-height: 0 !important;
            }

            #skillGroupsPanel .skill-group-grid {
                grid-template-columns: 1fr !important;
            }
        }

        #skillGroupsPanel .skill-groups-table {
            min-width: 1250px !important;
        }

        #skillGroupsPanel .skill-groups-table th, #skillGroupsPanel .skill-groups-table td {
            padding: 11px 12px !important;
            vertical-align: middle !important;
        }

        #skillGroupsPanel .skill-groups-table th {
            white-space: nowrap !important;
        }

        #skillGroupsPanel .skill-group-description-cell {
            min-width: 260px !important;
            max-width: 360px !important;
            white-space: normal !important;
            line-height: 1.45 !important;
        }

        #skillGroupsPanel .skill-group-date-cell {
            min-width: 150px !important;
            white-space: nowrap !important;
            font-size: 12px !important;
        }

        #skillGroupsPanel .skill-groups-table th:first-child,
        #skillGroupsPanel .skill-groups-table td:first-child {
            width: 55px !important;
            text-align: center !important;
        }

        #skillGroupsPanel .skill-groups-table th:nth-child(2),
        #skillGroupsPanel .skill-groups-table td:nth-child(2) {
            width: 70px !important;
            white-space: nowrap !important;
        }

        #skillGroupsPanel .skill-groups-table th:nth-child(6),
        #skillGroupsPanel .skill-groups-table td:nth-child(6) {
            width: 70px !important;
            text-align: center !important;
        }

        #skillGroupsPanel .skill-groups-table th:nth-child(7),
        #skillGroupsPanel .skill-groups-table td:nth-child(7) {
            width: 90px !important;
            text-align: center !important;
        }

        #skillGroupsPanel .skill-groups-table th:last-child,
        #skillGroupsPanel .skill-groups-table td:last-child {
            min-width: 190px !important;
            width: 190px !important;
            white-space: nowrap !important;
            text-align: center !important;
        }

        /* =========================================================
           SKILL ITEMS - DATABASE COMPLETE TABLE
        ========================================================= */
        #skillItemsCard {
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }

        #skillItemsCard .card-body {
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }

        #skillItemsCard .skill-items-form-row {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: flex-start !important;
            height: auto !important;
            overflow: visible !important;
        }

        #skillItemsCard .skill-percentage-input {
            display: block !important;
            width: 100% !important;
            min-width: 0 !important;
            min-height: 38px !important;
            visibility: visible !important;
            opacity: 1 !important;
        }

        /* Keep the percentage input and % suffix on ONE LINE.
           Some existing/global CSS was allowing .input-group-append to wrap. */
        #skillItemsCard .skill-items-form-row .input-group {
            display: flex !important;
            flex-wrap: nowrap !important;
            width: 100% !important;
            align-items: stretch !important;
        }

        #skillItemsCard .skill-items-form-row .input-group > .skill-percentage-input {
            flex: 1 1 auto !important;
            width: 1% !important;
            min-width: 0 !important;
        }

        #skillItemsCard .skill-items-form-row .input-group > .input-group-append {
            display: flex !important;
            flex: 0 0 auto !important;
            width: auto !important;
            margin-left: 0 !important;
            white-space: nowrap !important;
        }

        #skillItemsCard .skill-items-form-row .input-group > .input-group-append > .input-group-text {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            height: 38px !important;
            min-width: 42px !important;
            white-space: nowrap !important;
        }

        #skillItemsCard .skill-items-table-wrap {
            width: 100%;
            overflow-x: auto !important;
            overflow-y: visible !important;
        }

        #skillItemsCard .skill-items-table {
            width: 100%;
            min-width: 1080px;
            margin-bottom: 0;
            table-layout: auto;
        }

        #skillItemsCard .skill-items-table th, #skillItemsCard .skill-items-table td {
            padding: 9px 10px !important;
            vertical-align: middle !important;
            white-space: nowrap;
        }

        #skillItemsCard .skill-items-table th {
            font-weight: 600;
            background: #f8f9fa;
        }

        #skillItemsCard .skill-items-table .skill-description-text {
            white-space: normal;
        }

        #skillItemsCard .skill-items-actions {
            min-width: 175px;
            white-space: nowrap;
        }

        #skillItemsCard .skill-items-actions form {
            display: inline-block !important;
            margin: 0 2px 2px 0 !important;
        }

        #skillItemsCard .percentage-badge {
            font-weight: 600;
            font-size: 14px;
        }

        /* =========================================================
           HOME TESTIMONIALS TABLE
        ========================================================= */

        .testimonial-table-wrap {
            width: 100%;
            overflow-x: auto !important;
            overflow-y: visible !important;
        }

        .testimonial-table {
            width: 100% !important;
            min-width: 1050px !important;
            table-layout: fixed !important;
        }

        /* COLUMN WIDTHS */

        .testimonial-table .tt-drag {
            width: 45px !important;
        }

        .testimonial-table .tt-client {
            width: 210px !important;
        }

        .testimonial-table .tt-rating {
            width: 125px !important;
        }

        .testimonial-table .tt-review {
            width: 330px !important;
        }

        .testimonial-table .tt-status {
            width: 110px !important;
        }

        .testimonial-table .tt-actions {
            width: 290px !important;
        }

        /* CELL ALIGNMENT */

        .testimonial-table th, .testimonial-table td {
            vertical-align: middle !important;
        }

        /* REVIEW TEXT */

        .testimonial-table .tt-review {
            white-space: normal !important;
            word-break: normal !important;
            overflow-wrap: break-word !important;
            line-height: 1.5 !important;
        }

        /* CLIENT */

        .testimonial-table .tt-client {
            white-space: normal !important;
        }

        /* RATING */

        .testimonial-table .tt-rating {
            white-space: nowrap !important;
        }

        /* STATUS */

        .testimonial-table .tt-status {
            white-space: nowrap !important;
        }

        /* ACTIONS */

        .testimonial-table .tt-actions {
            white-space: nowrap !important;
        }

        /* Keep each button fixed */

        .testimonial-table .crud-actions .crud-btn {
            width: 58px !important;
            height: 58px !important;
            min-width: 58px !important;
            padding: 0 !important;
            margin: 0 !important;

            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        /* Forms should not break the action row */

        .testimonial-table .crud-actions form {
            display: inline-flex !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        /* Mobile */

        @media (max-width: 991px) {
            .testimonial-table {
                min-width: 1050px !important;
            }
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
                        <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown"></div>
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
                    <!-- PAGE HEADER -->
                    <div class="row">
                        <div class="col-md-12">
                            <h3 class="font-weight-bold mb-1">Home Page</h3>
                            <p class="text-muted mb-4">Manage your homepage hero slider</p>
                        </div>
                    </div>

                    <!-- ALERTS -->
                    <?php if ($message): ?>
                        <div class="alert alert-success">
                            <?= esc($message) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="alert alert-danger">
                            <?= esc($error) ?>
                        </div>
                    <?php endif; ?>

                    <!-- STATS -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body">
                                    <p class="text-muted mb-1">Total Sliders</p>
                                    <h3 class="font-weight-bold mb-0"><?= $totalSliders ?></h3>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body">
                                    <p class="text-muted mb-1">Active Sliders</p>
                                    <h3 class="font-weight-bold mb-0"><?= $activeSliders ?></h3>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body">
                                    <p class="text-muted mb-1">Hidden Sliders</p>
                                    <h3 class="font-weight-bold mb-0"><?= $hiddenSliders ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- ADD / EDIT -->
                        <div class="col-lg-4">
                            <div class="card mb-4">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-images mr-2"></i>
                                        <?= $editSlider ? 'Edit Hero Slider' : 'Add Hero Slider' ?>
                                    </h4>

                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input type="hidden" name="id" value="<?= (int)($editSlider['id'] ?? 0) ?>">

                                        <!-- CATEGORY ONE -->
                                        <div class="form-group">
                                            <label>Category One *</label>
                                            <input type="text" name="category_one" class="form-control" required
                                                value="<?= esc($editSlider['category_one'] ?? '') ?>" placeholder="Web Development">
                                        </div>

                                        <!-- CATEGORY TWO -->
                                        <div class="form-group">
                                            <label>Category Two</label>
                                            <input type="text" name="category_two" class="form-control"
                                                value="<?= esc($editSlider['category_two'] ?? '') ?>" placeholder="UI/UX Design">
                                        </div>

                                        <!-- TITLE -->
                                        <div class="form-group">
                                            <label>Slider Title *</label>
                                            <input type="text" name="title" class="form-control" required
                                                value="<?= esc($editSlider['title'] ?? '') ?>" placeholder="E-Commerce Website">
                                        </div>

                                        <!-- LINK -->
                                        <div class="form-group">
                                            <label>Project Link</label>
                                            <input type="text" name="project_link" class="form-control"
                                                value="<?= esc($editSlider['project_link'] ?? 'portfolio.php') ?>"placeholder="portfolio.php">
                                        </div>

                                        <!-- IMAGE -->
                                        <div class="form-group">
                                            <label>Background Image<?= $editSlider ? '(optional on edit)' : '*' ?></label>
                                            <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp" <?= $editSlider ? '' : 'required' ?>>
                                            <small class="text-muted">JPG, PNG or WEBP. Maximum 5MB.</small>

                                            <?php if (!empty($editSlider['image'])): ?>
                                                <div class="mt-2">
                                                    <img src="../<?= esc($editSlider['image']) ?>" alt="Current slider"
                                                        style=" width:180px; height:100px; object-fit:cover;
                                                    border-radius:5px;">
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div class="row">
                                            <!-- ORDER -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Order</label>
                                                    <input type="number" name="sort_order" class="form-control" min="0" value="<?= $editSlider ? (int)$editSlider['sort_order'] : ($totalSliders + 1) ?>">
                                                    <small class="text-muted">Drag the list below to reorder automatically.</small>
                                                </div>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Status</label>
                                                    <div class="form-check mt-2">
                                                        <input type="checkbox" name="status" class="form-check-input" id="sliderStatus"
                                                            <?= (!$editSlider || (int)$editSlider['status'] === 1) ? 'checked' : '' ?>>
                                                        <label class="form-check-label" for="sliderStatus">Active</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <button type="submit" name="save_slider" class="btn btn-primary mr-2">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            <?= $editSlider
                                                ? 'Update Slider'
                                                : 'Add Slider'
                                            ?>
                                        </button>
                                        <?php if ($editSlider): ?>
                                            <a href="portfolio-home.php" class="btn btn-light">Cancel</a>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- SLIDER LIST -->
                        <div class="col-lg-8">
                            <div class="card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-3"><div>
                                            <h4 class="card-title mb-1">Hero Sliders</h4>
                                            <small class="text-muted">Drag rows to change the slider order.</small>
                                        </div>
                                        <span class="badge badge-light"><?= count($sliders) ?> result(s)</span>
                                    </div>

                                    <!-- SEARCH -->
                                    <form method="GET" class="mb-4">
                                        <div class="row">
                                            <div class="col-md-7">
                                                <input type="text" name="search" class="form-control" value="<?= esc($search) ?>" placeholder="Search title or category...">
                                            </div>
                                            <div class="col-md-3">
                                                <select name="status_filter" class="form-control" style="padding: 15px;">
                                                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All</option>
                                                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                                                    <option value="hidden" <?= $statusFilter === 'hidden' ? 'selected' : '' ?>>Hidden</option>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <button type="submit" class="btn btn-primary btn-block">Search</button>
                                            </div>
                                        </div>
                                    </form>

                                    <!-- REORDERABLE LIST -->
                                    <div class="table-responsive">
                                        <table class="table table-hover" id="sliderTable">
                                            <thead>
                                                <tr>
                                                    <th style="width:40px;"></th>
                                                    <th>Preview</th>
                                                    <th>Content</th>
                                                    <th>Status</th>
                                                    <th style="width:170px;">Actions</th>
                                                </tr>
                                            </thead>

                                            <tbody id="sortableSliders">
                                                <?php if (!$sliders): ?>
                                                    <tr>
                                                        <td colspan="5" class="text-center text-muted py-5">No sliders found.</td>
                                                    </tr>

                                                <?php else: ?>
                                                    <?php foreach ($sliders as $slider): ?>
                                                        <tr draggable="true" data-id="<?= (int)$slider['id'] ?>" class="slider-row">
                                                            <!-- DRAG -->
                                                            <td>
                                                                <i class="fa-solid fa-grip-vertical text-muted drag-handle"
                                                                    title="Drag to reorder"></i>
                                                            </td>

                                                            <!-- PREVIEW -->
                                                            <td>
                                                                <img src="../<?= esc($slider['image']) ?>" alt="<?= esc($slider['title']) ?>"
                                                                    style=" width:100px; height:60px; object-fit:cover; border-radius:4px;">
                                                            </td>

                                                            <!-- CONTENT -->
                                                            <td>
                                                                <strong><?= esc($slider['title']) ?></strong>
                                                                <br>
                                                                <small class="text-muted">
                                                                    <?= esc($slider['category_one']) ?>
                                                                    <?php if (!empty($slider['category_two'])): ?>
                                                                        <span> • </span>
                                                                        <?= esc($slider['category_two']) ?>
                                                                    <?php endif; ?>
                                                                </small>
                                                                <br>
                                                                <small class="text-muted">Order: <?= (int)$slider['sort_order'] ?></small>
                                                            </td>

                                                            <!-- STATUS -->
                                                            <td>
                                                                <?php if ((int)$slider['status'] === 1): ?>
                                                                    <span class="status-badge status-active">Active</span>
                                                                <?php else: ?>
                                                                    <span class="status-badge status-hidden">Hidden</span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- ACTIONS -->
                                                            <td class="crud-actions">
                                                                <!-- EDIT -->
                                                                <a href="portfolio-home.php?edit=<?= (int)$slider['id'] ?>" class="btn btn-sm btn-outline-primary crud-btn crud-edit" title="Edit"><i class="fa-solid fa-pen"></i></a>

                                                                <!-- TOGGLE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="id" value="<?= (int)$slider['id'] ?>">
                                                                    <button type="submit" name="toggle_slider" class="btn btn-sm btn-outline-warning crud-btn crud-toggle" title="Enable / Disable"><i class="fa-solid fa-power-off"></i></button>
                                                                </form>

                                                                <!-- DUPLICATE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="id" value="<?= (int)$slider['id'] ?>">
                                                                    <button type="submit" name="duplicate_slider" class="btn btn-sm btn-outline-info crud-btn crud-duplicate" title="Duplicate"><i class="fa-solid fa-copy"></i></button>
                                                                </form>

                                                                <!-- DELETE -->
                                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this slider permanently?');">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="id" value="<?= (int)$slider['id'] ?>">
                                                                    <button type="submit" name="delete_slider" class="btn btn-sm btn-outline-danger crud-btn crud-delete" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                                </form>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                      ABOUT SECTION ADMIN
                    ========================================================= -->

                    <div class="row mt-4">
                        <div class="col-lg-4">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title"><i class="fa-solid fa-user mr-2"></i>About Section</h4>
                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input type="hidden" name="about_id" value="<?= (int)($about['id'] ?? 0) ?>">

                                        <!-- SMALL TITLE -->
                                        <div class="form-group">
                                            <label>Small Title</label>
                                            <input type="text" name="small_title" class="form-control" value="<?= esc(
                                                $about['small_title'] ?? 'A Few Words') ?>" placeholder="A Few Words">
                                        </div>

                                        <!-- HEADING -->
                                        <div class="form-group">
                                            <label>Heading *</label>
                                            <textarea name="about_heading" class="form-control" rows="3" required><?= esc($about['heading'] ?? '') ?></textarea>
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea name="about_description" class="form-control" rows="6" required><?= esc($about['description'] ?? '') ?></textarea>
                                        </div>

                                        <!-- IMAGE -->
                                        <div class="form-group">
                                            <label>About Image</label>
                                            <input type="file" name="about_image" class="form-control" accept="image/jpeg,image/png,image/webp">

                                            <?php if (
                                                !empty($about['image'])
                                            ): ?>
                                                <div class="mt-3">
                                                    <img src="../<?= esc($about['image']) ?>" alt="About" style="width:180px; height:120px; object-fit:cover; border-radius:5px;">
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- BUTTON TEXT -->
                                        <div class="form-group">
                                            <label>Button Text</label>
                                            <input type="text" name="button_text" class="form-control"
                                                value="<?= esc($about['button_text'] ?? 'My Portfolio') ?>">
                                        </div>

                                        <!-- BUTTON LINK -->
                                        <div class="form-group">
                                            <label>Button Link</label>
                                            <input type="text" name="button_link" class="form-control"
                                                value="<?= esc($about['button_link'] ?? 'portfolio.php') ?>">
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <div class="form-check">
                                                <input type="checkbox" name="about_status" class="form-check-input" id="aboutStatus" <?= (!$about || (int)$about['status'] === 1) ? 'checked': ''?>>
                                                <label class="form-check-label" for="aboutStatus">Active</label>
                                            </div>
                                        </div>

                                        <button type="submit" name="save_about" class="btn btn-primary">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            <?= $about
                                                ? 'Update About'
                                                : 'Save About'
                                            ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- =========================================================
                             ABOUT FEATURES RIGHT SIDE
                        ========================================================= -->

                        <div class="col-lg-8">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title"><i class="fa-solid fa-layer-group mr-2"></i>About Features</h4>
                                    <p class="text-muted">Manage the four services shown in the About section.</p>

                                    <!-- ADD / EDIT FEATURE -->
                                    <?php if ($about): ?>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                            <input type="hidden" name="about_id" value="<?= (int)$about['id'] ?>">
                                            <input type="hidden" name="feature_id" value="<?= (int)($editFeature['id'] ?? 0) ?>">

                                            <!-- ICON -->
                                            <div class="form-group">
                                                <label>Icon *</label>
                                                <input type="text" name="feature_icon" class="form-control" required value="<?= esc($editFeature['icon'] ?? 'fa-solid fa-code') ?>" placeholder="fa-solid fa-code">
                                            </div>

                                            <!-- TITLE -->
                                            <div class="form-group">
                                                <label>Title *</label>
                                                <input type="text" name="feature_title" class="form-control" required value="<?= esc($editFeature['title']?? '') ?>" placeholder="Web Development">
                                            </div>

                                            <!-- DESCRIPTION -->
                                            <div class="form-group">
                                                <label>Description *</label>
                                                <textarea name="feature_description" class="form-control" rows="3" required placeholder="Creating responsive and modern websites..."><?= esc($editFeature['description'] ?? '') ?></textarea>
                                            </div>

                                            <div class="row">
                                                <!-- ORDER -->
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Order</label>
                                                        <input type="number" name="feature_sort_order" class="form-control" min="0" value="<?= $editFeature ? (int)$editFeature['sort_order'] : (count($aboutFeatures) + 1)?>">
                                                    </div>
                                                </div>

                                                <!-- STATUS -->
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Status</label>
                                                        <div class="form-check mt-2">
                                                            <input type="checkbox" name="feature_status" class="form-check-input" id="featureStatus" <?= (!$editFeature || (int)$editFeature['status'] === 1 ) ? 'checked': ''?>>
                                                            <label class="form-check-label" for="featureStatus">Active</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- SAVE -->
                                            <button type="submit" name="save_about_feature" class="btn btn-primary mr-2">
                                                <i class="fa-solid fa-floppy-disk mr-1"></i>
                                                <?= $editFeature
                                                    ? 'Update Feature'
                                                    : 'Add Feature'
                                                ?>
                                            </button>

                                            <?php if ($editFeature): ?>
                                                <a href="portfolio-home.php" class="btn btn-light">Cancel</a>
                                            <?php endif; ?>
                                        </form>

                                    <?php else: ?>
                                        <div class="alert alert-warning">Please save the About section first.</div>
                                    <?php endif; ?>

                                    <hr class="my-4">

                                    <!-- CURRENT FEATURES -->
                                    <h5 class="font-weight-bold mb-3">Current Features</h5>
                                    <?php if (!$aboutFeatures): ?>
                                        <div class="text-muted">No About features found.</div>
                                    <?php else: ?>

                                        <?php foreach ($aboutFeatures as $feature): ?>
                                            <div class="border rounded p-3 mb-3" style="background:#fff;">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div style="max-width:70%;">
                                                        <div class="mb-2">
                                                            <i class="<?= esc($feature['icon']) ?>" style="font-size:24px;color:#000;"
                                                            ></i>
                                                        </div>

                                                        <strong><?= esc($feature['title']) ?></strong>
                                                        <p class="text-muted mb-1 mt-1"><?= esc($feature['description']) ?></p>
                                                        <small class="text-muted">Order: <?= (int)$feature['sort_order'] ?></small>
                                                        <br>

                                                        <?php if ((int)$feature['status'] === 1): ?>
                                                            <span class="status-badge status-active">Active</span>
                                                        <?php else: ?>
                                                            <span class="status-badge status-hidden">Hidden</span>
                                                        <?php endif; ?>
                                                    </div>

                                                    <!-- ACTIONS -->
                                                    <div class="text-right">
                                                        <!-- EDIT -->
                                                        <a href="portfolio-home.php?feature_edit=<?= (int)$feature['id'] ?>" class="btn btn-sm btn-outline-primary mb-1" title="Edit"><i class="fa-solid fa-pen"></i></a>

                                                        <!-- TOGGLE -->
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                            <input type="hidden" name="feature_id" value="<?= (int)$feature['id'] ?>">
                                                            <button type="submit" name="toggle_about_feature" class="btn btn-sm btn-outline-warning mb-1" title="Enable / Disable"><i class="fa-solid fa-power-off"></i></button>
                                                        </form>

                                                        <!-- DUPLICATE -->
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                            <input type="hidden" name="feature_id" value="<?= (int)$feature['id'] ?>">
                                                            <button type="submit" name="duplicate_about_feature" class="btn btn-sm btn-outline-info mb-1" title="Duplicate"><i class="fa-solid fa-copy"></i></button>
                                                        </form>

                                                        <!-- DELETE -->
                                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this About feature permanently?');">
                                                            <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                            <input type="hidden" name="feature_id" value="<?= (int)$feature['id'] ?>">
                                                            <button type="submit" name="delete_about_feature" class="btn btn-sm btn-outline-danger mb-1" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                         HOME FACTS SECTION CONTENT
                    ========================================================= -->

                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-chart-simple mr-2"></i>
                                        Facts Section Content
                                    </h4>

                                    <p class="text-muted">Manage the heading and description of the homepage facts section.</p>

                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                        <!-- HEADING -->
                                        <div class="form-group">
                                            <label>Heading *</label>
                                            <input type="text" name="facts_heading" class="form-control" required value="<?= esc($homeFactsSection['heading'] ?? '') ?>" placeholder="Some Interesting Facts<br>About My Journey">

                                            <small class="text-muted">You can use &lt;br&gt; for a line break.</small>
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea name="facts_description" class="form-control" rows="4" required placeholder="A few numbers that describe my experience..."><?= esc($homeFactsSection['description'] ?? '') ?></textarea>
                                        </div>

                                        <!-- FACTS BACKGROUND IMAGE -->
                                        <div class="form-group">
                                            <label for="factsBackgroundImage">
                                                Facts Background Image (Max 5 MB)
                                            </label>

                                            <input
                                                type="file"
                                                name="facts_background_image"
                                                id="factsBackgroundImage"
                                                class="form-control"
                                                accept="image/jpeg,image/png,image/webp"
                                            >

                                            <small class="text-muted">
                                                JPG, PNG or WEBP. Leave empty to keep the current image.
                                            </small>

                                            <div class="mt-3">
                                                <?php
                                                $factsImage = $homeFactsSection['background_image'] ?? '';
                                                ?>

                                                <a
                                                    id="factsImageView"
                                                    href="<?= $factsImage !== '' ? '../' . esc($factsImage) : '#' ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                    style="<?= $factsImage === '' ? 'display:none;' : 'display:inline-block;' ?>"
                                                >
                                                    <img
                                                        id="factsImagePreview"
                                                        src="<?= $factsImage !== '' ? '../' . esc($factsImage) : '' ?>"
                                                        alt="Facts Background Preview"
                                                        style="
                                                            width: 240px;
                                                            max-width: 100%;
                                                            aspect-ratio: 16 / 9;
                                                            object-fit: contain;
                                                            background: #222;
                                                            border: 1px solid #ddd;
                                                            border-radius: 6px;
                                                        "
                                                    >
                                                </a>

                                                <p id="factsImageEmpty"
                                                    class="text-muted"
                                                    style="<?= $factsImage !== '' ? 'display:none;' : '' ?>">
                                                    No background image uploaded yet.
                                                </p>
                                            </div>
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input type="checkbox" name="facts_status"
                                                    class="form-check-input" id="factsStatus"
                                                    <?= (
                                                        !$homeFactsSection ||
                                                        (int)$homeFactsSection['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>
                                                >
                                                <label class="form-check-label" for="factsStatus">Active</label>
                                            </div>
                                        </div>

                                        <!-- SAVE -->
                                        <button type="submit" name="save_home_facts_section" class="btn btn-primary">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            Save Facts Section
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                        HOME FACTS CRUD
                    ========================================================= -->

                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-chart-simple mr-2"></i>
                                        Some Interesting Facts
                                    </h4>
                                    <p class="text-muted">
                                        Manage the four statistics shown on the homepage.
                                    </p>

                                    <!-- ADD / EDIT FACT -->
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input type="hidden" name="fact_id" value="<?= (int)($editFact['id'] ?? 0) ?>">

                                        <div class="row">

                                            <!-- TITLE -->
                                            <div class="col-md-5">
                                                <div class="form-group">
                                                    <label>Title *</label>
                                                    <input type="text" name="fact_title" class="form-control" required value="<?= esc($editFact['title'] ?? '') ?>" placeholder="Completed Projects">
                                                </div>
                                            </div>

                                            <!-- VALUE -->
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Value *</label>
                                                    <input type="text" name="fact_value" class="form-control" required value="<?= esc($editFact['value'] ?? '') ?>" placeholder="20">
                                                </div>
                                            </div>

                                            <!-- ORDER -->
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Order</label>
                                                    <input type="number" name="fact_sort_order" class="form-control"
                                                        min="0" value="<?= $editFact
                                                            ? (int)$editFact['sort_order']
                                                            : (count($homeFacts) + 1)
                                                        ?>"
                                                    >
                                                </div>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Status</label>
                                                    <div class="form-check mt-2">
                                                        <input type="checkbox" name="fact_status" class="form-check-input"
                                                            id="factStatus"
                                                            <?= (
                                                                !$editFact ||
                                                                (int)$editFact['status'] === 1
                                                            )
                                                                ? 'checked'
                                                                : ''
                                                            ?>
                                                        >
                                                        <label class="form-check-label" for="factStatus">Active</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- BUTTONS -->
                                        <button type="submit" name="save_home_fact" class="btn btn-primary mr-2">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            <?= $editFact
                                                ? 'Update Fact'
                                                : 'Add Fact'
                                            ?>
                                        </button>

                                        <?php if ($editFact): ?>
                                            <a href="portfolio-home.php" class="btn btn-light">Cancel</a>
                                        <?php endif; ?>
                                    </form>
                                    <hr class="my-4">

                                    <!-- CURRENT FACTS -->
                                    <h5 class="font-weight-bold mb-3">Current Facts</h5>

                                    <?php if (!$homeFacts): ?>
                                        <div class="text-muted">No facts found.</div>
                                    <?php else: ?>

                                        <div class="row">
                                            <?php foreach ($homeFacts as $fact): ?>
                                                <div class="col-md-6 col-lg-3 mb-3">
                                                    <div class="border rounded p-3 h-100" style="background:#fff;">
                                                        <div class="d-flex justify-content-between align-items-start">
                                                            <div>
                                                                <h3 class="font-weight-bold mb-1"><?= esc($fact['value']) ?></h3>
                                                                <strong><?= esc($fact['title']) ?></strong>

                                                                <div class="mt-2">
                                                                    <?php if ((int)$fact['status'] === 1): ?>
                                                                        <span class="badge badge-success" style="color:#000;">Active</span>
                                                                    <?php else: ?>
                                                                        <span class="badge badge-secondary" style="color:#000;">Hidden</span>
                                                                    <?php endif; ?>
                                                                </div>

                                                                <small class="text-muted">
                                                                    Order:
                                                                    <?= (int)$fact['sort_order'] ?>
                                                                </small>
                                                            </div>

                                                            <!-- ACTIONS -->
                                                            <div class="text-right">
                                                                <!-- EDIT -->
                                                                <a href="portfolio-home.php?fact_edit=<?= (int)$fact['id'] ?>" class="btn btn-sm btn-outline-primary mb-1" title="Edit"><i class="fa-solid fa-pen"></i>
                                                                </a>

                                                                <!-- TOGGLE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?=esc($csrfToken) ?>">
                                                                    <input type="hidden" name="fact_id" value="<?= (int)$fact['id'] ?>">
                                                                    <button type="submit" name="toggle_home_fact"
                                                                        class="btn btn-sm btn-outline-warning mb-1"
                                                                        title="Enable / Disable"><i class="fa-solid fa-power-off"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DUPLICATE -->
                                                                <form method="POST" style="display:inline;">

                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="fact_id" value="<?= (int)$fact['id'] ?>">

                                                                    <button type="submit" name="duplicate_home_fact" class="btn btn-sm btn-outline-info mb-1" title="Duplicate"><i class="fa-solid fa-copy"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DELETE -->
                                                                <form method="POST" style="display:inline;"
                                                                    onsubmit="return confirm('Delete this fact permanently?');">

                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="fact_id" value="<?= (int)$fact['id'] ?>">

                                                                    <button type="submit" name="delete_home_fact"
                                                                        class="btn btn-sm btn-outline-danger mb-1"
                                                                        title="Delete"><i class="fa-solid fa-trash"></i>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                         HOME EXPERIENCE SECTION CONTENT
                    ========================================================= -->

                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-briefcase mr-2"></i>
                                        Experience Section Content
                                    </h4>
                                    <p class="text-muted">Manage the heading, description and resume button
                                        of the homepage experience section.
                                    </p>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                        <!-- SECTION LABEL -->
                                        <div class="form-group">
                                            <label>Section Label</label>
                                            <input type="text" name="experience_section_label"
                                                class="form-control" value="<?= esc(
                                                    $homeExperienceSection['section_label']
                                                    ?? '' ) ?>" placeholder="My Experience">
                                        </div>

                                        <!-- SMALL TITLE -->
                                        <div class="form-group">
                                            <label>Small Title</label>
                                            <input type="text" name="experience_small_title"
                                                class="form-control" value="<?= esc(
                                                    $homeExperienceSection['small_title']
                                                    ?? '' ) ?>" placeholder="Professional Experience">
                                        </div>

                                        <!-- HEADING -->
                                        <div class="form-group">
                                            <label>Heading *</label>
                                            <textarea name="experience_heading"
                                                class="form-control" rows="3"
                                                required placeholder="My Work Experience"><?= esc(
                                                    $homeExperienceSection['heading']
                                                    ?? '' ) ?></textarea>
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea name="experience_description"
                                                class="form-control" rows="5"
                                                required placeholder="A summary of my professional experience...">
                                            <?= esc( $homeExperienceSection['description']
                                                ?? '' ) ?></textarea>
                                        </div>

                                        <div class="row">
                                            <!-- RESUME TEXT -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Resume Button Text</label>
                                                    <input type="text" name="experience_resume_text"
                                                        class="form-control" value="<?= esc( $homeExperienceSection['resume_text'] ?? 'Download Resume' ) ?>" placeholder="Download Resume">
                                                </div>
                                            </div>

                                            <!-- RESUME LINK -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Resume Link</label>
                                                    <input type="text" name="experience_resume_link" class="form-control" value="<?= esc( $homeExperienceSection['resume_link'] ?? '#' ) ?>" placeholder="assets/resume.pdf">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input type="checkbox" name="experience_section_status"
                                                    class="form-check-input" id="experienceSectionStatus"
                                                    <?= (!$homeExperienceSection || (int)$homeExperienceSection['status'] === 1) ? 'checked'
                                                        : ''?>>
                                                <label class="form-check-label" for="experienceSectionStatus">Active</label>
                                            </div>
                                        </div>

                                        <button type="submit" name="save_experience_section" class="btn btn-primary">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            Save Experience Section
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                         HOME EXPERIENCE CRUD
                    ========================================================= -->

                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-briefcase mr-2"></i>

                                        <?= $editExperience
                                            ? 'Edit Experience'
                                            : 'Add Experience'
                                        ?>
                                    </h4>

                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input type="hidden" name="experience_id" value="<?= (int)(
                                            $editExperience['id'] ?? 0) ?>">

                                        <div class="row">
                                            <!-- COMPANY -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Company *</label>
                                                    <input type="text" name="experience_company" class="form-control"
                                                        required value="<?= esc($editExperience['company']
                                                            ?? '' ) ?>" placeholder="ABC Company">
                                                </div>
                                            </div>

                                            <!-- PERIOD -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Period *</label>
                                                    <input type="text" name="experience_period" class="form-control"
                                                        required value="<?= esc($editExperience['period']
                                                            ?? '') ?>" placeholder="2022 - Present">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <!-- JOB TITLE -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Job Title *</label>
                                                    <input type="text" name="experience_job_title"
                                                        class="form-control" required value="<?= esc($editExperience
                                                            ['job_title'] ?? '' ) ?>" placeholder="Senior Web Developer">
                                                </div>
                                            </div>

                                            <!-- ICON -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Icon</label>
                                                    <input type="text" name="experience_icon" class="form-control"
                                                        value="<?= esc($editExperience['icon'] ?? 'fa-solid fa-briefcase')?>" placeholder="fa-solid fa-briefcase">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea name="experience_description" class="form-control" rows="4"
                                                required placeholder="Describe your role and experience..."><?= esc(
                                                    $editExperience['description']
                                                    ?? '' ) ?></textarea>
                                        </div>

                                        <!-- RESPONSIBILITIES -->
                                        <div class="form-group">
                                            <label>Responsibilities</label>
                                            <textarea name="experience_responsibilities" class="form-control" rows="5"
                                                placeholder="Developing websites&#10;Managing projects&#10;Working with clients"><?= esc($editExperience['responsibilities']
                                                    ?? '') ?></textarea>
                                            <small class="text-muted">
                                                You can write each responsibility on a new line.
                                            </small>
                                        </div>

                                        <div class="row">
                                            <!-- DETAILS TEXT -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Details Button Text</label>
                                                    <input type="text" name="experience_details_text"
                                                        class="form-control" value="
                                                    <?= esc($editExperience['details_text'] ?? 'View Details') ?>" placeholder="View Details">
                                                </div>
                                            </div>

                                            <!-- DETAILS LINK -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Details Link</label>
                                                    <input type="text" name="experience_details_link" class="form-control" value="<?= esc($editExperience['details_link']
                                                        ?? '#') ?>"placeholder="experience.php">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- IMAGE -->
                                        <div class="form-group">
                                            <label>
                                                Experience Image
                                                <?= $editExperience
                                                    ? '(optional on edit)'
                                                    : '*'
                                                ?>
                                            </label>

                                            <input type="file" name="experience_image" class="form-control"
                                                accept="image/jpeg,image/png,image/webp"<?= $editExperience
                                                    ? '': 'required'?>>

                                            <small class="text-muted">
                                                JPG, PNG or WEBP. Maximum 5MB.
                                            </small>

                                            <?php if (
                                                !empty($editExperience['image'])
                                            ): ?>

                                                <div class="mt-3">
                                                    <img src="../<?= esc($editExperience['image']) ?>"
                                                        alt="Current experience"style=" width:180px;
                                                    height:120px; object-fit:cover; border-radius:5px;">
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div class="row">
                                            <!-- ORDER -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Order</label>
                                                    <input type="number" name="experience_sort_order" class="form-control" min="0" value="<?= $editExperience ? (int)$editExperience['sort_order'] : (count($homeExperiences) + 1)?>">
                                                </div>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Status</label>
                                                    <div class="form-check mt-2">
                                                        <input
                                                            type="checkbox"
                                                            name="experience_status"
                                                            class="form-check-input"
                                                            id="experienceStatus"
                                                            <?= (
                                                                !$editExperience ||
                                                                (int)$editExperience['status'] === 1
                                                            )
                                                                ? 'checked'
                                                                : ''
                                                            ?>
                                                        >
                                                        <label class="form-check-label" for="experienceStatus">
                                                            Active
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- BUTTONS -->
                                        <button type="submit" name="save_experience" class="btn btn-primary mr-2">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            <?= $editExperience
                                                ? 'Update Experience'
                                                : 'Add Experience'
                                            ?>
                                        </button>

                                        <?php if ($editExperience): ?>
                                            <a href="portfolio-home.php" class="btn btn-light">
                                                Cancel
                                            </a>
                                        <?php endif; ?>
                                    </form>

                                    <hr class="my-4">

                                    <!-- CURRENT EXPERIENCES -->
                                    <h5 class="font-weight-bold mb-3">Current Experiences</h5>

                                    <?php if (!$homeExperiences): ?>
                                        <div class="text-muted">
                                            No experiences found.
                                        </div>
                                    <?php else: ?>

                                        <div class="table-responsive">
                                            <table class="table table-hover" id="experienceTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:40px;"></th>
                                                        <th>Image</th>
                                                        <th>Company</th>
                                                        <th>Job Title</th>
                                                        <th>Period</th>
                                                        <th>Status</th>
                                                        <th style="width:180px;">Actions</th>
                                                    </tr>
                                                </thead>

                                                <tbody id="sortableExperiences">
                                                    <?php foreach (
                                                        $homeExperiences
                                                        as $experience
                                                    ): ?>
                                                        <tr draggable="true" data-id="<?= (int)$experience['id'] ?>"
                                                            class="experience-row">

                                                            <!-- DRAG -->
                                                            <td>
                                                                <i class="fa-solid fa-grip-vertical text-muted" title="Drag to reorder" style="cursor:move;"></i>
                                                            </td>

                                                            <!-- IMAGE -->
                                                            <td>
                                                                <?php if (
                                                                    !empty($experience['image'])
                                                                ): ?>

                                                                    <img src="../<?= esc($experience['image']
                                                                    ) ?>" alt="<?= esc($experience['company']
                                                                    ) ?>" style="
                                                                            width:90px;
                                                                            height:60px;
                                                                            object-fit:cover;
                                                                            border-radius:4px;
                                                                        "
                                                                    >

                                                                <?php else: ?>
                                                                    <span class="text-muted">No image</span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- COMPANY -->
                                                            <td>
                                                                <strong>
                                                                    <?= esc(
                                                                        $experience['company']
                                                                    ) ?>
                                                                </strong>

                                                                <br>

                                                                <small class="text-muted">
                                                                    Order:
                                                                    <?= (int)$experience['sort_order'] ?>
                                                                </small>
                                                            </td>

                                                            <!-- JOB TITLE -->
                                                            <td><?= esc($experience['job_title']) ?></td>

                                                            <!-- PERIOD -->
                                                            <td><?= esc($experience['period']) ?></td>

                                                            <!-- STATUS -->
                                                            <td>
                                                                <?php if (
                                                                    (int)$experience['status'] === 1
                                                                ): ?>

                                                                    <span class="badge badge-success"
                                                                        style="color:#000;">Active</span>

                                                                <?php else: ?>
                                                                    <span class="badge badge-secondary"
                                                                        style="color:#000;">Hidden</span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- ACTIONS -->
                                                            <td class="crud-actions">
                                                                <!-- EDIT -->
                                                                <a href="portfolio-home.php?experience_edit=<?= (int)$experience['id'] ?>" class="btn btn-sm btn-outline-primary crud-btn crud-edit" title="Edit">
                                                                    <i class="fa-solid fa-pen"></i>
                                                                </a>

                                                                <!-- TOGGLE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token"
                                                                        value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="experience_id" value="<?= (int)$experience['id'] ?>">

                                                                    <button type="submit" name="toggle_experience"
                                                                        class="btn btn-sm btn-outline-warning crud-btn crud-toggle" title="Enable / Disable">
                                                                        <i class="fa-solid fa-power-off"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DUPLICATE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                                                    <input type="hidden" name="experience_id"
                                                                        value="<?= (int)$experience['id'] ?>">

                                                                    <button type="submit" name="duplicate_experience"
                                                                        class="btn btn-sm btn-outline-info crud-btn crud-duplicate" title="Duplicate">
                                                                        <i class="fa-solid fa-copy"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DELETE -->
                                                                <form method="POST" style="display:inline;"
                                                                    onsubmit="return confirm('Delete this experience permanently?');">

                                                                    <input type="hidden" name="csrf_token"
                                                                        value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="experience_id"
                                                                        value="<?= (int)$experience['id'] ?>">

                                                                    <button type="submit" name="delete_experience"
                                                                        class="btn btn-sm btn-outline-danger crud-btn crud-delete" title="Delete">
                                                                        <i class="fa-solid fa-trash"></i>
                                                                    </button>
                                                                </form>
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

                    <!-- =========================================================
                        HOME VIDEO SECTION CRUD
                    ========================================================= -->
                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-circle-play mr-2"></i>
                                        <?= $editVideo
                                            ? 'Edit Video Presentation'
                                            : 'Video Presentation'
                                        ?>
                                    </h4>

                                    <p class="text-muted">
                                        Manage the video presentation section shown on the homepage.
                                    </p>

                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token"
                                            value="<?= esc($csrfToken) ?>">

                                        <input type="hidden" name="video_id"value="<?= (int)($editVideo['id'] ?? 0) ?>">

                                        <!-- IMAGE -->
                                        <div class="form-group">
                                            <label>Video Image *</label>

                                            <input type="file" name="video_image" class="form-control" accept="image/jpeg,image/png,image/webp" <?= $editVideo ? '' : 'required'?>>
                                            <small class="text-muted">JPG, PNG or WEBP. Maximum 5MB.</small>

                                            <?php if (
                                                !empty(
                                                    $editVideo['image']
                                                )
                                            ): ?>

                                                <div class="mt-3">
                                                    <img src="../<?= esc($editVideo['image']) ?>" alt="Video"
                                                        style="width:220px; height:120px; object-fit:cover; border-radius:5px;">
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- VIDEO LINK -->
                                        <div class="form-group">
                                            <label>Video Link *</label>

                                            <input type="url"
                                                name="video_link"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editVideo['video_link']
                                                    ?? 'https://vimeo.com/110234211'
                                                ) ?>"
                                                placeholder="https://vimeo.com/110234211">

                                            <small class="text-muted">
                                                Vimeo or supported video URL.
                                            </small>
                                        </div>

                                        <!-- HEADING -->
                                        <div class="form-group">
                                            <label>Heading *</label>
                                            <input
                                                type="text"
                                                name="video_heading"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editVideo['heading']
                                                    ?? 'My Video Presentation'
                                                ) ?>"
                                                placeholder="My Video Presentation">
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea
                                                name="video_description"
                                                class="form-control"
                                                rows="6"
                                                required
                                                placeholder="Write your video presentation description..."
                                            ><?= esc(
                                                $editVideo['description']
                                                ?? 'Welcome to my YouTube channel, where I share my journey, learning experiences, technical knowledge, and creative projects. My videos focus on sharing ideas, practical insights, and valuable information to help others learn and grow.'
                                            ) ?></textarea>
                                        </div>

                                        <div class="row">
                                            <!-- BUTTON TEXT -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Button Text</label>

                                                    <input
                                                        type="text"
                                                        name="video_button_text"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $editVideo['button_text']
                                                            ?? 'My Youtube Channel'
                                                        ) ?>"
                                                        placeholder="My Youtube Channel">
                                                </div>
                                            </div>

                                            <!-- BUTTON LINK -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Button Link</label>
                                                    <input
                                                        type="url"
                                                        name="video_button_link"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $editVideo['button_link']
                                                            ?? 'https://www.youtube.com/@askmr.graphics8828'
                                                        ) ?>"
                                                        placeholder="https://www.youtube.com/@yourchannel">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input
                                                    type="checkbox"
                                                    name="video_status"
                                                    class="form-check-input"
                                                    id="videoStatus"
                                                    <?= (
                                                        !$editVideo ||
                                                        (int)$editVideo['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>>

                                                <label class="form-check-label" for="videoStatus">Active</label>
                                            </div>
                                        </div>

                                        <!-- SAVE -->
                                        <button type="submit" name="save_video_section" class="btn btn-primary mr-2">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>

                                            <?= $editVideo
                                                ? 'Update Video Section'
                                                : 'Save Video Section'
                                            ?>
                                        </button>

                                        <?php if ($editVideo): ?>
                                            <a href="portfolio-home.php" class="btn btn-light">Cancel</a>
                                        <?php endif; ?>
                                    </form>

                                    <hr class="my-4">

                                    <!-- CURRENT VIDEO -->
                                    <h5 class="font-weight-bold mb-3">Current Video Presentation</h5>
                                    <?php if (!$homeVideoSection): ?>
                                        <div class="text-muted">No video presentation found.</div>
                                    <?php else: ?>

                                        <div class="border rounded p-3" style="background:#fff;">
                                            <div class="row align-items-center">
                                                <div class="col-md-3">
                                                    <?php if (
                                                        !empty(
                                                            $homeVideoSection['image']
                                                        )
                                                    ): ?>
                                                        <img
                                                            src="../<?= esc(
                                                                $homeVideoSection['image']
                                                            ) ?>"
                                                            alt="Video Presentation"
                                                            style="
                                                                width:100%;
                                                                height:140px;
                                                                object-fit:cover;
                                                                border-radius:5px;
                                                        ">
                                                    <?php endif; ?>
                                                </div>

                                                <div class="col-md-6">
                                                    <h5>
                                                        <?= esc(
                                                            $homeVideoSection['heading']
                                                        ) ?>
                                                    </h5>

                                                    <p class="text-muted mb-2">
                                                        <?= esc(
                                                            $homeVideoSection['video_link']
                                                        ) ?>
                                                    </p>

                                                    <?php if (
                                                        (int)$homeVideoSection['status'] === 1
                                                    ): ?>

                                                        <span class="badge badge-success" style="color:#000;">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-secondary" style="color:#000;">Hidden</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="col-md-3 text-right">
                                                    <!-- EDIT -->
                                                    <a href="portfolio-home.php?video_edit=<?= (int)$homeVideoSection['id'] ?>" class="btn btn-sm btn-outline-primary mb-1"
                                                        title="Edit"><i class="fa-solid fa-pen"></i></a>

                                                    <!-- TOGGLE -->
                                                    <form method="POST" style="display:inline;">
                                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                                        <input type="hidden" name="video_id"
                                                            value="<?= (int)$homeVideoSection['id'] ?>">

                                                        <button
                                                            type="submit"
                                                            name="toggle_video_section"
                                                            class="btn btn-sm btn-outline-warning mb-1"
                                                            title="Enable / Disable"><i class="fa-solid fa-power-off"></i>
                                                        </button>
                                                    </form>

                                                    <!-- DELETE -->
                                                    <form method="POST" style="display:inline;"
                                                        onsubmit="return confirm('Delete this video presentation permanently?');">

                                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                                        <input type="hidden" name="video_id"
                                                            value="<?= (int)$homeVideoSection['id'] ?>">

                                                        <button type="submit" name="delete_video_section"
                                                            class="btn btn-sm btn-outline-danger mb-1"
                                                            title="Delete"><i class="fa-solid fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- =========================================================
                        HOME VIDEO SECTION CRUD END
                    ========================================================= -->

                    <!-- =========================================================
                        HOME PROCESS SECTION CRUD
                    ========================================================= -->
                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-list-check mr-2"></i>
                                        Development Process
                                    </h4>

                                    <p class="text-muted">
                                        Manage the Development Process section shown on the homepage.
                                    </p>

                                    <!-- =====================================================
                                        PROCESS SECTION CONTENT
                                    ====================================================== -->
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <div class="row">
                                            <!-- SECTION LABEL -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Section Label</label>
                                                    <input
                                                        type="text"
                                                        name="process_section_label"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $homeProcessSection['section_label']
                                                            ?? 'How I Build'
                                                        ) ?>">
                                                </div>
                                            </div>

                                            <!-- SMALL TITLE -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Small Title</label>
                                                    <input
                                                        type="text"
                                                        name="process_small_title"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $homeProcessSection['small_title']
                                                            ?? 'My Project Workflow'
                                                        ) ?>">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <!-- MAIN HEADING -->
                                            <div class="col-md-8">
                                                <div class="form-group">
                                                    <label>Main Heading *</label>
                                                    <input
                                                        type="text"
                                                        name="process_heading"
                                                        class="form-control"
                                                        required
                                                        value="<?= esc(
                                                            $homeProcessSection['heading']
                                                            ?? 'My Development'
                                                        ) ?>">
                                                </div>
                                            </div>

                                            <!-- HIGHLIGHT -->
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>Highlighted Heading</label>
                                                    <input
                                                        type="text"
                                                        name="process_heading_highlight"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $homeProcessSection['heading_highlight']
                                                            ?? 'Process'
                                                        ) ?>">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea
                                                name="process_description"
                                                class="form-control"
                                                rows="5"
                                                required
                                            ><?= esc(
                                                $homeProcessSection['description']
                                                ?? 'A structured approach to transform ideas into creative, functional, and user-focused digital solutions through planning, development, and continuous improvement.'
                                            ) ?></textarea>
                                        </div>

                                        <div class="row">
                                            <!-- SERVICE TEXT -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Service Text</label>
                                                    <input
                                                        type="text"
                                                        name="process_service_text"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $homeProcessSection['service_text']
                                                            ?? 'Need more info ? Visit my services page :'
                                                        ) ?>">
                                                </div>
                                            </div>

                                            <!-- BUTTON TEXT -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Service Button Text</label>
                                                    <input
                                                        type="text"
                                                        name="process_service_button_text"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $homeProcessSection['service_button_text']
                                                            ?? 'My Services'
                                                        ) ?>">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- SERVICE LINK -->
                                        <div class="form-group">
                                            <label>Service Link</label>
                                            <input
                                                type="text"
                                                name="process_service_link"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeProcessSection['service_link']
                                                    ?? 'services.php'
                                                ) ?>">
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input
                                                    type="checkbox"
                                                    name="process_section_status"
                                                    class="form-check-input"
                                                    id="processSectionStatus"
                                                    <?= (
                                                        !$homeProcessSection ||
                                                        (int)$homeProcessSection['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>>

                                                <label
                                                    class="form-check-label"
                                                    for="processSectionStatus"
                                                    id="processSectionStatusLabel">
                                                    <?= (
                                                        !$homeProcessSection ||
                                                        (int)$homeProcessSection['status'] === 1
                                                    )
                                                        ? 'Active'
                                                        : 'Inactive'
                                                    ?>
                                                </label>
                                            </div>
                                        </div>

                                        <!-- SAVE SECTION -->
                                        <button
                                            type="submit"
                                            name="save_process_section"
                                            class="btn btn-primary mr-2"
                                        ><i class="fa-solid fa-floppy-disk mr-1"></i>Save Process Section
                                        </button>
                                    </form>

                                    <hr class="my-4">

                                    <!-- =====================================================
                                         PROCESS STEP ADD / EDIT
                                    ====================================================== -->

                                    <h5 class="font-weight-bold mb-3">
                                        <?= $editProcessStep
                                            ? 'Edit Process Step'
                                            : 'Add Process Step'
                                        ?>
                                    </h5>

                                    <form method="POST">
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= esc($csrfToken)
                                            ?>">

                                        <input
                                            type="hidden"
                                            name="process_step_id"
                                            value="<?= (int)(
                                                $editProcessStep['id'] ?? 0
                                            ) ?>">

                                        <div class="row">
                                            <!-- ICON -->
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>Icon *</label>
                                                    <input
                                                        type="text"
                                                        name="process_step_icon"
                                                        class="form-control"
                                                        required
                                                        placeholder="fal fa-laptop"
                                                        value="<?= esc(
                                                            $editProcessStep['icon']
                                                            ?? ''
                                                        ) ?>">
                                                    <small class="text-muted">Example: fal fa-laptop</small>
                                                </div>
                                            </div>

                                            <!-- TITLE -->
                                            <div class="col-md-8">
                                                <div class="form-group">
                                                    <label>Title *</label>
                                                    <input
                                                        type="text"
                                                        name="process_step_title"
                                                        class="form-control"
                                                        required
                                                        placeholder="Discuss the project"
                                                        value="<?= esc(
                                                            $editProcessStep['title']
                                                            ?? ''
                                                        ) ?>">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- SMALL TITLE -->
                                        <div class="form-group">
                                            <label>Small Title *</label>
                                            <input
                                                type="text"
                                                name="process_step_small_title"
                                                class="form-control"
                                                required
                                                placeholder="Understanding ideas and requirements."
                                                value="<?= esc(
                                                    $editProcessStep['small_title']
                                                    ?? ''
                                                ) ?>">
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>

                                            <textarea
                                                name="process_step_description"
                                                class="form-control"
                                                rows="5"
                                                required
                                                placeholder="Describe this process step..."
                                            ><?= esc(
                                                $editProcessStep['description']
                                                ?? ''
                                            ) ?></textarea>
                                        </div>

                                        <div class="row">
                                            <!-- ORDER -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Order</label>
                                                    <input
                                                        type="number"
                                                        name="process_step_sort_order"
                                                        class="form-control"
                                                        min="1"
                                                        value="<?= $editProcessStep
                                                            ? (int)$editProcessStep['sort_order']
                                                            : (count($homeProcessSteps) + 1)
                                                        ?>">
                                                </div>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Status</label>
                                                    <div class="form-check mt-2">
                                                        <input
                                                            type="checkbox"
                                                            name="process_step_status"
                                                            class="form-check-input"
                                                            id="processStepStatus"
                                                            <?= (
                                                                !$editProcessStep ||
                                                                (int)$editProcessStep['status'] === 1
                                                            )
                                                                ? 'checked'
                                                                : ''
                                                            ?>>
                                                        <label class="form-check-label" for="processStepStatus">Active</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- SAVE STEP -->
                                        <button
                                            type="submit"
                                            name="save_process_step"
                                            class="btn btn-primary mr-2">

                                            <i class="fa-solid fa-floppy-disk mr-1"></i>

                                            <?= $editProcessStep
                                                ? 'Update Process Step'
                                                : 'Add Process Step'
                                            ?>
                                        </button>

                                        <?php if ($editProcessStep): ?>
                                            <a href="portfolio-home.php" class="btn btn-light">Cancel</a>
                                        <?php endif; ?>
                                    </form>

                                    <hr class="my-4">

                                    <!-- =====================================================
                                        CURRENT PROCESS STEPS
                                    ====================================================== -->
                                    <h5 class="font-weight-bold mb-3">Current Process Steps</h5>
                                    <?php if (!$homeProcessSteps): ?>
                                        <div class="text-muted">No process steps found.</div>

                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover" id="processStepsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:45px;">#</th>
                                                        <th>Icon</th>
                                                        <th>Title</th>
                                                        <th>Small Title</th>
                                                        <th>Order</th>
                                                        <th>Status</th>
                                                        <th style="width:180px;">Actions</th>
                                                    </tr>
                                                </thead>

                                                <tbody id="sortableProcessSteps">
                                                    <?php foreach (
                                                        $homeProcessSteps
                                                        as $processStep
                                                    ): ?>

                                                        <tr class="process-step-row" data-id="<?= (int)$processStep['id'] ?>">

                                                            <!-- NUMBER -->
                                                            <td>
                                                                <strong>
                                                                    <?= (int)$processStep['sort_order'] ?>.
                                                                </strong>
                                                            </td>

                                                            <!-- ICON -->
                                                            <td>
                                                                <?php
                                                                $adminProcessIcon = trim(
                                                                    $processStep['icon'] ?? ''
                                                                );

                                                                // Admin uses Font Awesome Free.
                                                                // Convert old/pro Light prefix to Free Solid
                                                                // only for admin preview.
                                                                $adminProcessIcon = preg_replace(
                                                                    '/\bfal\b/',
                                                                    'fa-solid',
                                                                    $adminProcessIcon
                                                                );

                                                                // Also support old shorthand styles if needed.
                                                                $adminProcessIcon = preg_replace(
                                                                    '/\bfas\b/',
                                                                    'fa-solid',
                                                                    $adminProcessIcon
                                                                );

                                                                $adminProcessIcon = preg_replace(
                                                                    '/\bfar\b/',
                                                                    'fa-regular',
                                                                    $adminProcessIcon
                                                                );

                                                                $adminProcessIcon = preg_replace(
                                                                    '/\bfab\b/',
                                                                    'fa-brands',
                                                                    $adminProcessIcon
                                                                );
                                                                ?>
                                                                <i class="<?= esc($adminProcessIcon) ?>" style="font-size:20px;" aria-hidden="true"></i>
                                                            </td>

                                                            <!-- TITLE -->
                                                            <td>
                                                                <strong>
                                                                    <?= esc(
                                                                        $processStep['title']
                                                                    ) ?>
                                                                </strong>
                                                            </td>

                                                            <!-- SMALL TITLE -->
                                                            <td>
                                                                <?= esc(
                                                                    $processStep['small_title']
                                                                ) ?>
                                                            </td>

                                                            <!-- ORDER -->
                                                            <td><?= (int)$processStep['sort_order'] ?></td>

                                                            <!-- STATUS -->
                                                            <td>
                                                                <?php if (
                                                                    (int)$processStep['status'] === 1
                                                                ): ?>

                                                                    <span
                                                                        class="badge badge-success"
                                                                        style="color:#fff;
                                                                            background-color:#28a745;
                                                                            padding:7px 12px;
                                                                            font-size:12px;">Active
                                                                    </span>

                                                                <?php else: ?>
                                                                    <span
                                                                        class="badge badge-danger"
                                                                        style="
                                                                            color:#fff;
                                                                            background-color:#dc3545;
                                                                            padding:7px 12px;
                                                                            font-size:12px;">Inactive
                                                                    </span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- ACTIONS -->
                                                            <td class="crud-actions">
                                                                <!-- EDIT -->
                                                                <a
                                                                    href="portfolio-home.php?process_step_edit=<?= (int)$processStep['id'] ?>" class="btn btn-sm btn-outline-primary crud-btn crud-edit" title="Edit"><i class="fa-solid fa-pen"></i>
                                                                </a>

                                                                <!-- TOGGLE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                                                    <input type="hidden" name="process_step_id"
                                                                        value="<?= (int)$processStep['id'] ?>">

                                                                    <button
                                                                        type="submit"
                                                                        name="toggle_process_step"
                                                                        class="btn btn-sm btn-outline-warning crud-btn crud-toggle"
                                                                        title="<?= (int)$processStep['status'] === 1
                                                                            ? 'Disable'
                                                                            : 'Enable'
                                                                        ?>"><i class="fa-solid fa-power-off"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DUPLICATE -->
                                                                <form method="POST" style="display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                                                    <input type="hidden" name="process_step_id" value="<?= (int)$processStep['id'] ?>">

                                                                    <button
                                                                        type="submit"
                                                                        name="duplicate_process_step"
                                                                        class="btn btn-sm btn-outline-info crud-btn crud-duplicate"
                                                                        title="Duplicate"
                                                                    ><i class="fa-solid fa-copy"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DELETE -->
                                                                <form method="POST" style="display:inline;"
                                                                    onsubmit="return confirm('Delete this process step permanently?');">

                                                                    <input type="hidden" name="csrf_token"
                                                                        value="<?= esc($csrfToken) ?>">

                                                                    <input type="hidden" name="process_step_id"
                                                                        value="<?= (int)$processStep['id'] ?>">

                                                                    <button
                                                                        type="submit"
                                                                        name="delete_process_step"
                                                                        class="btn btn-sm btn-outline-danger crud-btn crud-delete" title="Delete"><i class="fa-solid fa-trash"></i>
                                                                    </button>
                                                                </form>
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
                    <!-- =========================================================
                        HOME PROCESS SECTION CRUD END
                    ========================================================= -->

                    <!-- =========================================================
                        HOME EDUCATION SECTION CRUD
                    ========================================================= -->
                    <div class="row mt-4">
                        <!-- =====================================================
                            EDUCATION SECTION SETTINGS
                        ====================================================== -->
                        <div class="col-lg-4">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title"><i class="fa-solid fa-graduation-cap mr-2"></i>
                                        Education Section
                                    </h4>

                                    <p class="text-muted">
                                        Manage Education section heading,
                                        description and visibility.
                                    </p>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                        <!-- SECTION LABEL -->
                                        <div class="form-group">
                                            <label>Section Label</label>
                                            <input
                                                type="text"
                                                name="education_section_label"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeEducationSection['section_label']
                                                    ?? 'Education'
                                                ) ?>"
                                                placeholder="Education">
                                        </div>

                                        <!-- SMALL TITLE -->
                                        <div class="form-group">
                                            <label>Small Title</label>

                                            <input
                                                type="text"
                                                name="education_small_title"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeEducationSection['small_title']
                                                    ?? 'Academic Background'
                                                ) ?>"
                                                placeholder="Academic Background">
                                        </div>

                                        <!-- HEADING -->
                                        <div class="form-group">
                                            <label>Main Heading *</label>

                                            <input
                                                type="text"
                                                name="education_heading"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $homeEducationSection['heading']
                                                    ?? 'My Educational'
                                                ) ?>"
                                                placeholder="My Educational">
                                        </div>

                                        <!-- HEADING HIGHLIGHT -->
                                        <div class="form-group">
                                            <label>Heading Highlight</label>

                                            <input
                                                type="text"
                                                name="education_heading_highlight"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeEducationSection[
                                                        'heading_highlight'
                                                    ]
                                                    ?? 'Journey'
                                                ) ?>"
                                                placeholder="Journey">
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>

                                            <textarea
                                                name="education_description"
                                                class="form-control"
                                                rows="4"
                                                required
                                            ><?= esc(
                                                $homeEducationSection['description']
                                                ?? ''
                                            ) ?></textarea>
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input
                                                    type="checkbox"
                                                    name="education_section_status"
                                                    class="form-check-input"
                                                    id="educationSectionStatus"
                                                    <?= (
                                                        !$homeEducationSection ||
                                                        (int)$homeEducationSection['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>>

                                                <label class="form-check-label" for="educationSectionStatus" id="educationSectionStatusLabel">
                                                    <?= (
                                                        !$homeEducationSection ||
                                                        (int)$homeEducationSection['status'] === 1
                                                    )
                                                        ? 'Active'
                                                        : 'Inactive'
                                                    ?>
                                                </label>
                                            </div>
                                        </div>

                                        <!-- SAVE -->
                                        <button
                                            type="submit"
                                            name="save_education_section"
                                            class="btn btn-primary mr-2"
                                        ><i class="fa-solid fa-floppy-disk mr-1"></i>Save Education Section
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- =====================================================
                            EDUCATION ITEM CRUD
                        ====================================================== -->

                        <div class="col-lg-8">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-school mr-2"></i>
                                        Education Items
                                    </h4>

                                    <p class="text-muted">
                                        Add, edit, duplicate, delete and reorder education records.
                                    </p>

                                    <!-- =================================================
                                        ADD / EDIT FORM
                                    ================================================== -->

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= esc($csrfToken)
                                            ?>">

                                        <input
                                            type="hidden"
                                            name="education_id"
                                            value="<?= (int)(
                                                $editEducation['id'] ?? 0
                                            ) ?>">

                                        <!-- ICON -->
                                        <div class="form-group">
                                            <label>Icon *</label>
                                            <input
                                                type="text"
                                                name="education_icon"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editEducation['icon']
                                                    ?? 'fal fa-graduation-cap'
                                                ) ?>"
                                                placeholder="fal fa-graduation-cap">

                                            <small class="text-muted">
                                                Example:
                                                fal fa-graduation-cap
                                            </small>
                                        </div>

                                        <!-- QUALIFICATION -->
                                        <div class="form-group">
                                            <label>Degree / Qualification *</label>
                                            <input
                                                type="text"
                                                name="education_qualification"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editEducation['qualification']
                                                    ?? ''
                                                ) ?>"
                                                placeholder="Bachelor of Computer Science in Engineering">
                                        </div>

                                        <div class="row">
                                            <!-- PERIOD -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Period *</label>
                                                    <input
                                                        type="text"
                                                        name="education_period"
                                                        class="form-control"
                                                        required
                                                        value="<?= esc(
                                                            $editEducation['period']
                                                            ?? ''
                                                        ) ?>"
                                                        placeholder="2024 - 2027">
                                                </div>
                                            </div>

                                            <!-- EXTRA VALUE -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Extra Value</label>.
                                                    <input
                                                        type="text"
                                                        name="education_extra_value"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $editEducation['extra_value']
                                                            ?? ''
                                                        ) ?>"
                                                        placeholder="3100">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- LOCATION -->
                                        <div class="form-group">
                                            <label>Location *</label>
                                            <input
                                                type="text"
                                                name="education_location"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editEducation['location']
                                                    ?? ''
                                                ) ?>"
                                                placeholder="Sylhet Division, Bangladesh">
                                        </div>

                                        <!-- INSTITUTION -->
                                        <div class="form-group">
                                            <label>Institution *</label>
                                            <input
                                                type="text"
                                                name="education_institution"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editEducation['institution']
                                                    ?? ''
                                                ) ?>"
                                                placeholder="Metropolitan University">
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea
                                                name="education_description_item"
                                                class="form-control"
                                                rows="5"
                                                required
                                                placeholder="Write education description..."
                                            ><?= esc(
                                                $editEducation['description']
                                                ?? ''
                                            ) ?></textarea>
                                        </div>

                                        <!-- DETAILS -->
                                        <div class="form-group">
                                            <label>Details / Bullet Points</label>
                                            <textarea
                                                name="education_details_text"
                                                class="form-control"
                                                rows="5"
                                                placeholder="One item per line"
                                            ><?= esc(
                                                $editEducation['details_text']
                                                ?? ''
                                            ) ?></textarea>
                                            <small class="text-muted">Write one item per line.</small>
                                        </div>

                                        <div class="row">
                                            <!-- ORDER -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Order</label>
                                                    <input
                                                        type="number"
                                                        name="education_sort_order"
                                                        class="form-control"
                                                        min="1"
                                                        value="<?= $editEducation
                                                            ? (int)$editEducation['sort_order']
                                                            : (count($homeEducations) + 1)
                                                        ?>">
                                                </div>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Status</label>

                                                    <div class="form-check mt-2">
                                                        <input
                                                            type="checkbox"
                                                            name="education_status"
                                                            class="form-check-input"
                                                            id="educationStatus"
                                                            <?= (
                                                                !$editEducation ||
                                                                (int)$editEducation['status'] === 1
                                                            )
                                                                ? 'checked'
                                                                : ''
                                                            ?>>
                                                        <label class="form-check-label" for="educationStatus">Active</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- SAVE -->
                                        <button
                                            type="submit"
                                            name="save_education"
                                            class="btn btn-primary mr-2"><i class="fa-solid fa-floppy-disk mr-1"></i>

                                            <?= $editEducation
                                                ? 'Update Education'
                                                : 'Add Education'
                                            ?>
                                        </button>

                                        <?php if ($editEducation): ?>
                                            <a href="portfolio-home.php"
                                                class="btn btn-light"
                                            >Cancel</a>
                                        <?php endif; ?>
                                    </form>

                                    <hr class="my-4">

                                    <!-- =================================================
                                        CURRENT EDUCATION
                                    ================================================== -->

                                    <h5 class="font-weight-bold mb-3">Current Education</h5>

                                    <?php if (!$homeEducations): ?>
                                        <div class="text-muted">No education records found.</div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover" id="educationTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:45px;">#</th>
                                                        <th>Education</th>
                                                        <th>Institution</th>
                                                        <th>Period</th>
                                                        <th>Order</th>
                                                        <th>Status</th>
                                                        <th style="width:180px;">Actions</th>
                                                    </tr>
                                                </thead>

                                                <tbody id="sortableEducations">
                                                    <?php foreach (
                                                        $homeEducations
                                                        as $education
                                                    ): ?>

                                                        <tr
                                                            class="education-row"
                                                            data-id="<?= (int)$education['id'] ?>"
                                                            draggable="true"
                                                        >

                                                            <!-- DRAG -->
                                                            <td>
                                                                <i class="fa-solid fa-grip-vertical text-muted"
                                                                    style="cursor:grab;"></i>
                                                            </td>

                                                            <!-- EDUCATION -->
                                                            <td>
                                                                <strong>
                                                                    <?= esc(
                                                                        $education['qualification']
                                                                    ) ?>
                                                                </strong>

                                                                <br>

                                                                <small class="text-muted">
                                                                    <?= esc(
                                                                        $education['location']
                                                                    ) ?>
                                                                </small>
                                                            </td>

                                                            <!-- INSTITUTION -->
                                                            <td>
                                                                <?= esc(
                                                                    $education['institution']
                                                                ) ?>
                                                            </td>

                                                            <!-- PERIOD -->
                                                            <td>
                                                                <?= esc(
                                                                    $education['period']
                                                                ) ?>
                                                            </td>

                                                            <!-- ORDER -->
                                                            <td class="education-order-cell">
                                                                <?= (int)(
                                                                    $education['sort_order']
                                                                ) ?>
                                                            </td>

                                                            <!-- STATUS -->
                                                            <td>
                                                                <?php if (
                                                                    (int)$education['status'] === 1
                                                                ): ?>

                                                                    <span
                                                                        class="badge badge-success"
                                                                        style="
                                                                            color:#fff;
                                                                            background-color:#28a745;
                                                                            padding:7px 12px;
                                                                            font-size:12px;
                                                                        "
                                                                    >Active</span>

                                                                <?php else: ?>
                                                                    <span
                                                                        class="badge badge-danger"
                                                                        style="
                                                                            color:#fff;
                                                                            background-color:#dc3545;
                                                                            padding:7px 12px;
                                                                            font-size:12px;
                                                                        "
                                                                    >Inactive</span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- ACTIONS -->
                                                            <td class="crud-actions">
                                                                <!-- EDIT -->
                                                                <a href="portfolio-home.php?education_edit=<?= (int)$education['id'] ?>"
                                                                    class="btn btn-sm btn-outline-primary crud-btn crud-edit"
                                                                    title="Edit"><i class="fa-solid fa-pen"></i>
                                                                </a>

                                                                <!-- TOGGLE -->
                                                                <form
                                                                    method="POST"
                                                                    style="display:inline;">

                                                                    <input
                                                                        type="hidden"
                                                                        name="csrf_token"
                                                                        value="<?= esc($csrfToken) ?>">

                                                                    <input
                                                                        type="hidden"
                                                                        name="education_id"
                                                                        value="<?= (int)$education['id'] ?>">

                                                                    <button
                                                                        type="submit"
                                                                        name="toggle_education"
                                                                        class="btn btn-sm btn-outline-warning crud-btn crud-toggle"
                                                                        title="<?= (
                                                                            (int)$education['status'] === 1
                                                                        )
                                                                            ? 'Disable'
                                                                            : 'Enable'
                                                                        ?>"><i class="fa-solid fa-power-off"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DUPLICATE -->
                                                                <form
                                                                    method="POST"
                                                                    style="display:inline;">

                                                                    <input
                                                                        type="hidden"
                                                                        name="csrf_token"
                                                                        value="<?= esc($csrfToken) ?>">

                                                                    <input
                                                                        type="hidden"
                                                                        name="education_id"
                                                                        value="<?= (int)$education['id'] ?>">

                                                                    <button
                                                                        type="submit"
                                                                        name="duplicate_education"
                                                                        class="btn btn-sm btn-outline-info crud-btn crud-duplicate"
                                                                        title="Duplicate"><i class="fa-solid fa-copy"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DELETE -->
                                                                <form
                                                                    method="POST"
                                                                    style="display:inline;"
                                                                    onsubmit="return confirm('Delete this education permanently?');">

                                                                    <input
                                                                        type="hidden"
                                                                        name="csrf_token"
                                                                        value="<?= esc($csrfToken) ?>">

                                                                    <input
                                                                        type="hidden"
                                                                        name="education_id"
                                                                        value="<?= (int)$education['id'] ?>">

                                                                    <button
                                                                        type="submit" name="delete_education" class="btn btn-sm btn-outline-danger crud-btn crud-delete"
                                                                        title="Delete"><i class="fa-solid fa-trash"></i>
                                                                    </button>
                                                                </form>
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
                    <!-- =========================================================
                         HOME EDUCATION SECTION CRUD END
                    ========================================================= -->

                    <!-- =========================================================
                        HOME SKILLS SECTION CRUD
                    ========================================================= -->

                    <div class="row mt-4" id="homeSkillsSection">

                        <!-- =====================================================
                            SKILLS SECTION SETTINGS
                        ====================================================== -->

                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-bolt mr-2"></i>Skills Section
                                    </h4>

                                    <p class="text-muted">
                                        Manage Skills section heading,
                                        description and visibility.
                                    </p>

                                    <form method="POST" enctype="multipart/form-data">
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= esc($csrfToken) ?>"
                                        >

                                        <!-- SECTION LABEL -->
                                        <div class="form-group">
                                            <label>Section Label</label>
                                            <input
                                                type="text"
                                                name="skills_section_label"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeSkillsSection['section_label']
                                                    ?? 'Skills'
                                                ) ?>"
                                                placeholder="Skills"
                                            >
                                        </div>

                                        <!-- SMALL TITLE -->
                                        <div class="form-group">
                                            <label>Small Title</label>
                                            <input type="text" name="skills_small_title"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeSkillsSection['small_title']
                                                    ?? 'My Skills'
                                                ) ?>"
                                                placeholder="My Skills">
                                        </div>

                                        <!-- HEADING -->
                                        <div class="form-group">
                                            <label>Main Heading *</label>
                                            <input
                                                type="text"
                                                name="skills_heading"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $homeSkillsSection['heading']
                                                    ?? 'My Creative Development and Design Skills'
                                                ) ?>"
                                            >
                                        </div>

                                        <!-- HIGHLIGHT -->
                                        <div class="form-group">
                                            <label>Heading Highlight</label>
                                            <input
                                                type="text"
                                                name="skills_heading_highlight"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeSkillsSection['heading_highlight']
                                                    ?? 'Design Skills'
                                                ) ?>"
                                            >
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea
                                                name="skills_description"
                                                class="form-control"
                                                rows="6"
                                                required
                                            ><?= esc(
                                                $homeSkillsSection['description']
                                                ?? ''
                                            ) ?></textarea>
                                        </div>

                                        <!-- SKILLS SECTION IMAGE -->
                                        <div class="form-group">
                                            <label>Section Image</label>
                                            <?php if (!empty($homeSkillsSection['image'])): ?>
                                                <div class="mb-3">
                                                    <img
                                                        src="../<?= esc($homeSkillsSection['image']) ?>"
                                                        alt="Skills Section Image"
                                                        style="
                                                            width: 100%;
                                                            max-width: 500px;
                                                            height: 280px;
                                                            object-fit: cover;
                                                            border-radius: 8px;
                                                            border: 1px solid #ddd;
                                                        "
                                                    >
                                                </div>
                                            <?php endif; ?>
                                            <input
                                                type="file"
                                                name="skills_image"
                                                class="form-control"
                                                accept="image/jpeg,image/png,image/webp"
                                            >

                                            <small class="text-muted">JPG, PNG or WEBP. Maximum 5MB.</small>
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input
                                                    type="checkbox"
                                                    name="skills_section_status"
                                                    class="form-check-input"
                                                    id="skillsSectionStatus"
                                                    <?= (
                                                        !$homeSkillsSection ||
                                                        (int)$homeSkillsSection['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>
                                                >

                                                <label
                                                    class="form-check-label"
                                                    for="skillsSectionStatus"
                                                    id="skillsSectionStatusLabel"
                                                >
                                                    <?= (
                                                        !$homeSkillsSection ||
                                                        (int)$homeSkillsSection['status'] === 1
                                                    )
                                                        ? 'Active'
                                                        : 'Inactive'
                                                    ?>
                                                </label>
                                            </div>
                                        </div>

                                        <button
                                            type="submit"
                                            name="save_skills_section"
                                            class="btn btn-primary"><i class="fa-solid fa-floppy-disk mr-1"></i>
                                            Save Skills Section
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- =====================================================
                         SKILL GROUPS
                        ====================================================== -->

                        <div class="col-lg-12 skill-groups-column">
                            <div class="card skill-groups-card" id="skillGroupsPanel">
                                <div class="card-body skill-groups-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-layer-group mr-2"></i>
                                        Skill Groups
                                    </h4>

                                    <p class="text-muted">
                                        Manage Design, Developer and Language skill groups.
                                    </p>

                                    <form method="POST" class="skill-group-editor-form">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input
                                            type="hidden"
                                            name="skill_group_id"
                                            value="<?= (int)($editSkillGroup['id'] ?? 0) ?>"
                                        >

                                        <div class="skill-group-grid">
                                            <div class="skill-field">
                                                <label for="skillGroupName">Group Name *</label>
                                                <input
                                                    id="skillGroupName"
                                                    type="text"
                                                    name="skill_group_name"
                                                    class="form-control"
                                                    required
                                                    value="<?= esc($editSkillGroup['group_name'] ?? '') ?>"
                                                    placeholder="Design Skills"
                                                >
                                            </div>

                                            <div class="skill-field">
                                                <label for="skillGroupNumber">Number</label>
                                                <input
                                                    id="skillGroupNumber"
                                                    type="number"
                                                    name="skill_group_number"
                                                    class="form-control"
                                                    min="1"
                                                    value="<?= (int)($editSkillGroup['group_number'] ?? (count($homeSkillGroups) + 1)) ?>"
                                                >
                                            </div>

                                            <div class="skill-field">
                                                <label for="skillGroupOrder">Order</label>
                                                <input
                                                    id="skillGroupOrder"
                                                    type="number"
                                                    name="skill_group_sort_order"
                                                    class="form-control"
                                                    min="0"
                                                    value="<?= (int)($editSkillGroup['sort_order'] ?? (count($homeSkillGroups) + 1)) ?>"
                                                >
                                            </div>
                                        </div>

                                        <div class="skill-field">
                                            <label for="skillGroupLayout">Layout</label>
                                            <select
                                                id="skillGroupLayout"
                                                name="skill_group_layout"
                                                class="form-control"
                                            >
                                                <option
                                                    value="pie"
                                                    <?= (($editSkillGroup['layout_type'] ?? 'pie') === 'pie') ? 'selected' : '' ?>
                                                >
                                                    Pie Chart
                                                </option>
                                                <option
                                                    value="bar"
                                                    <?= (($editSkillGroup['layout_type'] ?? '') === 'bar') ? 'selected' : '' ?>
                                                >
                                                    Progress Bar
                                                </option>
                                            </select>
                                        </div>

                                        <div class="skill-field">
                                            <label for="skillGroupDescription">Description *</label>
                                            <textarea
                                                id="skillGroupDescription"
                                                name="skill_group_description"
                                                class="form-control"
                                                rows="4"
                                                required
                                                placeholder="Describe this skill group..."
                                            ><?= esc($editSkillGroup['description'] ?? '') ?></textarea>
                                        </div>

                                        <div class="skill-group-status-row">
                                            <label for="skillGroupStatus" class="skill-status-title">
                                                Status
                                            </label>

                                            <div class="form-check skill-status-check">
                                                <input
                                                    type="checkbox"
                                                    name="skill_group_status"
                                                    class="form-check-input"
                                                    id="skillGroupStatus"
                                                    <?= (
                                                        !$editSkillGroup ||
                                                        (int)$editSkillGroup['status'] === 1
                                                    ) ? 'checked' : '' ?>
                                                >
                                                <label
                                                    class="form-check-label"
                                                    for="skillGroupStatus"
                                                    id="skillGroupStatusLabel"
                                                >
                                                    <?= (
                                                        !$editSkillGroup ||
                                                        (int)$editSkillGroup['status'] === 1
                                                    ) ? 'Active' : 'Inactive' ?>
                                                </label>
                                            </div>
                                        </div>

                                        <div class="skill-group-submit-row">
                                            <button
                                                type="submit"
                                                name="save_skill_group"
                                                class="btn btn-primary mr-2"
                                            >
                                                <i class="fa-solid fa-floppy-disk mr-1"></i>
                                                <?= $editSkillGroup ? 'Update Skill Group' : 'Add Skill Group' ?>
                                            </button>

                                            <?php if ($editSkillGroup): ?>
                                                <a
                                                    href="portfolio-home.php"
                                                    class="btn btn-secondary"
                                                >
                                                    Cancel
                                                </a>
                                            <?php endif; ?>
                                        </div>

                                    </form>

                                    <hr>

                                    <?php if (!empty($homeSkillGroups)): ?>
                                        <div class="skill-groups-table-wrap">
                                            <table class="table table-bordered skill-groups-table">
                                                <thead>
                                                    <tr>
                                                        <th>ID</th>
                                                        <th>#</th>
                                                        <th>Group Name</th>
                                                        <th>Description</th>
                                                        <th>Layout</th>
                                                        <th>Order</th>
                                                        <th>Status</th>
                                                        <th>Created At</th>
                                                        <th>Updated At</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>

                                                <tbody id="sortableSkillGroups">
                                                    <?php foreach ($homeSkillGroups as $group): ?>
                                                        <tr class="skill-group-row" data-id="<?= (int)$group['id'] ?>">

                                                            <!-- DB: id -->
                                                            <td><?= (int)$group['id'] ?></td>

                                                            <!-- DB: group_number -->
                                                            <td>
                                                                <i class="fa-solid fa-grip-vertical mr-2"
                                                                    style="cursor:move;"></i>
                                                                <?= (int)$group['group_number'] ?>
                                                            </td>

                                                            <!-- DB: group_name -->
                                                            <td>
                                                                <strong>
                                                                    <?= esc($group['group_name']) ?>
                                                                </strong>
                                                            </td>

                                                            <!-- DB: description -->
                                                            <td class="skill-group-description-cell">
                                                                <?= nl2br(esc($group['description'])) ?>
                                                            </td>

                                                            <!-- DB: layout_type -->
                                                            <td>
                                                                <?=
                                                                $group['layout_type'] === 'bar'
                                                                    ? 'Progress Bar'
                                                                    : 'Pie Chart'
                                                                ?>
                                                            </td>

                                                            <!-- DB: sort_order -->
                                                            <td>
                                                                <?= (int)$group['sort_order'] ?>
                                                            </td>

                                                            <!-- DB: status -->
                                                            <td>
                                                                <?php if ((int)$group['status'] === 1): ?>
                                                                    <span class="badge badge-success">
                                                                        Active
                                                                    </span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-secondary">
                                                                        Inactive
                                                                    </span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- DB: created_at -->
                                                            <td class="skill-group-date-cell"><?= esc($group['created_at'] ?? '') ?></td>

                                                            <!-- DB: updated_at -->
                                                            <td class="skill-group-date-cell"><?= esc($group['updated_at'] ?? '') ?></td>

                                                            <!-- CRUD actions -->
                                                            <td>
                                                                <div class="crud-actions">
                                                                    <a href="portfolio-home.php?skill_group_edit=<?= (int)$group['id'] ?>" class="btn btn-sm btn-outline-primary crud-btn crud-edit" title="Edit"><i class="fa-solid fa-pen"></i>
                                                                    </a>

                                                                    <form method="POST">
                                                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                        <input type="hidden" name="skill_group_id"
                                                                            value="<?= (int)$group['id'] ?>">

                                                                        <button type="submit" name="toggle_skill" class="btn btn-sm btn-outline-warning crud-btn crud-toggle" title="Enable / Disable"><i class="fa-solid fa-power-off"></i></button>
                                                                    </form>

                                                                    <form method="POST">
                                                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                        <input type="hidden" name="skill_group_id" value="<?= (int)$group['id'] ?>">

                                                                        <button type="submit" name="duplicate_skill"
                                                                            class="btn btn-sm btn-outline-info crud-btn crud-duplicate" title="Duplicate"><i class="fa-solid fa-copy"></i>
                                                                        </button>
                                                                    </form>

                                                                    <form method="POST" onsubmit="return confirm('Delete this skill group and all its skills?');">

                                                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                                                        <input type="hidden" name="skill_group_id"
                                                                            value="<?= (int)$group['id'] ?>">

                                                                        <button type="submit" name="delete_skill" class="btn btn-sm btn-outline-danger crud-btn crud-delete" title="Delete"><i class="fa-solid fa-trash"></i>
                                                                        </button>
                                                                    </form>
                                                                </div>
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

                    <!-- =========================================================
                         SKILLS ITEMS CRUD
                    ========================================================= -->
                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card" id="skillItemsCard">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-chart-simple mr-2"></i>
                                        Skill Items
                                    </h4>
                                    <p class="text-muted">
                                        Add, edit, duplicate, activate/deactivate,
                                        delete and reorder individual skills.
                                    </p>

                                    <!-- ADD / EDIT SKILL -->
                                    <form method="POST">

                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input type="hidden" name="skill_id" value="<?= (int)($editSkill['id'] ?? 0) ?>">

                                        <div class="row skill-items-form-row">
                                            <!-- GROUP -->
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Skill Group *</label>
                                                    <select name="skill_group_id" class="form-control" required style="padding: 16px;">
                                                        <option value="">Select Group</option>
                                                        <?php foreach ($homeSkillGroups as $group): ?>
                                                            <option
                                                                value="<?= (int)$group['id'] ?>"
                                                                <?= ((int)($editSkill['group_id'] ?? 0) === (int)$group['id']) ? 'selected' : '' ?>
                                                            >
                                                                <?= esc($group['group_name']) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>

                                            <!-- SKILL NAME -->
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>Skill Name *</label>
                                                    <input type="text" name="skill_name" class="form-control" required value="<?= esc($editSkill['skill_name'] ?? '') ?>"placeholder="UI/UX Design">
                                                </div>
                                            </div>

                                            <!-- PERCENTAGE -->
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Percentage *</label>
                                                    <div class="input-group">
                                                        <input type="number" name="skill_percentage" class="form-control skill-percentage-input" required min="0" max="100" step="1" value="<?= (int)($editSkill['percentage'] ?? 0) ?>" placeholder="85">
                                                        <div class="input-group-append">
                                                            <span class="input-group-text" style="padding: 22px;">%</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- ORDER -->
                                            <div class="col-md-1">
                                                <div class="form-group">
                                                    <label>Order</label>
                                                    <input type="number" name="skill_sort_order" class="form-control" min="0" value="<?= (int)($editSkill['sort_order'] ?? 1) ?>">
                                                </div>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Status</label>
                                                    <div class="form-check mt-2">

                                                        <input type="checkbox" name="skill_status" class="form-check-input" id="skillStatus" <?= (!$editSkill || (int)$editSkill['status'] === 1) ? 'checked' : '' ?>>

                                                        <label class="form-check-label" for="skillStatus" id="skillStatusLabel"><?= (!$editSkill || (int)$editSkill['status'] === 1) ? 'Active' : 'Inactive' ?>
                                                        </label>

                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <button type="submit" name="save_skill" class="btn btn-primary mr-2">
                                            <i class="fa-solid fa-floppy-disk mr-1"></i>
                                            <?= $editSkill ? 'Update Skill' : 'Add Skill' ?>
                                        </button>

                                        <?php if ($editSkill): ?>
                                            <a href="portfolio-home.php" class="btn btn-secondary">Cancel</a>
                                        <?php endif; ?>

                                    </form>

                                    <hr>

                                    <!-- =====================================================
                                         SKILLS TABLE
                                         DB COLUMNS:
                                         id, group_id, skill_name, percentage,
                                         sort_order, status, created_at, updated_at
                                    ====================================================== -->

                                    <?php if (!empty($homeSkills)): ?>

                                        <div class="skill-items-table-wrap">

                                            <table class="table table-bordered table-hover skill-items-table">

                                                <thead>
                                                    <tr>
                                                        <th>ID</th>
                                                        <th>Group ID</th>
                                                        <th>Group</th>
                                                        <th>Skill Name</th>
                                                        <th>Percentage</th>
                                                        <th>Sort Order</th>
                                                        <th>Status</th>
                                                        <th>Created At</th>
                                                        <th>Updated At</th>
                                                        <th class="skill-items-actions">Actions</th>
                                                    </tr>
                                                </thead>

                                                <tbody id="sortableSkills">

                                                    <?php foreach ($homeSkills as $skill): ?>

                                                        <tr class="skill-row" data-id="<?= (int)$skill['id'] ?>">

                                                            <!-- DB: id -->
                                                            <td>
                                                                <i
                                                                    class="fa-solid fa-grip-vertical mr-1"
                                                                    style="cursor:move;"
                                                                    title="Drag to reorder"
                                                                ></i>
                                                                <?= (int)$skill['id'] ?>
                                                            </td>

                                                            <!-- DB: group_id -->
                                                            <td><?= (int)$skill['group_id'] ?></td>

                                                            <!-- GROUP NAME -->
                                                            <td><?= esc($skill['group_name']) ?></td>

                                                            <!-- DB: skill_name -->
                                                            <td><strong><?= esc($skill['skill_name']) ?></strong></td>

                                                            <!-- DB: percentage -->
                                                            <td><span class="percentage-badge"><?= (int)$skill['percentage'] ?>%</span></td>

                                                            <!-- DB: sort_order -->
                                                            <td><?= (int)$skill['sort_order'] ?></td>

                                                            <!-- DB: status -->
                                                            <td>
                                                                <?php if ((int)$skill['status'] === 1): ?>
                                                                    <span class="badge badge-success">Active</span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-secondary">Inactive</span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- DB: created_at -->
                                                            <td><?= esc($skill['created_at'] ?? '') ?></td>

                                                            <!-- DB: updated_at -->
                                                            <td><?= esc($skill['updated_at'] ?? '') ?></td>

                                                            <!-- ACTIONS -->
                                                            <td class="skill-items-actions">

                                                                <!-- EDIT -->
                                                                <a href="portfolio-home.php?skill_edit=<?= (int)$skill['id'] ?>"
                                                                    class="btn btn-sm btn-outline-primary mb-1" title="Edit">
                                                                    <i class="fa-solid fa-pen"></i>
                                                                </a>

                                                                <!-- TOGGLE -->
                                                                <form method="POST">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="skill_id" value="<?= (int)$skill['id'] ?>">
                                                                    <button type="submit" name="toggle_skill" class="btn btn-sm btn-outline-warning mb-1" title="Enable / Disable"><i class="fa-solid fa-power-off"></i>
                                                                    </button>
                                                                </form>

                                                                <!-- DUPLICATE -->
                                                                <form method="POST">
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="skill_id" value="<?= (int)$skill['id'] ?>">

                                                                    <button type="submit" name="duplicate_skill" class="btn btn-sm btn-outline-info mb-1" title="Duplicate"><i class="fa-solid fa-copy"></i></button>
                                                                </form>

                                                                <!-- DELETE -->
                                                                <form
                                                                    method="POST"
                                                                    onsubmit="return confirm('Delete this skill permanently?');"
                                                                >
                                                                    <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                                                    <input type="hidden" name="skill_id" value="<?= (int)$skill['id'] ?>">
                                                                    <button
                                                                        type="submit"
                                                                        name="delete_skill"
                                                                        class="btn btn-sm btn-outline-danger mb-1"
                                                                        title="Delete"
                                                                    >
                                                                        <i class="fa-solid fa-trash"></i>
                                                                    </button>
                                                                </form>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else: ?>
                                        <div class="alert alert-info">No skills found. Add your first skill above.</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- =========================================================
                        HOME SKILLS SECTION CRUD END
                    ========================================================= -->

                    <!-- =========================================================
                        HOME FEATURED PROJECTS SECTION CONTENT
                    ========================================================= -->

                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-star mr-2"></i>
                                        Featured Projects Section Content
                                    </h4>
                                    <p class="text-muted">
                                        Manage the heading, description and button of the homepage Featured Projects section.
                                    </p>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">

                                        <!-- SECTION LABEL -->
                                        <div class="form-group">
                                            <label>Section Label</label>
                                            <input
                                                type="text"
                                                name="featured_section_label"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeFeaturedSection['section_label']
                                                    ?? 'Projects'
                                                ) ?>"
                                                placeholder="Projects">
                                        </div>

                                        <!-- SMALL TITLE -->
                                        <div class="form-group">
                                            <label>Small Title *</label>
                                            <input
                                                type="text"
                                                name="featured_small_title"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $homeFeaturedSection['small_title']
                                                    ?? 'My Featured Projects'
                                                ) ?>"
                                                placeholder="My Featured Projects">
                                        </div>

                                        <!-- DESCRIPTION -->
                                        <div class="form-group">
                                            <label>Description *</label>
                                            <textarea
                                                name="featured_section_description"
                                                class="form-control"
                                                rows="5"
                                                required
                                                placeholder="A collection of my selected works..."
                                            ><?= esc(
                                                $homeFeaturedSection['description']
                                                ?? ''
                                            ) ?></textarea>
                                        </div>

                                        <!-- BUTTON TEXT -->
                                        <div class="form-group">
                                            <label>Button Text *</label>
                                            <input
                                                type="text"
                                                name="featured_button_text"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $homeFeaturedSection['button_text']
                                                    ?? 'My Portfolio'
                                                ) ?>"
                                                placeholder="My Portfolio">
                                        </div>

                                        <!-- BUTTON LINK -->
                                        <div class="form-group">
                                            <label>Button Link</label>
                                            <input
                                                type="text"
                                                name="featured_button_link"
                                                class="form-control"
                                                value="<?= esc(
                                                    $homeFeaturedSection['button_link']
                                                    ?? 'portfolio.php'
                                                ) ?>"
                                                placeholder="portfolio.php">
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="featured-status-switch">
                                                <input
                                                    type="checkbox"
                                                    name="featured_section_status"
                                                    id="featuredSectionStatus"
                                                    <?= (
                                                        !$homeFeaturedSection ||
                                                        (int)$homeFeaturedSection['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>>

                                                <label for="featuredSectionStatus" class="featured-switch">
                                                    <span class="featured-switch-slider"></span>
                                                </label>

                                                <span class="featured-status-label" id="featuredSectionStatusLabel">
                                                    <?= (
                                                        !$homeFeaturedSection ||
                                                        (int)$homeFeaturedSection['status'] === 1
                                                    )
                                                        ? 'Active'
                                                        : 'Inactive'
                                                    ?>
                                                </span>
                                            </div>
                                        </div>

                                        <!-- SAVE -->
                                        <button type="submit" name="save_featured_section" class="btn btn-primary"><i class="fa-solid fa-floppy-disk mr-1"></i>Save Featured Section
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- =========================================================
                        HOME FEATURED PROJECTS SECTION CONTENT END
                    ========================================================= -->

                    <!-- =========================================================
                        HOME FEATURED PROJECTS CRUD
                    ========================================================= -->
                    <div class="row mt-4">
                        <!-- =====================================================
                            ADD / EDIT FEATURED PROJECT
                        ====================================================== -->
                        <div class="col-lg-4">
                            <div class="card mb-4">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-star mr-2"></i>
                                        <?= $editFeaturedProject
                                            ? 'Edit Featured Project'
                                            : 'Add Featured Project'
                                        ?>
                                    </h4>

                                    <p class="text-muted">Manage the featured projects displayed on the homepage.</p>

                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <input type="hidden" name="featured_project_id"
                                            value="<?= (int)($editFeaturedProject['id'] ?? 0
                                            ) ?>">

                                        <!-- CATEGORY ONE -->
                                        <div class="form-group">
                                            <label>Category One *</label>
                                            <input
                                                type="text"
                                                name="featured_category_one"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editFeaturedProject['category_one']
                                                    ?? ''
                                                ) ?>" placeholder="Web Development">
                                        </div>

                                        <!-- CATEGORY TWO -->
                                        <div class="form-group">
                                            <label>Category Two</label>
                                            <input
                                                type="text"
                                                name="featured_category_two"
                                                class="form-control"
                                                value="<?= esc(
                                                    $editFeaturedProject['category_two']
                                                    ?? ''
                                                ) ?>"
                                                placeholder="UI/UX Design">
                                        </div>

                                        <!-- TITLE -->
                                        <div class="form-group">
                                            <label>Project Title *</label>
                                            <input
                                                type="text"
                                                name="featured_title"
                                                class="form-control"
                                                required
                                                value="<?= esc(
                                                    $editFeaturedProject['title']
                                                    ?? ''
                                                ) ?>"placeholder="E-Commerce Website">
                                        </div>

                                        <!-- PROJECT LINK -->
                                        <div class="form-group">
                                            <label>Project Link</label>
                                            <input
                                                type="text"
                                                name="featured_project_link"
                                                class="form-control"
                                                value="<?= esc(
                                                    $editFeaturedProject['project_link']
                                                    ?? 'portfolio.php'
                                                ) ?>"placeholder="portfolio.php">
                                        </div>

                                        <!-- IMAGE -->
                                        <div class="form-group">
                                            <label>
                                                Project Image
                                                <?php if (!$editFeaturedProject): ?>
                                                    *
                                                <?php else: ?>
                                                    <small class="text-muted">
                                                        (optional on edit)
                                                    </small>
                                                <?php endif; ?>
                                            </label>

                                            <input
                                                type="file"
                                                name="featured_image"
                                                class="form-control"
                                                accept="image/jpeg,image/png,image/webp"
                                                <?= !$editFeaturedProject
                                                    ? 'required'
                                                    : ''
                                                ?>>
                                            <small class="text-muted">JPG, PNG or WEBP. Maximum 5MB.</small>
                                            <?php if (
                                                !empty(
                                                    $editFeaturedProject['image']
                                                )
                                            ): ?>

                                                <div class="mt-3">
                                                    <p class="mb-1">Current Image:</p>
                                                    <img src="../<?= esc(
                                                        $editFeaturedProject['image']) ?>" alt="Current project" style="width:100%; max-width:250px; height:140px; object-fit:cover; border-radius:6px; border:1px solid #ddd;">
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- POPUP TYPE -->
                                        <div class="form-group">
                                            <label>Popup Type</label>
                                            <select style="padding: 15px; font-size: 15px;" name="featured_popup_type" class="form-control">

                                                <option
                                                    value="image"
                                                    <?= (
                                                        ($editFeaturedProject['popup_type']
                                                            ?? 'image') === 'image'
                                                    )
                                                        ? 'selected'
                                                        : ''
                                                    ?>>Image
                                                </option>

                                                <option
                                                    value="video"
                                                    <?= (
                                                        ($editFeaturedProject['popup_type']
                                                            ?? '') === 'video'
                                                    )
                                                        ? 'selected'
                                                        : ''
                                                    ?>>Video
                                                </option>
                                            </select>
                                        </div>

                                        <?php if (false): ?>
                                            <!-- POPUP LINK - ARCHIVED FOR FUTURE USE -->
                                            <div class="form-group">
                                                <label>Popup Link</label>

                                                <input
                                                    type="text"
                                                    name="featured_popup_link"
                                                    class="form-control"
                                                    value="<?= esc(
                                                        $editFeaturedProject['popup_link']
                                                        ?? ''
                                                    ) ?>" placeholder="https://example.com/video">
                                            </div>
                                        <?php endif; ?>

                                        <!-- SORT ORDER -->
                                        <div class="form-group">
                                            <label>Sort Order</label>
                                            <input
                                                type="number"
                                                name="featured_sort_order"
                                                class="form-control"
                                                min="0"
                                                value="<?= (int)(
                                                    $editFeaturedProject['sort_order']
                                                    ?? 0
                                                ) ?>">
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input type="checkbox" name="featured_status" class="form-check-input" id="featured_status" value="1"
                                                    <?= (
                                                        !isset($editFeaturedProject['status'])
                                                        ||
                                                        (int)$editFeaturedProject['status'] === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>>

                                                <label class="form-check-label" for="featured_status" id="featuredStatusLabel">
                                                    <?= (
                                                        !isset($editFeaturedProject['status'])
                                                        ||
                                                        (int)$editFeaturedProject['status'] === 1
                                                    )
                                                        ? 'Active'
                                                        : 'Inactive'
                                                    ?>
                                                </label>
                                            </div>
                                        </div>

                                        <!-- BUTTONS -->
                                        <div class="mt-3">
                                            <button type="submit" name="save_featured_project" class="btn btn-primary">
                                                <i class="fa-solid fa-save mr-1"></i>
                                                <?= $editFeaturedProject
                                                    ? 'Update Project'
                                                    : 'Add Project'
                                                ?>
                                            </button>
                                            <?php if ($editFeaturedProject): ?>
                                                <a href="portfolio-home.php" class="btn btn-secondary">Cancel</a>
                                            <?php endif; ?>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- =====================================================
                             FEATURED PROJECT LIST
                        ====================================================== -->

                        <div class="col-lg-8">
                            <div class="card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <div>
                                            <h4 class="card-title mb-1">
                                                <i class="fa-solid fa-layer-group mr-2"></i>
                                                Featured Projects
                                            </h4>

                                            <p class="text-muted mb-0">
                                                Drag projects to change their display order.
                                            </p>
                                        </div>

                                        <span class="badge badge-primary">
                                            <?= count(
                                                $homeFeaturedProjects
                                            ) ?>
                                        </span>
                                    </div>

                                    <?php if (
                                        empty($homeFeaturedProjects)
                                    ): ?>

                                        <div class="text-center py-5">
                                            <i class="fa-solid fa-folder-open"
                                                style="font-size:42px; color:#aaa;"></i>
                                            <p class="text-muted mt-3 mb-0">No featured projects found.</p>
                                        </div>
                                    <?php else: ?>
                                        <div id="featured-project-list">
                                            <?php foreach (
                                                $homeFeaturedProjects
                                                as $project
                                            ): ?>

                                                <div
                                                    class="border rounded p-3 mb-3 featured-project-item"
                                                    data-id="<?= (int)(
                                                        $project['id']
                                                    ) ?>">
                                                    <div class="row align-items-center">
                                                        <!-- DRAG -->
                                                        <div class="col-auto">
                                                            <i class="fa-solid fa-grip-vertical text-muted"
                                                                style=" cursor:grab; font-size:18px;" title="Drag to reorder"></i>
                                                        </div>

                                                        <!-- IMAGE -->
                                                        <div class="col-md-3">
                                                            <?php if (
                                                                !empty(
                                                                    $project['image']
                                                                )
                                                            ): ?>

                                                                <img src="../<?= esc(
                                                                    $project['image']
                                                                ) ?>"
                                                                    alt="<?= esc(
                                                                        $project['title']
                                                                    ) ?>"
                                                                    style="
                                                                        width:100%;
                                                                        height:100px;
                                                                        object-fit:cover;
                                                                        border-radius:5px;
                                                                ">

                                                            <?php else: ?>
                                                                <div
                                                                    class="bg-light d-flex align-items-center justify-content-center"
                                                                    style="
                                                                        height:100px;
                                                                        border-radius:5px;
                                                                    "
                                                                ><i class="fa-solid fa-image text-muted"></i>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>

                                                        <!-- DETAILS -->
                                                        <div class="col-md-5">
                                                            <div class="mb-1">
                                                                <?php if (
                                                                    !empty(
                                                                        $project['category_one']
                                                                    )
                                                                ): ?>

                                                                    <span class="badge badge-info">
                                                                        <?= esc(
                                                                            $project['category_one']
                                                                        ) ?>
                                                                    </span>
                                                                <?php endif; ?>
                                                                <?php if (
                                                                    !empty(
                                                                        $project['category_two']
                                                                    )
                                                                ): ?>

                                                                    <span class="badge badge-secondary">
                                                                        <?= esc(
                                                                            $project['category_two']
                                                                        ) ?>
                                                                    </span>
                                                                <?php endif; ?>
                                                            </div>

                                                            <h5 class="mb-1">
                                                                <?= esc(
                                                                    $project['title']
                                                                ) ?>
                                                            </h5>

                                                            <small class="text-muted">
                                                                Order:
                                                                <?= (int)(
                                                                    $project['sort_order']
                                                                ) ?>
                                                            </small>

                                                            <div class="mt-2">
                                                                <?php if (
                                                                    (int)$project['status'] === 1
                                                                ): ?>
                                                                    <span class="badge badge-success">Active</span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-danger">Inactive</span>
                                                                <?php endif; ?>
                                                                <span class="badge badge-light">
                                                                    <?= esc(
                                                                        $project['popup_type']
                                                                        ?? 'image'
                                                                    ) ?>
                                                                </span>
                                                            </div>
                                                        </div>

                                                        <!-- ACTIONS -->
                                                        <div class="col-md-3 text-md-right mt-3 mt-md-0">
                                                            <!-- EDIT -->
                                                            <a
                                                                href="portfolio-home.php?featured_project_edit=<?= (int)(
                                                                    $project['id']
                                                                ) ?>"
                                                                class="btn btn-sm btn-primary mb-1"
                                                                title="Edit"
                                                            ><i class="fa-solid fa-pen"></i>
                                                            </a>

                                                            <!-- TOGGLE -->
                                                            <form method="POST"
                                                                class="d-inline">

                                                                <input
                                                                    type="hidden"
                                                                    name="csrf_token"
                                                                    value="<?= esc(
                                                                        $csrfToken
                                                                    ) ?>">

                                                                <input
                                                                    type="hidden"
                                                                    name="featured_project_id"
                                                                    value="<?= (int)(
                                                                        $project['id']
                                                                    ) ?>">

                                                                <button
                                                                    type="submit"
                                                                    name="toggle_featured_project"
                                                                    class="btn btn-sm btn-warning mb-1"
                                                                    title="Toggle Status"
                                                                ><i class="fa-solid fa-power-off"></i>
                                                                </button>

                                                            </form>

                                                            <!-- DUPLICATE -->
                                                            <form method="POST" class="d-inline">
                                                                <input
                                                                    type="hidden"
                                                                    name="csrf_token"
                                                                    value="<?= esc(
                                                                        $csrfToken
                                                                    ) ?>">

                                                                <input
                                                                    type="hidden"
                                                                    name="featured_project_id"
                                                                    value="<?= (int)(
                                                                        $project['id']
                                                                    ) ?>">

                                                                <button
                                                                    type="submit"
                                                                    name="duplicate_featured_project"
                                                                    class="btn btn-sm btn-info mb-1"
                                                                    title="Duplicate"
                                                                ><i class="fa-solid fa-copy"></i>
                                                                </button>
                                                            </form>

                                                            <!-- DELETE -->
                                                            <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this featured project?');">

                                                                <input
                                                                    type="hidden"
                                                                    name="csrf_token"
                                                                    value="<?= esc(
                                                                        $csrfToken
                                                                    ) ?>">

                                                                <input
                                                                    type="hidden"
                                                                    name="featured_project_id"
                                                                    value="<?= (int)(
                                                                        $project['id']
                                                                    ) ?>">

                                                                <button
                                                                    type="submit"
                                                                    name="delete_featured_project"
                                                                    class="btn btn-sm btn-danger mb-1"
                                                                    title="Delete"
                                                                ><i class="fa-solid fa-trash"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php
                    /* =========================================================
                       ARCHIVED: TESTIMONIALS & CLIENT LOGOS ADMIN UI
                       Change false to true to restore.
                    ========================================================= */
                    if (false):
                    ?>
                        <!-- =========================================================
                            HOME TESTIMONIALS SECTION SETTINGS
                        ========================================================= -->

                        <div class="row mb-4">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <h4 class="card-title">
                                            <i class="fa fa-quote-left mr-2"></i>
                                            HOME TESTIMONIALS SECTION
                                        </h4>

                                        <p class="text-muted">
                                            Manage testimonial section heading and description.
                                        </p>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                            <div class="row">
                                                <!-- SECTION LABEL -->
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Section Subtitle *</label>
                                                        <input
                                                            type="text"
                                                            name="testimonials_section_label"
                                                            class="form-control"
                                                            required
                                                            value="<?= esc($homeTestimonialsSection['section_label'] ?? '') ?>"
                                                            placeholder="Testimonials">
                                                    </div>
                                                </div>

                                                <!-- SMALL TITLE -->
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Small Title</label>
                                                        <input
                                                            type="text"
                                                            name="testimonials_small_title"
                                                            class="form-control"
                                                            value="<?= esc($homeTestimonialsSection['small_title'] ?? '') ?>"
                                                            placeholder="Reviews">
                                                    </div>
                                                </div>

                                                <!-- MAIN HEADING -->
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Main Heading *</label>
                                                        <input
                                                            type="text"
                                                            name="testimonials_heading"
                                                            class="form-control"
                                                            required
                                                            value="<?= esc($homeTestimonialsSection['heading'] ?? '') ?>"
                                                            placeholder="My Clients and">
                                                    </div>
                                                </div>

                                                <!-- HEADING HIGHLIGHT -->
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Heading Highlight</label>
                                                        <input
                                                            type="text"
                                                            name="testimonials_heading_highlight"
                                                            class="form-control"
                                                            value="<?= esc($homeTestimonialsSection['heading_highlight'] ?? '') ?>"
                                                            placeholder="Testimonials">
                                                    </div>
                                                </div>

                                                <!-- DESCRIPTION -->
                                                <div class="col-12">
                                                    <div class="form-group">
                                                        <label>Section Description</label>
                                                        <textarea
                                                            name="testimonials_description"
                                                            class="form-control"
                                                            rows="4"
                                                            placeholder="Enter section description..."><?= esc($homeTestimonialsSection['description'] ?? '') ?>
                                                        </textarea>
                                                    </div>
                                                </div>

                                                <!-- STATUS -->
                                                <div class="form-group">
                                                    <label>Status</label>
                                                    <div class="form-check mt-2">
                                                        <input
                                                            type="checkbox"
                                                            name="testimonials_section_status"
                                                            class="form-check-input"
                                                            id="testimonialsSectionStatus"
                                                            <?= (
                                                                !isset($homeTestimonialsSection['status']) ||
                                                                (int)$homeTestimonialsSection['status'] === 1
                                                            ) ? 'checked' : '' ?>>

                                                        <label
                                                            class="form-check-label"
                                                            for="testimonialsSectionStatus"
                                                            id="testimonialsSectionStatusLabel">
                                                            Active
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>

                                            <button
                                                type="submit"
                                                name="save_testimonials_section"
                                                class="btn btn-primary">

                                                <i class="fa fa-save mr-1"></i>
                                                Save Testimonials Section
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- HOME TESTIMONIALS SECTION SETTINGS END -->

                        <!-- =========================================================
                            HOME TESTIMONIALS SECTION
                        ========================================================= -->

                        <div class="row mt-4">
                            <!-- ADD / EDIT TESTIMONIAL -->
                            <div class="col-lg-4">
                                <div class="card mb-4">
                                    <div class="card-body">
                                        <h4 class="card-title">
                                            <i class="fa-solid fa-comments mr-2"></i>
                                            <?= $editTestimonial
                                                ? 'Edit Testimonial'
                                                : 'Add Testimonial'
                                            ?>
                                        </h4>
                                        <p class="text-muted">Manage client testimonials displayed on the homepage.</p>

                                        <form method="POST">
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= esc($csrfToken) ?>">

                                            <input
                                                type="hidden"
                                                name="testimonial_id"
                                                value="<?= (int)(
                                                    $editTestimonial['id'] ?? 0
                                                ) ?>">

                                            <!-- CLIENT NAME -->
                                            <div class="form-group">
                                                <label>Client Name *</label>
                                                <input
                                                    type="text"
                                                    name="client_name"
                                                    class="form-control"
                                                    required
                                                    value="<?= esc(
                                                        $editTestimonial['client_name']
                                                        ?? ''
                                                    ) ?>"
                                                    placeholder="Client Name">
                                            </div>

                                            <!-- CLIENT TYPE -->
                                            <div class="form-group">
                                                <label>Client Type</label>
                                                <input
                                                    type="text"
                                                    name="client_type"
                                                    class="form-control"
                                                    value="<?= esc(
                                                        $editTestimonial['client_type']
                                                        ?? ''
                                                    ) ?>"
                                                    placeholder="Client / Company / Position">
                                            </div>

                                            <!-- AVATAR -->
                                            <div class="form-group">
                                                <label>Avatar</label>
                                                <input
                                                    type="text"
                                                    name="avatar"
                                                    class="form-control"
                                                    value="<?= esc(
                                                        $editTestimonial['avatar']
                                                        ?? ''
                                                    ) ?>"
                                                    placeholder="images/testimonials/client.jpg">

                                                <?php if (
                                                    !empty($editTestimonial['avatar'])
                                                ): ?>

                                                    <div class="mt-3">
                                                        <img
                                                            src="../<?= esc(
                                                                $editTestimonial['avatar']
                                                            ) ?>"
                                                            alt="Avatar"
                                                            style="
                                                                width:70px;
                                                                height:70px;
                                                                object-fit:cover;
                                                                border-radius:50%;
                                                        ">
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <!-- RATING -->
                                            <div class="form-group">
                                                <label>Rating *</label>
                                                <select name="rating" class="form-control" required style="padding: 15px;">
                                                    <?php
                                                    $currentRating =
                                                        (int)(
                                                            $editTestimonial['rating']
                                                            ?? 5
                                                        );
                                                    ?>

                                                    <?php for (
                                                        $i = 1;
                                                        $i <= 5;
                                                        $i++
                                                    ): ?>

                                                        <option
                                                            value="<?= $i ?>"
                                                            <?= $currentRating === $i
                                                                ? 'selected'
                                                                : ''
                                                            ?>>
                                                            <?= $i ?> Star<?= $i > 1 ? 's' : '' ?>
                                                        </option>
                                                    <?php endfor; ?>
                                                </select>
                                            </div>

                                            <!-- REVIEW -->

                                            <div class="form-group">
                                                <label>Review *</label>
                                                <textarea
                                                    name="review"
                                                    class="form-control"
                                                    rows="6"
                                                    required
                                                    placeholder="Client testimonial..."
                                                ><?= esc(
                                                    $editTestimonial['review']
                                                    ?? ''
                                                ) ?></textarea>
                                            </div>

                                            <!-- LINK TEXT -->
                                            <div class="form-group">
                                                <label>Link Text</label>
                                                <input
                                                    type="text"
                                                    name="link_text"
                                                    class="form-control"
                                                    value="<?= esc(
                                                        $editTestimonial['link_text']
                                                        ?? ''
                                                    ) ?>"
                                                    placeholder="Read More">
                                            </div>

                                            <!-- LINK URL -->
                                            <div class="form-group">
                                                <label>Link URL</label>
                                                <input
                                                    type="text"
                                                    name="link_url"
                                                    class="form-control"
                                                    value="<?= esc(
                                                        $editTestimonial['link_url']
                                                        ?? ''
                                                    ) ?>"
                                                    placeholder="#">
                                            </div>

                                            <!-- ORDER -->
                                            <div class="form-group">
                                                <label>Sort Order</label>
                                                <input
                                                    type="number"
                                                    name="sort_order"
                                                    class="form-control"
                                                    min="0"
                                                    value="<?= (int)(
                                                        $editTestimonial['sort_order']
                                                        ?? 0
                                                    ) ?>">
                                            </div>

                                            <!-- STATUS -->
                                            <div class="form-group">
                                                <label>Status</label>
                                                <div class="form-check mt-2">
                                                    <input
                                                        type="checkbox"
                                                        name="testimonial_status"
                                                        class="form-check-input"
                                                        id="testimonialStatus"
                                                        <?= (
                                                            !$editTestimonial ||
                                                            (int)(
                                                                $editTestimonial['status']
                                                            ) === 1
                                                        )
                                                            ? 'checked'
                                                            : ''
                                                        ?>>

                                                    <label class="form-check-label" for="testimonialStatus">Active</label>
                                                </div>
                                            </div>

                                            <!-- BUTTONS -->
                                            <button
                                                type="submit"
                                                name="save_testimonial"
                                                class="btn btn-primary">

                                                <i class="fa-solid fa-floppy-disk mr-1"></i>

                                                <?= $editTestimonial
                                                    ? 'Update Testimonial'
                                                    : 'Add Testimonial'
                                                ?>
                                            </button>

                                            <?php if ($editTestimonial): ?>
                                                <a href="portfolio-home.php" class="btn btn-light">Cancel</a>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <!-- CURRENT TESTIMONIALS -->
                            <div class="col-lg-8">
                                <div class="card">
                                    <div class="card-body">
                                        <h4 class="card-title">
                                            <i class="fa-solid fa-list mr-2"></i>Current Testimonials
                                        </h4>

                                        <p class="text-muted">Drag rows to change the homepage display order.</p>

                                        <?php if (
                                            empty($homeTestimonials)
                                        ): ?>

                                            <div class="alert alert-info">No testimonials found.</div>
                                        <?php else: ?>

                                            <div class="table-responsive testimonial-table-wrap">
                                                <table class="table table-hover testimonial-table">
                                                    <thead>
                                                        <tr>
                                                            <th class="tt-drag"><i class="fa-solid fa-grip-vertical"></i></th>
                                                            <th class="tt-client">Client</th>
                                                            <th class="tt-rating">Rating</th>
                                                            <th class="tt-review">Review</th>
                                                            <th class="tt-status">Status</th>
                                                            <th class="tt-actions">Actions</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody id="sortableTestimonials">
                                                        <?php foreach (
                                                            $homeTestimonials
                                                            as $testimonial
                                                        ): ?>

                                                            <tr
                                                                class="testimonial-row"
                                                                draggable="true"
                                                                data-id="<?= (int)(
                                                                    $testimonial['id']
                                                                ) ?>">

                                                                <!-- DRAG -->
                                                                <td class="text-center" style="cursor:move;">
                                                                    <i class="fa-solid fa-grip-vertical text-muted"></i>
                                                                </td>

                                                                <!-- CLIENT -->

                                                                <td>
                                                                    <div class="d-flex align-items-center">
                                                                        <?php if (
                                                                            !empty(
                                                                                $testimonial['avatar']
                                                                            )
                                                                        ): ?>

                                                                            <img
                                                                                src="../<?= esc(
                                                                                    $testimonial['avatar']
                                                                                ) ?>"
                                                                                alt=""
                                                                                style="
                                                                                    width:48px;
                                                                                    height:48px;
                                                                                    object-fit:cover;
                                                                                    border-radius:50%;
                                                                                    margin-right:10px;
                                                                            ">
                                                                        <?php endif; ?>

                                                                        <div>
                                                                            <strong>
                                                                                <?= esc(
                                                                                    $testimonial['client_name']
                                                                                ) ?>
                                                                            </strong>

                                                                            <?php if (
                                                                                !empty(
                                                                                    $testimonial['client_type']
                                                                                )
                                                                            ): ?>

                                                                                <div class="small text-muted">
                                                                                    <?= esc(
                                                                                        $testimonial['client_type']
                                                                                    ) ?>
                                                                                </div>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                </td>

                                                                <!-- RATING -->
                                                                <td>
                                                                    <span class="text-warning">
                                                                        <?php for (
                                                                            $i = 1;
                                                                            $i <= 5;
                                                                            $i++
                                                                        ): ?>

                                                                            <?php if (
                                                                                $i <= (int)(
                                                                                    $testimonial['rating']
                                                                                )
                                                                            ): ?>

                                                                                <i class="fa-solid fa-star"></i>
                                                                            <?php else: ?>
                                                                                <i class="fa-regular fa-star"></i>
                                                                            <?php endif; ?>
                                                                        <?php endfor; ?>
                                                                    </span>
                                                                </td>

                                                                <!-- REVIEW -->
                                                                <td style="max-width:280px;">
                                                                    <div
                                                                        style="
                                                                            white-space:normal;
                                                                            line-height:1.5;
                                                                        ">

                                                                        <?= esc(
                                                                            $testimonial['review']
                                                                        ) ?>
                                                                    </div>
                                                                </td>

                                                                <!-- STATUS -->
                                                                <td>
                                                                    <?php if (
                                                                        (int)(
                                                                            $testimonial['status']
                                                                        ) === 1
                                                                    ): ?>

                                                                        <span class="badge badge-success">
                                                                            Active
                                                                        </span>
                                                                    <?php else: ?>
                                                                        <span class="badge badge-danger">
                                                                            Inactive
                                                                        </span>
                                                                    <?php endif; ?>
                                                                    <div class="small text-muted mt-1">
                                                                        Order:
                                                                        <?= (int)(
                                                                            $testimonial['sort_order']
                                                                        ) ?>
                                                                    </div>
                                                                </td>

                                                                <!-- ACTIONS -->
                                                                <td class="tt-actions">
                                                                    <!-- EDIT -->
                                                                    <a href="portfolio-home.php?testimonial_edit=<?= (int)(
                                                                        $testimonial['id']
                                                                    ) ?>" class="btn btn-sm btn-outline-primary crud-btn"title="Edit"><i class="fa-solid fa-pen"></i>
                                                                    </a>

                                                                    <!-- TOGGLE -->
                                                                    <form method="POST" style="display:inline;">
                                                                        <input
                                                                            type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= esc(
                                                                                $csrfToken
                                                                            ) ?>">

                                                                        <input
                                                                            type="hidden"
                                                                            name="testimonial_id"
                                                                            value="<?= (int)(
                                                                                $testimonial['id']
                                                                            ) ?>">

                                                                        <button
                                                                            type="submit"
                                                                            name="toggle_testimonial"
                                                                            class="btn btn-sm btn-outline-warning crud-btn"
                                                                            title="Enable / Disable"
                                                                        ><i class="fa-solid fa-power-off"></i>
                                                                        </button>
                                                                    </form>

                                                                    <!-- DUPLICATE -->
                                                                    <form method="POST" style="display:inline;">
                                                                        <input
                                                                            type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= esc(
                                                                                $csrfToken
                                                                            ) ?>">

                                                                        <input
                                                                            type="hidden"
                                                                            name="testimonial_id"
                                                                            value="<?= (int)(
                                                                                $testimonial['id']
                                                                            ) ?>">

                                                                        <button
                                                                            type="submit"
                                                                            name="duplicate_testimonial"
                                                                            class="btn btn-sm btn-outline-info crud-btn"
                                                                            title="Duplicate"
                                                                        ><i class="fa-solid fa-copy"></i>
                                                                        </button>
                                                                    </form>

                                                                    <!-- DELETE -->

                                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this testimonial permanently?');">

                                                                        <input
                                                                            type="hidden"
                                                                            name="csrf_token"
                                                                            value="<?= esc(
                                                                                $csrfToken
                                                                            ) ?>">

                                                                        <input
                                                                            type="hidden"
                                                                            name="testimonial_id"
                                                                            value="<?= (int)(
                                                                                $testimonial['id']
                                                                            ) ?>">

                                                                        <button
                                                                            type="submit"
                                                                            name="delete_testimonial"
                                                                            class="btn btn-sm btn-outline-danger crud-btn"
                                                                            title="Delete"
                                                                        ><i class="fa-solid fa-trash"></i>
                                                                        </button>
                                                                    </form>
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
                        <!-- =========================================================
                            HOME TESTIMONIALS SECTION END
                        ========================================================= -->

                        <!-- =========================================================
                            HOME CLIENT LOGOS MANAGEMENT
                        ========================================================= -->
                        <div class="row mt-4" id="client-logos-management">
                            <!-- ADD / EDIT CLIENT LOGO -->
                            <div class="col-lg-4">
                                <div class="card">
                                    <div class="card-body">
                                        <h4 class="card-title">
                                            <i class="fa-solid fa-image mr-2"></i>
                                            <?= $editClientLogo ? 'Edit Client Logo' : 'Add Client Logo' ?>
                                        </h4>

                                        <p class="text-muted">
                                            Manage client logos displayed below testimonials.
                                        </p>

                                        <form method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                            <input type="hidden" name="client_logo_id" value="<?= (int)($editClientLogo['id'] ?? 0) ?>">

                                            <div class="form-group">
                                                <label>Client / Brand Name *</label>
                                                <input type="text"
                                                    class="form-control"
                                                    name="client_logo_name"
                                                    required
                                                    placeholder="Client Name"
                                                    value="<?= esc($editClientLogo['name'] ?? '') ?>">
                                            </div>

                                            <div class="form-group">
                                                <label>Upload Logo</label>
                                                <input type="file"
                                                    class="form-control"
                                                    name="client_logo_file"
                                                    accept="image/jpeg,image/png,image/webp">
                                                <small class="text-muted">JPG, PNG or WEBP. Maximum 5MB.</small>
                                            </div>

                                            <div class="form-group">
                                                <label>Or Existing Image Path</label>
                                                <input type="text"
                                                    class="form-control"
                                                    name="client_logo_image"
                                                    placeholder="images/clients/1.png"
                                                    value="<?= esc($editClientLogo['image'] ?? '') ?>">
                                            </div>

                                            <?php if (!empty($editClientLogo['image'])): ?>
                                                <div class="form-group">
                                                    <img src="../<?= esc($editClientLogo['image']) ?>" alt="Logo Preview" style="max-width:150px;max-height:85px;object-fit:contain;">
                                                </div>
                                            <?php endif; ?>

                                            <div class="form-group">
                                                <label>Destination Link</label>
                                                <input type="text" class="form-control" name="client_logo_link" placeholder="https://example.com" value="<?= esc($editClientLogo['link_url'] ?? '#') ?>">
                                            </div>

                                            <div class="form-group">
                                                <label>Sort Order</label>
                                                <input type="number" class="form-control" name="client_logo_order" min="0" value="<?= (int)($editClientLogo['sort_order'] ?? 0) ?>">
                                            </div>

                                            <!-- STATUS -->
                                            <div class="form-group">
                                                <label>Status</label>
                                                <div class="form-check mt-2">
                                                    <input
                                                        type="checkbox"
                                                        name="client_logo_status"
                                                        class="form-check-input"
                                                        id="clientLogoStatus"
                                                        <?= (
                                                            !isset($editClientLogo['status']) ||
                                                            (int)$editClientLogo['status'] === 1
                                                        ) ? 'checked' : '' ?>>

                                                    <label class="form-check-label" for="clientLogoStatus" id="clientLogoStatusLabel">Active</label>
                                                </div>
                                            </div>

                                            <button type="submit"
                                                name="save_client_logo"
                                                class="btn btn-primary">
                                                <i class="fa-solid fa-floppy-disk mr-1"></i>
                                                <?= $editClientLogo ? 'Update Logo' : 'Add Logo' ?>
                                            </button>

                                            <?php if ($editClientLogo): ?>
                                                <a href="portfolio-home.php#client-logos-management"
                                                    class="btn btn-light">
                                                    Cancel
                                                </a>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <!-- CURRENT CLIENT LOGOS -->
                            <div class="col-lg-8">
                                <div class="card">
                                    <div class="card-body">
                                        <h4 class="card-title">
                                            <i class="fa-solid fa-list mr-2"></i>
                                            Current Client Logos
                                        </h4>

                                        <p class="text-muted">
                                            Manage logos, links, status and display order.
                                        </p>

                                        <div class="table-responsive">
                                            <table class="table table-bordered">
                                                <thead>
                                                    <tr>
                                                        <th>Logo</th>
                                                        <th>Client</th>
                                                        <th>Order</th>
                                                        <th>Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>

                                                <tbody>

                                                    <?php if (empty($homeClientLogos)): ?>
                                                        <tr>
                                                            <td colspan="5">
                                                                No client logos found.
                                                            </td>
                                                        </tr>
                                                    <?php endif; ?>

                                                    <?php foreach ($homeClientLogos as $logo): ?>
                                                        <tr>
                                                            <td>
                                                                <img src="../<?= esc($logo['image']) ?>" alt="<?= esc($logo['name']) ?>" style="max-width:85px;max-height:50px;object-fit:contain;">
                                                            </td>
                                                            <td>
                                                                <strong><?= esc($logo['name']) ?></strong>
                                                                <div class="small text-muted">
                                                                    <?= esc($logo['link_url']) ?>
                                                                </div>
                                                            </td>
                                                            <td><?= (int)$logo['sort_order'] ?></td>
                                                            <td>
                                                                <?php if ((int)$logo['status'] === 1): ?>
                                                                    <span class="badge badge-success">
                                                                        Active
                                                                    </span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-secondary">
                                                                        Inactive
                                                                    </span>
                                                                <?php endif; ?>
                                                            </td>

                                                            <!-- CLIENT LOGO ACTIONS -->
                                                            <td>
                                                                <div class="crud-actions">
                                                                    <!-- EDIT -->
                                                                    <a href="portfolio-home.php?client_logo_edit=<?= (int)$logo['id'] ?>#client-logos-management"
                                                                        class="btn btn-sm btn-outline-primary crud-btn crud-edit"
                                                                        title="Edit Client Logo"
                                                                        aria-label="Edit Client Logo">
                                                                        <i class="fa-solid fa-pen"></i>
                                                                    </a>

                                                                    <!-- TOGGLE -->
                                                                    <form method="POST" style="display:inline-flex;">
                                                                        <input type="hidden" name="csrf_token"
                                                                            value="<?= esc($csrfToken) ?>">

                                                                        <input type="hidden" name="client_logo_id"
                                                                            value="<?= (int)$logo['id'] ?>">

                                                                        <button
                                                                            type="submit"
                                                                            name="toggle_client_logo"
                                                                            class="btn btn-sm btn-outline-warning crud-btn crud-toggle"
                                                                            title="<?= (int)$logo['status'] === 1 ? 'Deactivate' : 'Activate' ?>"
                                                                            aria-label="Toggle Client Logo Status">
                                                                            <i class="fa-solid fa-power-off"></i>
                                                                        </button>
                                                                    </form>

                                                                    <!-- DUPLICATE -->
                                                                    <form method="POST" style="display:inline-flex;">
                                                                        <input type="hidden" name="csrf_token"
                                                                            value="<?= esc($csrfToken) ?>">

                                                                        <input type="hidden" name="client_logo_id"
                                                                            value="<?= (int)$logo['id'] ?>">

                                                                        <button
                                                                            type="submit"
                                                                            name="duplicate_client_logo"
                                                                            class="btn btn-sm btn-outline-info crud-btn crud-duplicate"
                                                                            title="Duplicate Client Logo"
                                                                            aria-label="Duplicate Client Logo">
                                                                            <i class="fa-solid fa-copy"></i>
                                                                        </button>
                                                                    </form>

                                                                    <!-- DELETE -->
                                                                    <form method="POST" style="display:inline-flex;">
                                                                        <input type="hidden" name="csrf_token"
                                                                            value="<?= esc($csrfToken) ?>">

                                                                        <input type="hidden" name="client_logo_id"
                                                                            value="<?= (int)$logo['id'] ?>">

                                                                        <button
                                                                            type="submit"
                                                                            name="delete_client_logo"
                                                                            class="btn btn-sm btn-outline-danger crud-btn crud-delete"
                                                                            title="Delete Client Logo"
                                                                            aria-label="Delete Client Logo"
                                                                            onclick="return confirm('Are you sure you want to delete this client logo?');">
                                                                            <i class="fa-solid fa-trash"></i>
                                                                        </button>
                                                                    </form>
                                                                </div>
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
                        <!-- =========================================================
                            HOME CLIENT LOGOS MANAGEMENT END
                        ========================================================= -->

                    <?php endif; // END ARCHIVED TESTIMONIALS & CLIENT LOGOS UI ?>

                    <!-- =========================================================
                        HOME CTA SECTION
                    ========================================================= -->
                    <div class="row mt-4">
                        <div class="col-lg-12">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="card-title">
                                        <i class="fa-solid fa-bullhorn mr-2"></i>
                                        Home CTA Section
                                    </h4>

                                    <p class="text-muted">
                                        Manage the Call-To-Action section displayed near
                                        the bottom of the homepage.
                                    </p>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= esc($csrfToken) ?>">
                                        <div class="row">
                                            <!-- HEADING -->
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Heading *</label>
                                                    <input
                                                        type="text"
                                                        name="cta_heading"
                                                        class="form-control"
                                                        required
                                                        value="<?= esc(
                                                            $homeCtaSection['heading']
                                                            ?? 'Have A Project In Mind?'
                                                        ) ?>"
                                                        placeholder="Have A Project In Mind?">
                                                </div>
                                            </div>

                                            <!-- BUTTON TEXT -->
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Button Text *</label>
                                                    <input
                                                        type="text"
                                                        name="cta_button_text"
                                                        class="form-control"
                                                        required
                                                        value="<?= esc(
                                                            $homeCtaSection['button_text']
                                                            ?? 'Get In Touch'
                                                        ) ?>"
                                                        placeholder="Get In Touch">
                                                </div>
                                            </div>

                                            <!-- BUTTON LINK -->
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Button Link</label>
                                                    <input
                                                        type="text"
                                                        name="cta_button_link"
                                                        class="form-control"
                                                        value="<?= esc(
                                                            $homeCtaSection['button_link']
                                                            ?? 'contacts.php'
                                                        ) ?>"
                                                        placeholder="contacts.php">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- STATUS -->
                                        <div class="form-group">
                                            <label>Status</label>
                                            <div class="form-check mt-2">
                                                <input
                                                    type="checkbox"
                                                    name="cta_status"
                                                    class="form-check-input"
                                                    id="ctaStatus"
                                                    <?= (
                                                        !$homeCtaSection ||
                                                        (int)(
                                                            $homeCtaSection['status']
                                                        ) === 1
                                                    )
                                                        ? 'checked'
                                                        : ''
                                                    ?>>
                                                <label class="form-check-label" for="ctaStatus">Active</label>
                                            </div>
                                        </div>

                                        <button type="submit" name="save_home_cta" class="btn btn-primary"><i class="fa-solid fa-floppy-disk mr-1"></i>Save CTA Section
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- =========================================================
                        HOME CTA SECTION END
                    ========================================================= -->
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
            document.addEventListener("DOMContentLoaded", function () {
                const tbody = document.getElementById("sortableSliders");

                if (!tbody) return;

                let draggedRow = null;

                tbody.querySelectorAll(".slider-row").forEach(function (row) {
                    row.addEventListener("dragstart", function () {
                        draggedRow = row;
                        row.style.opacity = "0.5";
                    });

                    row.addEventListener("dragend", function () {
                        row.style.opacity = "";
                        draggedRow = null;
                        saveSliderOrder();
                    });

                    row.addEventListener("dragover", function (e) {
                        e.preventDefault();

                        if (!draggedRow || draggedRow === row) {
                            return;
                        }

                        const rect = row.getBoundingClientRect();
                        const before = e.clientY < rect.top + rect.height / 2;

                        if (before) {
                            tbody.insertBefore(draggedRow, row);
                        } else {
                            tbody.insertBefore(draggedRow, row.nextSibling);
                        }
                    });
                });

                function saveSliderOrder() {
                    const rows = tbody.querySelectorAll(".slider-row");

                    if (!rows.length) return;

                    const formData = new FormData();

                    formData.append("reorder_sliders", "1");
                    formData.append(
                        "csrf_token",
                        <?= json_encode($csrfToken) ?>
                    );

                    rows.forEach(function (row, index) {
                        formData.append(
                            "order[" + index + "]",
                            row.dataset.id
                        );
                    });

                    fetch("portfolio-home.php", {
                        method: "POST",
                        body: formData,
                        credentials: "same-origin"
                    })
                        .then(function (response) {
                            return response.json();
                        })
                        .then(function (data) {
                            if (!data.success) {
                                alert(data.message || "Unable to save slider order.");
                                return;
                            }

                            /*
                             * Update visible order numbers without reloading.
                             */
                            tbody.querySelectorAll(".slider-row").forEach(function (row, index) {
                                const orderText = row.querySelector(".text-muted");

                                if (orderText && orderText.textContent.trim().startsWith("Order:")) {
                                    orderText.textContent = "Order: " + (index + 1);
                                }
                            });
                        })
                        .catch(function () {
                            alert("Slider order could not be saved. Please refresh and try again.");
                        });
                }
            });
        </script>

        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const tbody = document.getElementById("sortableExperiences");

                if (!tbody) return;

                let draggedRow = null;

                tbody.querySelectorAll(".experience-row").forEach(function (row) {
                    row.addEventListener("dragstart", function () {
                        draggedRow = row;

                        row.style.opacity = "0.5";
                    });

                    row.addEventListener("dragend", function () {
                        row.style.opacity = "";

                        draggedRow = null;

                        saveExperienceOrder();
                    });

                    row.addEventListener("dragover", function (e) {
                        e.preventDefault();

                        if (!draggedRow || draggedRow === row) {
                            return;
                        }

                        const rect = row.getBoundingClientRect();

                        const before =
                            e.clientY <
                            rect.top + rect.height / 2;

                        if (before) {
                            tbody.insertBefore(
                                draggedRow,
                                row
                            );
                        } else {
                            tbody.insertBefore(
                                draggedRow,
                                row.nextSibling
                            );
                        }
                    });
                });

                function saveExperienceOrder() {
                    const rows =
                        tbody.querySelectorAll(".experience-row");

                    if (!rows.length) return;

                    const formData = new FormData();

                    formData.append(
                        "reorder_experiences",
                        "1"
                    );

                    formData.append(
                        "csrf_token",
                        <?= json_encode($csrfToken) ?>
                    );

                    rows.forEach(function (row, index) {
                        formData.append(
                            "order[" + index + "]",
                            row.dataset.id
                        );
                    });

                    fetch(
                        "portfolio-home.php",
                        {
                            method: "POST",
                            body: formData,
                            credentials: "same-origin"
                        }
                    )

                        .then(function (response) {
                            return response.json();
                        })

                        .then(function (data) {
                            if (!data.success) {
                                alert(
                                    data.message ||
                                    "Unable to save experience order."
                                );

                                return;
                            }

                            tbody
                                .querySelectorAll(".experience-row")
                                .forEach(function (row, index) {
                                    const cells =
                                        row.querySelectorAll("td");

                                    if (cells.length >= 3) {
                                        const orderText =
                                            cells[2].querySelector("small");

                                        if (orderText) {
                                            orderText.textContent =
                                                "Order: " + (index + 1);
                                        }
                                    }
                                });
                        })

                        .catch(function () {
                            alert(
                                "Experience order could not be saved. Please refresh and try again."
                            );
                        });
                }
            });
        </script>

        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const tbody =
                    document.getElementById("sortableEducations");

                if (!tbody) {
                    return;
                }

                let draggedRow = null;

                tbody
                    .querySelectorAll(".education-row")
                    .forEach(function (row) {
                        row.addEventListener(
                            "dragstart",
                            function () {
                                draggedRow = row;

                                row.style.opacity = "0.5";
                            }
                        );

                        row.addEventListener(
                            "dragend",
                            function () {
                                row.style.opacity = "";

                                draggedRow = null;

                                saveEducationOrder();
                            }
                        );

                        row.addEventListener(
                            "dragover",
                            function (e) {
                                e.preventDefault();

                                if (
                                    !draggedRow ||
                                    draggedRow === row
                                ) {
                                    return;
                                }

                                const rect =
                                    row.getBoundingClientRect();

                                const before =
                                    e.clientY <
                                    rect.top +
                                    rect.height / 2;

                                if (before) {
                                    tbody.insertBefore(
                                        draggedRow,
                                        row
                                    );
                                } else {
                                    tbody.insertBefore(
                                        draggedRow,
                                        row.nextSibling
                                    );
                                }
                            }
                        );
                    });

                function saveEducationOrder() {
                    const rows =
                        tbody.querySelectorAll(
                            ".education-row"
                        );

                    if (!rows.length) {
                        return;
                    }

                    const formData =
                        new FormData();

                    formData.append(
                        "reorder_educations",
                        "1"
                    );

                    formData.append(
                        "csrf_token",
                        <?= json_encode($csrfToken) ?>
                    );

                    rows.forEach(
                        function (row, index) {
                            formData.append(
                                "order[" + index + "]",
                                row.dataset.id
                            );
                        }
                    );

                    fetch(
                        "portfolio-home.php",
                        {
                            method: "POST",
                            body: formData,
                            credentials: "same-origin"
                        }
                    )

                        .then(
                            function (response) {
                                return response.json();
                            }
                        )

                        .then(
                            function (data) {
                                if (!data.success) {
                                    alert(
                                        data.message ||
                                        "Unable to save education order."
                                    );

                                    return;
                                }

                                tbody
                                    .querySelectorAll(".education-row")
                                    .forEach(
                                        function (row, index) {
                                            const orderCell =
                                                row.querySelector(
                                                    ".education-order-cell"
                                                );

                                            if (orderCell) {
                                                orderCell.textContent =
                                                    index + 1;
                                            }
                                        }
                                    );
                            }
                        )

                        .catch(
                            function () {
                                alert(
                                    "Education order could not be saved. Please refresh and try again."
                                );
                            }
                        );
                }
            });
        </script>
        <script>
            document.addEventListener("DOMContentLoaded", function () {
                /* =====================================================
                   SKILL GROUP DRAG & DROP
                ===================================================== */

                const groupTbody =
                    document.getElementById("sortableSkillGroups");

                if (groupTbody) {
                    let draggedGroup = null;

                    groupTbody
                        .querySelectorAll(".skill-group-row")
                        .forEach(function (row) {
                            row.draggable = true;

                            row.addEventListener("dragstart", function () {
                                draggedGroup = this;
                            });

                            row.addEventListener("dragover", function (e) {
                                e.preventDefault();
                            });

                            row.addEventListener("drop", function (e) {
                                e.preventDefault();

                                if (
                                    draggedGroup &&
                                    draggedGroup !== this
                                ) {
                                    const rows =
                                        Array.from(
                                            groupTbody.querySelectorAll(
                                                ".skill-group-row"
                                            )
                                        );

                                    const from =
                                        rows.indexOf(draggedGroup);

                                    const to =
                                        rows.indexOf(this);

                                    if (from < to) {
                                        this.after(draggedGroup);
                                    } else {
                                        this.before(draggedGroup);
                                    }

                                    saveSkillGroupOrder();
                                }
                            });
                        });

                    function saveSkillGroupOrder() {
                        const order = [];

                        groupTbody
                            .querySelectorAll(".skill-group-row")
                            .forEach(function (row) {
                                order.push(
                                    row.getAttribute("data-id")
                                );
                            });

                        const formData = new FormData();

                        formData.append(
                            "csrf_token",
                            "<?= esc($csrfToken) ?>"
                        );

                        formData.append(
                            "reorder_skill_groups",
                            "1"
                        );

                        order.forEach(function (id) {
                            formData.append(
                                "order[]",
                                id
                            );
                        });

                        fetch("portfolio-home.php", {
                            method: "POST",
                            body: formData
                        });
                    }
                }

                /* =====================================================
                   SKILL DRAG & DROP
                ===================================================== */

                const skillTbody =
                    document.getElementById("sortableSkills");

                if (skillTbody) {
                    let draggedSkill = null;

                    skillTbody
                        .querySelectorAll(".skill-row")
                        .forEach(function (row) {
                            row.draggable = true;

                            row.addEventListener("dragstart", function () {
                                draggedSkill = this;
                            });

                            row.addEventListener("dragover", function (e) {
                                e.preventDefault();
                            });

                            row.addEventListener("drop", function (e) {
                                e.preventDefault();

                                if (
                                    draggedSkill &&
                                    draggedSkill !== this
                                ) {
                                    const rows =
                                        Array.from(
                                            skillTbody.querySelectorAll(
                                                ".skill-row"
                                            )
                                        );

                                    const from =
                                        rows.indexOf(draggedSkill);

                                    const to =
                                        rows.indexOf(this);

                                    if (from < to) {
                                        this.after(draggedSkill);
                                    } else {
                                        this.before(draggedSkill);
                                    }

                                    saveSkillOrder();
                                }
                            });
                        });

                    function saveSkillOrder() {
                        const order = [];

                        skillTbody
                            .querySelectorAll(".skill-row")
                            .forEach(function (row) {
                                order.push(
                                    row.getAttribute("data-id")
                                );
                            });

                        const formData = new FormData();

                        formData.append(
                            "csrf_token",
                            "<?= esc($csrfToken) ?>"
                        );

                        formData.append(
                            "reorder_skills",
                            "1"
                        );

                        order.forEach(function (id) {
                            formData.append(
                                "order[]",
                                id
                            );
                        });

                        fetch("portfolio-home.php", {
                            method: "POST",
                            body: formData
                        });
                    }
                }
            });
        </script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const list = document.getElementById(
                    'featured-project-list'
                );

                if (!list) {
                    return;
                }

                let draggedItem = null;

                list.querySelectorAll(
                    '.featured-project-item'
                ).forEach(function (item) {
                    item.setAttribute(
                        'draggable',
                        'true'
                    );

                    item.addEventListener(
                        'dragstart',
                        function () {
                            draggedItem = this;

                            this.style.opacity = '0.5';
                        }
                    );

                    item.addEventListener(
                        'dragend',
                        function () {
                            this.style.opacity = '1';

                            draggedItem = null;

                            saveFeaturedProjectOrder();
                        }
                    );

                    item.addEventListener(
                        'dragover',
                        function (e) {
                            e.preventDefault();

                            if (
                                draggedItem &&
                                draggedItem !== this
                            ) {
                                const rect =
                                    this.getBoundingClientRect();

                                const midpoint =
                                    rect.top +
                                    rect.height / 2;

                                if (e.clientY < midpoint) {
                                    list.insertBefore(
                                        draggedItem,
                                        this
                                    );
                                } else {
                                    list.insertBefore(
                                        draggedItem,
                                        this.nextSibling
                                    );
                                }
                            }
                        }
                    );
                });

                function saveFeaturedProjectOrder() {
                    const order = [];

                    list.querySelectorAll(
                        '.featured-project-item'
                    ).forEach(function (item) {
                        order.push(
                            item.getAttribute('data-id')
                        );
                    });

                    const formData = new FormData();

                    formData.append(
                        'csrf_token',
                        '<?= esc($csrfToken) ?>'
                    );

                    formData.append(
                        'reorder_featured_projects',
                        '1'
                    );

                    order.forEach(function (id) {
                        formData.append(
                            'order[]',
                            id
                        );
                    });

                    fetch(
                        'portfolio-home.php',
                        {
                            method: 'POST',
                            body: formData
                        }
                    )
                        .then(function (response) {
                            return response.json();
                        })
                        .then(function (data) {
                            if (!data.success) {
                                alert(
                                    'Unable to save project order.'
                                );
                            }
                        })
                        .catch(function () {
                            alert(
                                'Unable to save project order.'
                            );
                        });
                }
            });
        </script>
        <script>
            document.addEventListener("DOMContentLoaded", function () {
                /* =====================================================
                   ALL STATUS SWITCHES
                   ON  = Active
                   OFF = Inactive
                ===================================================== */

                const statusIds = [
                    "sliderStatus",
                    "aboutStatus",
                    "featureStatus",
                    "factStatus",
                    "factsStatus",
                    "experienceStatus",
                    "experienceSectionStatus",
                    "videoStatus",
                    "processSectionStatus",
                    "processStepStatus",
                    "educationSectionStatus",
                    "educationStatus",
                    "skillsSectionStatus",
                    "skillGroupStatus",
                    "skillStatus",
                    "featuredSectionStatus",
                    "featured_status",
                    "testimonialStatus",
                    "ctaStatus",
                    "testimonialsSectionStatus",
                    "clientLogoStatus",
                ];

                /* =====================================================
                   UPDATE STATUS TEXT
                ===================================================== */

                function updateStatusLabel(input) {
                    if (!input) {
                        return;
                    }

                    let label = null;

                    /*
                     * First try:
                     * Example:
                     * skillStatus
                     * skillStatusLabel
                     */
                    label = document.getElementById(
                        input.id + "Label"
                    );

                    /*
                     * Second try:
                     * Find label using:
                     * <label for="inputId">
                     *
                     * This works for Slider, About,
                     * Feature, Facts, Experience, etc.
                     */
                    if (!label) {
                        label = document.querySelector(
                            'label[for="' + input.id + '"]'
                        );
                    }

                    /*
                     * Special case:
                     * Featured Section uses a <span>
                     * instead of normal label.
                     */
                    if (
                        input.id === "featuredSectionStatus"
                    ) {
                        label = document.getElementById(
                            "featuredSectionStatusLabel"
                        );
                    }

                    if (!label) {
                        return;
                    }

                    /* Active / Inactive Text */
                    const isActive = input.checked;

                    label.textContent = isActive
                        ? "Active"
                        : "Inactive";

                    /* Dynamic Text Color */
                    label.style.setProperty(
                        "color",
                        isActive ? "#16a34a" : "#64748b",
                        "important"
                    );
                }

                /* =====================================================
                   BIND ALL STATUS SWITCHES
                ===================================================== */

                statusIds.forEach(function (id) {
                    const input =
                        document.getElementById(id);

                    if (!input) {
                        return;
                    }

                    /* Initial status */

                    updateStatusLabel(input);

                    /* When switch changes */

                    input.addEventListener(
                        "change",
                        function () {
                            updateStatusLabel(input);
                        }
                    );
                });
            });
        </script>
        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const tbody =
                    document.getElementById("sortableTestimonials");

                if (!tbody) {
                    return;
                }

                let draggedRow = null;

                tbody.querySelectorAll(
                    ".testimonial-row"
                ).forEach(function (row) {
                    row.addEventListener(
                        "dragstart",
                        function () {
                            draggedRow = this;

                            this.style.opacity = "0.5";
                        }
                    );

                    row.addEventListener(
                        "dragend",
                        function () {
                            this.style.opacity = "";

                            draggedRow = null;

                            saveTestimonialOrder();
                        }
                    );

                    row.addEventListener(
                        "dragover",
                        function (e) {
                            e.preventDefault();

                            if (
                                !draggedRow ||
                                draggedRow === this
                            ) {
                                return;
                            }

                            const rect =
                                this.getBoundingClientRect();

                            const before =
                                e.clientY <
                                rect.top +
                                rect.height / 2;

                            if (before) {
                                tbody.insertBefore(
                                    draggedRow,
                                    this
                                );
                            } else {
                                tbody.insertBefore(
                                    draggedRow,
                                    this.nextSibling
                                );
                            }
                        }
                    );
                });

                function saveTestimonialOrder() {
                    const rows =
                        tbody.querySelectorAll(
                            ".testimonial-row"
                        );

                    if (!rows.length) {
                        return;
                    }

                    const formData =
                        new FormData();

                    formData.append(
                        "csrf_token",
                        <?= json_encode($csrfToken) ?>
                    );

                    formData.append(
                        "reorder_testimonials",
                        "1"
                    );

                    rows.forEach(
                        function (row, index) {
                            formData.append(
                                "order[" + index + "]",
                                row.dataset.id
                            );
                        }
                    );

                    fetch(
                        "portfolio-home.php",
                        {
                            method: "POST",
                            body: formData,
                            credentials: "same-origin"
                        }
                    )

                        .then(
                            function (response) {
                                return response.json();
                            }
                        )

                        .then(
                            function (data) {
                                if (!data.success) {
                                    alert(
                                        data.message ||
                                        "Unable to save testimonial order."
                                    );
                                }
                            }
                        )

                        .catch(
                            function () {
                                alert(
                                    "Testimonial order could not be saved."
                                );
                            }
                        );
                }
            });
        </script>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const input = document.getElementById('factsBackgroundImage');
                const preview = document.getElementById('factsImagePreview');
                const view = document.getElementById('factsImageView');
                const empty = document.getElementById('factsImageEmpty');

                if (!input || !preview || !view) return;

                let previewUrl = null;

                input.addEventListener('change', function () {
                    const file = input.files[0];
                    if (!file) return;

                    const allowed = ['image/jpeg', 'image/png', 'image/webp'];

                    if (!allowed.includes(file.type) || file.size > 5 * 1024 * 1024) {
                        alert('Select a JPG, PNG or WEBP image under 5 MB.');
                        input.value = '';
                        return;
                    }

                    if (previewUrl) {
                        URL.revokeObjectURL(previewUrl);
                    }

                    previewUrl = URL.createObjectURL(file);

                    preview.src = previewUrl;
                    view.style.display = 'inline-block';
                    view.removeAttribute('href');
                    view.removeAttribute('target');

                    if (empty) empty.style.display = 'none';
                });
            });
        </script>

</body>

</html>

