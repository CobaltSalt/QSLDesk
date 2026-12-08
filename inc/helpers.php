<?php
declare(strict_types=1);

final class ApiException extends RuntimeException
{
    public int $status;
    public string $errorCode;
    public array $details;

    public function __construct(int $status, string $code, string $message, array $details = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errorCode = $code;
        $this->details = $details;
    }
}

final class WavelogException extends RuntimeException
{
    public ?int $status;
    public string $errorCode;
    public array $details;

    public function __construct(string $message, ?int $status = null, string $code = 'wavelog_error', array $details = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errorCode = $code;
        $this->details = $details;
    }
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    echo json_encode(['ok' => true, 'data' => $data], $flags);
    exit;
}

function json_err(int $status, string $code, string $message, array $details = []): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $error = ['code' => $code, 'message' => $message];
    if ($details) {
        $error['details'] = $details;
    }
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new ApiException(400, 'invalid_json', '请求体不是合法 JSON');
    }
    return $data;
}

function now_utc(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function today(): string
{
    return gmdate('Y-m-d');
}

function valid_date(?string $value): bool
{
    if (!$value || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $value));
    return checkdate($m, $d, $y);
}

function date_or_today(?string $value): string
{
    return valid_date($value) ? (string) $value : today();
}

function add_days(string $date, int $days): string
{
    $dt = new DateTimeImmutable($date . ' 12:00:00');
    return $dt->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

function days_between(string $start, string $end): int
{
    $a = new DateTimeImmutable($start . ' 00:00:00');
    $b = new DateTimeImmutable($end . ' 00:00:00');
    return (int) $a->diff($b)->format('%r%a');
}

function qso_date_only(?string $value): string
{
    if (!$value) {
        return '';
    }
    return preg_split('/[ T]/', trim($value))[0] ?? '';
}

function norm_callsign(?string $value): string
{
    $value = strtoupper(trim((string) $value));
    $value = preg_replace('/\s+/', '', $value) ?? '';
    return $value;
}

function valid_callsign(string $callsign): bool
{
    return (bool) preg_match('/^[A-Z0-9][A-Z0-9\/]{2,19}$/', $callsign)
        && preg_match('/[A-Z]/', $callsign);
}

function clean_text(mixed $value, int $max = 10000, bool $singleLine = false): string
{
    if (!is_scalar($value)) {
        return '';
    }
    $text = (string) $value;
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    if ($singleLine) {
        $text = preg_replace('/[\r\n\t]+/u', ' ', $text) ?? '';
    }
    $text = trim($text);
    if ($max > 0 && mb_strlen($text, 'UTF-8') > $max) {
        $text = mb_substr($text, 0, $max, 'UTF-8');
    }
    return $text;
}

function str_field(array $data, string $key, string $default = ''): string
{
    $value = $data[$key] ?? $default;
    return is_scalar($value) ? clean_text($value) : $default;
}

function int_field(array $data, string $key, int $default = 0): int
{
    $value = $data[$key] ?? $default;
    return is_numeric($value) ? (int) $value : $default;
}

function bool_field(array $data, string $key, bool $default = false): bool
{
    if (!array_key_exists($key, $data)) {
        return $default;
    }
    $value = $data[$key];
    if (is_bool($value)) {
        return $value;
    }
    return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
}

function is_safe_public_url(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
        return false;
    }
    $host = strtolower(trim((string) ($parts['host'] ?? '')));
    if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
        return false;
    }
    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        $resolved = @gethostbynamel($host);
        if (is_array($resolved)) {
            $ips = $resolved;
        }
    }
    if (!$ips) {
        return false;
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
}

function base_path(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($script), '/.');
    return $dir === '' ? '/' : $dir . '/';
}

function public_base(array $config): string
{
    $configured = trim((string) ($config['public_url'] ?? ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    if (PHP_SAPI === 'cli') {
        return 'http://localhost/qsl';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $path = base_path();
    return $scheme . '://' . $host . rtrim($path, '/');
}

function qr_payload(array $config, string $code): string
{
    $base = public_base($config);
    return $base === '' ? $code : $base . '/s.php?c=' . rawurlencode($code);
}

function csrf_token(): string
{
    if (empty($_SESSION['qsl_csrf'])) {
        $_SESSION['qsl_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['qsl_csrf'];
}

function check_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ''));
    if (empty($_SESSION['qsl_csrf']) || !hash_equals((string) $_SESSION['qsl_csrf'], $sent)) {
        throw new ApiException(403, 'csrf_failed', 'CSRF 校验失败，请刷新页面重试');
    }
}

function generate_scan_code(): string
{
    $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $raw = '';
    $max = strlen($alphabet) - 1;
    for ($i = 0; $i < 8; $i++) {
        $raw .= $alphabet[random_int(0, $max)];
    }
    return 'QSL1-' . substr($raw, 0, 4) . '-' . substr($raw, 4);
}

function normalize_scan_code(?string $raw): ?string
{
    if ($raw === null) {
        return null;
    }
    $text = trim($raw);
    if ($text === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $text)) {
        $parts = parse_url($text);
        if (is_array($parts)) {
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $query);
                if (!empty($query['c'])) {
                    $text = (string) $query['c'];
                } elseif (!empty($query['code'])) {
                    $text = (string) $query['code'];
                }
            }
            if ($text === trim($raw)) {
                $segments = array_values(array_filter(explode('/', (string) ($parts['path'] ?? ''))));
                $text = $segments ? (string) end($segments) : $text;
            }
        }
    }
    $text = preg_replace('/^QSL:/i', '', $text) ?? $text;
    $text = strtoupper(trim($text));
    if (preg_match('/^QSL1-[0-9A-Z]{4}-[0-9A-Z]{4}$/', $text)) {
        return $text;
    }
    $compact = preg_replace('/[^0-9A-Z-]/', '', $text) ?? '';
    if (strlen($compact) >= 6 && strlen($compact) <= 32) {
        return $compact;
    }
    return null;
}

function mask_token(string $token): string
{
    if ($token === '') {
        return '';
    }
    if (strlen($token) <= 10) {
        return str_repeat('*', strlen($token));
    }
    return substr($token, 0, 5) . '…' . substr($token, -4);
}

function parse_csv(string $csv): array
{
    $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
    if (!$lines) {
        return [];
    }
    $header = str_getcsv(array_shift($lines));
    $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header);
    $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $values = str_getcsv($line);
        $row = [];
        foreach ($header as $i => $key) {
            $row[$key] = trim((string) ($values[$i] ?? ''));
        }
        if ($row) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function status_text(string $status): string
{
    return [
        'draft' => '待打印',
        'printed' => '已打印',
        'sent' => '已寄出',
        'replied' => '已回卡',
        'returned' => '退信',
        'cancelled' => '已取消',
    ][$status] ?? $status;
}

function method_text(string $method): string
{
    return [
        'direct' => 'Direct',
        'bureau' => 'BURO',
        'manager' => 'Manager',
        'electronic' => 'Electronic',
        'hand' => 'Hand',
        'other' => 'Other',
    ][$method] ?? $method;
}

function qsl_via_code(string $method): string
{
    return [
        'direct' => 'D',
        'bureau' => 'B',
        'manager' => 'M',
        'electronic' => 'E',
    ][$method] ?? 'D';
}

function norm_login_alias(string $value): string
{
    return strtolower(trim($value));
}

function valid_login_alias(string $value): bool
{
    return $value !== '' && preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/', $value) === 1;
}
