<?php
declare(strict_types=1);

final class DemoWavelog
{
    public string $source = 'demo';
    private array $qsos = [];

    public function __construct()
    {
        foreach (self::people() as $i => $person) {
            [$call, $name, $a1, $a2, $a3, $country, $via, $band, $mode, $daysAgo, $timeOn, $grid] = $person;
            $date = gmdate('Y-m-d', strtotime("-{$daysAgo} days"));
            $raw = [
                'id' => 90001 + $i,
                'call' => $call,
                'band' => $band,
                'mode' => $mode,
                'qso_date' => $date . ' 00:00:00',
                'time_on' => $timeOn,
                'gridsquare' => $grid,
                'rst_sent' => '59',
                'rst_rcvd' => '59',
                'name' => $name,
                'qth' => $a1,
                'country' => $country,
            ];
            $this->qsos[(string) $raw['id']] = WavelogClient::normalizeQso($raw);
        }
    }

    public static function people(): array
    {
        return [
            ['JA1ABC', 'Taro Yamada', '2-1-1 Nishishinjuku', 'Shinjuku-ku', 'Tokyo 160-0023', 'Japan', 'JARL bureau', '20m', 'FT8', 34, '1203', 'PM95'],
            ['DL1ABC', 'Anna Müller', 'Hauptstraße 12', '10115 Berlin', '', 'Germany', 'DARC bureau', '40m', 'SSB', 41, '1832', 'JO62'],
            ['W1AW', 'ARRL HQ', '225 Main Street', 'Newington, CT 06111', '', 'United States', 'direct', '20m', 'CW', 58, '0410', 'FN31'],
            ['VK2XYZ', 'Jack Miller', '14 Harbour Road', 'Sydney NSW 2000', '', 'Australia', 'WIA bureau', '15m', 'SSB', 63, '0725', 'QF56'],
            ['BY1AA', 'Li Wei', 'No. 1 Radio Lane', 'Beijing 100000', '', 'China', 'direct', '40m', 'FT8', 12, '1344', 'OM89'],
            ['K5ABC', 'Mike Johnson', '500 Congress Ave', 'Austin, TX 78701', '', 'United States', 'direct', '17m', 'SSB', 79, '2218', 'EM10'],
            ['F4XYZ', 'Pierre Martin', '8 Rue des Radios', '69002 Lyon', '', 'France', 'REF bureau', '30m', 'CW', 96, '1954', 'JN25'],
            ['UA9XX', 'Sergey Ivanov', 'ul. Lenina 10', 'Yekaterinburg 620000', '', 'Russia', 'direct', '20m', 'SSB', 27, '0322', 'MO06'],
            ['PY2ABC', 'João Silva', 'Av. Paulista 1000', 'São Paulo 01310-100', '', 'Brazil', 'direct', '10m', 'SSB', 88, '1640', 'GG66'],
            ['ZL1ABC', 'Emma Wilson', '22 Queen Street', 'Auckland 1010', '', 'New Zealand', 'NZART bureau', '12m', 'FT8', 51, '2341', 'RF73'],
            ['OH2ABC', 'Mikko Korhonen', 'Mannerheimintie 5', '00100 Helsinki', '', 'Finland', 'SRAL bureau', '80m', 'SSB', 114, '2107', 'KP20'],
            ['9A1ABC', 'Ivan Horvat', 'Ilica 42', '10000 Zagreb', '', 'Croatia', 'HRS bureau', '20m', 'CW', 45, '1102', 'JN85'],
        ];
    }

    public function listStations(): array
    {
        return [];
    }

    public function getStation(string|int $id): array
    {
        return [];
    }

    public function ping(): array
    {
        return [
            'connected' => true,
            'source' => 'demo',
            'api' => 'Wavelog API v2 (演示数据)',
            'token' => ['name' => 'demo', 'scopes' => ['qso:read', 'qso:write']],
        ];
    }

    public function lookupCallsign(string $callsign, string $date = ''): array
    {
        $upper = strtoupper(trim($callsign));
        foreach (self::people() as $person) {
            if ($person[0] !== $upper) {
                continue;
            }
            return [
                'callsign' => $person[0],
                'dxcc' => $person[5],
                'dxcc_id' => '',
                'name' => $person[1],
                'location' => $person[2],
                'state' => '',
                'qsl_manager' => $person[6],
            ];
        }
        throw new WavelogException('演示数据里没有这个呼号的 DXCC 信息');
    }

    public function listQsos(
        string $callsign = '',
        string $band = '',
        string $mode = '',
        string $since = '',
        string $until = '',
        int $page = 1,
        int $perPage = 25,
        ?int $limit = null
    ): array {
        $rows = array_values($this->qsos);
        if ($callsign !== '') {
            $rows = array_filter($rows, static fn ($q) => $q['call'] === strtoupper($callsign));
        }
        if ($band !== '') {
            $rows = array_filter($rows, static fn ($q) => strcasecmp($q['band'], $band) === 0);
        }
        if ($mode !== '') {
            $rows = array_filter($rows, static fn ($q) => strcasecmp($q['mode'], $mode) === 0);
        }
        if ($since !== '') {
            $rows = array_filter($rows, static fn ($q) => $q['qso_date'] >= $since);
        }
        if ($until !== '') {
            $rows = array_filter($rows, static fn ($q) => $q['qso_date'] <= $until);
        }
        $rows = array_values($rows);
        usort($rows, static fn ($a, $b) => strcmp($b['qso_date'], $a['qso_date']) ?: strcmp($b['id'], $a['id']));
        $total = count($rows);
        if ($limit !== null && $limit > 0) {
            $rows = array_slice($rows, 0, $limit);
            $page = 1;
            $perPage = max(1, $total);
        } else {
            $page = max(1, $page);
            $perPage = max(1, $perPage);
            $rows = array_slice($rows, ($page - 1) * $perPage, $perPage);
        }
        $pages = max(1, (int) ceil($total / $perPage));
        return [
            'data' => $rows,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'count' => count($rows),
                'total' => $total,
                'total_pages' => $pages,
                'has_more' => $page < $pages,
                'source' => 'demo',
            ],
            'source' => 'demo',
        ];
    }

    public function getQso(string|int $id): array
    {
        if (!isset($this->qsos[(string) $id])) {
            throw new WavelogException('演示数据中找不到该 QSO', 404, 'not_found');
        }
        return $this->qsos[(string) $id];
    }

    public function patchQso(string|int $id, array $fields): array
    {
        $qso = $this->getQso($id);
        $qso['raw'] = array_merge($qso['raw'], $fields);
        $this->qsos[(string) $id] = $qso;
        return $qso;
    }

    public function markQslSent(string|int $qsoId, string $sentOn, string $via): array
    {
        return $this->patchQso($qsoId, ['qsl_sent' => 'Y', 'qsl_sent_via' => $via, 'qslsdate' => $sentOn]);
    }

    public function markQslRcvd(string|int $qsoId, string $recvDate, string $via): array
    {
        return $this->patchQso($qsoId, ['qsl_rcvd' => 'Y', 'qsl_rcvd_via' => $via, 'qslrdate' => $recvDate]);
    }

    public static function suggestion(string $callsign): ?array
    {
        $upper = strtoupper($callsign);
        foreach (self::people() as $person) {
            if ($person[0] !== $upper) {
                continue;
            }
            return [
                'callsign' => $person[0],
                'name' => $person[1],
                'addr1' => $person[2],
                'addr2' => $person[3],
                'addr3' => $person[4],
                'addr4' => '',
                'country' => $person[5],
                'qsl_via' => $person[6],
                'source' => 'demo',
            ];
        }
        return null;
    }
}

function make_wavelog(array $config): WavelogClient|DemoWavelog
{
    $url = trim((string) ($config['wavelog_url'] ?? $config['url'] ?? ''));
    $token = trim((string) ($config['wavelog_token'] ?? $config['token'] ?? ''));
    if ($url === '' || $token === '' || !empty($config['demo'])) {
        return new DemoWavelog();
    }
    return new WavelogClient(
        $url,
        $token,
        (int) ($config['wavelog_timeout'] ?? 15),
        (bool) ($config['wavelog_verify_tls'] ?? true)
    );
}

function seed_demo_addresses(PDO $pdo, int $ownerUserId = 0): void
{
    $now = now_utc();
    $stmt = $pdo->prepare(
        'INSERT INTO address
         (owner_user_id, callsign, name, addr1, addr2, addr3, addr4, country, source, verified_at, qsl_via, invalid, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, "", ?, "demo", ?, ?, 0, "演示地址", ?, ?)'
    );
    foreach (DemoWavelog::people() as $person) {
        $exists = Db::scalar($pdo, 'SELECT 1 FROM address WHERE callsign = ? LIMIT 1', [$person[0]]);
        if ($exists) {
            continue;
        }
        $stmt->execute([
            $ownerUserId, $person[0], $person[1], $person[2], $person[3], $person[4], $person[5],
            $now, $person[6], $now, $now,
        ]);
    }
}
