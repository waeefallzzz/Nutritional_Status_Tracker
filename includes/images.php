<?php
const PAGE_IMAGE_PLACEMENTS = [
    'sign_in' => 'Sign-in page',
    'feeding_dashboard' => 'Feeding Program dashboard',
    'clinic_dashboard' => 'Clinic dashboard',
];

function folderPageImage(string $placement): ?array
{
    if (!isset(PAGE_IMAGE_PLACEMENTS[$placement])) {
        return null;
    }
    $baseName = str_replace('_', '-', $placement);
    foreach (['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'] as $extension => $mime) {
        $path = __DIR__ . '/../assets/images/' . $baseName . '.' . $extension;
        if (is_file($path) && is_readable($path) && (@getimagesize($path)['mime'] ?? '') === $mime) {
            return ['path' => $path, 'image_type' => $mime];
        }
    }
    return null;
}

function renderPageImage(string $placement, string $basePath): void
{
    $image = folderPageImage($placement)
        ? ['description' => '']
        : query('SELECT description FROM page_images WHERE placement = ?', [$placement])->fetch();
    if ($image) {
        ?>
        <img class="page-image" src="<?= e($basePath . 'page-image.php?placement=' . $placement) ?>"
            alt="<?= e($image['description']) ?>">
        <?php
    } else {
        ?>
        <div class="page-image-placeholder">
            <span class="page-image-placeholder-icon" aria-hidden="true"></span>
            <span>Image placeholder</span>
        </div>
        <?php
    }
}

function uploadedImage(string $field): array
{
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new InvalidArgumentException('Choose an image to upload.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Choose an image up to 2 MB.');
    }

    $data = file_get_contents($file['tmp_name']);
    $info = $data === false ? false : @getimagesizefromstring($data);
    $mime = $info['mime'] ?? '';
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!$info || !in_array($mime, $allowed, true) || $info[0] < 1 || $info[1] < 1 ||
        $info[0] > 4096 || $info[1] > 4096 || (new finfo(FILEINFO_MIME_TYPE))->buffer($data) !== $mime) {
        throw new InvalidArgumentException('Use a JPEG, PNG, or WebP image up to 4096 pixels on each side.');
    }

    return [$mime, $data];
}
