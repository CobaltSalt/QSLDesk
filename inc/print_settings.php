<?php
declare(strict_types=1);

/**
 * Per-account print configuration.
 *
 * Values are stored as a JSON overlay on app_user. Missing keys fall back to
 * the legacy global setting, so existing installations keep their defaults.
 */
final class PrintSettings
{
    private static array $cache = [];
    public const KEYS = [
        'print_mode', 'print_offset_x_mm', 'print_offset_y_mm', 'envelope_offset_x_mm', 'envelope_offset_y_mm',
        'label_profiles', 'label_default', 'label_width_mm', 'label_height_mm', 'label_dpi',
        'print_labels', 'envelope_profiles', 'envelope_default',
        'envelope_print_sender', 'envelope_print_postcode', 'envelope_rotation', 'printer_name',
    ];

    public static function all(PDO $pdo): array
    {
        $userId = Auth::id();
        $cacheKey = 'u' . $userId;
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }
        $global = Settings::all($pdo);
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = (string) ($global[$key] ?? '');
        }
        if ($userId <= 0) {
            self::$cache[$cacheKey] = $out;
            return $out;
        }
        $raw = (string) (Db::scalar($pdo, 'SELECT print_settings_json FROM app_user WHERE id = ?', [$userId]) ?: '');
        $saved = $raw !== '' ? json_decode($raw, true) : null;
        if (is_array($saved)) {
            foreach (self::KEYS as $key) {
                if (array_key_exists($key, $saved)) {
                    $out[$key] = (string) $saved[$key];
                }
            }
        }
        self::$cache[$cacheKey] = $out;
        return $out;
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }

    public static function get(PDO $pdo, string $key): string
    {
        if (!in_array($key, self::KEYS, true)) {
            return '';
        }
        return (string) (self::all($pdo)[$key] ?? '');
    }

    public static function save(PDO $pdo, array $values): void
    {
        $userId = Auth::id();
        if ($userId <= 0) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        $currentRaw = (string) (Db::scalar($pdo, 'SELECT print_settings_json FROM app_user WHERE id = ?', [$userId]) ?: '');
        $current = $currentRaw !== '' ? json_decode($currentRaw, true) : [];
        if (!is_array($current)) {
            $current = [];
        }
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $values)) {
                $current[$key] = (string) $values[$key];
            }
        }
        $pdo->prepare('UPDATE app_user SET print_settings_json = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_utc(), $userId]);
        self::clearCache();
    }
}
