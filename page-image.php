<?php
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/images.php';

$placement = $_GET['placement'] ?? '';
if (!is_string($placement) || !isset(PAGE_IMAGE_PLACEMENTS[$placement])) {
    http_response_code(404);
    exit;
}

if ($placement !== 'sign_in') {
    require __DIR__ . '/includes/auth.php';
    if (!staff() || (staff()['role'] !== 'admin' && $placement !== 'clinic_dashboard')) {
        http_response_code(403);
        exit;
    }
}

$file = folderPageImage($placement);
$image = $file
    ? ['image_type' => $file['image_type'], 'image_data' => file_get_contents($file['path'])]
    : query('SELECT image_type, image_data FROM page_images WHERE placement = ?', [$placement])->fetch();
if (!$image || !$image['image_data']) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $image['image_type']);
header('Content-Length: ' . strlen($image['image_data']));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'");
header('Cache-Control: no-store');
echo $image['image_data'];
