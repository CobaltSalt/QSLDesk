<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? '');
$body = [];
if ($method === 'POST') {
    try { check_csrf(); $body = read_json(); } catch (ApiException $e) { json_err($e->status, $e->errorCode, $e->getMessage(), $e->details); }
}
try {
    if ((string) Settings::get($pdo, 'registration_enabled') !== '1') {
        throw new ApiException(403, 'registration_closed', '自助注册暂未开放');
    }
    if ($action === 'send_code' && $method === 'POST') {
        $email = clean_text($body['email'] ?? '', 200, true);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(400, 'validation_error', '邮箱格式不正确');
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $recent = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM registration_code WHERE source_ip = ? AND kind = ? AND created_at >= ?', [$ip, 'email', gmdate('Y-m-d\TH:i:s\Z', time() - 600)]);
        if ($recent >= 3) {
            throw new ApiException(429, 'rate_limited', '验证码发送过于频繁，请稍后再试');
        }
        $code = (string) random_int(100000, 999999);
        $now = now_utc();
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 600);
        $pdo->prepare('INSERT INTO registration_code (email, code_hash, kind, role, expires_at, source_ip, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?)')
            ->execute([$email, password_hash($code, PASSWORD_DEFAULT), 'email', 'operator', $expires, $ip, $now]);
        Mailer::sendVerificationCode($email, $code);
        json_out(['sent' => true, 'expires_in' => 600]);
    }
    if ($action === 'register' && $method === 'POST') {
        $callsign = norm_callsign((string) ($body['callsign'] ?? ''));
        $email = clean_text($body['email'] ?? '', 200, true);
        $password = (string) ($body['password'] ?? '');
        $code = clean_text($body['code'] ?? '', 80, true);
        $name = clean_text($body['name'] ?? '', 100, true);
        if ($callsign === '' || !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(400, 'validation_error', '邮箱格式不正确');
        }
        if (strlen($password) < 8) {
            throw new ApiException(400, 'validation_error', '密码至少 8 位');
        }
        if ($code === '') {
            throw new ApiException(400, 'validation_error', '请填写邮箱验证码或授权码');
        }
        if (Db::scalar($pdo, 'SELECT 1 FROM app_user WHERE callsign = ?', [$callsign])) {
            throw new ApiException(409, 'already_exists', '该呼号账户已存在');
        }
        $row = null;
        foreach (Db::all($pdo, "SELECT * FROM registration_code WHERE used_at IS NULL AND expires_at >= ? ORDER BY id DESC LIMIT 50", [now_utc()]) as $candidate) {
            if (!password_verify($code, (string) $candidate['code_hash'])) {
                continue;
            }
            if ((string) $candidate['kind'] === 'email' && strcasecmp((string) $candidate['email'], $email) !== 0) {
                continue;
            }
            $row = $candidate;
            break;
        }
        if (!$row) {
            throw new ApiException(400, 'invalid_code', '验证码或授权码无效、已使用或已过期');
        }
        $role = in_array((string) $row['role'], ['admin', 'operator', 'viewer'], true) ? (string) $row['role'] : 'operator';
        if ($role === 'admin') {
            $role = 'operator';
        }
        $now = now_utc();
        $pdo->prepare('INSERT INTO app_user (callsign, name, email, password_hash, is_admin, role, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
            ->execute([$callsign, $name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $now, $now]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE registration_code SET used_at = ? WHERE id = ?')->execute([$now, (int) $row['id']]);
        $_SESSION['qsl_user_id'] = $id;
        Db::addEvent($pdo, 'registration.create', '自助注册账户 ' . $callsign, 'app_user', $id);
        json_out(['registered' => true, 'redirect' => 'index.php']);
    }
    throw new ApiException(400, 'validation_error', '未知请求');
} catch (ApiException $e) { json_err($e->status, $e->errorCode, $e->getMessage(), $e->details); } catch (Throwable $e) { json_err(500, 'registration_failed', '注册处理失败：' . $e->getMessage()); }
