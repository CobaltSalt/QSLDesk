<?php
declare(strict_types=1);

/** QSL card template: background image for positioning + text boxes printed on card stock. */
final class QslCard
{
    public const FIELDS = [
        'qso_date' => '日期',
        'year' => '年',
        'month' => '月',
        'day' => '日',
        'time_on' => '时间',
        'time_utc' => 'UTC 时间',
        'time_bjt' => 'BJT 时间',
        'call' => '呼号',
        'mode' => '模式',
        'band' => '波段',
        'freq' => '频率',
        'rst_sent' => 'RST 发送',
        'rst_rcvd' => 'RST 接收',
        'sat_name' => '卫星',
        'station_grid' => '台址网格',
        'grid' => 'QSO 网格',
        'pse' => 'PSE 方块',
        'tnx' => 'TNX 方块',
        'sat_freq' => '↑/↓ 频率（分行）',
        'sat_freq_line' => '↑/↓ 频率（同行）',
        'uplink_freq' => '上行频率',
        'downlink_freq' => '下行频率',
    ];

    public const FIELD_GROUPS = [
        '日期与时间' => ['qso_date', 'year', 'month', 'day', 'time_utc', 'time_bjt'],
        '呼号与通信' => ['call', 'mode', 'band', 'freq'],
        '台址与状态' => ['station_grid', 'grid', 'pse', 'tnx'],
        '信号报告' => ['rst_sent', 'rst_rcvd'],
        '卫星' => ['sat_name', 'sat_freq_line'],
    ];

    public const EB_FIELDS = [
        'serial' => 'EyeBall 编号',
        'callsign' => '呼号',
        'location' => '地点',
        'qso_date' => '日期',
        'year' => '年',
        'month' => '月',
        'day' => '日',
        'time_on' => '时间（BJT）',
        'time_utc' => 'UTC 时间',
        'time_bjt' => 'BJT 时间',
        'notes' => '备注',
    ];

    public const EB_FIELD_GROUPS = [
        'EyeBall 信息' => ['serial', 'callsign', 'location'],
        '日期与时间' => ['qso_date', 'year', 'month', 'day', 'time_utc', 'time_bjt'],
        '备注' => ['notes'],
    ];

    public static function defaults(): array
    {
        return [
            'image' => '',
            'font' => '',
            'width_mm' => 140,
            'height_mm' => 90,
            'multi_qso' => false,
            'qso_count' => 1,
            'auto_direction' => 'vertical',
            'auto_gap' => 12,
            'blank_width' => 84,
            'fields' => [
                'call' => ['x' => 8, 'y' => 8, 'size' => 16, 'align' => 'left'],
                'qso_date' => ['x' => 8, 'y' => 30, 'size' => 10, 'align' => 'left'],
                'year' => ['x' => 8, 'y' => 22, 'size' => 10, 'align' => 'left'],
                'month' => ['x' => 22, 'y' => 22, 'size' => 10, 'align' => 'left'],
                'day' => ['x' => 32, 'y' => 22, 'size' => 10, 'align' => 'left'],
                'time_on' => ['x' => 38, 'y' => 30, 'size' => 10, 'align' => 'left'],
                'time_utc' => ['x' => 8, 'y' => 36, 'size' => 9, 'align' => 'left'],
                'time_bjt' => ['x' => 45, 'y' => 36, 'size' => 9, 'align' => 'left'],
                'mode' => ['x' => 8, 'y' => 43, 'size' => 10, 'align' => 'left'],
                'band' => ['x' => 35, 'y' => 43, 'size' => 10, 'align' => 'left'],
                'freq' => ['x' => 58, 'y' => 43, 'size' => 10, 'align' => 'left'],
                'rst_sent' => ['x' => 8, 'y' => 56, 'size' => 10, 'align' => 'left'],
                'rst_rcvd' => ['x' => 45, 'y' => 56, 'size' => 10, 'align' => 'left'],
                'sat_name' => ['x' => 8, 'y' => 68, 'size' => 10, 'align' => 'left'],
                'station_grid' => ['x' => 8, 'y' => 74, 'size' => 9, 'align' => 'left'],
                'pse' => ['x' => 8, 'y' => 82, 'size' => 4, 'align' => 'left'],
                'tnx' => ['x' => 20, 'y' => 82, 'size' => 4, 'align' => 'left'],
            ],
            'widgets' => [],
        ];
    }

    public static function ebDefaults(): array
    {
        return [
            'image' => '',
            'font' => '',
            'width_mm' => 140,
            'height_mm' => 90,
            'fields' => [
                'serial' => ['x' => 8, 'y' => 8, 'size' => 14, 'align' => 'left'],
                'callsign' => ['x' => 8, 'y' => 22, 'size' => 14, 'align' => 'left'],
                'location' => ['x' => 8, 'y' => 38, 'size' => 10, 'align' => 'left'],
                'qso_date' => ['x' => 8, 'y' => 52, 'size' => 10, 'align' => 'left'],
                'year' => ['x' => 45, 'y' => 52, 'size' => 10, 'align' => 'left'],
                'month' => ['x' => 58, 'y' => 52, 'size' => 10, 'align' => 'left'],
                'day' => ['x' => 68, 'y' => 52, 'size' => 10, 'align' => 'left'],
                'time_on' => ['x' => 8, 'y' => 64, 'size' => 10, 'align' => 'left'],
                'time_utc' => ['x' => 30, 'y' => 64, 'size' => 9, 'align' => 'left'],
                'time_bjt' => ['x' => 55, 'y' => 64, 'size' => 9, 'align' => 'left'],
                'notes' => ['x' => 8, 'y' => 78, 'size' => 9, 'align' => 'left'],
            ],
            'widgets' => [],
        ];
    }

    private static function templateOwner(): int
    {
        $pdo = $GLOBALS['pdo'] ?? null;
        return $pdo instanceof PDO ? Auth::ownerId($pdo) : Auth::id();
    }

    private static function templateDefaultKey(string $kind): string
    {
        return $kind . '_default_u' . self::templateOwner();
    }

    public static function migrateTemplateOwners(PDO $pdo): void
    {
        if (Settings::get($pdo, 'template_owners_migrated') === '1') {
            return;
        }
        $admin = (int) (Db::scalar($pdo, 'SELECT id FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1') ?: 0);
        if ($admin <= 0) {
            return;
        }
        foreach (['qsl_templates', 'eb_templates'] as $key) {
            $raw = Settings::get($pdo, $key);
            $items = $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($items)) {
                continue;
            }
            $changed = false;
            foreach ($items as $id => $item) {
                if (is_array($item) && !array_key_exists('owner_user_id', $item)) {
                    $items[$id]['owner_user_id'] = $admin;
                    $changed = true;
                }
            }
            if ($changed) {
                Settings::setMany($pdo, [$key => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        }
        Settings::setMany($pdo, ['template_owners_migrated' => '1']);
    }

    public static function templates(PDO $pdo, ?int $ownerId = null): array
    {        return TemplateRepository::templates($pdo, 'qsl', $ownerId);
    }

    public static function defaultId(PDO $pdo, ?array $templates = null): string
    {        return TemplateRepository::defaultId($pdo, 'qsl', $templates);
    }

    public static function template(PDO $pdo, string $id = ''): array
    {
        $templates = self::templates($pdo);
        if (!$templates) {
            $empty = self::normalize([]);
            $empty['id'] = '';
            $empty['name'] = 'QSL 卡';
            return $empty;
        }
        $id = $id !== '' ? $id : self::defaultId($pdo, $templates);
        return $templates[$id] ?? reset($templates);
    }

    public static function configured(PDO $pdo, string $id = ''): bool
    {
        $t = self::template($pdo, $id);
        return self::imageExists((string) ($t['image'] ?? ''));
    }

    public static function saveTemplate(PDO $pdo, array $data, string $id = ''): array
    {        return TemplateRepository::save($pdo, 'qsl', $data, $id);
    }

    public static function deleteTemplate(PDO $pdo, string $id): void
    {        TemplateRepository::delete($pdo, 'qsl', $id);
    }

    public static function imageExists(string $image): bool
    {
        $image = basename($image);
        return $image !== '' && is_file(dirname(__DIR__) . '/data/qsl/' . $image);
    }

    public static function normalize(array $data, ?array $defaults = null): array
    {
        $defaults = $defaults ?? self::defaults();
        $out = $defaults;
        $image = preg_replace('/[^A-Za-z0-9._-]/', '', basename((string) ($data['image'] ?? ''))) ?? '';
        $out['image'] = $image;
        $font = basename((string) ($data['font'] ?? ''));
        $out['font'] = FontLibrary::path($font) ? $font : '';
        foreach (['width_mm' => [50, 300], 'height_mm' => [40, 250]] as $field => [$min, $max]) {
            if (array_key_exists($field, $data)) {
                $value = (float) $data[$field];
                if ($value < $min || $value > $max) {
                    throw new ApiException(400, 'validation_error', $field . ' 超出范围');
                }
                $out[$field] = $value;
            }
        }
        $multiQso = !empty($data['multi_qso']);
        $qsoCount = $multiQso ? max(2, min(20, (int) ($data['qso_count'] ?? 2))) : 1;
        $out['multi_qso'] = $multiQso;
        $out['qso_count'] = $qsoCount;
        $out['auto_direction'] = (string) ($data['auto_direction'] ?? ($out['auto_direction'] ?? 'vertical')) === 'horizontal' ? 'horizontal' : 'vertical';
        $out['auto_gap'] = round(max(2.0, min(50.0, (float) ($data['auto_gap'] ?? ($out['auto_gap'] ?? 12)))), 1);
        $out['blank_width'] = round(max(20.0, min(98.0, (float) ($data['blank_width'] ?? ($out['blank_width'] ?? 84)))), 1);
        $savedFields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
        $out['fields'] = [];
        foreach ($savedFields as $key => $item) {
            if (!isset($defaults['fields'][$key]) || !is_array($item)) {
                continue;
            }
            $fallback = $defaults['fields'][$key];
            $x = array_key_exists('x', $item) ? (float) $item['x'] : $fallback['x'];
            $y = array_key_exists('y', $item) ? (float) $item['y'] : $fallback['y'];
            $size = array_key_exists('size', $item) ? (float) $item['size'] : $fallback['size'];
            $align = (string) ($item['align'] ?? $fallback['align']);
            if ($x < 0 || $x > 100 || $y < 0 || $y > 100) {
                throw new ApiException(400, 'validation_error', 'QSL 字段位置超出范围');
            }
            $minSize = in_array($key, ['pse', 'tnx'], true) ? 1 : 6;
            $maxSize = in_array($key, ['pse', 'tnx'], true) ? 30 : 48;
            if ($size < $minSize || $size > $maxSize) {
                throw new ApiException(400, 'validation_error', 'QSL 字段字号/边长超出范围');
            }
            if (!in_array($align, ['left', 'center', 'right'], true)) {
                $align = 'left';
            }
            $out['fields'][$key] = ['x' => $x, 'y' => $y, 'size' => $size, 'align' => $align];
        }
        if (isset($out['fields']['time_on']) && (isset($out['fields']['time_utc']) || isset($out['fields']['time_bjt']))) {
            unset($out['fields']['time_on']);
        }
        $widgets = [];
        $widgetIds = [];
        $fieldSlots = [];
        foreach (is_array($data['widgets'] ?? null) ? $data['widgets'] : [] as $item) {
            if (!is_array($item) || count($widgets) >= 50) {
                continue;
            }
            $type = (string) ($item['type'] ?? 'check');
            if (!in_array($type, ['check', 'line', 'strike', 'text', 'block', 'field', 'rmks'], true)) {
                continue;
            }
            $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($item['id'] ?? '')) ?? '';
            if ($id !== '' && isset($widgetIds[$id])) {
                // 旧版本快速拖动可能生成重复 ID；保留第一条，避免同一字段打印两次。
                continue;
            }
            if ($id === '') {
                $id = 'w' . bin2hex(random_bytes(4));
            }
            $widgetIds[$id] = true;
            $x = (float) ($item['x'] ?? 10);
            $y = (float) ($item['y'] ?? 10);
            $size = (float) ($item['size'] ?? 14);
            $width = (float) ($item['width'] ?? 30);
            $height = (float) ($item['height'] ?? 10);
            $sizeMm = (float) ($item['size_mm'] ?? 10);
            if (!array_key_exists('size_mm', $item) && $height >= 1 && $height <= 100) {
                $sizeMm = $height;
            }
            $text = mb_substr(trim((string) ($item['text'] ?? '')), 0, 80);
            if (in_array($type, ['line', 'strike', 'block', 'rmks'], true)) {
                $text = '';
            }
            $fieldKey = preg_replace('/[^a-z0-9_]/', '', (string) ($item['field'] ?? '')) ?? '';
            if ($type === 'field' && $fieldKey === '') {
                continue;
            }
            $qsoIndex = max(0, min($qsoCount, (int) ($item['qso_index'] ?? 0)));
            if ($type === 'field' && $qsoIndex > 0) {
                $slotKey = $fieldKey . '|' . $qsoIndex;
                if (isset($fieldSlots[$slotKey])) {
                    // 同一字段、同一 QSO 槽位只保留一条，防止重复行。
                    continue;
                }
                $fieldSlots[$slotKey] = true;
            }
            if ($x < 0 || $x > 100 || $y < 0 || $y > 100) {
                throw new ApiException(400, 'validation_error', 'QSL 部件位置超出范围');
            }
            if ($type === 'block') {
                if ($sizeMm < 1 || $sizeMm > 100) {
                    throw new ApiException(400, 'validation_error', '黑色方块边长必须在 1 到 100 mm 之间');
                }
                $size = 14;
                $width = 10;
                $height = 10;
            } else {
                if ($size < 4 || $size > 72 || $width < 1 || $width > 100 || $height < 1 || $height > 100) {
                    throw new ApiException(400, 'validation_error', 'QSL 部件参数超出范围');
                }
                $sizeMm = 10;
            }
            $widgets[] = ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'size' => $size, 'width' => $width, 'height' => $height, 'size_mm' => $sizeMm, 'text' => $text, 'field' => $fieldKey, 'qso_index' => $qsoIndex];
        }
        $out['widgets'] = $widgets;
        return $out;
    }

    public static function ebTemplates(PDO $pdo, ?int $ownerId = null): array
    {        return TemplateRepository::templates($pdo, 'eb', $ownerId);
    }

    public static function ebDefaultId(PDO $pdo, ?array $templates = null): string
    {        return TemplateRepository::defaultId($pdo, 'eb', $templates);
    }

    public static function ebTemplate(PDO $pdo, string $id = ''): array
    {
        $templates = self::ebTemplates($pdo);
        if (!$templates) {
            $empty = self::normalize([], self::ebDefaults());
            $empty['id'] = '';
            $empty['name'] = 'EyeBall 卡';
            return $empty;
        }
        $id = $id !== '' ? $id : self::ebDefaultId($pdo, $templates);
        return $templates[$id] ?? reset($templates);
    }

    public static function ebConfigured(PDO $pdo, string $id = ''): bool
    {
        $template = self::ebTemplate($pdo, $id);
        return self::imageExists((string) ($template['image'] ?? ''));
    }

    public static function saveEbTemplate(PDO $pdo, array $data, string $id = ''): array
    {        return TemplateRepository::save($pdo, 'eb', $data, $id);
    }

    public static function deleteEbTemplate(PDO $pdo, string $id): void
    {        TemplateRepository::delete($pdo, 'eb', $id);
    }

    public static function ebTemplateSummary(array $template): array
    {
        $image = (string) ($template['image'] ?? '');
        return [
            'id' => (string) ($template['id'] ?? ''),
            'name' => (string) ($template['name'] ?? 'EyeBall 卡'),
            'configured' => self::imageExists($image),
            'width_mm' => (float) ($template['width_mm'] ?? 140),
            'height_mm' => (float) ($template['height_mm'] ?? 90),
            'image_url' => $image !== '' ? 'qsl_image.php?file=' . rawurlencode($image) : '',
            'font' => (string) ($template['font'] ?? ''),
            'font_url' => (string) ($template['font'] ?? '') !== '' ? 'font.php?file=' . rawurlencode((string) $template['font']) : '',
            'font_family' => (string) ($template['font'] ?? '') !== '' ? FontLibrary::describe((string) $template['font'])['family'] : '',
            'multi_qso' => !empty($template['multi_qso']),
            'qso_count' => max(1, (int) ($template['qso_count'] ?? 1)),
            'fields' => $template['fields'] ?? [],
            'widgets' => $template['widgets'] ?? [],
            'field_labels' => self::EB_FIELDS,
            'field_groups' => self::EB_FIELD_GROUPS,
        ];
    }

    public static function ebValues(array $card): array
    {
        $date = (string) ($card['qso_date'] ?? '');
        $parts = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) ? $m : ['', '', '', ''];
        $timeUtc = self::clockText((string) ($card['time_utc'] ?? ''));
        if ($timeUtc === '') {
            $timeBjtLegacy = self::clockText((string) ($card['time_on'] ?? ''));
            $timeUtc = self::shiftClock($timeBjtLegacy, -8);
        }
        $timeBjt = self::shiftClock($timeUtc, 8);
        return [
            'serial' => (string) ($card['serial'] ?? ''),
            'callsign' => (string) ($card['callsign'] ?? ''),
            'location' => (string) ($card['location'] ?? ''),
            'qso_date' => $date,
            'year' => $parts[1],
            'month' => $parts[2],
            'day' => $parts[3],
            'time_on' => $timeUtc,
            'time_utc' => $timeUtc,
            'time_bjt' => $timeBjt,
            'notes' => trim((string) ($card['notes'] ?? '')) !== '' ? trim((string) $card['notes']) : 'Eyeball QSO',
        ];
    }

    public static function blankMarkerText(float $width): string
    {
        $count = max(2, min(24, (int) round(max(20.0, min(98.0, $width)) / 12)));
        $dash = str_repeat('—', $count);
        return $dash . '（以下空白）' . $dash;
    }

    public static function qsoFieldValue(array $card, int $qsoIndex, string $field): string
    {
        $values = is_array($card['values'] ?? null) ? $card['values'] : [];
        if ($qsoIndex > 0) {
            if (!isset($card['qsos'][$qsoIndex - 1]['values'])) {
                // A slot which has no QSO must stay empty. Only QSO 1 may fall
                // back to the card-level snapshot (needed for old jobs).
                return $qsoIndex === 1 ? trim((string) ($values[$field] ?? '')) : '';
            }
            $values = is_array($card['qsos'][$qsoIndex - 1]['values']) ? $card['qsos'][$qsoIndex - 1]['values'] : [];
            if ($qsoIndex === 1) {
                foreach (($card['values'] ?? []) as $key => $value) {
                    if (trim((string) ($values[$key] ?? '')) === '') {
                        $values[$key] = $value;
                    }
                }
            }
        }
        return trim((string) ($values[$field] ?? ''));
    }

    /** Return the position of the automatic blank-space marker on a multi-QSO card. */
    public static function blankMarkerPosition(array $template, int $qsoCount): ?array
    {
        $template = self::normalize($template);
        $limit = (int) ($template['qso_count'] ?? 1);
        if (empty($template['multi_qso']) || $qsoCount < 1 || $qsoCount >= $limit) {
            return null;
        }
        $slot = $qsoCount + 1;
        $xs = [];
        $nextYs = [];
        $actualYs = [];
        $slotYs = [];
        foreach ($template['widgets'] as $widget) {
            if ((string) ($widget['type'] ?? '') !== 'field') {
                continue;
            }
            $index = (int) ($widget['qso_index'] ?? 0);
            if ($index === $slot) {
                $xs[] = (float) $widget['x'];
                $nextYs[] = (float) $widget['y'];
            }
            if ($index > 0) {
                $slotYs[$index][] = (float) $widget['y'];
            }
            if ($index >= 1 && $index <= $qsoCount) {
                $actualYs[] = (float) $widget['y'];
            }
        }
        $gap = max(3.0, (float) ($template['auto_gap'] ?? 12));
        $nextY = $nextYs ? min($nextYs) : null;
        $lastY = $actualYs ? max($actualYs) : null;
        if ($nextYs) {
            $x = max(2.0, min(90.0, min($xs)));
            $y = $nextY;
            if ($lastY !== null && $y < $lastY + $gap) {
                $y = $lastY + $gap;
            }
        } else {
            $last = $slotYs[$qsoCount] ?? [];
            $prev = $slotYs[$qsoCount - 1] ?? [];
            $lastY = $last ? min($last) : 20.0;
            $prevY = $prev ? min($prev) : ($lastY - 12.0);
            $y = $lastY + max(3.0, $lastY - $prevY, $gap);
            $x = 8.0;
        }
        $y = max(2.0, min(92.0, $y));
        $width = max(20.0, min(98.0, (float) ($template['blank_width'] ?? 84), 98.0 - $x));
        return ['x' => round($x, 1), 'y' => round($y, 1), 'width' => round($width, 1)];
    }

    public static function matchingTemplate(PDO $pdo, int $qsoCount, bool $multi): string
    {
        $templates = self::templates($pdo);
        if ($multi) {
            $qsoCount = max(2, min(20, $qsoCount));
            foreach ($templates as $id => $template) {
                if (!empty($template['multi_qso']) && (int) ($template['qso_count'] ?? 1) >= $qsoCount && self::configured($pdo, (string) $id)) {
                    return (string) $id;
                }
            }
            foreach ($templates as $id => $template) {
                if (!empty($template['multi_qso']) && (int) ($template['qso_count'] ?? 1) >= $qsoCount) {
                    return (string) $id;
                }
            }
            return '';
        }
        return self::defaultId($pdo);
    }

    public static function templateSummary(array $template): array
    {
        $image = (string) ($template['image'] ?? '');
        return [
            'id' => (string) ($template['id'] ?? ''),
            'name' => (string) ($template['name'] ?? 'QSL 卡'),
            'configured' => self::imageExists($image),
            'width_mm' => (float) ($template['width_mm'] ?? 140),
            'height_mm' => (float) ($template['height_mm'] ?? 90),
            'image_url' => $image !== '' ? 'qsl_image.php?file=' . rawurlencode($image) : '',
            'font' => (string) ($template['font'] ?? ''),
            'font_url' => (string) ($template['font'] ?? '') !== '' ? 'font.php?file=' . rawurlencode((string) $template['font']) : '',
            'font_family' => (string) ($template['font'] ?? '') !== '' ? FontLibrary::describe((string) $template['font'])['family'] : '',
            'multi_qso' => !empty($template['multi_qso']),
            'qso_count' => max(1, (int) ($template['qso_count'] ?? 1)),
            'fields' => $template['fields'] ?? [],
            'widgets' => $template['widgets'] ?? [],
            'field_labels' => self::FIELDS,
            'field_groups' => self::FIELD_GROUPS,
        ];
    }

    /** Values printed on a card for a card_out row. */
    public static function values(array $card): array
    {
        $qso = is_array($card['qso'] ?? null) ? $card['qso'] : [];
        $raw = is_array($qso['raw'] ?? null) ? $qso['raw'] : $qso;
        $get = static function (array $sources, array $keys): string {
            foreach ($sources as $source) {
                foreach ($keys as $key) {
                    if (isset($source[$key]) && trim((string) $source[$key]) !== '') {
                        return trim((string) $source[$key]);
                    }
                }
            }
            return '';
        };
        $date = (string) ($card['qso_date'] ?? $get([$qso, $raw], ['qso_date']));
        $parts = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) ? $m : ['', '', '', ''];
        $plainFreq = self::freqText($get([$qso, $raw], ['freq', 'frequency']));
        $satName = $get([$qso, $raw], ['sat_name', 'satname', 'satellite']);
        $satMode = $get([$qso, $raw], ['sat_mode', 'satmode']);
        $propMode = $get([$qso, $raw], ['prop_mode', 'propmode']);
        $isSatellite = $satName !== '' || $satMode !== '' || strtoupper($propMode) === 'SAT';
        $up = self::freqText($get([$qso, $raw], ['uplink_freq', 'uplink', 'freq_tx', 'tx_freq']));
        $down = self::freqText($get([$qso, $raw], ['downlink_freq', 'downlink', 'freq_rx', 'rx_freq']));
        if ($isSatellite && $plainFreq !== '') {
            if ($up === '') {
                $up = $plainFreq;
            } elseif ($down === '') {
                $down = $plainFreq;
            }
        }
        $decimals = max(3, self::freqDecimals($up), self::freqDecimals($down));
        $up = self::fixedFreq($up, $decimals);
        $down = self::fixedFreq($down, $decimals);
        $satLines = [];
        if ($up !== '') {
            $satLines[] = '↑' . $up;
        }
        if ($down !== '') {
            $satLines[] = '↓' . $down;
        }
        $satFreq = implode("\n", $satLines);
        $satFreqLine = implode(' ', $satLines);
        $freq = $isSatellite && $satFreq !== '' ? $satFreq : $plainFreq;
        $qslRcvd = strtoupper($get([$qso, $raw], ['qsl_rcvd', 'qslr', 'qsl_received']));
        $received = in_array($qslRcvd, ['Y', 'YES', '1', 'TRUE'], true) || (string) ($card['status'] ?? '') === 'replied';
        $timeOn = self::clockText($get([$qso, $raw], ['time_on', 'time']));
        if ($timeOn === '') {
            // Extra QSO snapshots often keep only a date at the top level;
            // the original Wavelog timestamp with time is in raw.qso_date.
            $dateTime = $get([$raw, $qso], ['qso_date', 'qso_date_off']);
            if (preg_match('/(\d{2}:\d{2})/', $dateTime, $tm)) {
                $timeOn = $tm[1];
            }
        }
        return [
            'qso_date' => $date,
            'year' => $parts[1],
            'month' => $parts[2],
            'day' => $parts[3],
            'time_on' => $timeOn,
            'time_utc' => $timeOn,
            'time_bjt' => self::shiftClock($timeOn, 8),
            'call' => (string) ($card['qso_call'] ?? $get([$qso, $raw], ['call', 'callsign'])),
            'mode' => (string) ($card['qso_mode'] ?? $get([$qso, $raw], ['mode'])),
            'band' => (string) ($card['qso_band'] ?? $get([$qso, $raw], ['band'])),
            'freq' => $freq,
            'rst_sent' => $get([$qso, $raw], ['rst_sent', 'rstsend']),
            'rst_rcvd' => $get([$qso, $raw], ['rst_rcvd', 'rstrecv']),
            'sat_name' => $satName,
            'station_grid' => strtoupper($get([$qso, $raw], ['station_gridsquare', 'station_grid', 'my_gridsquare'])),
            'grid' => strtoupper($get([$qso, $raw], ['gridsquare', 'grid', 'qth_grid'])),
            'pse' => $received ? '' : 'PSE',
            'tnx' => $received ? 'TNX' : '',
            'sat_freq' => $satFreq,
            'sat_freq_line' => $satFreqLine,
            'uplink_freq' => $up,
            'downlink_freq' => $down,
        ];
    }

    private static function clockText(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?/', $value, $m)) {
            $hour = max(0, min(23, (int) $m[1]));
            $minute = max(0, min(59, (int) $m[2]));
            return sprintf('%02d:%02d', $hour, $minute);
        }
        return $value;
    }

    private static function shiftClock(string $value, int $hours): string
    {
        if (!preg_match('/^(\d{2}):(\d{2})$/', $value, $m)) {
            return $value;
        }
        $total = ((int) $m[1] * 60 + (int) $m[2] + $hours * 60) % 1440;
        if ($total < 0) {
            $total += 1440;
        }
        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    private static function freqDecimals(string $value): int
    {
        return preg_match('/\.(\d+)$/', $value, $m) ? strlen($m[1]) : 0;
    }

    private static function fixedFreq(string $value, int $decimals): string
    {
        if ($value === '' || !is_numeric($value)) {
            return $value;
        }
        return number_format((float) $value, $decimals, '.', '');
    }

    private static function freqText(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (is_numeric($value)) {
            $n = (float) $value;
            if ($n >= 1000000) {
                $n /= 1000000;
            } elseif ($n >= 1000) {
                $n /= 1000;
            }
            return rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
        }
        return $value;
    }
}
