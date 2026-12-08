<?php
declare(strict_types=1);

trait PrintTrait
{
    public function createBatchPrintJob(array $cardIds, array $kinds, string $profileKey = ''): array
    {
        if (PrintSettings::get($this->pdo, 'print_mode') === 'envelope') {
            throw new ApiException(409, 'invalid_transition', '当前打印方式为信封，不能生成标签任务');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $cardIds), static fn ($id) => $id > 0)));
        if (!$ids || count($ids) > 200) {
            throw new ApiException(400, 'validation_error', '批量打印数量必须在 1 到 200 之间');
        }
        $ids = $this->uniqueCardsByEnvelope($ids);
        foreach ($ids as $id) {
            if ((string) $this->cardOutGet($id)['status'] === 'cancelled') {
                throw new ApiException(409, 'invalid_transition', '已取消的卡不能批量打印');
            }
        }
        $kinds = $this->normalizePrintKinds($kinds);
        if (!$kinds) {
            throw new ApiException(400, 'validation_error', '请选择至少一种标签内容');
        }
        $job = $this->createPrintJob($ids, $kinds, 'card_out', $profileKey);
        if (!$job) {
            throw new ApiException(400, 'validation_error', '没有可打印的标签');
        }
        return $job;
    }

    private function uniqueCardsByEnvelope(array $cardIds): array
    {
        $seen = [];
        $ids = [];
        foreach ($cardIds as $cardId) {
            $card = $this->cardOutGet((int) $cardId);
            $key = ((int) ($card['same_envelope'] ?? 0) === 1 && (string) ($card['batch_id'] ?? '') !== '')
                ? 'E:' . $card['batch_id']
                : 'C:' . $card['id'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $ids[] = (int) $card['id'];
        }
        return $ids;
    }

    public function createPrintJob(array $cardIds, array $kinds, string $kind = 'card_out', string $profileKey = ''): ?array
    {
        $labels = [];
        foreach ($cardIds as $cardId) {
            $card = $this->cardOutGet((int) $cardId);
            foreach ($this->buildLabels($card, $kinds) as $label) {
                $labels[] = $label;
            }
        }
        if (!$labels) {
            return null;
        }
        $profile = LabelProfile::profile($this->pdo, $profileKey !== '' ? $profileKey : LabelProfile::defaultKey($this->pdo));
        $geometry = LabelProfile::geometry($profile);
        $payload = [
            'version' => 1,
            'created_at' => now_utc(),
            'label_profile' => $profile,
            'geometry' => $geometry,
            'labels' => $labels,
            'public_base' => $this->effectivePublicBase(),
        ];
        $now = now_utc();
        $stmt = $this->pdo->prepare(
            "INSERT INTO print_job (owner_user_id, kind, payload_json, printer, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'queued', ?, ?)"
        );
        $stmt->execute([
            $this->ownerId(),
            $kind,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (string) (($profile['printer'] ?? '') !== '' ? $profile['printer'] : ($this->settings['printer_name'] ?? '')),
            $now,
            $now,
        ]);
        $jobId = (int) $this->pdo->lastInsertId();
        $this->event('print.create', '创建打印任务 #' . $jobId . '（' . count($labels) . ' 张标签，' . $profile['name'] . '）', 'print_job', $jobId);
        return $this->printJobGet($jobId);
    }

    private function labelCountry(string $country, bool $international): string
    {
        $country = trim($country);
        if (!$international || $country === '') {
            return $country;
        }
        $map = [
            '中国' => 'CHINA', '中国香港' => 'HONG KONG', '中国澳门' => 'MACAU',
            '香港' => 'HONG KONG', '澳门' => 'MACAU', '台湾' => 'TAIWAN',
            '美国' => 'UNITED STATES', '日本' => 'JAPAN', '德国' => 'GERMANY',
            '英国' => 'UNITED KINGDOM', '法国' => 'FRANCE', '加拿大' => 'CANADA',
            '澳大利亚' => 'AUSTRALIA', '俄罗斯' => 'RUSSIA', '韩国' => 'SOUTH KOREA',
            '新西兰' => 'NEW ZEALAND', '巴西' => 'BRAZIL', '芬兰' => 'FINLAND',
            '克罗地亚' => 'CROATIA', '捷克' => 'CZECHIA',
        ];
        return $map[$country] ?? (preg_match('/^[\x20-\x7E]+$/', $country) ? strtoupper($country) : $country);
    }

    private function buildLabels(array $card, array $kinds): array
    {
        $address = is_array($card['address']) ? $card['address'] : [];
        $qsoLines = [];
        $qsoBits = array_filter([trim(($card['qso_band'] ?? '') . ' ' . ($card['qso_mode'] ?? '')), (string) $card['qso_date']]);
        if ($qsoBits) {
            $qsoLines[] = implode(' · ', $qsoBits);
        }
        $qsoLines[] = 'QSO #' . $card['qso_ref'];
        $isInternational = (string) ($card['mail_scope'] ?? '') === 'international';
        $addressLines = array_values(array_filter([
            $address['addr1'] ?? '',
            $address['addr2'] ?? '',
            $address['addr3'] ?? '',
            $address['addr4'] ?? '',
            trim((string) ($address['phone'] ?? '')) !== ''
                ? (($isInternational ? 'TEL ' : '电话 ') . $address['phone'])
                : '',
        ], static fn ($v) => trim((string) $v) !== ''));
        $returnLines = array_values(array_filter([
            $this->settings['my_callsign'] ?? '',
            $this->settings['return_addr1'] ?? '',
            $this->settings['return_addr2'] ?? '',
            $this->settings['my_country'] ?? '',
        ], static fn ($v) => trim((string) $v) !== ''));
        $mailLines = $isInternational
            ? array_values(array_filter([
                'INTERNATIONAL',
                (string) ($card['transport'] ?? '') === 'air' ? 'AIR'
                    : ((string) ($card['transport'] ?? '') === 'surface' ? 'SURFACE' : ''),
                (string) ($card['mail_type'] ?? '') === 'registered' ? 'REGISTERED' : 'ORDINARY',
                !empty($card['receipt']) ? 'ACK' : '',
            ], static fn ($v) => trim((string) $v) !== ''))
            : array_values(array_filter([
                (string) ($card['mail_scope_text'] ?? ''),
                (string) ($card['transport_text'] ?? ''),
                (string) ($card['mail_type_text'] ?? ''),
                !empty($card['receipt']) ? '回执' : '',
            ], static fn ($v) => trim((string) $v) !== ''));
        $labels = [];
        $dest = [
            'kind' => 'dest',
            'card_out_id' => (int) $card['id'],
            'call' => $card['qso_call'],
            'name' => $address['name'] ?? '',
            'address_lines' => $addressLines,
            'country' => $this->labelCountry((string) ($address['country'] ?? ''), $isInternational),
            'international' => $isInternational,
            'qso_lines' => $qsoLines,
            'mail_lines' => $mailLines,
            'method' => $card['method'] === 'bureau' ? 'BURO' : strtoupper((string) $card['method']),
            'via' => (string) ($address['qsl_via'] ?? ''),
            'return_lines' => $returnLines,
            'code' => $card['reply_scan_code'],
            'qr_payload' => '',
            'mark_batch' => (int) ($card['same_envelope'] ?? 0) === 1,
        ];
        if (in_array('dest', $kinds, true)) {
            $labels[] = $dest;
        }
        if (in_array('from', $kinds, true)) {
            $labels[] = [
                'kind' => 'from',
                'card_out_id' => (int) $card['id'],
                'call' => $this->settings['my_callsign'] ?: 'N0CALL',
                'name' => $this->settings['my_name'] ?? '',
                'address_lines' => array_values(array_filter([
                    $this->settings['return_addr1'] ?? '',
                    $this->settings['return_addr2'] ?? '',
                    $this->settings['return_addr3'] ?? '',
                    $this->settings['return_addr4'] ?? '',
                ], static fn ($v) => trim((string) $v) !== '')),
                'country' => $this->labelCountry((string) ($this->settings['my_country'] ?? ''), $isInternational),
                'international' => $isInternational,
                'code' => '',
                'qr_payload' => '',
                'mark_batch' => (int) ($card['same_envelope'] ?? 0) === 1,
            ];
        }
        if (in_array('reply', $kinds, true)) {
            $labels[] = [
                'kind' => 'reply',
                'card_out_id' => (int) $card['id'],
                'call' => $this->settings['my_callsign'] ?: 'N0CALL',
                'name' => $this->settings['my_name'] ?? '',
                'address_lines' => array_values(array_filter([
                    $this->settings['return_addr1'] ?? '',
                    $this->settings['return_addr2'] ?? '',
                    $this->settings['return_addr3'] ?? '',
                    $this->settings['return_addr4'] ?? '',
                ], static fn ($v) => trim((string) $v) !== '')),
                'country' => $this->labelCountry((string) ($this->settings['my_country'] ?? ''), $isInternational),
                'international' => $isInternational,
                'qso_lines' => $qsoLines,
                'method' => 'RETURN',
                'via' => '',
                'return_lines' => [],
                'code' => $card['reply_scan_code'],
                'qr_payload' => $this->effectivePublicBase() . '/s.php?c=' . rawurlencode((string) $card['reply_scan_code']),
                'mark_batch' => (int) ($card['same_envelope'] ?? 0) === 1,
            ];
        }
        return $labels;
    }

    public function saveQslTemplate(array $data): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能修改模板');
        }
        $template = QslCard::saveTemplate($this->pdo, $data, (string) ($data['id'] ?? ''));
        $this->settings = Settings::all($this->pdo);
        $this->event('qsl_template.save', '更新 QSL 卡模板 ' . $template['name'], 'setting', $template['id']);
        $this->syncQueuedJobsForTemplate('qsl_card', (string) $template['id']);
        return QslCard::templateSummary($template);
    }

    public function deleteQslTemplate(string $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能删除模板');
        }
        QslCard::deleteTemplate($this->pdo, $id);
        $this->settings = Settings::all($this->pdo);
        $this->event('qsl_template.delete', '删除 QSL 卡模板 ' . $id, 'setting', $id);
        return ['ok' => true];
    }

    private function printJobSignature(array $payload): string
    {
        $mode = (string) ($payload['mode'] ?? '');
        $templateId = (string) ($payload['qsl_template_id'] ?? ($payload['template']['id'] ?? ''));
        $ids = [];
        if ($mode === 'qsl_card') {
            foreach ($payload['cards'] ?? [] as $card) {
                $id = (int) ($card['card_out_id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        } elseif ($mode === 'eb_card') {
            $templateId = (string) ($payload['template']['id'] ?? $templateId);
            foreach ($payload['cards'] ?? [] as $card) {
                $id = (int) ($card['eb_card_id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        } else {
            return '';
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        if (!$ids) {
            return '';
        }
        return $mode . ':' . $templateId . ':' . implode(',', $ids);
    }

    private function findReusablePrintJob(string $signature): ?array
    {
        if ($signature === '') {
            return null;
        }
        $rows = Db::all(
            $this->pdo,
            "SELECT id, payload_json, status FROM print_job WHERE kind = 'card_out' AND status <> 'cancelled' AND " . $this->ownerSql() . " ORDER BY id DESC LIMIT 500"
        );
        foreach ($rows as $row) {
            $payload = json_decode((string) $row['payload_json'], true);
            if (!is_array($payload)) {
                continue;
            }
            $oldSignature = (string) ($payload['dedupe_key'] ?? '');
            if ($oldSignature === '') {
                $oldSignature = $this->printJobSignature($payload);
            }
            if ($oldSignature === $signature) {
                return $row;
            }
        }
        return null;
    }

    private function cancelDuplicateQueuedJobs(string $signature, int $keepId): void
    {
        $rows = Db::all(
            $this->pdo,
            "SELECT id, payload_json, status FROM print_job WHERE kind = 'card_out' AND status = 'queued' AND id <> ? AND " . $this->ownerSql() . " ORDER BY id DESC LIMIT 500",
            [$keepId]
        );
        foreach ($rows as $row) {
            $payload = json_decode((string) $row['payload_json'], true);
            if (!is_array($payload)) {
                continue;
            }
            $oldSignature = (string) ($payload['dedupe_key'] ?? '');
            if ($oldSignature === '') {
                $oldSignature = $this->printJobSignature($payload);
            }
            if ($oldSignature === $signature) {
                $this->pdo->prepare('DELETE FROM print_job WHERE id = ? AND ' . $this->ownerSql())->execute([(int) $row['id']]);
            }
        }
    }

    private function reusePrintJob(array $existing, array $payload, string $printer, string $eventName, string $eventText): array
    {
        $id = (int) $existing['id'];
        $now = now_utc();
        $this->pdo->prepare(
            "UPDATE print_job SET payload_json = ?, printer = ?, status = 'queued', printed_at = NULL, updated_at = ? WHERE id = ? AND " . $this->ownerSql()
        )->execute([
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $printer,
            $now,
            $id,
        ]);
        $this->event($eventName, $eventText, 'print_job', $id);
        return $this->printJobGet($id);
    }

    private function wavelogStationGrid(array $card): string
    {
        if ($this->isDemo()) {
            return '';
        }
        $qso = is_array($card['qso'] ?? null) ? $card['qso'] : [];
        $raw = is_array($qso['raw'] ?? null) ? $qso['raw'] : $qso;
        $stationId = (int) ($qso['station_id'] ?? $raw['station_id'] ?? 0);
        $cacheKey = $stationId > 0 ? 'id:' . $stationId : 'active';
        if (array_key_exists($cacheKey, $this->wavelogStationCache)) {
            return $this->wavelogStationCache[$cacheKey];
        }
        $grid = '';
        try {
            if ($stationId > 0) {
                $station = $this->wavelog->getStation($stationId);
            } else {
                $stations = $this->wavelog->listStations();
                $station = [];
                foreach ($stations as $candidate) {
                    if (!empty($candidate['active'])) {
                        $station = $candidate;
                        break;
                    }
                }
                if (!$station && $stations) {
                    $station = $stations[0];
                }
            }
            $grid = strtoupper(trim((string) ($station['gridsquare'] ?? '')));
        } catch (Throwable $e) {
            $grid = '';
        }
        $this->wavelogStationCache[$cacheKey] = $grid;
        return $grid;
    }

    private function qslValuesForCard(array $card): array
    {
        $values = QslCard::values($card);
        $grid = $this->wavelogStationGrid($card);
        if ($grid !== '') {
            $values['station_grid'] = $grid;
        }
        return $values;
    }

    public function createQslJob(array $cardIds, string $templateId = ''): array
    {
        $template = QslCard::template($this->pdo, $templateId);
        if (!QslCard::configured($this->pdo, (string) ($template['id'] ?? ''))) {
            throw new ApiException(409, 'qsl_template_missing', '请先在设置中上传 QSL 卡模板图片');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $cardIds), static fn ($id) => $id > 0)));
        if (!$ids || count($ids) > 200) {
            throw new ApiException(400, 'validation_error', 'QSL 卡打印数量必须在 1 到 200 之间');
        }
        $cards = [];
        foreach ($ids as $id) {
            $card = $this->cardOutGet($id);
            if ((string) $card['status'] === 'cancelled') {
                throw new ApiException(409, 'invalid_transition', '已取消的卡不能打印 QSL 卡');
            }
            $values = $this->qslValuesForCard($card);
            $firstStationGrid = (string) ($values['station_grid'] ?? '');
            $qsoRef = (string) $card['qso_ref'];
            if (!$this->isDemo() && ctype_digit($qsoRef) && ($values['time_on'] === '' || $values['freq'] === '' || $values['rst_sent'] === '' || $values['rst_rcvd'] === '')) {
                try {
                    $fresh = $this->wavelog->getQso($qsoRef);
                    $card['qso'] = array_merge(is_array($card['qso'] ?? null) ? $card['qso'] : [], $fresh, ['raw' => $fresh]);
                    $values = $this->qslValuesForCard($card);
                } catch (Throwable $e) {
                    // Keep the snapshot values if Wavelog is unavailable.
                }
            }
            $cardQsoCount = count($card['qsos'] ?? []);
            if ($cardQsoCount > 1 && empty($template['multi_qso'])) {
                throw new ApiException(409, 'multi_qso_template_required', '该模板未开启多 QSO 卡，不能打印多 QSO 卡');
            }
            if ($cardQsoCount > (int) ($template['qso_count'] ?? 1)) {
                throw new ApiException(409, 'qso_slots_exceeded', '模板单卡 QSO 数量不足，请增加模板 QSO 数量');
            }
            $qsoItems = [];
            foreach (($card['qsos'] ?? []) as $qsoItem) {
                if (!is_array($qsoItem)) {
                    continue;
                }
                if ((string) ($qsoItem['id'] ?? '') === $qsoRef && is_array($card['qso'] ?? null)) {
                    $qsoItem['raw'] = is_array($card['qso']['raw'] ?? null) ? $card['qso']['raw'] : $card['qso'];
                }
                $copy = $card;
                $copy['qso_ref'] = (string) ($qsoItem['id'] ?? $copy['qso_ref']);
                $copy['qso_call'] = (string) ($qsoItem['call'] ?? $copy['qso_call']);
                $copy['qso_band'] = (string) ($qsoItem['band'] ?? $copy['qso_band']);
                $copy['qso_mode'] = (string) ($qsoItem['mode'] ?? $copy['qso_mode']);
                $copy['qso_date'] = (string) ($qsoItem['qso_date'] ?? $copy['qso_date']);
                $copy['qso'] = $qsoItem;
                $qsoValues = $this->qslValuesForCard($copy);
                if ($firstStationGrid !== '') {
                    $qsoValues['station_grid'] = $firstStationGrid;
                }
                $qsoItems[] = [
                    'id' => (string) ($qsoItem['id'] ?? ''),
                    'call' => (string) ($qsoItem['call'] ?? ''),
                    'band' => (string) ($qsoItem['band'] ?? ''),
                    'mode' => (string) ($qsoItem['mode'] ?? ''),
                    'qso_date' => (string) ($qsoItem['qso_date'] ?? ''),
                    'values' => $qsoValues,
                ];
            }
            if (!$qsoItems) {
                $qsoItems[] = ['id' => (string) $card['qso_ref'], 'call' => (string) $card['qso_call'], 'band' => (string) $card['qso_band'], 'mode' => (string) $card['qso_mode'], 'qso_date' => (string) $card['qso_date'], 'values' => $values];
            }
            $rmks = is_array($card['rmks'] ?? null) ? $card['rmks'] : [];
            if (trim((string) ($rmks['text'] ?? '')) === '') {
                $rmks = RmksLibrary::pickForTime($this->pdo, (string) ($card['created_at'] ?? ''), (int) ($card['owner_user_id'] ?? $this->ownerId())) ?? [];
                if ($rmks) {
                    $this->pdo->prepare('UPDATE card_out SET rmks_json = ? WHERE id = ?')
                        ->execute([json_encode($rmks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $card['id']]);
                }
            }
            $cards[] = [
                'card_out_id' => (int) $card['id'],
                'call' => (string) $card['qso_call'],
                'values' => $values,
                'qsos' => $qsoItems,
                'rmks' => $rmks,
            ];
        }
        $qslCardIds = array_map(static fn ($card) => (int) $card['card_out_id'], $cards);
        sort($qslCardIds, SORT_NUMERIC);
        $dedupeKey = 'qsl_card:' . (string) ($template['id'] ?? '') . ':' . implode(',', $qslCardIds);
        $payload = [
            'version' => 1,
            'created_at' => now_utc(),
            'mode' => 'qsl_card',
            'dedupe_key' => $dedupeKey,
            'template' => $template,
            'qsl_template_id' => (string) ($template['id'] ?? ''),
            'qsl_template_name' => (string) ($template['name'] ?? ''),
            'cards' => $cards,
            'labels' => array_map(static fn ($card) => [
                'kind' => 'qsl_card',
                'card_out_id' => $card['card_out_id'],
                'call' => $card['call'],
                'mark_batch' => false,
            ], $cards),
            'public_base' => $this->effectivePublicBase(),
        ];
        $now = now_utc();
        $printer = (string) ($this->settings['printer_name'] ?? '');
        $existing = $this->findReusablePrintJob($dedupeKey);
        if ($existing) {
            $this->cancelDuplicateQueuedJobs($dedupeKey, (int) $existing['id']);
            return $this->reusePrintJob($existing, $payload, $printer, 'qsl.resend', '重发 QSL 卡打印任务 #' . $existing['id'] . '（' . count($cards) . ' 张）');
        }
        $stmt = $this->pdo->prepare(
            "INSERT INTO print_job (owner_user_id, kind, payload_json, printer, status, created_at, updated_at)
             VALUES (?, 'card_out', ?, ?, 'queued', ?, ?)"
        );
        $stmt->execute([$this->ownerId(), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $printer, $now, $now]);
        $jobId = (int) $this->pdo->lastInsertId();
        $this->event('qsl.print', '创建 QSL 卡打印任务 #' . $jobId . '（' . count($cards) . ' 张）', 'print_job', $jobId);
        return $this->printJobGet($jobId);
    }

    public function printJobsList(int $limit = 50, int $offset = 0, bool $includePrinted = false, string $q = '', string $sort = 'qsl_first'): array
    {
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);
        $q = mb_substr(trim($q), 0, 100);
        $sort = in_array($sort, ['qsl_first', 'envelope_first', 'time_asc', 'time_desc'], true) ? $sort : 'qsl_first';
        // 搜索时不受“只显示待打印”限制，已打印任务也应能被搜到。
        $where = ($includePrinted || $q !== '') ? "status <> 'cancelled'" : "status = 'queued'";
        $params = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where .= ' AND (id = ? OR payload_json LIKE ?)';
            $params = [(int) $q, $like];
        }
        $baseWhere = $where . ' AND ' . $this->ownerSql();
        $rows = Db::all($this->pdo, 'SELECT * FROM print_job WHERE ' . $baseWhere . ' ORDER BY id DESC', $params);
        $items = array_map(function (array $row): array {
            return $this->printJobGet($row, false);
        }, $rows);
        $rank = static function (array $job): int {
            $mode = (string) ($job['mode'] ?? '');
            if (in_array($mode, ['qsl_card', 'eb_card', 'postcard'], true)) return 0;
            if ($mode === 'envelope') return 1;
            if ($mode === 'labels') return 2;
            return 3;
        };
        usort($items, static function (array $a, array $b) use ($sort, $rank): int {
            if ($sort === 'time_asc' || $sort === 'time_desc') {
                $cmp = strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
                if ($cmp === 0) $cmp = ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
                return $sort === 'time_asc' ? $cmp : -$cmp;
            }
            $ra = $rank($a);
            $rb = $rank($b);
            if ($sort === 'envelope_first') {
                $ra = $ra === 1 ? 0 : ($ra === 0 ? 1 : $ra);
                $rb = $rb === 1 ? 0 : ($rb === 0 ? 1 : $rb);
            }
            if ($ra !== $rb) return $ra <=> $rb;
            $cmp = strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
        });
        $total = count($items);
        $items = array_slice($items, $offset, $limit);
        foreach ($items as $index => &$item) {
            $item['queue_no'] = $offset + $index + 1;
        }
        unset($item);
        return [
            'items' => $items,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'sort' => $sort,
            'print_offset_x_mm' => (float) PrintSettings::get($this->pdo, 'print_offset_x_mm'),
            'print_offset_y_mm' => (float) PrintSettings::get($this->pdo, 'print_offset_y_mm'),
        ];
    }

    public function createEnvelopeJob(int $cardId, string $profileKey = '', bool $sase = false, string $note = ''): array
    {
        return $this->insertEnvelopeJobs([$this->envelopeDataForCard($cardId, $profileKey, $sase)], $sase, $note);
    }

    private function envelopeDataForCard(int $cardId, string $profileKey, bool $sase): array
    {
        $card = $this->cardOutGet($cardId);
        if (in_array((string) $card['status'], ['cancelled', 'returned'], true)) {
            throw new ApiException(409, 'invalid_transition', '已取消或退信的卡不能打印信封');
        }
        if (PrintSettings::get($this->pdo, 'print_mode') !== 'envelope') {
            throw new ApiException(409, 'invalid_transition', '当前打印方式为标签，不能生成信封任务');
        }
        $key = $profileKey !== '' ? $profileKey : Envelope::defaultKey($this->pdo);
        $profile = Envelope::profile($this->pdo, $key);
        $groupCards = [];
        if ((int) ($card['same_envelope'] ?? 0) === 1 && (string) ($card['batch_id'] ?? '') !== '') {
            $groupCards = Db::all(
                $this->pdo,
                "SELECT id, qso_ref, qso_call, qso_band, qso_mode, qso_date FROM card_out
                 WHERE batch_id = ? AND same_envelope = 1 AND status NOT IN ('returned', 'cancelled') AND " . $this->ownerSql() . " ORDER BY id",
                [(string) $card['batch_id']]
            );
        }
        if (!$groupCards) {
            $groupCards = [$card];
        }
        $labels = $this->buildLabels($card, ['dest']);
        $dest = $labels[0] ?? [];
        $isInternational = (string) ($card['mail_scope'] ?? '') === 'international';
        $isDomestic = (string) ($card['mail_scope'] ?? '') === 'domestic';
        $toLines = is_array($dest['address_lines'] ?? null) ? $dest['address_lines'] : [];
        $toPostcode = '';
        $toPhone = '';
        foreach ($toLines as $index => $line) {
            $trimmed = trim((string) $line);
            if ($toPhone === '' && preg_match('/^(?:TEL|电话)\s*[:：]?\s*(.+)$/iu', $trimmed, $m)) {
                $toPhone = trim((string) $m[1]);
                unset($toLines[$index]);
                continue;
            }
            if ($isDomestic && $toPostcode === '' && preg_match('/^\s*(\d{6})\s*$/', $trimmed, $m)) {
                $toPostcode = $m[1];
                unset($toLines[$index]);
            }
        }
        $toLines = array_values($toLines);
        $recipient = trim((string) ($dest['name'] ?? ''));
        if ($recipient === '') {
            $recipient = (string) $card['qso_call'];
        }
        $myPostcode = trim((string) ($this->settings['my_postcode'] ?? ''));
        $fromLines = array_values(array_filter([
            $this->settings['return_addr1'] ?? '',
            $this->settings['return_addr2'] ?? '',
            $this->settings['return_addr3'] ?? '',
            $this->settings['return_addr4'] ?? '',
        ], static fn ($v) => trim((string) $v) !== ''));
        if ($myPostcode !== '') {
            $fromLines = array_values(array_filter($fromLines, static function ($line): bool {
                $line = trim((string) $line);
                if (preg_match('/^\d{6}$/', $line)) {
                    return false;
                }
                return !preg_match('/^(?:邮编|邮政编码|postcode|zip)\s*[:：]?\s*[A-Za-z0-9][A-Za-z0-9 -]{2,12}$/iu', $line);
            }));
        }
        $toEnvelope = [
            'call' => (string) $card['qso_call'],
            'name' => (string) ($dest['name'] ?? ''),
            'recipient' => $recipient,
            'address_lines' => $toLines,
            'postcode' => $toPostcode,
            'phone' => $toPhone,
            'country' => (string) ($dest['country'] ?? ''),
            'mail_lines' => $dest['mail_lines'] ?? [],
        ];
        $fromEnvelope = [
            'call' => (string) ($this->settings['my_callsign'] ?? ''),
            'name' => (string) ($this->settings['my_name'] ?? ''),
            'address_lines' => $fromLines,
            'country' => $this->labelCountry((string) ($this->settings['my_country'] ?? ''), $isInternational),
            'postcode' => (string) ($this->settings['my_postcode'] ?? ''),
        ];
        $envelope = [
            'mode' => 'envelope',
            'profile' => $profile,
            'card_out_id' => (int) $card['id'],
            'international' => $isInternational,
            'domestic' => $isDomestic,
            'sase' => false,
            'card_count' => count($groupCards),
            'qso_lines' => array_map(static fn ($row) => trim((string) ($row['qso_call'] ?? '') . ' ' . (string) ($row['qso_band'] ?? '') . ' ' . (string) ($row['qso_mode'] ?? '')), $groupCards),
            'to' => $toEnvelope,
            'from' => $fromEnvelope,
            'print_sender' => ($this->settings['envelope_print_sender'] ?? '1') === '1',
            'print_postcode' => ($this->settings['envelope_print_postcode'] ?? '1') === '1',
        ];
        $result = [
            'envelope' => $envelope,
            'label' => [
                'kind' => 'envelope',
                'card_out_id' => (int) $card['id'],
                'call' => (string) $card['qso_call'],
                'card_count' => count($groupCards),
                'mark_batch' => (int) ($card['same_envelope'] ?? 0) === 1,
            ],
        ];
        if ($sase) {
            $myRecipient = trim((string) ($this->settings['my_name'] ?? ''));
            if ($myRecipient === '') {
                $myRecipient = (string) ($this->settings['my_callsign'] ?? '');
            }
            $result['sase_envelope'] = [
                'mode' => 'envelope',
                'profile' => $profile,
                'card_out_id' => (int) $card['id'],
                'international' => $isInternational,
                'domestic' => $isDomestic,
                'sase' => true,
                'to' => [
                    'call' => (string) ($this->settings['my_callsign'] ?? ''),
                    'name' => (string) ($this->settings['my_name'] ?? ''),
                    'recipient' => $myRecipient,
                    'address_lines' => $fromLines,
                    'postcode' => $myPostcode,
                    'phone' => '',
                    'country' => $this->labelCountry((string) ($this->settings['my_country'] ?? ''), $isInternational),
                    'mail_lines' => $dest['mail_lines'] ?? [],
                ],
                'from' => [
                    'call' => '',
                    'name' => '',
                    'address_lines' => [],
                    'country' => '',
                    'postcode' => '',
                ],
                'print_sender' => false,
                'print_postcode' => ($this->settings['envelope_print_postcode'] ?? '1') === '1',
            ];
        }
        return $result;
    }

    public function createBatchEnvelopeJob(array $cardIds, string $profileKey = '', bool $sase = false, string $note = ''): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $cardIds), static fn ($id) => $id > 0)));
        if (!$ids || count($ids) > 200) {
            throw new ApiException(400, 'validation_error', '批量信封数量必须在 1 到 200 之间');
        }
        $ids = $this->uniqueCardsByEnvelope($ids);
        $data = [];
        foreach ($ids as $id) {
            $data[] = $this->envelopeDataForCard($id, $profileKey, $sase);
        }
        return $this->insertEnvelopeJobs($data, $sase, $note);
    }

    private function insertEnvelopeJobs(array $data, bool $sase, string $note = ''): array
    {
        if (!$data) {
            throw new ApiException(400, 'validation_error', '没有可打印的信封');
        }
        $envelopes = [];
        foreach ($data as $item) {
            $envelopes[] = $item['envelope'];
            if (!empty($item['sase_envelope'])) {
                $envelopes[] = $item['sase_envelope'];
            }
        }
        $profile = $envelopes[0]['profile'];
        $note = trim(preg_replace('/\s+/u', ' ', $note) ?? '');
        $note = function_exists('mb_substr') ? mb_substr($note, 0, 120) : substr($note, 0, 120);
        $labels = array_column($data, 'label');
        $payload = [
            'version' => 1,
            'created_at' => now_utc(),
            'mode' => 'envelope',
            'batch' => count($data) > 1,
            'envelope' => $envelopes[0],
            'envelopes' => $envelopes,
            'profile' => $profile,
            'sase' => $sase,
            'sase_count' => count(array_filter($envelopes, static fn ($e) => !empty($e['sase']))),
            'note' => $note,
            'labels' => $labels,
            'public_base' => $this->effectivePublicBase(),
        ];
        $now = now_utc();
        $stmt = $this->pdo->prepare(
            "INSERT INTO print_job (owner_user_id, kind, payload_json, printer, status, created_at, updated_at)
             VALUES (?, 'card_out', ?, ?, 'queued', ?, ?)"
        );
        $stmt->execute([
            $this->ownerId(),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (string) ($profile['printer'] ?? ($this->settings['printer_name'] ?? '')),
            $now,
            $now,
        ]);
        $jobId = (int) $this->pdo->lastInsertId();
        $this->event('print.envelope', '创建' . ($sase ? '回邮' : '') . '信封打印任务 #' . $jobId . '（' . $profile['name'] . '，' . count($envelopes) . ' 封）', 'print_job', $jobId);
        return $this->printJobGet($jobId);
    }

    private function syncPrintJobPayload(array $job, bool $force = false): array
    {
        if (!$force && (string) ($job['status'] ?? '') !== 'queued') {
            return $job;
        }
        $payload = self::decode($job['payload_json']);
        $mode = (string) ($payload['mode'] ?? '');
        $before = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            if ($mode === 'qsl_card') {
                $templateId = (string) ($payload['qsl_template_id'] ?? ($payload['template']['id'] ?? ''));
                $template = QslCard::template($this->pdo, $templateId);
                $payload['template'] = $template;
                $payload['qsl_template_name'] = (string) ($template['name'] ?? '');
                $calls = [];
                foreach ($payload['cards'] ?? [] as $index => $item) {
                    $cardId = (int) ($item['card_out_id'] ?? 0);
                    if ($cardId <= 0) {
                        continue;
                    }
                    $card = $this->cardOutGet($cardId);
                    $values = $this->qslValuesForCard($card);
                    $payload['cards'][$index]['call'] = (string) $card['qso_call'];
                    $payload['cards'][$index]['values'] = $values;
                    $calls[$cardId] = (string) $card['qso_call'];
                }
                foreach ($payload['labels'] ?? [] as $index => $label) {
                    $cardId = (int) ($label['card_out_id'] ?? 0);
                    if (isset($calls[$cardId])) {
                        $payload['labels'][$index]['call'] = $calls[$cardId];
                    }
                }
            } elseif ($mode === 'eb_card') {
                $templateId = (string) ($payload['template']['id'] ?? '');
                $payload['template'] = QslCard::ebTemplate($this->pdo, $templateId);
                foreach ($payload['cards'] ?? [] as $index => $item) {
                    $cardId = (int) ($item['eb_card_id'] ?? 0);
                    if ($cardId <= 0) {
                        continue;
                    }
                    $row = $this->ebCardGet($cardId);
                    $payload['cards'][$index]['serial'] = (string) $row['serial'];
                    $payload['cards'][$index]['values'] = QslCard::ebValues($row);
                }
            } else {
                return $job;
            }
        } catch (Throwable $e) {
            return $job;
        }
        $after = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($after !== $before) {
            $this->pdo->prepare("UPDATE print_job SET payload_json = ?, updated_at = ? WHERE id = ? AND " . $this->ownerSql())
                ->execute([$after, now_utc(), (int) $job['id']]);
            $job['payload_json'] = $after;
            $this->event('print.sync', '自动同步打印任务 #' . $job['id'], 'print_job', (int) $job['id']);
        }
        $job['payload'] = $payload;
        return $job;
    }

    private function syncQueuedJobsForTemplate(string $mode, string $templateId): void
    {
        $rows = Db::all(
            $this->pdo,
            "SELECT * FROM print_job WHERE status = 'queued' AND kind = 'card_out' AND " . $this->ownerSql() . " ORDER BY id DESC LIMIT 500"
        );
        foreach ($rows as $row) {
            $payload = self::decode($row['payload_json']);
            if ((string) ($payload['mode'] ?? '') !== $mode) {
                continue;
            }
            $rowTemplate = $mode === 'qsl_card'
                ? (string) ($payload['qsl_template_id'] ?? ($payload['template']['id'] ?? ''))
                : (string) ($payload['template']['id'] ?? '');
            if ($rowTemplate === $templateId) {
                $this->syncPrintJobPayload($row);
            }
        }
    }

    public function printJobGet(int|array $job, bool $sync = false): array
    {
        if (!is_array($job)) {
            $job = Db::one($this->pdo, 'SELECT * FROM print_job WHERE id = ? AND ' . $this->ownerSql(), [$job]);
            if (!$job) {
                throw new ApiException(404, 'not_found', '打印任务不存在');
            }
        }
        if ($sync) {
            $job = $this->syncPrintJobPayload($job, true);
        }
        $payload = self::decode($job['payload_json']);
        $job['payload'] = $payload;
        $job['mode'] = (string) ($payload['mode'] ?? 'labels');
        $job['envelope_name'] = (string) ($payload['envelope']['profile']['name'] ?? '');
        $job['label_profile_name'] = (string) ($payload['label_profile']['name'] ?? '');
        $job['sase'] = (bool) ($payload['sase'] ?? ($payload['envelope']['sase'] ?? false));
        $job['sase_count'] = (int) ($payload['sase_count'] ?? 0);
        $job['qsl_count'] = count(is_array($payload['cards'] ?? null) ? $payload['cards'] : []);
        $job['eb_count'] = ($payload['mode'] ?? '') === 'eb_card' ? count(is_array($payload['cards'] ?? null) ? $payload['cards'] : []) : 0;
        $job['qsl_template_image'] = (string) ($payload['template']['image'] ?? '');
        $jobEnvelopes = is_array($payload['envelopes'] ?? null)
            ? $payload['envelopes']
            : (isset($payload['envelope']) && is_array($payload['envelope']) ? [$payload['envelope']] : []);
        $job['envelope_count'] = count($jobEnvelopes);
        $labels = is_array($payload['labels'] ?? null) ? $payload['labels'] : [];
        $job['label_count'] = count($labels);
        $job['first_call'] = $labels[0]['call'] ?? '';
        if ($job['first_call'] === '' && ($payload['mode'] ?? '') === 'eb_card') {
            $job['first_call'] = (string) ($payload['cards'][0]['values']['callsign'] ?? '');
        }
        $job['geometry'] = $payload['geometry'] ?? Settings::geometry($this->settings);
        $job['missing_return_address'] = false;
        if ($job['mode'] !== 'envelope') {
            foreach ($labels as $label) {
                if (($label['kind'] ?? '') === 'reply' && empty($label['address_lines'])) {
                    $job['missing_return_address'] = true;
                    break;
                }
            }
        }
        return $job;
    }

    public function markJobPrinted(int $id): array
    {
        $job = $this->printJobGet($id);
        if ((string) $job['status'] === 'cancelled') {
            throw new ApiException(409, 'invalid_transition', '已取消的打印任务不能确认打印');
        }
        $now = now_utc();
        $this->pdo->prepare(
            "UPDATE print_job SET status = 'printed', printed_at = ?, updated_at = ? WHERE id = ? AND " . $this->ownerSql()
        )->execute([$now, $now, $id]);
        foreach ($job['payload']['labels'] ?? [] as $label) {
            $cardId = (int) ($label['card_out_id'] ?? 0);
            if ($cardId > 0) {
                if (!empty($label['mark_batch'])) {
                    $batchId = Db::scalar($this->pdo, 'SELECT batch_id FROM card_out WHERE id = ?', [$cardId]);
                    if ($batchId !== false && $batchId !== null && (string) $batchId !== '') {
                        $this->pdo->prepare(
                            "UPDATE card_out SET status = 'printed', updated_at = ? WHERE batch_id = ? AND status = 'draft' AND " . $this->ownerSql()
                        )->execute([$now, (string) $batchId]);
                    }
                } else {
                    $this->pdo->prepare(
                        "UPDATE card_out SET status = 'printed', updated_at = ? WHERE id = ? AND status = 'draft' AND " . $this->ownerSql()
                    )->execute([$now, $cardId]);
                }
            }
        }
        $this->event('print.done', "打印任务 #{$id} 已确认打印", 'print_job', $id);
        return $this->printJobGet($id);
    }

    public function reprintPrintJob(int $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有重打打印任务的权限');
        }
        $job = $this->printJobGet($id);
        if ((string) $job['status'] === 'cancelled') {
            throw new ApiException(409, 'invalid_transition', '已取消的打印任务不能重打');
        }
        $job = $this->syncPrintJobPayload($job, true);
        $payload = $job['payload'];
        $payload['created_at'] = now_utc();
        unset($payload['dedupe_key']);
        $now = now_utc();
        $stmt = $this->pdo->prepare(
            "INSERT INTO print_job (owner_user_id, kind, payload_json, printer, status, created_at, updated_at)
             VALUES (?, 'reprint', ?, ?, 'queued', ?, ?)"
        );
        $stmt->execute([
            $this->ownerId(),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (string) ($job['printer'] ?? ($this->settings['printer_name'] ?? '')),
            $now,
            $now,
        ]);
        $newId = (int) $this->pdo->lastInsertId();
        $this->event('print.reprint', '重打打印任务 #' . $id . ' → #' . $newId, 'print_job', $newId);
        return $this->printJobGet($newId);
    }

    public function deletePrintJobs(array $ids): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有删除打印任务的权限');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($id) => $id > 0)));
        if (!$ids || count($ids) > 200) {
            throw new ApiException(400, 'validation_error', '请选择 1 到 200 个打印任务');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("DELETE FROM print_job WHERE id IN ($placeholders) AND " . $this->ownerSql());
        $stmt->execute($ids);
        $deleted = $stmt->rowCount();
        $this->event('print.delete', '批量删除打印任务 ' . implode('、', $ids), 'print_job', implode(',', $ids));
        return ['deleted' => $deleted];
    }

    public function cancelPrintJob(int $id): array
    {
        $job = $this->printJobGet($id);
        if ((string) $job['status'] === 'printed') {
            throw new ApiException(409, 'invalid_transition', '已确认打印的任务不能取消');
        }
        $this->pdo->prepare('DELETE FROM print_job WHERE id = ? AND ' . $this->ownerSql())->execute([$id]);
        $this->event('print.cancel', '删除打印任务 #' . $id, 'print_job', $id);
        return ['id' => $id, 'deleted' => true];
    }

    public function ebCardsList(string $q = '', int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);
        $where = ' WHERE ' . $this->ownerSql();
        $values = [];
        if ($q !== '') {
            $where .= ' AND (serial LIKE ? OR callsign LIKE ? OR location LIKE ? OR notes LIKE ?)';
            $like = '%' . $q . '%';
            $values = [$like, $like, $like, $like];
        }
        $total = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM eb_card' . $where, $values);
        $rows = Db::all($this->pdo, 'SELECT * FROM eb_card' . $where . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset, $values);
        $templates = QslCard::ebTemplates($this->pdo);
        foreach ($rows as &$row) {
            $tid = (string) ($row['template_id'] ?? '');
            $row['template_name'] = isset($templates[$tid]) ? (string) $templates[$tid]['name'] : '';
        }
        unset($row);
        return ['items' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function ebCardGet(int $id): array
    {
        $row = Db::one($this->pdo, 'SELECT * FROM eb_card WHERE id = ? AND ' . $this->ownerSql(), [$id]);
        if (!$row) {
            throw new ApiException(404, 'not_found', 'EyeBall 卡记录不存在');
        }
        return $row;
    }

    public function createPostcardPrintJob(int $requestId, array $postcard): array
    {
        $template = PostcardTemplate::get($this->pdo);
        $payload = [
            'version' => 1,
            'mode' => 'postcard',
            'request_id' => $requestId,
            'created_at' => now_utc(),
            'template' => $template,
            'postcard' => $postcard,
        ];
        $now = now_utc();
        $this->pdo->prepare("INSERT INTO print_job (owner_user_id, kind, payload_json, printer, status, created_at, updated_at) VALUES (?, 'postcard', ?, ?, 'queued', ?, ?)")
            ->execute([$this->ownerId(), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PrintSettings::get($this->pdo, 'printer_name'), $now, $now]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event('postcard.print', '创建明信片打印任务 #' . $id, 'print_job', $id);
        return $this->printJobGet($id);
    }

    public function createEbCard(array $data): array
    {
        $callsign = norm_callsign(str_field($data, 'callsign'));
        if ($callsign === '' || !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $location = trim((string) ($data['location'] ?? ''));
        if ($location === '') {
            throw new ApiException(400, 'validation_error', '请填写地点');
        }
        $dateInput = str_field($data, 'qso_date');
        $date = $dateInput !== '' ? date_or_today($dateInput) : gmdate('Y-m-d');
        $time = trim((string) ($data['time_on'] ?? ''));
        if ($time === '') {
            $time = gmdate('H:i');
        }
        $mode = '';
        $band = '';
        $notes = trim((string) ($data['notes'] ?? ''));
        if ($notes === '') {
            $notes = 'Eyeball QSO';
        }
        $templateId = trim((string) ($data['template_id'] ?? ''));
        $templates = QslCard::ebTemplates($this->pdo);
        if ($templateId === '') {
            $templateId = QslCard::ebDefaultId($this->pdo, $templates);
        }
        if (!isset($templates[$templateId])) {
            throw new ApiException(400, 'validation_error', '请选择有效的 EyeBall 卡模板');
        }
        $now = now_utc();
        $serial = '';
        for ($i = 0; $i < 10; $i++) {
            $candidate = 'EYEBALL-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            if (!Db::scalar($this->pdo, 'SELECT 1 FROM eb_card WHERE serial = ?', [$candidate])) {
                $serial = $candidate;
                break;
            }
        }
        if ($serial === '') {
            throw new RuntimeException('无法生成 EyeBall 卡编号');
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO eb_card (owner_user_id, serial, callsign, location, qso_date, time_on, time_utc, mode, band, notes, template_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$this->ownerId(), $serial, $callsign, $location, $date, $time, $time, $mode, $band, $notes, $templateId, $now, $now]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event('eb.create', '新建 EyeBall 卡 ' . $serial, 'eb_card', $id);
        return $this->ebCardGet($id);
    }

    public function updateEbCard(int $id, array $data): array
    {
        $card = $this->ebCardGet($id);
        $callsign = norm_callsign(str_field($data, 'callsign'));
        if ($callsign === '' || !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $location = trim((string) ($data['location'] ?? ''));
        if ($location === '') {
            throw new ApiException(400, 'validation_error', '请填写地点');
        }
        $date = date_or_today((string) ($data['qso_date'] ?? $card['qso_date']));
        $time = trim((string) ($data['time_on'] ?? $card['time_on']));
        if ($time === '') $time = (string) ($card['time_on'] ?? gmdate('H:i'));
        $templateId = trim((string) ($data['template_id'] ?? $card['template_id']));
        $templates = QslCard::ebTemplates($this->pdo);
        if (!isset($templates[$templateId])) {
            throw new ApiException(400, 'validation_error', '请选择有效的 EyeBall 卡模板');
        }
        $notes = trim((string) ($data['notes'] ?? ''));
        if ($notes === '') $notes = 'Eyeball QSO';
        $this->pdo->prepare('UPDATE eb_card SET callsign=?, location=?, qso_date=?, time_on=?, time_utc=?, notes=?, template_id=?, updated_at=? WHERE id=? AND ' . $this->ownerSql())
            ->execute([$callsign, $location, $date, $time, $time, $notes, $templateId, now_utc(), $id]);
        $this->event('eb.update', '修改 EyeBall 卡 ' . $card['serial'], 'eb_card', $id);
        return $this->ebCardGet($id);
    }

    public function createEbCards(array $data): array
    {
        $raw = $data['callsigns'] ?? null;
        if (!is_array($raw)) {
            $raw = [$data['callsign'] ?? ''];
        }
        $callsigns = [];
        foreach ($raw as $value) {
            $callsign = norm_callsign(is_string($value) ? $value : '');
            if ($callsign === '') {
                continue;
            }
            if (!valid_callsign($callsign)) {
                throw new ApiException(400, 'validation_error', '呼号格式不正确：' . $callsign);
            }
            if (!in_array($callsign, $callsigns, true)) {
                $callsigns[] = $callsign;
            }
        }
        if (!$callsigns) {
            throw new ApiException(400, 'validation_error', '请至少填写一个呼号');
        }
        if (count($callsigns) > 100) {
            throw new ApiException(400, 'validation_error', '一次最多批量创建 100 张 EyeBall 卡');
        }
        $cards = [];
        foreach ($callsigns as $callsign) {
            $row = $data;
            $row['callsign'] = $callsign;
            $cards[] = $this->createEbCard($row);
        }
        return ['cards' => $cards, 'count' => count($cards)];
    }

    public function deleteEbCard(int $id): void
    {
        $this->ebCardGet($id);
        $this->pdo->prepare('DELETE FROM eb_card WHERE id = ? AND ' . $this->ownerSql())->execute([$id]);
        $this->event('eb.delete', '删除 EyeBall 卡 #' . $id, 'eb_card', $id);
    }

    public function saveEbTemplate(array $data): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能修改模板');
        }
        $template = QslCard::saveEbTemplate($this->pdo, $data, (string) ($data['id'] ?? ''));
        $this->settings = Settings::all($this->pdo);
        $this->event('eb_template.save', '更新 EyeBall 卡模板 ' . $template['name'], 'setting', (string) $template['id']);
        $this->syncQueuedJobsForTemplate('eb_card', (string) $template['id']);
        return QslCard::ebTemplateSummary($template);
    }

    public function deleteEbTemplate(string $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能删除模板');
        }
        QslCard::deleteEbTemplate($this->pdo, $id);
        $this->settings = Settings::all($this->pdo);
        $this->event('eb_template.delete', '删除 EyeBall 卡模板 ' . $id, 'setting', $id);
        return ['ok' => true];
    }

    public function createEbPrintJob(array $ids, string $templateId = ''): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($id) => $id > 0)));
        if (!$ids || count($ids) > 200) {
            throw new ApiException(400, 'validation_error', 'EyeBall 卡打印数量必须在 1 到 200 之间');
        }
        $rows = array_map(fn ($id) => $this->ebCardGet($id), $ids);
        if ($templateId === '') {
            $templateId = (string) ($rows[0]['template_id'] ?? '');
        }
        $template = QslCard::ebTemplate($this->pdo, $templateId);
        if (trim((string) ($template['image'] ?? '')) === '' || !QslCard::imageExists((string) $template['image'])) {
            throw new ApiException(409, 'eb_template_missing', '请先在设置中上传 EyeBall 卡模板图片');
        }
        $cards = [];
        foreach ($rows as $row) {
            $cards[] = ['eb_card_id' => (int) $row['id'], 'serial' => $row['serial'], 'values' => QslCard::ebValues($row)];
        }
        $ebIds = array_map(static fn ($card) => (int) $card['eb_card_id'], $cards);
        sort($ebIds, SORT_NUMERIC);
        $dedupeKey = 'eb_card:' . (string) ($template['id'] ?? '') . ':' . implode(',', $ebIds);
        $payload = [
            'version' => 1, 'created_at' => now_utc(), 'mode' => 'eb_card',
            'dedupe_key' => $dedupeKey,
            'template' => $template, 'cards' => $cards, 'labels' => [],
            'public_base' => $this->effectivePublicBase(),
        ];
        $now = now_utc();
        $printer = (string) ($this->settings['printer_name'] ?? '');
        $existing = $this->findReusablePrintJob($dedupeKey);
        if ($existing) {
            $this->cancelDuplicateQueuedJobs($dedupeKey, (int) $existing['id']);
            return $this->reusePrintJob($existing, $payload, $printer, 'eb.resend', '重发 EyeBall 卡打印任务 #' . $existing['id'] . '（' . count($cards) . ' 张）');
        }
        $stmt = $this->pdo->prepare(
            "INSERT INTO print_job (owner_user_id, kind, payload_json, printer, status, created_at, updated_at) VALUES (?, 'card_out', ?, ?, 'queued', ?, ?)"
        );
        $stmt->execute([$this->ownerId(), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $printer, $now, $now]);
        $jobId = (int) $this->pdo->lastInsertId();
        $this->event('eb.print', '创建 EyeBall 卡打印任务 #' . $jobId . '（' . count($cards) . ' 张）', 'print_job', $jobId);
        return $this->printJobGet($jobId);
    }

    public function reprint(int $id, array $data = []): array
    {
        if (PrintSettings::get($this->pdo, 'print_mode') === 'envelope') {
            throw new ApiException(409, 'invalid_transition', '当前打印方式为信封，不能生成标签任务');
        }
        $card = $this->cardOutGet($id);
        if ((string) $card['status'] === 'cancelled') {
            throw new ApiException(409, 'invalid_transition', '已取消的卡不能补打标签');
        }
        $kinds = $this->normalizePrintKinds($data['print_kinds'] ?? null);
        $job = $this->createPrintJob([$id], $kinds, 'reprint', (string) ($data['profile'] ?? ''));
        $this->event('card_out.reprint', "发卡 #{$id} 重新打印", 'card_out', $id, ['print_kinds' => $kinds]);
        return ['card' => $card, 'print_job' => $job];
    }

}
