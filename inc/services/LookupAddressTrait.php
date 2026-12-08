<?php
declare(strict_types=1);

trait LookupAddressTrait
{
    public function qsosList(array $params): array
    {
        $callsign = norm_callsign((string) ($params['callsign'] ?? ''));
        if ($callsign !== '' && !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确', ['callsign' => $callsign]);
        }
        $since = (string) ($params['since'] ?? '');
        $until = (string) ($params['until'] ?? '');
        if ($since !== '' && !valid_date($since)) {
            throw new ApiException(400, 'validation_error', 'since 日期格式应为 YYYY-MM-DD');
        }
        if ($until !== '' && !valid_date($until)) {
            throw new ApiException(400, 'validation_error', 'until 日期格式应为 YYYY-MM-DD');
        }
        $limit = isset($params['limit']) ? max(1, min((int) $params['limit'], 200)) : null;
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min((int) ($params['per_page'] ?? 25), 100));
        $band = trim((string) ($params['band'] ?? ''));
        $mode = trim((string) ($params['mode'] ?? ''));
        $result = $this->wavelog->listQsos($callsign, $band, $mode, $since, $until, $page, $perPage, $limit);
        // Exact callsign search miss -> suggest recent QSOs whose callsign contains the query.
        if ($callsign !== '' && empty($result['data']) && mb_strlen($callsign) >= 2) {
            $recent = $this->wavelog->listQsos('', $band, $mode, $since, $until, 1, 200, 200);
            $needle = strtoupper($callsign);
            $matches = array_values(array_filter($recent['data'], static function ($q) use ($needle) {
                return str_contains(strtoupper((string) ($q['call'] ?? '')), $needle);
            }));
            usort($matches, static function ($a, $b) use ($needle) {
                $ap = str_starts_with(strtoupper((string) ($a['call'] ?? '')), $needle) ? 0 : 1;
                $bp = str_starts_with(strtoupper((string) ($b['call'] ?? '')), $needle) ? 0 : 1;
                return $ap <=> $bp ?: strcmp((string) ($b['qso_date'] ?? ''), (string) ($a['qso_date'] ?? ''));
            });
            if ($matches) {
                $result['data'] = array_slice($matches, 0, $limit ?: 30);
                $result['meta']['fuzzy'] = true;
                $result['meta']['fuzzy_query'] = $callsign;
                $result['meta']['total'] = count($matches);
            }
        }
        return $result;
    }

    public function qsoGet(string|int $id): array
    {
        return $this->wavelog->getQso($id);
    }

    public function lookupCallsign(string $rawCallsign): array
    {
        $callsign = norm_callsign($rawCallsign);
        if (strlen($callsign) < 2 || !preg_match('/^[A-Z0-9\/]+$/', $callsign)) {
            throw new ApiException(400, 'validation_error', '呼号至少输入 2 个字符（字母/数字/斜杠）');
        }
        $exactAddresses = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM address WHERE callsign = ? AND ' . $this->addressScopeSql(), [$callsign]);
        $exactCards = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM card_out WHERE callsign = ? AND ' . $this->ownerSql(), [$callsign]);
        $partial = $exactAddresses === 0 && $exactCards === 0;
        $addresses = $this->addressesList($callsign, false, 20);
        $cardsOut = Db::all(
            $this->pdo,
            'SELECT * FROM card_out WHERE callsign = ? AND ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 20',
            [$callsign]
        );
        if (!$cardsOut && $partial) {
            $cardsOut = Db::all(
                $this->pdo,
                'SELECT * FROM card_out WHERE callsign LIKE ? AND ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 20',
                [$callsign . '%']
            );
        }
        $cardsIn = Db::all(
            $this->pdo,
            'SELECT * FROM card_in WHERE callsign = ? AND ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 10',
            [$callsign]
        );
        if (!$cardsIn && $partial) {
            $cardsIn = Db::all(
                $this->pdo,
                'SELECT * FROM card_in WHERE callsign LIKE ? AND ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 10',
                [$callsign . '%']
            );
        }
        $qsos = [];
        $qsosFuzzy = false;
        $wavelogError = '';
        try {
            $qsos = $this->wavelog->listQsos($callsign, limit: 12)['data'];
            if (!$qsos && $partial) {
                $recent = $this->wavelog->listQsos('', limit: 200)['data'];
                $qsos = array_values(array_filter($recent, static fn ($q) => str_contains(strtoupper((string) ($q['call'] ?? '')), $callsign)));
                $qsos = array_slice($qsos, 0, 12);
                $qsosFuzzy = $qsos !== [];
            }
        } catch (WavelogException $e) {
            $wavelogError = $e->getMessage();
        }
        $wavelogLookup = null;
        $wavelogLookupError = '';
        if (valid_callsign($callsign)) {
            try {
                $wavelogLookup = $this->wavelog->lookupCallsign($callsign, (string) ($qsos[0]['qso_date'] ?? ''));
            } catch (Throwable $e) {
                $wavelogLookupError = $e->getMessage();
            }
        }
        $matches = [];
        foreach (array_merge(
            array_column($addresses, 'callsign'),
            array_column($cardsOut, 'callsign'),
            array_column($cardsIn, 'callsign'),
            array_column($qsos, 'call'),
        ) as $match) {
            $match = norm_callsign((string) $match);
            if ($match !== '') {
                $matches[$match] = $match;
            }
        }
        return [
            'callsign' => $callsign,
            'partial' => $partial,
            'exact' => $exactAddresses > 0 || $exactCards > 0,
            'matches' => array_values($matches),
            'addresses' => $addresses,
            'cards_out' => array_map([$this, 'decorateOut'], $cardsOut),
            'cards_in' => array_map([$this, 'decorateIn'], $cardsIn),
            'qsos' => $qsos,
            'qsos_fuzzy' => $qsosFuzzy,
            'wavelog_lookup' => $wavelogLookup,
            'wavelog_lookup_error' => $wavelogLookupError,
            'wavelog_error' => $wavelogError,
            'suggestion' => $this->isDemo() ? DemoWavelog::suggestion($callsign) : null,
            'demo' => $this->isDemo(),
        ];
    }

    public function addressesList(string $q = '', bool $includeInvalid = false, int $limit = 500, int $offset = 0): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(a.callsign LIKE ? OR a.name LIKE ? OR a.country LIKE ? OR a.addr1 LIKE ? OR a.addr2 LIKE ? OR a.phone LIKE ? OR a.qsl_via LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }
        if (!$includeInvalid) {
            $where[] = 'a.invalid = 0';
        }
        $sql = 'SELECT a.*, u.callsign AS owner_callsign, (SELECT COUNT(*) FROM card_out c WHERE c.address_id = a.id AND ' . (Auth::can($this->pdo, 'address_all') ? '1 = 1' : 'c.owner_user_id = ' . $this->ownerId()) . ') AS used_count
                FROM address a LEFT JOIN app_user u ON u.id = a.owner_user_id';
        $where[] = $this->addressScopeSql('a');
        $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY a.invalid ASC, a.callsign ASC, a.verified_at DESC, a.id DESC LIMIT ' . max(1, min($limit, 2000)) . ' OFFSET ' . max(0, $offset);
        return Db::all($this->pdo, $sql, $params);
    }

    public function addressesTotal(string $q = '', bool $includeInvalid = false): int
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(callsign LIKE ? OR name LIKE ? OR country LIKE ? OR addr1 LIKE ? OR addr2 LIKE ? OR phone LIKE ? OR qsl_via LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }
        if (!$includeInvalid) {
            $where[] = 'invalid = 0';
        }
        $where[] = $this->addressScopeSql();
        $sql = 'SELECT COUNT(*) FROM address WHERE ' . implode(' AND ', $where);
        return (int) Db::scalar($this->pdo, $sql, $params);
    }

    public function addressGet(int $id): array
    {
        $row = Db::one($this->pdo, 'SELECT * FROM address WHERE id = ? AND ' . $this->addressScopeSql(), [$id]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '地址不存在');
        }
        return $row;
    }

    private function findActiveAddress(string $callsign): ?array
    {
        return Db::one(
            $this->pdo,
            'SELECT * FROM address WHERE callsign = ? AND invalid = 0 AND ' . $this->addressScopeSql() . ' ORDER BY (verified_at IS NULL), verified_at DESC, id DESC LIMIT 1',
            [$callsign]
        );
    }

    public function addressSave(array $data): array
    {
        $id = int_field($data, 'id');
        $callsign = norm_callsign(str_field($data, 'callsign'));
        if ($callsign === '' || !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确', ['field' => 'callsign']);
        }
        $source = str_field($data, 'source', '');
        if ($source === '' && $id > 0) {
            $existing = $this->addressGet($id);
            $source = (string) ($existing['source'] ?? '');
        }
        if (!in_array($source, ['manual', 'qso', 'import', 'demo', 'other'], true)) {
            $source = 'manual';
        }
        $now = now_utc();
        $verified = bool_field($data, 'verified', false);
        $fields = [
            'callsign' => $callsign,
            'name' => str_field($data, 'name'),
            'addr1' => str_field($data, 'addr1'),
            'addr2' => str_field($data, 'addr2'),
            'addr3' => str_field($data, 'addr3'),
            'addr4' => str_field($data, 'addr4'),
            'country' => str_field($data, 'country'),
            'source' => $source,
            'qsl_via' => str_field($data, 'qsl_via'),
            'phone' => str_field($data, 'phone'),
            'invalid' => bool_field($data, 'invalid', false) ? 1 : 0,
            'notes' => str_field($data, 'notes'),
        ];
        if ($id > 0) {
            $existing = $this->addressGet($id);
            $fields['verified_at'] = $verified ? ($existing['verified_at'] ?: $now) : $existing['verified_at'];
            $fields['updated_at'] = $now;
            $set = implode(', ', array_map(static fn ($key) => "{$key} = :{$key}", array_keys($fields)));
            $stmt = $this->pdo->prepare("UPDATE address SET {$set} WHERE id = :id");
            $fields['id'] = $id;
            $stmt->execute($fields);
            $this->event('address.update', "更新地址 {$callsign}", 'address', $id);
            return $this->addressGet($id);
        }
        $fields['owner_user_id'] = $this->ownerId();
        $fields['verified_at'] = $verified ? $now : null;
        $fields['created_at'] = $now;
        $fields['updated_at'] = $now;
        $columns = implode(', ', array_keys($fields));
        $placeholders = implode(', ', array_map(static fn ($key) => ':' . $key, array_keys($fields)));
        $stmt = $this->pdo->prepare("INSERT INTO address ({$columns}) VALUES ({$placeholders})");
        $stmt->execute($fields);
        $newId = (int) $this->pdo->lastInsertId();
        $this->event('address.create', "新增地址 {$callsign}", 'address', $newId);
        return $this->addressGet($newId);
    }

    public function addressDelete(int $id): void
    {
        $this->addressGet($id);
        $used = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM card_out WHERE address_id = ? AND ' . $this->addressScopeSql(), [$id]);
        if ($used > 0) {
            throw new ApiException(409, 'address_in_use', '该地址已被发卡记录引用，不能删除；可标记为无效');
        }
        $this->pdo->prepare('DELETE FROM address WHERE id = ? AND ' . $this->addressScopeSql())->execute([$id]);
        $this->event('address.delete', '删除地址 #' . $id, 'address', $id);
    }

    public function addressImportCsv(string $csv): array
    {
        $rows = parse_csv($csv);
        if (!$rows) {
            throw new ApiException(400, 'empty_csv', '没有解析到 CSV 数据');
        }
        $created = 0;
        $updated = 0;
        $skipped = 0;
        Db::tx($this->pdo, function () use ($rows, &$created, &$updated, &$skipped) {
            foreach ($rows as $row) {
                $call = norm_callsign($row['callsign'] ?? ($row['call'] ?? ''));
                if ($call === '' || !valid_callsign($call)) {
                    $skipped++;
                    continue;
                }
                $existing = $this->findActiveAddress($call);
                $payload = [
                    'callsign' => $call,
                    'name' => $row['name'] ?? '',
                    'addr1' => $row['addr1'] ?? ($row['address1'] ?? ''),
                    'addr2' => $row['addr2'] ?? ($row['address2'] ?? ''),
                    'addr3' => $row['addr3'] ?? ($row['address3'] ?? ''),
                    'addr4' => $row['addr4'] ?? ($row['address4'] ?? ''),
                    'country' => $row['country'] ?? '',
                    'qsl_via' => $row['qsl_via'] ?? ($row['via'] ?? ''),
                    'phone' => $row['phone'] ?? ($row['tel'] ?? ($row['mobile'] ?? '')),
                    'notes' => $row['notes'] ?? '',
                    'source' => 'import',
                    'verified' => true,
                ];
                if ($existing) {
                    $payload['id'] = (int) $existing['id'];
                    $this->addressSave($payload);
                    $updated++;
                } else {
                    $this->addressSave($payload);
                    $created++;
                }
            }
        });
        $this->event('address.import', "CSV 导入：新增 {$created}，更新 {$updated}，跳过 {$skipped}");
        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
    }
}
