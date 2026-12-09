<?php
/**
 * Media — serves admin-uploaded images stored in the database (image_blobs).
 * ===========================================================================
 * GET /media.php?f=prod_xxxxxxxx.jpg
 * Falls back to a file of the same name in the uploads folder (older uploads),
 * otherwise redirects to the placeholder image.
 * No session is started here, so images can be cached by the browser and CDN.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/config/loader.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/models/ImageStore.php';

$name = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';

if (!ImageStore::isValidName($name)) {
    http_response_code(404);
    exit;
}

$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$mime = ImageStore::MIME_BY_EXT[$ext] ?? 'application/octet-stream';
$data = null;
$etag = null;

$row = ImageStore::fetch($name);
if ($row !== null) {
    $data = (string) $row['data'];
    $mime = (string) $row['mime_type'];
} else {
    $file = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $name;
    if (is_file($file)) {
        $data = (string) file_get_contents($file);
    }
}

if ($data === null || $data === '') {
    header('Location: ' . asset('/assets/images/placeholder.svg'), true, 302);
    exit;
}

// Names are random and never reused, so the content behind a name never changes.
$etag = '"' . md5($name . ':' . strlen($data)) . '"';
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox");

if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($data));
echo $data;
