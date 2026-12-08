<?php
declare(strict_types=1);

/** Reusable label presets (one job can use any preset). */
final class LabelProfile
{
    public static function defaults(): array
    {
        return [
            'L75x50' => ['key' => 'L75x50', 'name' => '75 × 50 mm', 'width_mm' => 75, 'height_mm' => 50, 'dpi' => 203, 'printer' => ''],
            'L100x50' => ['key' => 'L100x50', 'name' => '100 × 50 mm', 'width_mm' => 100, 'height_mm' => 50, 'dpi' => 203, 'printer' => ''],
            'L100x100' => ['key' => 'L100x100', 'name' => '100 × 100 mm', 'width_mm' => 100, 'height_mm' => 100, 'dpi' => 203, 'printer' => ''],
            'L60x40' => ['key' => 'L60x40', 'name' => '60 × 40 mm', 'width_mm' => 60, 'height_mm' => 40, 'dpi' => 203, 'printer' => ''],
        ];
    }

    public static function profiles(PDO $pdo): array
    {
        $defaults = self::defaults();
        $raw = PrintSettings::get($pdo, 'label_profiles');
        $saved = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($saved) || !$saved) {
            return $defaults;
        }
        if (isset($saved['B3'])) {
            $legacy = is_array($saved['B3']) ? $saved['B3'] : [];
            if (!isset($saved['L75x50'])) {
                $saved['L75x50'] = $legacy;
            }
            if (isset($saved['L75x50']['name']) && stripos((string) $saved['L75x50']['name'], 'B3') !== false) {
                $saved['L75x50']['name'] = '75 × 50 mm';
            }
            unset($saved['B3']);
        }
        $result = [];
        foreach ($saved as $key => $item) {
            if (!is_array($item) || count($result) >= 50) {
                continue;
            }
            $fallback = $defaults['L75x50'];
            $fallback['key'] = (string) $key;
            $fallback['name'] = (string) ($item['name'] ?? $fallback['name']);
            $result[(string) $key] = self::normalize($item, $fallback, (string) $key);
        }
        return $result ?: $defaults;
    }

    public static function defaultKey(PDO $pdo): string
    {
        $profiles = self::profiles($pdo);
        $key = trim(PrintSettings::get($pdo, 'label_default'));
        if ($key === 'B3') {
            $key = 'L75x50';
        }
        return isset($profiles[$key]) ? $key : (string) array_key_first($profiles);
    }

    public static function profile(PDO $pdo, string $key): array
    {
        $profiles = self::profiles($pdo);
        if (!isset($profiles[$key])) {
            throw new ApiException(400, 'validation_error', '标签规格不存在');
        }
        return $profiles[$key];
    }

    public static function normalize(array $data, array $fallback, string $key = ''): array
    {
        $key = preg_replace('/[^A-Za-z0-9_-]/', '', $key !== '' ? $key : (string) ($data['key'] ?? $fallback['key'])) ?? '';
        if ($key === '') {
            $key = (string) $fallback['key'];
        }
        $key = mb_substr($key, 0, 32);
        $out = $fallback;
        $out['key'] = $key;
        $name = trim((string) ($data['name'] ?? $fallback['name']));
        $out['name'] = mb_substr($name !== '' ? $name : (string) $fallback['name'], 0, 40);
        foreach (['width_mm' => [20, 150], 'height_mm' => [15, 150], 'dpi' => [100, 600]] as $field => [$min, $max]) {
            if (array_key_exists($field, $data)) {
                $value = (float) $data[$field];
                if ($value < $min || $value > $max) {
                    throw new ApiException(400, 'validation_error', $field . ' 超出范围');
                }
                $out[$field] = $field === 'dpi' ? (int) $value : $value;
            }
        }
        $out['printer'] = mb_substr(trim((string) ($data['printer'] ?? ($fallback['printer'] ?? ''))), 0, 80);
        return $out;
    }

    public static function geometry(array $profile): array
    {
        $w = (float) $profile['width_mm'];
        $h = (float) $profile['height_mm'];
        $dpi = (int) $profile['dpi'];
        return [
            'width_mm' => $w, 'height_mm' => $h, 'dpi' => $dpi,
            'width_px' => (int) round($w / 25.4 * $dpi),
            'height_px' => (int) round($h / 25.4 * $dpi),
        ];
    }

    public static function saveFromSettings(PDO $pdo, array $data): ?array
    {
        if (!array_key_exists('label_profile_keys', $data)) {
            return null;
        }
        $keys = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $data['label_profile_keys'])))));
        $keys = array_slice($keys, 0, 50);
        $profiles = [];
        $fallback = self::defaults()['L75x50'];
        foreach ($keys as $key) {
            $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $key) ?? '';
            if ($clean === '') {
                continue;
            }
            $prefix = 'lp_' . $clean . '_';
            $candidate = $fallback;
            $candidate['key'] = $clean;
            foreach (['name', 'width_mm', 'height_mm', 'dpi', 'printer'] as $field) {
                if (array_key_exists($prefix . $field, $data)) {
                    $candidate[$field] = $data[$prefix . $field];
                }
            }
            $profiles[$clean] = self::normalize($candidate, $candidate, $clean);
        }
        if (!$profiles) {
            throw new ApiException(400, 'validation_error', '至少保留一个标签规格');
        }
        return $profiles;
    }
}
