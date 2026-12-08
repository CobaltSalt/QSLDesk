<?php
declare(strict_types=1);

/** 模板持久化：QSL/EyeBall/明信片模板均使用独立表，不再写入 setting JSON。 */
final class TemplateRepository
{
    private static bool $migrated = false;

    public static function ownerId(PDO $pdo, ?int $ownerId = null): int
    {
        return $ownerId ?? Auth::ownerId($pdo);
    }

    public static function templates(PDO $pdo, string $kind, ?int $ownerId = null): array
    {
        $owner = self::ownerId($pdo, $ownerId);
        $rows = Db::all($pdo, 'SELECT * FROM qsl_template WHERE owner_user_id = ? AND kind = ? ORDER BY sort_order, created_at, id LIMIT 20', [$owner, $kind]);
        if (!$rows) {
            return [];
        }
        $ids = array_map(static fn (array $row): string => (string) $row['id'], $rows);
        $fields = [];
        $widgets = [];
        if ($ids) {
            $place = implode(',', array_fill(0, count($ids), '?'));
            foreach (Db::all($pdo, "SELECT * FROM qsl_template_field WHERE template_id IN ({$place})", $ids) as $f) {
                $fields[(string) $f['template_id']][(string) $f['field_key']] = [
                    'x' => (float) $f['x'], 'y' => (float) $f['y'], 'size' => (float) $f['size'], 'align' => (string) $f['align'],
                ];
            }
            foreach (Db::all($pdo, "SELECT * FROM qsl_template_widget WHERE template_id IN ({$place}) ORDER BY sort_order, widget_id", $ids) as $w) {
                $widgets[(string) $w['template_id']][] = [
                    'id' => (string) $w['widget_id'], 'type' => (string) $w['type'], 'field' => (string) $w['field_key'],
                    'x' => (float) $w['x'], 'y' => (float) $w['y'], 'size' => (float) $w['size'],
                    'width' => (float) $w['width'], 'height' => (float) $w['height'], 'size_mm' => (float) $w['size_mm'],
                    'text' => (string) $w['text'], 'qso_index' => (int) $w['qso_index'],
                ];
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $id = (string) $row['id'];
            $data = $row;
            $data['id'] = $id;
            $data['fields'] = $fields[$id] ?? [];
            $data['widgets'] = $widgets[$id] ?? [];
            $defaults = $kind === 'eb' ? QslCard::ebDefaults() : null;
            $template = QslCard::normalize($data, $defaults);
            $template['id'] = $id;
            $template['name'] = (string) $row['name'];
            $template['is_default'] = (int) $row['is_default'];
            $out[$id] = $template;
        }
        return $out;
    }

    public static function save(PDO $pdo, string $kind, array $data, string $id = ''): array
    {
        $owner = self::ownerId($pdo);
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', $id !== '' ? $id : (string) ($data['id'] ?? '')) ?? '';
        if ($id === '') {
            $id = ($kind === 'eb' ? 'eb' : 'qsl') . bin2hex(random_bytes(4));
        }
        $existing = Db::one($pdo, 'SELECT * FROM qsl_template WHERE id = ?', [$id]);
        if ($existing && (int) $existing['owner_user_id'] !== $owner) {
            throw new ApiException(404, 'not_found', '模板不存在');
        }
        $template = QslCard::normalize($data, $kind === 'eb' ? QslCard::ebDefaults() : null);
        $template['id'] = $id;
        $template['name'] = mb_substr(trim((string) ($data['name'] ?? ($kind === 'eb' ? 'EyeBall 卡' : 'QSL 卡'))), 0, 60)
            ?: ($kind === 'eb' ? 'EyeBall 卡' : 'QSL 卡');
        $now = now_utc();
        $sort = $existing ? (int) $existing['sort_order'] : 0;
        if (!$existing) {
            $sort = (int) (Db::scalar($pdo, 'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM qsl_template WHERE owner_user_id = ? AND kind = ?', [$owner, $kind]) ?: 1);
        }
        $pdo->beginTransaction();
        try {
            $params = [
                $owner, $kind, $template['name'], (string) ($template['image'] ?? ''), (string) ($template['font'] ?? ''),
                (float) ($template['width_mm'] ?? 140), (float) ($template['height_mm'] ?? 90),
                !empty($template['multi_qso']) ? 1 : 0, (int) ($template['qso_count'] ?? 1),
                (string) ($template['auto_direction'] ?? 'vertical'), (float) ($template['auto_gap'] ?? 12), (float) ($template['blank_width'] ?? 84),
                $sort, $now,
            ];
            if ($existing) {
                $pdo->prepare('UPDATE qsl_template SET owner_user_id=?, kind=?, name=?, image=?, font=?, width_mm=?, height_mm=?, multi_qso=?, qso_count=?, auto_direction=?, auto_gap=?, blank_width=?, sort_order=?, updated_at=? WHERE id=?')
                    ->execute([...$params, $id]);
            } else {
                $pdo->prepare('INSERT INTO qsl_template (owner_user_id,kind,name,image,font,width_mm,height_mm,multi_qso,qso_count,auto_direction,auto_gap,blank_width,sort_order,updated_at,id,is_default,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,?)')
                    ->execute([...$params, $id, $now]);
            }
            $pdo->prepare('DELETE FROM qsl_template_field WHERE template_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM qsl_template_widget WHERE template_id=?')->execute([$id]);
            $fieldStmt = $pdo->prepare('INSERT INTO qsl_template_field (template_id, field_key, x, y, size, align) VALUES (?,?,?,?,?,?)');
            foreach (($template['fields'] ?? []) as $key => $f) {
                $fieldStmt->execute([$id, (string) $key, (float) $f['x'], (float) $f['y'], (float) $f['size'], (string) $f['align']]);
            }
            $widgetStmt = $pdo->prepare('INSERT INTO qsl_template_widget (template_id, widget_id, type, field_key, x, y, size, width, height, size_mm, text, qso_index, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach (($template['widgets'] ?? []) as $index => $w) {
                $widgetStmt->execute([$id, (string) $w['id'], (string) $w['type'], (string) ($w['field'] ?? ''), (float) $w['x'], (float) $w['y'], (float) $w['size'], (float) $w['width'], (float) $w['height'], (float) ($w['size_mm'] ?? 10), (string) ($w['text'] ?? ''), (int) ($w['qso_index'] ?? 0), $index]);
            }
            $default = Db::scalar($pdo, 'SELECT id FROM qsl_template WHERE owner_user_id=? AND kind=? AND is_default=1 LIMIT 1', [$owner, $kind]);
            if (!$default) {
                $pdo->prepare('UPDATE qsl_template SET is_default=1 WHERE id=?')->execute([$id]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $template['is_default'] = (int) (Db::scalar($pdo, 'SELECT is_default FROM qsl_template WHERE id=?', [$id]) ?: 0);
        return $template;
    }

    public static function delete(PDO $pdo, string $kind, string $id): void
    {
        $owner = self::ownerId($pdo);
        $row = Db::one($pdo, 'SELECT * FROM qsl_template WHERE id=? AND owner_user_id=? AND kind=?', [$id, $owner, $kind]);
        if (!$row) {
            return;
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM qsl_template_widget WHERE template_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM qsl_template_field WHERE template_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM qsl_template WHERE id=?')->execute([$id]);
            if ((int) $row['is_default'] === 1) {
                $next = Db::scalar($pdo, 'SELECT id FROM qsl_template WHERE owner_user_id=? AND kind=? ORDER BY sort_order, id LIMIT 1', [$owner, $kind]);
                if ($next) {
                    $pdo->prepare('UPDATE qsl_template SET is_default=1 WHERE id=?')->execute([(string) $next]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function defaultId(PDO $pdo, string $kind, ?array $templates = null): string
    {
        $templates = $templates ?? self::templates($pdo, $kind);
        foreach ($templates as $id => $template) {
            if (!empty($template['is_default'])) return (string) $id;
        }
        return (string) (array_key_first($templates) ?? '');
    }

    public static function postcardGet(PDO $pdo): array
    {
        $owner = self::ownerId($pdo);
        $row = Db::one($pdo, 'SELECT * FROM postcard_template WHERE owner_user_id=?', [$owner]);
        if (!$row) {
            $template = PostcardTemplate::normalize(['fields' => PostcardTemplate::defaultFields()]);
            self::postcardSave($pdo, $template);
            return $template;
        }
        $elements = Db::all($pdo, 'SELECT * FROM postcard_template_element WHERE owner_user_id=? ORDER BY sort_order, element_id', [$owner]);
        $fields = [];
        foreach ($elements as $e) {
            $fields[] = [
                'id' => (string) $e['element_id'], 'type' => (string) $e['type'], 'key' => (string) $e['field_key'],
                'x' => (float) $e['x'], 'y' => (float) $e['y'], 'size' => (float) $e['size'],
                'width' => (float) $e['width'], 'height' => (float) $e['height'], 'align' => (string) $e['align'],
                'spacing' => (float) $e['spacing'], 'text' => (string) $e['text'],
            ];
        }
        return PostcardTemplate::normalize([
            'name' => (string) $row['name'], 'orientation' => (string) $row['orientation'],
            'width_mm' => (float) $row['width_mm'], 'height_mm' => (float) $row['height_mm'], 'fields' => $fields,
        ]);
    }

    public static function postcardSave(PDO $pdo, array $data): array
    {
        $owner = self::ownerId($pdo);
        $template = PostcardTemplate::normalize($data);
        $now = now_utc();
        $pdo->beginTransaction();
        try {
            $exists = Db::scalar($pdo, 'SELECT 1 FROM postcard_template WHERE owner_user_id=?', [$owner]);
            if ($exists) {
                $pdo->prepare('UPDATE postcard_template SET name=?, orientation=?, width_mm=?, height_mm=?, updated_at=? WHERE owner_user_id=?')
                    ->execute([$template['name'], $template['orientation'], $template['width_mm'], $template['height_mm'], $now, $owner]);
            } else {
                $pdo->prepare('INSERT INTO postcard_template (owner_user_id,name,orientation,width_mm,height_mm,created_at,updated_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$owner, $template['name'], $template['orientation'], $template['width_mm'], $template['height_mm'], $now, $now]);
            }
            $pdo->prepare('DELETE FROM postcard_template_element WHERE owner_user_id=?')->execute([$owner]);
            $stmt = $pdo->prepare('INSERT INTO postcard_template_element (owner_user_id, element_id, type, field_key, x, y, size, width, height, align, spacing, text, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($template['fields'] as $index => $f) {
                $stmt->execute([$owner, (string) $f['id'], (string) $f['type'], (string) ($f['key'] ?? ''), (float) $f['x'], (float) $f['y'], (float) $f['size'], (float) $f['width'], (float) $f['height'], (string) $f['align'], (float) $f['spacing'], (string) ($f['text'] ?? ''), $index]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $template;
    }

    public static function migrate(PDO $pdo): void
    {
        if (self::$migrated) {
            return;
        }
        if (Settings::get($pdo, 'template_tables_migrated_v23') === '1') {
            self::cleanupLegacySettings($pdo);
            self::$migrated = true;
            return;
        }
        $admin = (int) (Db::scalar($pdo, 'SELECT id FROM app_user WHERE is_admin=1 ORDER BY id LIMIT 1') ?: 0);
        foreach (['qsl' => 'qsl_templates', 'eb' => 'eb_templates'] as $kind => $key) {
            $raw = Settings::get($pdo, $key);
            $items = $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($items)) continue;
            $i = 0;
            foreach ($items as $id => $item) {
                if (!is_array($item)) continue;
                $owner = (int) ($item['owner_user_id'] ?? $admin);
                $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($item['id'] ?? $id)) ?? '';
                if ($id === '' || Db::scalar($pdo, 'SELECT 1 FROM qsl_template WHERE id=?', [$id])) continue;
                $item['id'] = $id;
                $template = QslCard::normalize($item, $kind === 'eb' ? QslCard::ebDefaults() : null);
                $template['name'] = (string) ($item['name'] ?? ($kind === 'eb' ? 'EyeBall 卡' : 'QSL 卡'));
                $now = now_utc();
                $pdo->prepare('INSERT INTO qsl_template (id,owner_user_id,kind,name,image,font,width_mm,height_mm,multi_qso,qso_count,auto_direction,auto_gap,blank_width,is_default,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?,?)')
                    ->execute([$id, $owner, $kind, $template['name'], (string) ($template['image'] ?? ''), (string) ($template['font'] ?? ''), (float) $template['width_mm'], (float) $template['height_mm'], !empty($template['multi_qso']) ? 1 : 0, (int) $template['qso_count'], (string) $template['auto_direction'], (float) $template['auto_gap'], (float) $template['blank_width'], $i++, $now, $now]);
                $fs = $pdo->prepare('INSERT INTO qsl_template_field (template_id,field_key,x,y,size,align) VALUES (?,?,?,?,?,?)');
                foreach (($template['fields'] ?? []) as $fk => $f) $fs->execute([$id, (string) $fk, (float) $f['x'], (float) $f['y'], (float) $f['size'], (string) $f['align']]);
                $ws = $pdo->prepare('INSERT INTO qsl_template_widget (template_id,widget_id,type,field_key,x,y,size,width,height,size_mm,text,qso_index,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
                foreach (($template['widgets'] ?? []) as $idx => $w) $ws->execute([$id, (string) $w['id'], (string) $w['type'], (string) ($w['field'] ?? ''), (float) $w['x'], (float) $w['y'], (float) $w['size'], (float) $w['width'], (float) $w['height'], (float) ($w['size_mm'] ?? 10), (string) ($w['text'] ?? ''), (int) ($w['qso_index'] ?? 0), $idx]);
            }
            $defaultKey = $kind . '_default_u' . $admin;
            $default = (string) Settings::get($pdo, $defaultKey);
            if ($default !== '' && Db::scalar($pdo, 'SELECT 1 FROM qsl_template WHERE id=? AND owner_user_id=?', [$default, $admin])) {
                $pdo->prepare('UPDATE qsl_template SET is_default=1 WHERE id=?')->execute([$default]);
            }
        }
        // 每个 owner/kind 至少有一个默认模板。
        foreach (Db::all($pdo, 'SELECT DISTINCT owner_user_id, kind FROM qsl_template') as $row) {
            $owner = (int) $row['owner_user_id'];
            $kind = (string) $row['kind'];
            $has = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM qsl_template WHERE owner_user_id=? AND kind=? AND is_default=1', [$owner, $kind]);
            if ($has === 0) {
                $first = Db::scalar($pdo, 'SELECT id FROM qsl_template WHERE owner_user_id=? AND kind=? ORDER BY sort_order, id LIMIT 1', [$owner, $kind]);
                if ($first) $pdo->prepare('UPDATE qsl_template SET is_default=1 WHERE id=?')->execute([(string) $first]);
            }
        }
        // 明信片模板：旧 setting 键为 postcard_template_u{owner}
        $rows = Db::all($pdo, "SELECT `key`, `value` FROM setting WHERE `key` LIKE 'postcard_template_u%'");
        foreach ($rows as $row) {
            $owner = (int) substr((string) $row['key'], strlen('postcard_template_u'));
            if ($owner <= 0 || Db::scalar($pdo, 'SELECT 1 FROM postcard_template WHERE owner_user_id=?', [$owner])) continue;
            $item = json_decode((string) $row['value'], true);
            if (!is_array($item)) continue;
            $template = PostcardTemplate::normalize($item);
            $now = now_utc();
            $pdo->prepare('INSERT INTO postcard_template (owner_user_id,name,orientation,width_mm,height_mm,created_at,updated_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$owner, $template['name'], $template['orientation'], $template['width_mm'], $template['height_mm'], $now, $now]);
            $stmt = $pdo->prepare('INSERT INTO postcard_template_element (owner_user_id,element_id,type,field_key,x,y,size,width,height,align,spacing,text,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($template['fields'] as $index => $f) $stmt->execute([$owner, (string) $f['id'], (string) $f['type'], (string) ($f['key'] ?? ''), (float) $f['x'], (float) $f['y'], (float) $f['size'], (float) $f['width'], (float) $f['height'], (string) $f['align'], (float) $f['spacing'], (string) ($f['text'] ?? ''), $index]);
        }
        Settings::setMany($pdo, ['template_tables_migrated_v23' => '1']);
        self::cleanupLegacySettings($pdo);
        self::$migrated = true;
    }

    private static function cleanupLegacySettings(PDO $pdo): void
    {
        // 旧版本模板存放在 setting JSON；数据迁移后删除，避免双份来源。
        $pdo->exec("DELETE FROM setting WHERE `key` IN ('qsl_templates','eb_templates','qsl_template','eb_template')");
        $pdo->exec("DELETE FROM setting WHERE `key` LIKE 'postcard_template_u%' OR `key` LIKE 'qsl_default_u%' OR `key` LIKE 'eb_default_u%'");
    }
}
