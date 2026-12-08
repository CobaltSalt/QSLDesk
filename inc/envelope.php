<?php
declare(strict_types=1);

/**
 * Built-in envelope presets for direct printing on a dot-matrix printer.
 * Values are millimetres and point sizes; all can be adjusted in Settings.
 */
final class Envelope
{
    public const CODES = ['DL', 'ZL', 'C5', 'C4'];

    public static function defaults(): array
    {
        return [
            'DL' => [
                'key' => 'DL', 'name' => 'DL（220 × 110）',
                'width_mm' => 220, 'height_mm' => 110,
                'margin_top_mm' => 8, 'margin_left_mm' => 10, 'margin_right_mm' => 10, 'margin_bottom_mm' => 8,
                'sender_font_pt' => 8, 'recipient_font_pt' => 12,
                'offset_x_mm' => 0, 'offset_y_mm' => 0, 'printer' => '',
            ],
            'ZL' => [
                'key' => 'ZL', 'name' => 'ZL（230 × 120）',
                'width_mm' => 230, 'height_mm' => 120,
                'margin_top_mm' => 8, 'margin_left_mm' => 10, 'margin_right_mm' => 10, 'margin_bottom_mm' => 8,
                'sender_font_pt' => 8, 'recipient_font_pt' => 12,
                'offset_x_mm' => 0, 'offset_y_mm' => 0, 'printer' => '',
            ],
            'C5' => [
                'key' => 'C5', 'name' => 'C5（229 × 162）',
                'width_mm' => 229, 'height_mm' => 162,
                'margin_top_mm' => 10, 'margin_left_mm' => 12, 'margin_right_mm' => 12, 'margin_bottom_mm' => 10,
                'sender_font_pt' => 9, 'recipient_font_pt' => 14,
                'offset_x_mm' => 0, 'offset_y_mm' => 0, 'printer' => '',
            ],
            'C4' => [
                'key' => 'C4', 'name' => 'C4（324 × 229）',
                'width_mm' => 324, 'height_mm' => 229,
                'margin_top_mm' => 12, 'margin_left_mm' => 15, 'margin_right_mm' => 15, 'margin_bottom_mm' => 12,
                'sender_font_pt' => 10, 'recipient_font_pt' => 16,
                'offset_x_mm' => 0, 'offset_y_mm' => 0, 'printer' => '',
            ],
        ];
    }

    public static function profiles(PDO $pdo): array
    {
        $defaults = self::defaults();
        $raw = PrintSettings::get($pdo, 'envelope_profiles');
        $saved = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($saved)) {
            return $defaults;
        }
        $result = $defaults;
        foreach ($defaults as $code => $fallback) {
            if (isset($saved[$code]) && is_array($saved[$code])) {
                $result[$code] = self::normalize($saved[$code], $fallback);
            }
        }
        return $result;
    }

    public static function defaultKey(PDO $pdo): string
    {
        $key = strtoupper(trim(PrintSettings::get($pdo, 'envelope_default')));
        return in_array($key, self::CODES, true) ? $key : 'DL';
    }

    public static function profile(PDO $pdo, string $key): array
    {
        $key = strtoupper(trim($key));
        $profiles = self::profiles($pdo);
        if (!isset($profiles[$key])) {
            throw new ApiException(400, 'validation_error', '信封规格不存在');
        }
        return $profiles[$key];
    }

    public static function normalize(array $data, array $fallback): array
    {
        $out = $fallback;
        $out['key'] = (string) $fallback['key'];
        $name = trim((string) ($data['name'] ?? $fallback['name']));
        $out['name'] = $name !== '' ? mb_substr($name, 0, 40) : (string) $fallback['name'];
        foreach ([
            'width_mm' => [80, 400], 'height_mm' => [50, 300],
            'margin_top_mm' => [0, 50], 'margin_left_mm' => [0, 50],
            'margin_right_mm' => [0, 50], 'margin_bottom_mm' => [0, 50],
            'sender_font_pt' => [6, 24], 'recipient_font_pt' => [6, 32],
            'offset_x_mm' => [-30, 30], 'offset_y_mm' => [-30, 30],
        ] as $field => [$min, $max]) {
            if (array_key_exists($field, $data)) {
                $value = (float) $data[$field];
                if ($value < $min || $value > $max) {
                    throw new ApiException(400, 'validation_error', $field . ' 超出范围');
                }
                $out[$field] = $value;
            }
        }
        $out['printer'] = mb_substr(trim((string) ($data['printer'] ?? $fallback['printer'])), 0, 80);
        // Keep the recipient block inside the printable area.
        $out['margin_right_mm'] = min((float) $out['margin_right_mm'], (float) $out['width_mm'] - 20);
        $out['margin_bottom_mm'] = min((float) $out['margin_bottom_mm'], (float) $out['height_mm'] - 20);
        return $out;
    }

    public static function saveFromSettings(PDO $pdo, array $data): ?array
    {
        $defaults = self::defaults();
        $profiles = self::profiles($pdo);
        $seen = false;
        foreach ($defaults as $code => $fallback) {
            $fields = [
                'name', 'width_mm', 'height_mm', 'margin_top_mm', 'margin_left_mm',
                'margin_right_mm', 'margin_bottom_mm', 'sender_font_pt', 'recipient_font_pt',
                'offset_x_mm', 'offset_y_mm', 'printer',
            ];
            $candidate = $profiles[$code] ?? $fallback;
            $has = false;
            foreach ($fields as $field) {
                $key = 'env_' . $code . '_' . $field;
                if (array_key_exists($key, $data)) {
                    $candidate[$field] = $data[$key];
                    $has = true;
                }
            }
            if ($has) {
                $seen = true;
                $profiles[$code] = self::normalize($candidate, $fallback);
            }
        }
        return $seen ? $profiles : null;
    }
}
