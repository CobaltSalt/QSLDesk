<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? '');
$body = [];
if ($method === 'POST') {
    try {
        check_csrf();
        $body = read_json();
    } catch (ApiException $e) {
        json_err($e->status, $e->errorCode, $e->getMessage(), $e->details);
    }
}
$service = new PublicRequestService($pdo, $config);
$u = trim((string) ($body['u'] ?? ($_GET['u'] ?? '')));
$owner = $service->owner($u);
if (!$owner || !$service->enabled($owner, 'eyeball')) {
    json_err(404, 'not_found', '这个呼号没有开放 EyeBall 自助申请');
}
try {
    if ($action === 'status' && $method === 'GET') {
        json_out(['existing' => $service->existingForCallsign((int) $owner['id'], (string) ($_GET['callsign'] ?? ''))]);
    }
    if ($action === 'info' && $method === 'GET') {
        json_out([
            'owner' => ['callsign' => (string) $owner['callsign'], 'station_callsign' => (string) $owner['station_callsign']],
            'faces' => $service->facesForKind($owner, 'eyeball'),
            'existing' => $service->existingForCallsign((int) $owner['id'], ''),
        ]);
    }
    if ($action === 'submit' && $method === 'POST') {
        if (trim((string) ($body['website'] ?? '')) !== '') {
            json_err(400, 'validation_error', '提交失败');
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip !== '') {
            $recent = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM qsl_request WHERE source_ip = ? AND created_at >= ?', [$ip, gmdate('Y-m-d\TH:i:s\Z', time() - 600)]);
            if ($recent >= 5) {
                json_err(429, 'rate_limited', '提交过于频繁，请稍后再试');
            }
        }
        json_out($service->submitEyeball($owner, $body, $ip), 201);
    }
    throw new ApiException(400, 'validation_error', '未知请求');
} catch (ApiException $e) {
    json_err($e->status, $e->errorCode, $e->getMessage(), $e->details);
} catch (Throwable $e) {
    json_err(500, 'request_failed', '申请处理失败，请稍后重试');
}
