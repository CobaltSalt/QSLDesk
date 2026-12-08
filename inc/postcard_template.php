<?php
declare(strict_types=1);

/** 明信片文字模板：卡背为背景，字段/组件按百分比定位。独立于 QSL 卡背模板。 */
final class PostcardTemplate
{
    public const FIELD_KEYS = [
        'message' => '留言',
        'name' => '姓名',
        'addr1' => '地址行 1',
        'addr2' => '地址行 2',
        'addr3' => '地址行 3',
        'addr4' => '地址行 4',
        'postcode' => '邮政编码',
        'country' => '国家 / 地区',
        'station' => '本台信息',
    ];

    private static function ownerId(): int
    {
        $pdo = $GLOBALS['pdo'] ?? null;
        return $pdo instanceof PDO ? Auth::ownerId($pdo) : Auth::id();
    }

    private static function key(): string
    {
        return 'postcard_template_u' . self::ownerId();
    }

    public static function defaultFields(): array
    {
        return [
            ['id' => 'pc-message', 'type' => 'field', 'key' => 'message', 'x' => 5, 'y' => 7, 'size' => 9, 'width' => 50, 'height' => 82, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-name', 'type' => 'field', 'key' => 'name', 'x' => 57, 'y' => 27, 'size' => 12, 'width' => 39, 'height' => 8, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-addr1', 'type' => 'field', 'key' => 'addr1', 'x' => 57, 'y' => 35, 'size' => 9, 'width' => 39, 'height' => 6, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-addr2', 'type' => 'field', 'key' => 'addr2', 'x' => 57, 'y' => 41, 'size' => 9, 'width' => 39, 'height' => 6, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-addr3', 'type' => 'field', 'key' => 'addr3', 'x' => 57, 'y' => 47, 'size' => 9, 'width' => 39, 'height' => 6, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-addr4', 'type' => 'field', 'key' => 'addr4', 'x' => 57, 'y' => 53, 'size' => 9, 'width' => 39, 'height' => 6, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-postcode', 'type' => 'field', 'key' => 'postcode', 'x' => 57, 'y' => 62, 'size' => 15, 'width' => 30, 'height' => 8, 'align' => 'left', 'spacing' => 1.5, 'text' => ''],
            ['id' => 'pc-country', 'type' => 'field', 'key' => 'country', 'x' => 57, 'y' => 72, 'size' => 9, 'width' => 39, 'height' => 6, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-station', 'type' => 'field', 'key' => 'station', 'x' => 5, 'y' => 88, 'size' => 8, 'width' => 40, 'height' => 6, 'align' => 'left', 'spacing' => 0, 'text' => ''],
            ['id' => 'pc-stamp', 'type' => 'stamp', 'key' => '', 'x' => 78, 'y' => 5, 'size' => 7, 'width' => 17, 'height' => 26, 'align' => 'center', 'spacing' => 0, 'text' => '邮票 / STAMP'],
        ];
    }

    private static function legacyFields(array $data): array
    {
        if (!isset($data['message_x'])) {
            return [];
        }
        $fields = self::defaultFields();
        $map = [
            'message' => ['message_x', 'message_y', 'message_w', 'message_h', 'font_size'],
            'name' => ['address_x', 'address_y', 'address_w', null, 'address_size'],
            'postcode' => ['address_x', 'address_y', 'address_w', null, 'address_size'],
        ];
        foreach ($fields as &$field) {
            $key = (string) ($field['key'] ?? '');
            if (!isset($map[$key])) {
                continue;
            }
            [$xk, $yk, $wk, $hk, $sk] = $map[$key];
            $field['x'] = (float) ($data[$xk] ?? $field['x']);
            $field['y'] = (float) ($data[$yk] ?? $field['y']);
            $field['width'] = (float) ($data[$wk] ?? $field['width']);
            if ($hk) {
                $field['height'] = (float) ($data[$hk] ?? $field['height']);
            }
            $field['size'] = (float) ($data[$sk] ?? $field['size']);
        }
        unset($field);
        return $fields;
    }

    public static function normalize(array $data): array
    {
        $out = [
            'name' => mb_substr(trim((string) ($data['name'] ?? '默认明信片文字模板')), 0, 60) ?: '默认明信片文字模板',
            'orientation' => (string) ($data['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape',
            'width_mm' => round(max(50.0, min(300.0, (float) ($data['width_mm'] ?? 150))), 1),
            'height_mm' => round(max(40.0, min(250.0, (float) ($data['height_mm'] ?? 100))), 1),
            'fields' => [],
        ];
        if ($out['orientation'] === 'portrait' && $out['width_mm'] > $out['height_mm']) {
            [$out['width_mm'], $out['height_mm']] = [$out['height_mm'], $out['width_mm']];
        }
        if ($out['orientation'] === 'landscape' && $out['height_mm'] > $out['width_mm']) {
            [$out['width_mm'], $out['height_mm']] = [$out['height_mm'], $out['width_mm']];
        }
        $raw = is_array($data['fields'] ?? null) && $data['fields'] ? $data['fields'] : self::legacyFields($data);
        if (!$raw) {
            $raw = self::defaultFields();
        }
        $seen = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = (string) ($item['type'] ?? 'field');
            if (!in_array($type, ['field', 'text', 'stamp', 'line'], true)) {
                $type = 'field';
            }
            $key = (string) ($item['key'] ?? '');
            if ($type === 'field' && !isset(self::FIELD_KEYS[$key])) {
                $type = 'text';
            }
            $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($item['id'] ?? '')) ?? '';
            if ($id === '' || isset($seen[$id])) {
                $id = 'pc' . bin2hex(random_bytes(3));
            }
            $seen[$id] = true;
            $out['fields'][] = [
                'id' => $id,
                'type' => $type,
                'key' => $type === 'field' ? $key : '',
                'text' => mb_substr(trim((string) ($item['text'] ?? ($type === 'text' ? '文字' : ''))), 0, 200),
                'x' => round(max(0.0, min(98.0, (float) ($item['x'] ?? 5))), 1),
                'y' => round(max(0.0, min(98.0, (float) ($item['y'] ?? 5))), 1),
                'size' => round(max(5.0, min(48.0, (float) ($item['size'] ?? 9))), 1),
                'width' => round(max(2.0, min(100.0, (float) ($item['width'] ?? 20))), 1),
                'height' => round(max(2.0, min(100.0, (float) ($item['height'] ?? 8))), 1),
                'align' => in_array((string) ($item['align'] ?? 'left'), ['left', 'center', 'right'], true) ? (string) $item['align'] : 'left',
                'spacing' => round(max(0.0, min(10.0, (float) ($item['spacing'] ?? 0))), 2),
            ];
            if (count($out['fields']) >= 40) {
                break;
            }
        }
        return $out;
    }

    public static function get(PDO $pdo): array
    {
        return TemplateRepository::postcardGet($pdo);
    }

    public static function save(PDO $pdo, array $data): array
    {
        return TemplateRepository::postcardSave($pdo, $data);
    }

    public static function css(array $template): string
    {
        // Do not normalize here: preview/print may intentionally swap width/height
        // for a portrait face while the template default remains landscape.
        $w = round(max(50.0, min(300.0, (float) ($template['width_mm'] ?? 150))), 1);
        $h = round(max(40.0, min(250.0, (float) ($template['height_mm'] ?? 100))), 1);
        return '--pc-w:' . $w . 'mm;--pc-h:' . $h . 'mm;--pc-ar:' . $w . '/' . $h . ';';
    }
}
