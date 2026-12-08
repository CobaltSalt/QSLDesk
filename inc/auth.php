<?php
declare(strict_types=1);

final class Auth
{
    public const CAPABILITIES = [
        'admin' => ['view', 'write', 'print', 'cards', 'addresses', 'address_all', 'eb', 'templates', 'global_settings', 'users', 'system', 'impersonate', 'wavelog'],
        'operator' => ['view', 'write', 'print', 'cards', 'addresses', 'eb', 'wavelog'],
        'viewer' => ['view', 'wavelog'],
    ];

    public static function start(array $config): void
    {
        if (PHP_SAPI === 'cli' || defined('QSL_TEST') || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $path = (string) ($config['cookie_path'] ?? base_path());
        if ($path === '' || $path[0] !== '/') {
            $path = '/';
        }
        $lifetime = max(0, (int) ($config['session_days'] ?? 7)) * 86400;
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) max(1440, $lifetime));
        session_name('QSLDESK');
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => $path,
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function ensureAdmin(PDO $pdo, array $config): void
    {
        $count = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM app_user');
        if ($count > 0) {
            return;
        }
        $callsign = norm_callsign((string) ($config['login_callsign'] ?? ''));
        if ($callsign === '') {
            $callsign = norm_callsign(Settings::get($pdo, 'my_callsign'));
        }
        if ($callsign === '' || !valid_callsign($callsign)) {
            $callsign = 'ADMIN';
        }
        $hash = (string) ($config['password_hash'] ?? '');
        if ($hash === '' && !empty($config['password'])) {
            $hash = password_hash((string) $config['password'], PASSWORD_DEFAULT);
        }
        if ($hash === '') {
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        }
        $now = now_utc();
        $stmt = $pdo->prepare(
            "INSERT INTO app_user (callsign, name, password_hash, is_admin, role, created_at, updated_at) VALUES (?, ?, ?, 1, 'admin', ?, ?)"
        );
        $stmt->execute([$callsign, Settings::get($pdo, 'my_name'), $hash, $now, $now]);
    }

    public static function id(): int
    {
        return (int) ($_SESSION['qsl_user_id'] ?? 0);
    }

    public static function ownerId(PDO $pdo): int
    {
        $id = self::id();
        if ($id <= 0) {
            return 0;
        }
        $row = Db::one($pdo, 'SELECT u.group_id, g.owner_user_id FROM app_user u LEFT JOIN permission_group g ON g.id = u.group_id WHERE u.id = ?', [$id]);
        $groupId = (int) ($row['group_id'] ?? 0);
        $ownerId = (int) ($row['owner_user_id'] ?? 0);
        return $groupId > 0 && $ownerId > 0 ? $ownerId : $id;
    }

    public static function group(PDO $pdo): ?array
    {
        $id = self::id();
        if ($id <= 0) {
            return null;
        }
        return Db::one($pdo, 'SELECT g.* FROM permission_group g JOIN app_user u ON u.group_id = g.id WHERE u.id = ?', [$id]);
    }

    public static function check(): bool
    {
        return (int) ($_SESSION['qsl_user_id'] ?? 0) > 0;
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            json_err(401, 'unauthorized', '请先登录');
        }
    }

    public static function user(PDO $pdo): ?array
    {
        $id = (int) ($_SESSION['qsl_user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $row = Db::one($pdo, 'SELECT id, callsign, name, is_admin, role, created_at, last_login_at, public_qsl_enabled, public_eyeball_enabled, public_faces_json, public_qsl_notice, public_eyeball_notice, public_postcard_enabled, public_postcard_notice, group_id, email, notify_email, smtp_enabled, smtp_host, smtp_port, smtp_secure, smtp_user, smtp_pass, smtp_from, smtp_from_name, invite_quota FROM app_user WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public static function role(PDO $pdo): string
    {
        $user = self::user($pdo);
        if ($user === null) {
            return 'viewer';
        }
        $role = (string) ($user['role'] ?? '');
        if (in_array($role, ['admin', 'operator', 'viewer'], true)) {
            return $role;
        }
        return (int) $user['is_admin'] === 1 ? 'admin' : 'operator';
    }

    public static function can(PDO $pdo, string $capability): bool
    {
        return in_array($capability, self::CAPABILITIES[self::role($pdo)] ?? [], true);
    }

    public static function isAdmin(PDO $pdo): bool
    {
        return self::role($pdo) === 'admin';
    }

    public static function canManageSettings(PDO $pdo): bool
    {
        return self::can($pdo, 'global_settings');
    }

    public static function canManageUsers(PDO $pdo): bool
    {
        return self::can($pdo, 'users');
    }

    public static function canWrite(PDO $pdo): bool
    {
        return in_array(self::role($pdo), ['admin', 'operator'], true);
    }

    public static function requireWrite(PDO $pdo): void
    {
        if (!self::canWrite($pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能执行此操作');
        }
    }

    public static function requireAdmin(PDO $pdo): void
    {
        if (!self::isAdmin($pdo)) {
            json_err(403, 'forbidden', '只有管理员可以管理账户');
        }
    }

    public static function stationConfig(PDO $pdo, array $config): array
    {
        $userId = self::id();
        $row = $userId > 0 ? Db::one($pdo, 'SELECT station_callsign, station_name, station_addr1, station_addr2, station_addr3, station_addr4, station_country, station_postcode FROM app_user WHERE id = ?', [$userId]) : null;
        if ($row && trim((string) ($row['station_callsign'] ?? '')) !== '') {
            return [
                'callsign' => (string) $row['station_callsign'],
                'name' => (string) $row['station_name'],
                'addr1' => (string) $row['station_addr1'],
                'addr2' => (string) $row['station_addr2'],
                'addr3' => (string) $row['station_addr3'],
                'addr4' => (string) $row['station_addr4'],
                'country' => (string) $row['station_country'],
                'postcode' => (string) $row['station_postcode'],
                'grid' => '',
                'personal' => true,
            ];
        }
        return [
            'callsign' => (string) Settings::get($pdo, 'my_callsign'),
            'name' => (string) Settings::get($pdo, 'my_name'),
            'addr1' => (string) Settings::get($pdo, 'return_addr1'),
            'addr2' => (string) Settings::get($pdo, 'return_addr2'),
            'addr3' => (string) Settings::get($pdo, 'return_addr3'),
            'addr4' => (string) Settings::get($pdo, 'return_addr4'),
            'country' => (string) Settings::get($pdo, 'my_country'),
            'postcode' => (string) Settings::get($pdo, 'my_postcode'),
            'grid' => '',
            'personal' => false,
        ];
    }

    public static function setStation(PDO $pdo, int $userId, array $data): void
    {
        $callsign = norm_callsign((string) ($data['callsign'] ?? ''));
        if ($callsign !== '' && !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '本台呼号格式不正确');
        }
        $fields = [
            'station_callsign' => $callsign,
            'station_name' => mb_substr(trim((string) ($data['name'] ?? '')), 0, 100),
            'station_addr1' => mb_substr(trim((string) ($data['addr1'] ?? '')), 0, 200),
            'station_addr2' => mb_substr(trim((string) ($data['addr2'] ?? '')), 0, 200),
            'station_addr3' => mb_substr(trim((string) ($data['addr3'] ?? '')), 0, 200),
            'station_addr4' => mb_substr(trim((string) ($data['addr4'] ?? '')), 0, 200),
            'station_country' => mb_substr(trim((string) ($data['country'] ?? '')), 0, 100),
            'station_postcode' => mb_substr(trim((string) ($data['postcode'] ?? '')), 0, 40),
            'updated_at' => now_utc(),
        ];
        $set = implode(', ', array_map(static fn ($key) => "{$key} = :{$key}", array_keys($fields)));
        $fields['id'] = $userId;
        $pdo->prepare("UPDATE app_user SET {$set} WHERE id = :id")->execute($fields);
    }

    public static function wavelogConfig(PDO $pdo, array $config): array
    {
        $url = '';
        $token = '';
        $userId = (int) ($_SESSION['qsl_user_id'] ?? 0);
        if ($userId > 0) {
            $row = Db::one($pdo, 'SELECT u.wavelog_url, u.wavelog_token, g.wavelog_url AS group_url, g.wavelog_token AS group_token
                FROM app_user u LEFT JOIN permission_group g ON g.id = u.group_id WHERE u.id = ?', [$userId]);
            if ($row) {
                $url = trim((string) ($row['group_url'] ?? ''));
                $token = trim((string) ($row['group_token'] ?? ''));
                if ($url === '' || $token === '') {
                    $url = trim((string) ($row['wavelog_url'] ?? ''));
                    $token = trim((string) ($row['wavelog_token'] ?? ''));
                }
            }
        }
        if ($userId <= 0) {
            $url = trim((string) ($config['wavelog_url'] ?? ''));
            $token = trim((string) ($config['wavelog_token'] ?? ''));
        }
        return [
            'url' => $url,
            'token' => $token,
            'timeout' => (int) ($config['wavelog_timeout'] ?? 15),
            'verify_tls' => (bool) ($config['wavelog_verify_tls'] ?? true),
            'user_id' => $userId,
            'configured' => $url !== '' && $token !== '',
        ];
    }

    public static function ensureWavelogMigration(PDO $pdo, array $config): void
    {
        if (Settings::get($pdo, 'wavelog_per_user_migrated') === '1') {
            return;
        }
        $url = trim((string) ($config['wavelog_url'] ?? ''));
        $token = trim((string) ($config['wavelog_token'] ?? ''));
        Settings::setMany($pdo, ['wavelog_per_user_migrated' => '1']);
        if ($url === '' || $token === '') {
            return;
        }
        $admin = Db::one($pdo, 'SELECT id, wavelog_url, wavelog_token FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
        if (!$admin) {
            return;
        }
        if (trim((string) ($admin['wavelog_url'] ?? '')) === '' && trim((string) ($admin['wavelog_token'] ?? '')) === '') {
            $pdo->prepare('UPDATE app_user SET wavelog_url = ?, wavelog_token = ?, updated_at = ? WHERE id = ?')
                ->execute([$url, $token, now_utc(), (int) $admin['id']]);
        }
    }

    public static function setWavelog(PDO $pdo, int $userId, string $url, string $token): void
    {
        $url = rtrim(trim($url), '/');
        $token = trim($token);
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            throw new ApiException(400, 'validation_error', 'Wavelog 地址必须以 http:// 或 https:// 开头');
        }
        if (strlen($url) > 255 || strlen($token) > 255) {
            throw new ApiException(400, 'validation_error', 'Wavelog 地址或 API Key 过长');
        }
        $pdo->prepare('UPDATE app_user SET wavelog_url = ?, wavelog_token = ?, updated_at = ? WHERE id = ?')
            ->execute([$url, $token, now_utc(), $userId]);
    }

    public static function firstAdminCallsign(PDO $pdo): string
    {
        $call = Db::scalar($pdo, 'SELECT callsign FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
        return $call === false || $call === null ? '' : (string) $call;
    }

    public static function attemptsAllowed(PDO $pdo, string $ip): bool
    {
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 900);
        $count = (int) Db::scalar(
            $pdo,
            'SELECT COUNT(*) FROM login_attempt WHERE ip = ? AND ts >= ?',
            [$ip, $since]
        );
        return $count < 8;
    }

    public static function login(PDO $pdo, array $config, string $callsign, string $password, string $ip): bool
    {
        if (!self::attemptsAllowed($pdo, $ip)) {
            throw new ApiException(429, 'too_many_attempts', '尝试次数过多，请 15 分钟后再试');
        }
        $login = trim($callsign);
        $call = norm_callsign($login);
        $alias = norm_login_alias($login);
        $user = $login === '' ? null : Db::one($pdo, 'SELECT * FROM app_user WHERE callsign = ? OR (login_alias <> \'\' AND login_alias = ?) LIMIT 1', [$call, $alias]);
        $passwordOk = $user !== null && password_verify($password, (string) $user['password_hash']);
        if (!$passwordOk) {
            $pdo->prepare('INSERT INTO login_attempt (ip, ts) VALUES (?, ?)')->execute([$ip, now_utc()]);
            return false;
        }
        $pdo->prepare('DELETE FROM login_attempt WHERE ip = ?')->execute([$ip]);
        $pdo->prepare('DELETE FROM login_attempt WHERE ts < ?')->execute([gmdate('Y-m-d\TH:i:s\Z', time() - 604800)]);
        $pdo->prepare('UPDATE app_user SET last_login_at = ?, updated_at = ? WHERE id = ?')->execute([now_utc(), now_utc(), (int) $user['id']]);
        session_regenerate_id(true);
        unset($_SESSION['qsl_impersonator_id'], $_SESSION['qsl_impersonator_callsign']);
        $_SESSION['qsl_auth'] = true;
        $_SESSION['qsl_user_id'] = (int) $user['id'];
        $_SESSION['qsl_admin'] = (int) $user['is_admin'] === 1;
        $_SESSION['qsl_role'] = (string) ($user['role'] ?? ((int) $user['is_admin'] === 1 ? 'admin' : 'operator'));
        $_SESSION['qsl_callsign'] = (string) $user['callsign'];
        $_SESSION['qsl_login_at'] = time();
        csrf_token();
        return true;
    }

    public static function changePassword(PDO $pdo, int $userId, string $current, string $new): void
    {
        $user = Db::one($pdo, 'SELECT * FROM app_user WHERE id = ?', [$userId]);
        if (!$user || !password_verify($current, (string) $user['password_hash'])) {
            throw new ApiException(400, 'invalid_password', '当前密码不正确');
        }
        if (strlen($new) < 8) {
            throw new ApiException(400, 'validation_error', '新密码至少 8 位');
        }
        $pdo->prepare('UPDATE app_user SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), now_utc(), $userId]);
    }

    public static function impersonator(): ?array
    {
        $id = (int) ($_SESSION['qsl_impersonator_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        return [
            'id' => $id,
            'callsign' => (string) ($_SESSION['qsl_impersonator_callsign'] ?? ''),
        ];
    }

    public static function impersonate(PDO $pdo, int $targetId): array
    {
        if (!self::isAdmin($pdo) || self::impersonator() !== null) {
            throw new ApiException(403, 'forbidden', '只有管理员可以切换账户');
        }
        $target = Db::one($pdo, 'SELECT id, callsign, is_admin, role FROM app_user WHERE id = ?', [$targetId]);
        if (!$target) {
            throw new ApiException(404, 'not_found', '目标账户不存在');
        }
        if ((int) $target['is_admin'] === 1) {
            throw new ApiException(400, 'validation_error', '不能切换为管理员账户');
        }
        $admin = self::user($pdo);
        if (!$admin) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        $_SESSION['qsl_impersonator_id'] = (int) $admin['id'];
        $_SESSION['qsl_impersonator_callsign'] = (string) $admin['callsign'];
        $_SESSION['qsl_user_id'] = (int) $target['id'];
        $_SESSION['qsl_admin'] = false;
        $_SESSION['qsl_role'] = (string) $target['role'];
        $_SESSION['qsl_callsign'] = (string) $target['callsign'];
        Db::addEvent($pdo, 'system.impersonate', '管理员 ' . $admin['callsign'] . ' 切换为 ' . $target['callsign'], 'app_user', (int) $target['id'], ['admin_id' => (int) $admin['id']]);
        return $target;
    }

    public static function stopImpersonate(PDO $pdo): void
    {
        $adminId = (int) ($_SESSION['qsl_impersonator_id'] ?? 0);
        if ($adminId <= 0) {
            return;
        }
        $admin = Db::one($pdo, 'SELECT id, callsign, is_admin, role FROM app_user WHERE id = ?', [$adminId]);
        if (!$admin) {
            self::logout();
            return;
        }
        $_SESSION['qsl_user_id'] = (int) $admin['id'];
        $_SESSION['qsl_admin'] = true;
        $_SESSION['qsl_role'] = (string) ($admin['role'] ?? 'admin');
        $_SESSION['qsl_callsign'] = (string) $admin['callsign'];
        unset($_SESSION['qsl_impersonator_id'], $_SESSION['qsl_impersonator_callsign']);
        Db::addEvent($pdo, 'system.impersonate.stop', '恢复管理员 ' . $admin['callsign'] . ' 会话', 'app_user', (int) $admin['id']);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
            session_destroy();
        }
    }
}
