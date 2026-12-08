<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

$service = new PublicRequestService($pdo, $config);
$owner = $service->owner((string) ($_GET['u'] ?? ''));
$id = trim((string) ($_GET['id'] ?? ''));
$faceId = trim((string) ($_GET['face'] ?? ''));
$side = (string) ($_GET['side'] ?? '') === 'back' ? 'back' : 'front';
if (!$owner || ($id === '' && $faceId === '')) {
    http_response_code(404);
    exit;
}
$template = null;
if ($faceId !== '') {
    $faceKind = 'qsl';
    foreach ($service->facesForSettings($owner) as $face) {
        if ((string) ($face['id'] ?? '') === $faceId) {
            $faceKind = (string) ($face['kind'] ?? 'qsl');
            $templateId = (string) ($face['template_id'] ?? '');
            $faceImage = $side === 'back' ? (string) ($face['back_image'] ?? '') : (string) ($face['image'] ?? '');
            if ($faceImage === '') {
                http_response_code(404);
                exit;
            }
            $template = $faceKind === 'eyeball'
                ? (QslCard::ebTemplates($pdo, (int) $owner['id'])[$templateId] ?? null)
                : (QslCard::templates($pdo, (int) $owner['id'])[$templateId] ?? null);
            break;
        }
    }
} else {
    $kind = (string) ($_GET['kind'] ?? 'qsl') === 'eb' ? 'eb' : 'qsl';
    $template = ($kind === 'eb' ? QslCard::ebTemplates($pdo, (int) $owner['id']) : QslCard::templates($pdo, (int) $owner['id']))[$id] ?? null;
}
if (!$template) {
    http_response_code(404);
    exit;
}
$image = $faceImage !== '' ? basename($faceImage) : basename((string) ($template['image'] ?? ''));
$path = __DIR__ . '/data/qsl/' . $image;
if ($image === '' || !preg_match('/^qsl_[A-Za-z0-9]+\.(jpg|png|webp)$/', $image) || !is_file($path)) {
    http_response_code(404);
    exit;
}
$width = (int) ($_GET['w'] ?? 0);
if ($width >= 200 && $width <= 1600 && function_exists('imagecreatefromstring')) {
    $width = min($width, 1600);
    $cacheDir = __DIR__ . '/data/qsl/thumbs';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0770, true);
    }
    $cache = $cacheDir . '/' . hash('sha256', $path . '|' . $width) . '.jpg';
    if (is_file($cache)) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=86400');
        header('Content-Length: ' . (string) filesize($cache));
        readfile($cache);
        exit;
    }
    $raw = @file_get_contents($path);
    $src = $raw !== false ? @imagecreatefromstring($raw) : false;
    if ($src !== false) {
        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw > $width) {
            $dst = imagescale($src, $width, max(1, (int) round($sh * $width / max(1, $sw))), IMG_BICUBIC);
            if ($dst !== false) {
                $canvas = imagecreatetruecolor(imagesx($dst), imagesy($dst));
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefill($canvas, 0, 0, $white);
                imagecopy($canvas, $dst, 0, 0, 0, 0, imagesx($dst), imagesy($dst));
                ob_start();
                imagejpeg($canvas, null, 84);
                $data = (string) ob_get_clean();
                imagedestroy($canvas);
                imagedestroy($dst);
                imagedestroy($src);
                @file_put_contents($cache, $data, LOCK_EX);
                @chmod($cache, 0640);
                header('Content-Type: image/jpeg');
                header('Cache-Control: private, max-age=86400');
                header('Content-Length: ' . (string) strlen($data));
                echo $data;
                exit;
            }
        }
        imagedestroy($src);
    }
}
$mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($image, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=3600');
header('Content-Length: ' . (string) filesize($path));
readfile($path);
