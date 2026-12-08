<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

if (!Auth::check()) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

$dir = __DIR__ . '/data/qsl';
if (!is_dir($dir)) {
    @mkdir($dir, 0770, true);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        check_csrf();
        if (!Auth::canWrite($pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能上传模板图片');
        }
        $file = $_FILES['image'] ?? null;
        $uploadError = is_array($file) ? (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($uploadError !== UPLOAD_ERR_OK) {
            $uploadMessages = [
                UPLOAD_ERR_INI_SIZE => '图片超过服务器上传限制，请压缩或缩小后重试',
                UPLOAD_ERR_FORM_SIZE => '图片超过表单上传限制，请压缩或缩小后重试',
                UPLOAD_ERR_PARTIAL => '图片只上传了一部分，请重新选择',
                UPLOAD_ERR_NO_FILE => '没有收到图片文件',
                UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时上传目录',
                UPLOAD_ERR_CANT_WRITE => '服务器无法写入上传文件',
                UPLOAD_ERR_EXTENSION => '上传被服务器扩展阻止',
            ];
            throw new ApiException(400, 'upload_failed', $uploadMessages[$uploadError] ?? '图片上传失败');
        }
        if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > 8 * 1024 * 1024) {
            throw new ApiException(400, 'file_too_large', '图片大小必须在 8MB 以内');
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if (!$info) {
            throw new ApiException(400, 'invalid_image', '文件不是有效图片');
        }
        $mime = (string) ($info['mime'] ?? '');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? '';
        if ($ext === '') {
            throw new ApiException(400, 'invalid_image', '仅支持 JPEG / PNG / WebP 图片');
        }
        $name = 'qsl_' . bin2hex(random_bytes(10)) . '.' . $ext;
        if (!is_writable($dir)) {
            throw new ApiException(500, 'upload_failed', '图片目录不可写，请检查 data/qsl 权限');
        }
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) {
            throw new ApiException(500, 'upload_failed', '图片保存失败，请检查磁盘空间和目录权限');
        }
        @chmod($dir . '/' . $name, 0640);
        json_out(['ok' => true, 'file' => $name, 'url' => 'qsl_image.php?file=' . rawurlencode($name)]);
    } catch (ApiException $e) {
        json_err($e->status, $e->errorCode, $e->getMessage(), $e->details);
    } catch (Throwable $e) {
        json_err(500, 'upload_failed', '图片上传失败');
    }
}

$file = basename((string) ($_GET['file'] ?? ''));
if ($file === '' || !preg_match('/^qsl_[A-Za-z0-9]+\.(jpg|png|webp)$/', $file)) {
    http_response_code(404);
    exit;
}
$path = realpath($dir . '/' . $file);
$base = realpath($dir);
if ($path === false || $base === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    exit;
}
$mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=3600');
header('Content-Length: ' . (string) filesize($path));
readfile($path);
