<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
if (!Auth::check()) { json_err(401, 'unauthorized', '请先登录'); }
if (!Auth::isAdmin($pdo)) { json_err(403, 'forbidden', '只有管理员可以上传字体'); }
try { check_csrf(); } catch (ApiException $e) { json_err($e->status, $e->errorCode, $e->getMessage()); }
try {
    $font = FontLibrary::upload(is_array($_FILES['font'] ?? null) ? $_FILES['font'] : []);
    Db::addEvent($pdo, 'font.upload', '上传模板字体 ' . $font['name'], 'font', 0);
    json_out($font, 201);
} catch (ApiException $e) { json_err($e->status, $e->errorCode, $e->getMessage()); } catch (Throwable $e) { json_err(500, 'upload_failed', '字体上传失败'); }
