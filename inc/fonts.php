<?php
declare(strict_types=1);

/** Admin-managed font files used by card templates. */
final class FontLibrary
{
    private const EXTS = ['ttf' => 'font/ttf', 'otf' => 'font/otf', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];

    public static function dir(): string
    {
        return dirname(__DIR__) . '/data/fonts';
    }

    /** @return array<int,array{file:string,name:string,family:string,url:string,size:int}> */
    public static function all(): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (glob($dir . '/font_*') ?: [] as $path) {
            $file = basename($path);
            if (!preg_match('/^font_[a-f0-9]{8}_[A-Za-z0-9._-]+\.(ttf|otf|woff2?)$/', $file)) {
                continue;
            }
            $out[] = self::describe($file, (int) filesize($path));
        }
        usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    public static function describe(string $file, int $size = 0): array
    {
        $file = basename($file);
        $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        $stem = (string) pathinfo($file, PATHINFO_FILENAME);
        $family = substr($stem, 0, 64);
        $name = preg_replace('/^font_[a-f0-9]{8}_/', '', $stem) ?? $stem;
        $name = str_replace(['_', '-'], ' ', $name);
        return ['file' => $file, 'name' => $name !== '' ? $name : $file, 'family' => $family, 'url' => 'font.php?file=' . rawurlencode($file), 'size' => $size, 'ext' => $ext];
    }

    public static function path(string $file): ?string
    {
        $file = basename($file);
        if (!preg_match('/^font_[a-f0-9]{8}_[A-Za-z0-9._-]+\.(ttf|otf|woff2?)$/', $file)) {
            return null;
        }
        $path = self::dir() . '/' . $file;
        return is_file($path) ? $path : null;
    }

    public static function upload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new ApiException(400, 'upload_failed', '字体上传失败');
        }
        if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
            throw new ApiException(400, 'too_large', '字体文件不能超过 8 MB');
        }
        $ext = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!isset(self::EXTS[$ext])) {
            throw new ApiException(400, 'invalid_type', '仅支持 TTF、OTF、WOFF、WOFF2 字体');
        }
        $mime = '';
        if (class_exists('finfo')) {
            $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        }
        $allowedMime = ['font/ttf', 'font/otf', 'font/woff', 'font/woff2', 'application/font-sfnt', 'application/octet-stream', 'application/x-font-ttf', 'application/x-font-opentype'];
        if ($mime !== '' && !in_array($mime, $allowedMime, true)) {
            throw new ApiException(400, 'invalid_type', '字体文件类型不正确');
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0770, true)) {
            throw new ApiException(500, 'storage_error', '字体目录不可写');
        }
        $slug = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) pathinfo((string) $file['name'], PATHINFO_FILENAME)) ?? 'font';
        $slug = trim(substr($slug, 0, 48), '._-') ?: 'font';
        $hash = substr(sha1_file((string) $file['tmp_name']) ?: bin2hex(random_bytes(4)), 0, 8);
        $name = 'font_' . $hash . '_' . $slug . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
            throw new ApiException(500, 'storage_error', '字体文件保存失败');
        }
        @chmod($dest, 0640);
        return self::describe($name, (int) filesize($dest));
    }

    public static function delete(string $file): void
    {
        $path = self::path($file);
        if ($path && is_file($path)) {
            @unlink($path);
        }
    }
}
