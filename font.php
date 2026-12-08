<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
if (!Auth::check()) { http_response_code(403); exit; }
$file = trim((string) ($_GET['file'] ?? ''));
$path = FontLibrary::path($file);
if (!$path) { http_response_code(404); exit; }
$ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
$mime = ['ttf' => 'font/ttf', 'otf' => 'font/otf', 'woff' => 'font/woff', 'woff2' => 'font/woff2'][$ext] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=86400');
header('Content-Length: ' . (string) filesize($path));
readfile($path);
