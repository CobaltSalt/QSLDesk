<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
try {
    check_csrf();
} catch (ApiException $e) {
    http_response_code(403);
    echo 'CSRF 校验失败';
    exit;
}
Auth::logout();
header('Location: index.php');
exit;
