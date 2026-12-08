<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$code = normalize_scan_code((string) ($_GET['c'] ?? ($_GET['scan'] ?? '')));
$target = 'index.php' . ($code ? '?scan=' . rawurlencode($code) : '');
header('Location: ' . $target);
exit;
