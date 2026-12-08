<?php
declare(strict_types=1);

final class Settings
{
    public const SETTINGS_VERSION = 4;
    private static ?array $cache = null;
    public const DEFAULTS = [
        'my_callsign' => 'BD3RER',
        'my_name' => '',
        'return_addr1' => '',
        'return_addr2' => '',
        'return_addr3' => '',
        'return_addr4' => '',
        'my_country' => 'China',
        'my_postcode' => '',
        'envelope_default' => 'DL',
        'envelope_profiles' => '',
        'envelope_print_sender' => '1',
        'envelope_print_postcode' => '1',
        'envelope_rotation' => '0',
        'default_method' => 'direct',
        'direct_days' => '60',
        'bureau_days' => '180',
        'label_width_mm' => '75',
        'label_height_mm' => '50',
        'label_dpi' => '203',
        'printer_name' => '',
        'print_labels' => 'all',
        'print_mode' => 'labels',
        'label_profiles' => '',
        'label_default' => 'L75x50',
        'qsl_template' => '',
        'qsl_templates' => '',
        'qsl_default' => '',
        'eb_template' => '',
        'eb_templates' => '',
        'eb_default' => '',
        'public_base_url' => '',
        'auto_sync_wavelog' => '1',
        'default_qsl_via' => '',
        'postage_provider' => 'CN',
        'postage_rules' => '',
        'theme' => 'light',
        'language' => 'zh-CN',
        'print_offset_x_mm' => '0',
        'print_offset_y_mm' => '0',
        'envelope_offset_x_mm' => '0',
        'envelope_offset_y_mm' => '0',
        'email_enabled' => '0',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_secure' => 'tls',
        'smtp_user' => '',
        'smtp_pass' => '',
        'smtp_from' => '',
        'smtp_from_name' => 'QSL Desk',
        'notify_to' => '',
        'notify_owner' => '1',
        'notify_requester' => '1',
        'wavelog_per_user_migrated' => '0',
        'template_owners_migrated' => '0',
        'template_tables_migrated_v23' => '0',
        'cancelled_cleanup_v1' => '0',
        'registration_enabled' => '0',
        'hitokoto_enabled' => '0',
        'hitokoto_api' => 'https://international.v1.hitokoto.cn/',
        'hitokoto_categories' => '',
    ];

    public static function ensure(PDO $pdo): void
    {
        try {
            $version = (int) (Db::scalar($pdo, "SELECT `value` FROM setting WHERE `key` = 'settings_version'") ?: 0);
        } catch (Throwable $e) {
            $version = 0;
        }
        if ($version >= self::SETTINGS_VERSION) {
            return;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO `setting` (`key`, `value`, updated_at) VALUES (?, ?, ?) ON CONFLICT(`key`) DO NOTHING'
        );
        $now = now_utc();
        foreach (self::DEFAULTS as $key => $value) {
            $stmt->execute([$key, $value, $now]);
        }
        if ($version < 4) {
            $current = (string) (Db::scalar($pdo, "SELECT `value` FROM setting WHERE `key` = 'hitokoto_api'") ?: '');
            if ($current === '' || $current === 'https://v1.hitokoto.cn/') {
                $pdo->prepare("UPDATE setting SET `value` = ?, updated_at = ? WHERE `key` = 'hitokoto_api'")->execute(['https://international.v1.hitokoto.cn/', $now]);
            }
        }
        $pdo->prepare("INSERT INTO setting (`key`, `value`, updated_at) VALUES ('settings_version', ?, ?) ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`, updated_at = excluded.updated_at")
            ->execute([(string) self::SETTINGS_VERSION, $now]);
        self::$cache = null;
    }

    public static function all(PDO $pdo): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $values = self::DEFAULTS;
        foreach (Db::all($pdo, 'SELECT `key`, `value` FROM `setting`') as $row) {
            $values[$row['key']] = $row['value'];
        }
        self::$cache = $values;
        return $values;
    }

    public static function get(PDO $pdo, string $key): string
    {
        $values = self::all($pdo);
        return (string) ($values[$key] ?? (self::DEFAULTS[$key] ?? ''));
    }

    public static function setMany(PDO $pdo, array $values): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO `setting` (`key`, `value`, updated_at) VALUES (?, ?, ?)
             ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`, updated_at = excluded.updated_at'
        );
        $now = now_utc();
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            $stmt->execute([$key, (string) $value, $now]);
            if (self::$cache !== null) {
                self::$cache[$key] = (string) $value;
            }
        }
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    public static function geometry(array $settings): array
    {
        $w = max(20.0, min((float) ($settings['label_width_mm'] ?? 75), 150.0));
        $h = max(15.0, min((float) ($settings['label_height_mm'] ?? 50), 150.0));
        $dpi = max(100, min((int) ($settings['label_dpi'] ?? 203), 600));
        return [
            'width_mm' => $w,
            'height_mm' => $h,
            'dpi' => $dpi,
            'width_px' => (int) ceil($w / 25.4 * $dpi),
            'height_px' => (int) ceil($h / 25.4 * $dpi),
        ];
    }
}
