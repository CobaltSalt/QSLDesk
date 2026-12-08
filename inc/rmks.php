<?php
declare(strict_types=1);

final class RmksLibrary
{
    private const DEFAULTS = [
        '感谢通联，期待空中再会。',
        '电波跨越山海，纸卡承载问候。',
        '愿这封卡片为你带来一点好心情。',
        '见字如面，73。',
        '美好的一天，从一次通联开始。',
    ];

    public static function seedDefaults(PDO $pdo): void
    {
        try {
            $count = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM rmks_entry');
            if ($count > 0) {
                return;
            }
            $now = now_utc();
            $stmt = $pdo->prepare('INSERT INTO rmks_entry (owner_user_id, icon, text, kind, calendar, start_month, start_day, end_month, end_day, start_at, end_at, enabled, created_at, updated_at) VALUES (0, \'\', ?, ?, ?, 0, 0, 0, 0, \'\', \'\', 1, ?, ?)');
            foreach (self::DEFAULTS as $text) {
                $stmt->execute([$text, 'normal', 'solar', $now, $now]);
            }
        } catch (Throwable $e) {
            // Table may not exist during an early upgrade; ignore.
        }
    }

    public static function migrateLegacy(PDO $pdo): void
    {
        try {
            $rows = Db::all($pdo, "SELECT id, start_at, end_at FROM rmks_entry WHERE kind = 'scheduled' AND start_month = 0 AND start_at <> ''");
            foreach ($rows as $row) {
                $start = substr((string) $row['start_at'], 0, 10);
                $end = substr((string) $row['end_at'], 0, 10);
                $sm = (int) substr($start, 5, 2);
                $sd = (int) substr($start, 8, 2);
                $em = (int) substr($end, 5, 2);
                $ed = (int) substr($end, 8, 2);
                if ($sm > 0 && $sd > 0 && $em > 0 && $ed > 0) {
                    $pdo->prepare("UPDATE rmks_entry SET calendar = 'solar', start_month = ?, start_day = ?, end_month = ?, end_day = ? WHERE id = ?")
                        ->execute([$sm, $sd, $em, $ed, (int) $row['id']]);
                }
            }
        } catch (Throwable $e) {
            // Ignore during upgrade.
        }
    }

    public static function all(PDO $pdo, ?int $ownerId = null): array
    {
        if ($ownerId === null) {
            return Db::all($pdo, 'SELECT * FROM rmks_entry ORDER BY enabled DESC, kind ASC, start_month, start_day, id DESC');
        }
        return Db::all($pdo, 'SELECT * FROM rmks_entry WHERE owner_user_id = 0 OR owner_user_id = ? ORDER BY owner_user_id DESC, enabled DESC, kind ASC, start_month, start_day, id DESC', [$ownerId]);
    }

    public static function own(PDO $pdo, int $ownerId): array
    {
        return Db::all($pdo, 'SELECT * FROM rmks_entry WHERE owner_user_id = ? ORDER BY enabled DESC, kind ASC, start_month, start_day, id DESC', [$ownerId]);
    }

    public static function normal(PDO $pdo, int $ownerId = 0): array
    {
        return Db::all($pdo, "SELECT * FROM rmks_entry WHERE owner_user_id = ? AND enabled = 1 AND kind = 'normal' ORDER BY id", [$ownerId]);
    }

    public static function pickForTime(PDO $pdo, string $createdAt, ?int $ownerId = null): ?array
    {
        $ownerId = $ownerId ?? 0;
        $createdAt = trim($createdAt) !== '' ? trim($createdAt) : now_utc();
        $all = self::all($pdo, $ownerId);
        $personal = array_values(array_filter($all, static fn (array $row): bool => (int) ($row['owner_user_id'] ?? 0) === $ownerId && $ownerId > 0));
        $global = array_values(array_filter($all, static fn (array $row): bool => (int) ($row['owner_user_id'] ?? 0) === 0));
        $solar = self::solarParts($createdAt);
        $lunar = ChineseCalendar::lunarMonthDay($createdAt);
        foreach ([$personal, $global] as $pool) {
            foreach ($pool as $row) {
                if ((int) ($row['enabled'] ?? 0) !== 1 || (string) ($row['kind'] ?? '') !== 'scheduled') {
                    continue;
                }
                if (self::matchesAnnual($row, $solar, $lunar)) {
                    return self::format($row, 'scheduled');
                }
            }
        }
        foreach ([$personal, $global] as $pool) {
            $normal = array_values(array_filter($pool, static fn (array $row): bool => (int) ($row['enabled'] ?? 0) === 1 && (string) ($row['kind'] ?? '') === 'normal'));
            if ($normal) {
                return self::format($normal[random_int(0, count($normal) - 1)], 'normal');
            }
        }
        return null;
    }

    private static function solarParts(string $createdAt): array
    {
        try {
            $date = (new DateTimeImmutable($createdAt, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Shanghai'));
            return ['month' => (int) $date->format('n'), 'day' => (int) $date->format('j')];
        } catch (Throwable $e) {
            return ['month' => 0, 'day' => 0];
        }
    }

    private static function matchesAnnual(array $row, array $solar, array $lunar): bool
    {
        $calendar = (string) ($row['calendar'] ?? 'solar') === 'lunar' ? 'lunar' : 'solar';
        if ($calendar === 'lunar') {
            if (!empty($lunar['leap'])) {
                return false;
            }
            $month = (int) ($lunar['month'] ?? 0);
            $day = (int) ($lunar['day'] ?? 0);
        } else {
            $month = (int) ($solar['month'] ?? 0);
            $day = (int) ($solar['day'] ?? 0);
        }
        $sm = (int) ($row['start_month'] ?? 0);
        $sd = (int) ($row['start_day'] ?? 0);
        $em = (int) ($row['end_month'] ?? 0);
        $ed = (int) ($row['end_day'] ?? 0);
        if ($sm < 1 || $sd < 1 || $em < 1 || $ed < 1) {
            return false;
        }
        $current = $month * 100 + $day;
        $start = $sm * 100 + $sd;
        $end = $em * 100 + $ed;
        return $start <= $end ? ($current >= $start && $current <= $end) : ($current >= $start || $current <= $end);
    }

    private static function format(array $row, string $source): array
    {
        return [
            'entry_id' => (int) ($row['id'] ?? 0),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'text' => (string) ($row['text'] ?? ''),
            'source' => $source,
            'calendar' => (string) ($row['calendar'] ?? 'solar'),
            'selected_at' => now_utc(),
        ];
    }

    public static function save(PDO $pdo, int $ownerId, int $id, string $text, string $kind, string $calendar, int $startMonth, int $startDay, int $endMonth, int $endDay, bool $enabled): array
    {
        $text = clean_text($text, 160, false);
        if ($text === '') {
            throw new ApiException(400, 'validation_error', '寄语文字不能为空');
        }
        $kind = $kind === 'scheduled' ? 'scheduled' : 'normal';
        $calendar = $calendar === 'lunar' ? 'lunar' : 'solar';
        if ($kind === 'scheduled') {
            if ($startMonth < 1 || $startMonth > 12 || $endMonth < 1 || $endMonth > 12) {
                throw new ApiException(400, 'validation_error', '月份必须在 1 到 12 之间');
            }
            $startMax = $calendar === 'lunar' ? 30 : 31;
            if ($startDay < 1 || $startDay > $startMax || $endDay < 1 || $endDay > $startMax) {
                throw new ApiException(400, 'validation_error', '日期超出该历法范围');
            }
        } else {
            $startMonth = $startDay = $endMonth = $endDay = 0;
        }
        $now = now_utc();
        if ($id > 0) {
            $row = Db::one($pdo, 'SELECT * FROM rmks_entry WHERE id = ? AND owner_user_id = ?', [$id, $ownerId]);
            if (!$row) {
                throw new ApiException(404, 'not_found', '寄语不存在');
            }
            $pdo->prepare('UPDATE rmks_entry SET icon = \'\', text = ?, kind = ?, calendar = ?, start_month = ?, start_day = ?, end_month = ?, end_day = ?, enabled = ?, updated_at = ? WHERE id = ? AND owner_user_id = ?')
                ->execute([$text, $kind, $calendar, $startMonth, $startDay, $endMonth, $endDay, $enabled ? 1 : 0, $now, $id, $ownerId]);
        } else {
            $pdo->prepare('INSERT INTO rmks_entry (owner_user_id, icon, text, kind, calendar, start_month, start_day, end_month, end_day, start_at, end_at, enabled, created_at, updated_at) VALUES (?, \'\', ?, ?, ?, ?, ?, ?, ?, \'\', \'\', ?, ?, ?)')
                ->execute([$ownerId, $text, $kind, $calendar, $startMonth, $startDay, $endMonth, $endDay, $enabled ? 1 : 0, $now, $now]);
            $id = (int) $pdo->lastInsertId();
        }
        return Db::one($pdo, 'SELECT * FROM rmks_entry WHERE id = ?', [$id]) ?? [];
    }

    public static function delete(PDO $pdo, int $id, int $ownerId): void
    {
        $pdo->prepare('DELETE FROM rmks_entry WHERE id = ? AND owner_user_id = ?')->execute([$id, $ownerId]);
    }
}
