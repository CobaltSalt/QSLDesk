<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? '');
$body = [];
if ($method === 'POST') {
    try { check_csrf(); $body = read_json(); } catch (ApiException $e) { json_err($e->status, $e->errorCode, $e->getMessage(), $e->details); }
}
$service = new PublicRequestService($pdo, $config);
$u = trim((string) ($body['u'] ?? ($_GET['u'] ?? '')));
$owner = $service->owner($u);
if (!$owner || !$service->enabled($owner, 'postcard')) {
    json_err(404, 'not_found', '这个呼号没有开放明信片自助申请');
}
try {
    if ($action === 'info' && $method === 'GET') {
        json_out(['owner' => ['callsign' => (string) $owner['callsign'], 'station_callsign' => (string) $owner['station_callsign']], 'faces' => $service->facesForKind($owner, 'postcard')]);
    }
    if ($action === 'hitokoto' && $method === 'GET') {
        if ((string) Settings::get($pdo, 'hitokoto_enabled') !== '1') {
            json_err(403, 'hitokoto_disabled', '一言功能未开启');
        }
        $endpoint = trim((string) Settings::get($pdo, 'hitokoto_api'));
        $parts = parse_url($endpoint);
        if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || (string) ($parts['host'] ?? '') === '') {
            json_err(409, 'hitokoto_error', '一言接口地址不可用');
        }
        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        $query['encode'] = 'json';
        $query['charset'] = 'utf-8';
        if (!isset($query['max_length'])) {
            $query['max_length'] = 80;
        }
        $url = strtolower((string) $parts['scheme']) . '://' . (string) $parts['host']
            . (isset($parts['port']) ? ':' . (int) $parts['port'] : '')
            . ((string) ($parts['path'] ?? '') !== '' ? (string) $parts['path'] : '/')
            . '?' . http_build_query($query);
        $categories = array_values(array_filter(array_map('trim', explode(',', strtolower((string) Settings::get($pdo, 'hitokoto_categories'))))));
        $allowed = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l'];
        foreach ($categories as $cat) {
            if (in_array($cat, $allowed, true)) {
                $url .= '&c=' . rawurlencode($cat);
            }
        }
        if (!is_safe_public_url($url)) {
            json_err(409, 'hitokoto_error', '一言接口地址不可用');
        }
        $cacheFile = __DIR__ . '/data/hitokoto-cache.json';
        $cacheKey = hash('sha256', $url);
        $cache = null;
        if (is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && (string) ($cached['key'] ?? '') === $cacheKey) {
                $cache = $cached;
            }
        }
        if ($cache && time() - (int) ($cache['ts'] ?? 0) < 300) {
            json_out(['text' => (string) $cache['text'], 'from' => (string) $cache['from'], 'from_who' => (string) ($cache['from_who'] ?? ''), 'url' => (string) ($cache['url'] ?? ''), 'cached' => true]);
        }
        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT_MS => 7000,
                CURLOPT_CONNECTTIMEOUT_MS => 4000,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_NOSIGNAL => true,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 3, 'header' => "Accept: application/json\r\n"], 'https' => ['timeout' => 3]]);
            $raw = @file_get_contents($url, false, $ctx);
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $text = '';
        $from = '';
        $fromWho = '';
        $publicUrl = '';
        if (is_array($data)) {
            $text = clean_text((string) ($data['hitokoto'] ?? $data['text'] ?? ''), 300, false);
            $from = clean_text((string) ($data['from'] ?? $data['source'] ?? ''), 120, true);
            $fromWho = clean_text((string) ($data['from_who'] ?? ''), 120, true);
            $uuid = (string) ($data['uuid'] ?? '');
            if (preg_match('/^[A-Za-z0-9-]{8,64}$/', $uuid)) {
                $publicUrl = 'https://hitokoto.cn?uuid=' . rawurlencode($uuid);
            }
        }
        if ($text !== '') {
            @file_put_contents($cacheFile, json_encode(['key' => $cacheKey, 'text' => $text, 'from' => $from, 'from_who' => $fromWho, 'url' => $publicUrl, 'ts' => time()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            @chmod($cacheFile, 0640);
            json_out(['text' => $text, 'from' => $from, 'from_who' => $fromWho, 'url' => $publicUrl, 'cached' => false]);
        }
        if ($cache && time() - (int) ($cache['ts'] ?? 0) < 86400) {
            json_out(['text' => (string) $cache['text'], 'from' => (string) $cache['from'], 'from_who' => (string) ($cache['from_who'] ?? ''), 'url' => (string) ($cache['url'] ?? ''), 'cached' => true]);
        }
        json_err(502, 'hitokoto_error', '一言接口暂时不可用');
    }
    if ($action === 'status' && $method === 'GET') {
        json_out(['existing' => $service->existingForCallsign((int) $owner['id'], (string) ($_GET['callsign'] ?? ''))]);
    }
    if ($action === 'submit' && $method === 'POST') {
        if (trim((string) ($body['website'] ?? '')) !== '') json_err(400, 'validation_error', '提交失败');
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip !== '') {
            $recent = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM qsl_request WHERE source_ip = ? AND created_at >= ?', [$ip, gmdate('Y-m-d\TH:i:s\Z', time() - 600)]);
            if ($recent >= 5) json_err(429, 'rate_limited', '提交过于频繁，请稍后再试');
        }
        json_out($service->submitPostcard($owner, $body, $ip), 201);
    }
    throw new ApiException(400, 'validation_error', '未知请求');
} catch (ApiException $e) { json_err($e->status, $e->errorCode, $e->getMessage(), $e->details); } catch (Throwable $e) { json_err(500, 'request_failed', '申请处理失败，请稍后重试'); }
