<?php
declare(strict_types=1);

trait InboundTrait
{
    private function relatedCards(array $card, bool $groupBatch = true, bool $groupTracking = true): array
    {
        $rows = [(int) $card['id'] => $card];
        if ($groupBatch && !empty($card['batch_id']) && (int) ($card['same_envelope'] ?? 0) === 1) {
            $batchRows = Db::all(
                $this->pdo,
                "SELECT * FROM card_out WHERE batch_id = ? AND same_envelope = 1 AND status = 'sent' AND " . $this->ownerSql() . " ORDER BY id",
                [(string) $card['batch_id']]
            );
            foreach ($batchRows as $row) {
                $rows[(int) $row['id']] = $row;
            }
        }
        if ($groupTracking && trim((string) ($card['tracking_no'] ?? '')) !== '') {
            $trackRows = Db::all(
                $this->pdo,
                "SELECT * FROM card_out WHERE tracking_no = ? AND status = 'sent' AND " . $this->ownerSql() . " ORDER BY id",
                [(string) $card['tracking_no']]
            );
            foreach ($trackRows as $row) {
                $rows[(int) $row['id']] = $row;
            }
        }
        $rows[(int) $card['id']] = $card;
        return array_values($rows);
    }

    private function cardInForCardOut(int $cardOutId): ?array
    {
        $row = Db::one(
            $this->pdo,
            'SELECT ci.* FROM card_in ci JOIN card_in_card_out l ON l.card_in_id = ci.id WHERE l.card_out_id = ? AND ci.' . $this->ownerSql() . ' LIMIT 1',
            [$cardOutId]
        );
        if ($row) {
            return $row;
        }
        // 兼容尚未回填的旧记录
        return Db::one($this->pdo, 'SELECT * FROM card_in WHERE card_out_id = ? AND ' . $this->ownerSql() . ' LIMIT 1', [$cardOutId]);
    }

    private function decorateIn(array $row): array
    {
        $row['item_count'] = (int) Db::scalar(
            $this->pdo,
            'SELECT COUNT(*) FROM card_in_item WHERE card_in_id = ?',
            [$row['id']]
        );
        $row['card_count'] = (int) Db::scalar(
            $this->pdo,
            'SELECT COUNT(*) FROM card_in_card_out WHERE card_in_id = ?',
            [$row['id']]
        );
        if ($row['card_count'] === 0 && !empty($row['card_out_id'])) {
            $row['card_count'] = 1;
        }
        return $row;
    }

    public function resolveScan(string $rawCode): array
    {
        $code = normalize_scan_code($rawCode);
        if ($code === null) {
            throw new ApiException(400, 'invalid_code', '无法识别的二维码/物流编码内容');
        }
        $card = Db::one($this->pdo, 'SELECT * FROM card_out WHERE reply_scan_code = ? AND ' . $this->ownerSql(), [$code]);
        if (!$card) {
            return ['matched' => false, 'code' => $code, 'raw' => $rawCode];
        }
        $card = $this->cardOutGet((int) $card['id']);
        $incoming = $this->cardInForCardOut((int) $card['id']);
        if ($incoming) {
            $incoming = $this->cardInGet((int) $incoming['id'], false);
        }
        $related = $this->relatedCards($card, true, true);
        $relatedPayload = [];
        foreach ($related as $rel) {
            $relIncoming = $rel['id'] === $card['id'] ? $incoming : $this->cardInForCardOut((int) $rel['id']);
            if ($relIncoming && !$incoming) {
                $incoming = $this->cardInGet((int) $relIncoming['id'], false);
            }
            $relatedPayload[] = [
                'id' => (int) $rel['id'],
                'qso_ref' => (string) $rel['qso_ref'],
                'qso_call' => (string) $rel['qso_call'],
                'qso_band' => (string) $rel['qso_band'],
                'qso_mode' => (string) $rel['qso_mode'],
                'qso_date' => (string) $rel['qso_date'],
                'tracking_no' => (string) $rel['tracking_no'],
                'status' => (string) $rel['status'],
            ];
        }
        return [
            'matched' => true,
            'code' => $code,
            'raw' => $rawCode,
            'already_received' => $incoming !== null,
            'card' => $card,
            'incoming' => $incoming,
            'related_cards' => $relatedPayload,
            'related_count' => count($relatedPayload),
        ];
    }

    public function createCardIn(array $data): array
    {
        $cardOutIds = [];
        if (is_array($data['card_out_ids'] ?? null)) {
            foreach ($data['card_out_ids'] as $candidate) {
                $candidate = (int) $candidate;
                if ($candidate > 0) {
                    $cardOutIds[$candidate] = $candidate;
                }
            }
            $cardOutIds = array_values($cardOutIds);
        }
        $explicitSelection = array_key_exists('card_out_ids', $data);
        $singleId = int_field($data, 'card_out_id');
        if (!$cardOutIds && $singleId > 0) {
            $cardOutIds = [$singleId];
        }
        $card = null;
        $related = [];
        $groupBatch = bool_field($data, 'group_batch', true);
        $groupTracking = bool_field($data, 'group_tracking', true);
        if ($cardOutIds) {
            $selected = [];
            foreach ($cardOutIds as $selectedId) {
                $selectedCard = $this->cardOutGet($selectedId);
                if (in_array($selectedCard['status'], ['returned', 'cancelled'], true)) {
                    throw new ApiException(409, 'invalid_transition', '退信/取消的卡不能登记回卡；请用新发卡重发');
                }
                $selected[] = $selectedCard;
            }
            $card = $selected[0];
            $callsign = (string) $card['callsign'];
            $related = $explicitSelection ? $selected : $this->relatedCards($card, $groupBatch, $groupTracking);
            foreach ($related as $rel) {
                $openBatch = $this->openBatchForCard((int) $rel['id']);
                if ($openBatch) {
                    throw new ApiException(409, 'card_in_open_batch', '发卡 #' . $rel['id'] . ' 还在待交寄批次 ' . $openBatch['code'] . ' 里，请先登记或删除批次');
                }
                $existing = $this->cardInForCardOut((int) $rel['id']);
                if ($existing) {
                    throw new ApiException(409, 'already_received', '所选卡片中已有登记过收卡的记录', [
                        'card_in_id' => (int) $existing['id'],
                        'card_out_id' => (int) $rel['id'],
                    ]);
                }
            }
        } else {
            $callsign = norm_callsign(str_field($data, 'callsign'));
            if ($callsign === '' || !valid_callsign($callsign)) {
                throw new ApiException(400, 'validation_error', '请选择或填写呼号');
            }
        }
        $recvDate = date_or_today(str_field($data, 'recv_date'));
        $method = str_field($data, 'method', 'direct');
        if (!in_array($method, ['direct', 'bureau', 'manager', 'electronic', 'hand', 'other'], true)) {
            $method = 'direct';
        }
        $matchedBy = str_field($data, 'matched_by', $card ? 'qr' : 'manual');
        if (!in_array($matchedBy, ['qr', 'manual', 'callsign', 'import'], true)) {
            $matchedBy = $card ? 'qr' : 'manual';
        }
        $itemsInput = $data['items'] ?? [];
        $items = [];
        if (is_array($itemsInput)) {
            foreach ($itemsInput as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $items[] = [
                    'qso_ref' => str_field($item, 'qso_ref', str_field($item, 'id')),
                    'callsign' => norm_callsign(str_field($item, 'call', str_field($item, 'callsign', $callsign))),
                    'band' => str_field($item, 'band'),
                    'mode' => str_field($item, 'mode'),
                    'qso_date' => qso_date_only(str_field($item, 'qso_date')),
                ];
            }
        }
        if ($card) {
            foreach ($related as $rel) {
                $items[] = [
                    'qso_ref' => (string) $rel['qso_ref'],
                    'callsign' => (string) $rel['qso_call'],
                    'band' => (string) $rel['qso_band'],
                    'mode' => (string) $rel['qso_mode'],
                    'qso_date' => (string) $rel['qso_date'],
                ];
            }
        }
        // 按 qso_ref 去重；没有 qso_ref 的按 呼号/波段/模式/日期 去重
        $unique = [];
        foreach ($items as $item) {
            $key = $item['qso_ref'] !== ''
                ? 'q:' . $item['qso_ref']
                : 'x:' . $item['callsign'] . '|' . $item['band'] . '|' . $item['mode'] . '|' . $item['qso_date'];
            if (!isset($unique[$key])) {
                $unique[$key] = $item;
            }
        }
        $items = array_values($unique);
        $now = now_utc();
        $id = Db::tx($this->pdo, function (PDO $pdo) use ($data, $card, $related, $callsign, $recvDate, $method, $matchedBy, $items, $now) {
            $stmt = $pdo->prepare(
                'INSERT INTO card_in
                 (owner_user_id, callsign, recv_date, method, tracking_no, envelope_photo, card_out_id, matched_by, raw_scan, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $this->ownerId(),
                $callsign,
                $recvDate,
                $method,
                str_field($data, 'tracking_no'),
                str_field($data, 'envelope_photo'),
                $card ? (int) $card['id'] : null,
                $matchedBy,
                str_field($data, 'raw_scan'),
                str_field($data, 'notes'),
                $now,
                $now,
            ]);
            $cardInId = (int) $pdo->lastInsertId();
            $itemStmt = $pdo->prepare(
                'INSERT OR IGNORE INTO card_in_item (card_in_id, qso_ref, callsign, band, mode, qso_date, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($items as $item) {
                $itemStmt->execute([
                    $cardInId,
                    $item['qso_ref'],
                    $item['callsign'] ?: $callsign,
                    $item['band'],
                    $item['mode'],
                    $item['qso_date'],
                    $now,
                ]);
            }
            if ($card && $related) {
                $linkStmt = $pdo->prepare(
                    'INSERT OR IGNORE INTO card_in_card_out (card_in_id, card_out_id, created_at) VALUES (?, ?, ?)'
                );
                $updateStmt = $pdo->prepare(
                    "UPDATE card_out SET status = 'replied', reply_at = ?, updated_at = ? WHERE id = ? AND " . $this->ownerSql()
                );
                foreach ($related as $rel) {
                    $linkStmt->execute([$cardInId, (int) $rel['id'], $now]);
                    $updateStmt->execute([$recvDate, $now, (int) $rel['id']]);
                }
            }
            return $cardInId;
        });
        $relatedCount = $card ? count($related) : 0;
        $this->event('card_in.create', "登记收卡 {$callsign}", 'card_in', $id, [
            'card_out_id' => $card ? (int) $card['id'] : null,
            'linked_cards' => $relatedCount,
            'items' => count($items),
        ]);
        if ($card) {
            foreach ($related as $rel) {
                $this->event('card_out.replied', "发卡 #{$rel['id']} 收到回卡", 'card_out', (int) $rel['id']);
            }
        }
        $warning = '';
        if ($this->autoSyncEnabled() && bool_field($data, 'sync', true)) {
            $result = $this->syncCardIn($id);
            if (!$result['synced']) {
                $warning = $result['error'];
            }
        }
        $fresh = $this->cardInGet($id);
        $fresh['sync_warning'] = $warning;
        return $fresh;
    }

    public function cardsInList(array $params): array
    {
        $where = [];
        $values = [];
        $q = trim((string) ($params['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(i.callsign LIKE ? OR i.tracking_no LIKE ? OR i.notes LIKE ? OR EXISTS (SELECT 1 FROM card_in_item x WHERE x.card_in_id = i.id AND (x.callsign LIKE ? OR x.qso_ref LIKE ?)))';
            $like = '%' . $q . '%';
            array_push($values, $like, $like, $like, $like, $like);
        }
        $limit = max(1, min((int) ($params['limit'] ?? 100), 500));
        $offset = max(0, (int) ($params['offset'] ?? 0));
        $where[] = 'i.' . $this->ownerSql();
        $sql = 'SELECT i.*, (SELECT COUNT(*) FROM card_in_item x WHERE x.card_in_id = i.id) AS item_count,
                       c.qso_ref AS card_qso_ref
                FROM card_in i LEFT JOIN card_out c ON c.id = i.card_out_id AND c.' . $this->ownerSql() . '
                WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY i.recv_date DESC, i.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $rows = Db::all($this->pdo, $sql, $values);
        $countSql = 'SELECT COUNT(*) FROM card_in i WHERE ' . implode(' AND ', $where);
        $total = (int) Db::scalar($this->pdo, $countSql, $values);
        return ['items' => array_map([$this, 'decorateIn'], $rows), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function cardInGet(int $id, bool $includeCardOut = true): array
    {
        $row = Db::one($this->pdo, 'SELECT * FROM card_in WHERE id = ? AND ' . $this->ownerSql(), [$id]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '收卡记录不存在');
        }
        $row = $this->decorateIn($row);
        $row['items'] = Db::all($this->pdo, 'SELECT * FROM card_in_item WHERE card_in_id = ? ORDER BY id', [$id]);
        $row['cards_out'] = Db::all(
            $this->pdo,
            'SELECT c.* FROM card_out c JOIN card_in_card_out l ON l.card_out_id = c.id WHERE l.card_in_id = ? AND c.' . $this->ownerSql() . ' ORDER BY c.id',
            [$id]
        );
        if (!$row['cards_out'] && !empty($row['card_out_id'])) {
            $legacy = Db::one($this->pdo, 'SELECT * FROM card_out WHERE id = ? AND ' . $this->ownerSql(), [(int) $row['card_out_id']]);
            if ($legacy) {
                $row['cards_out'] = [$legacy];
            }
        }
        if ($includeCardOut && !empty($row['card_out_id'])) {
            $row['card_out'] = $this->cardOutGet((int) $row['card_out_id']);
        }
        return $row;
    }

    public function addCardInItems(int $id, array $itemsInput): array
    {
        $cardIn = $this->cardInGet($id);
        if (!is_array($itemsInput) || !$itemsInput) {
            throw new ApiException(400, 'validation_error', '至少选择一个 QSO');
        }
        $items = [];
        foreach ($itemsInput as $item) {
            if (!is_array($item)) {
                continue;
            }
            $items[] = [
                'qso_ref' => str_field($item, 'qso_ref', str_field($item, 'id')),
                'callsign' => norm_callsign(str_field($item, 'call', str_field($item, 'callsign', (string) $cardIn['callsign']))),
                'band' => str_field($item, 'band'),
                'mode' => str_field($item, 'mode'),
                'qso_date' => qso_date_only(str_field($item, 'qso_date')),
            ];
        }
        if (!$items) {
            throw new ApiException(400, 'validation_error', '没有有效的 QSO');
        }
        $now = now_utc();
        $recvDate = (string) $cardIn['recv_date'];
        Db::tx($this->pdo, function (PDO $pdo) use ($id, $items, $now, $recvDate) {
            $stmt = $pdo->prepare(
                'INSERT OR IGNORE INTO card_in_item (card_in_id, qso_ref, callsign, band, mode, qso_date, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $linkStmt = $pdo->prepare(
                'INSERT OR IGNORE INTO card_in_card_out (card_in_id, card_out_id, created_at) VALUES (?, ?, ?)'
            );
            $updateStmt = $pdo->prepare(
                "UPDATE card_out SET status = 'replied', reply_at = ?, updated_at = ? WHERE id = ? AND " . $this->ownerSql()
            );
            foreach ($items as $item) {
                $stmt->execute([
                    $id,
                    $item['qso_ref'],
                    $item['callsign'],
                    $item['band'],
                    $item['mode'],
                    $item['qso_date'],
                    $now,
                ]);
                if ($item['qso_ref'] === '') {
                    continue;
                }
                $cardOut = Db::one(
                    $pdo,
                    "SELECT id FROM card_out WHERE qso_ref = ? AND status IN ('sent', 'printed') AND " . $this->ownerSql() . " LIMIT 1",
                    [$item['qso_ref']]
                );
                if (!$cardOut) {
                    continue;
                }
                $alreadyLinked = Db::scalar(
                    $pdo,
                    'SELECT 1 FROM card_in_card_out WHERE card_out_id = ? LIMIT 1',
                    [(int) $cardOut['id']]
                );
                if ($alreadyLinked) {
                    continue;
                }
                $linkStmt->execute([$id, (int) $cardOut['id'], $now]);
                $updateStmt->execute([$recvDate, $now, (int) $cardOut['id']]);
            }
            $pdo->prepare('UPDATE card_in SET wavelog_synced = 0, wavelog_sync_error = \'\', updated_at = ? WHERE id = ?')->execute([$now, $id]);
        });
        $this->event('card_in.items', "收卡 #{$id} 追加 " . count($items) . ' 个 QSO', 'card_in', $id);
        return $this->cardInGet($id);
    }

    public function deleteCardIn(int $id): void
    {
        $row = $this->cardInGet($id);
        $cardOutIds = array_map(static fn ($c) => (int) $c['id'], $row['cards_out'] ?? []);
        if (!$cardOutIds && !empty($row['card_out_id'])) {
            $cardOutIds[] = (int) $row['card_out_id'];
        }
        Db::tx($this->pdo, function (PDO $pdo) use ($id, $cardOutIds) {
            $pdo->prepare('DELETE FROM card_in WHERE id = ? AND ' . $this->ownerSql())->execute([$id]);
            $now = now_utc();
            foreach (array_unique($cardOutIds) as $cardOutId) {
                $still = Db::scalar(
                    $pdo,
                    'SELECT 1 FROM card_in_card_out WHERE card_out_id = ? LIMIT 1',
                    [$cardOutId]
                );
                if (!$still) {
                    $pdo->prepare(
                        "UPDATE card_out SET status = 'sent', reply_at = NULL, updated_at = ? WHERE id = ? AND status = 'replied' AND " . $this->ownerSql()
                    )->execute([$now, $cardOutId]);
                }
            }
        });
        $this->event('card_in.delete', '删除收卡 #' . $id, 'card_in', $id);
    }

    public function syncCardIn(int $id): array
    {
        $cardIn = $this->cardInGet($id);
        $items = $cardIn['items'] ?? [];
        if (!$items && !empty($cardIn['card_out']['qso_ref'])) {
            $items = [[
                'qso_ref' => $cardIn['card_out']['qso_ref'],
                'callsign' => $cardIn['card_out']['qso_call'],
            ]];
        }
        if (!$items) {
            $error = '没有可同步的 QSO';
            $this->pdo->prepare(
                'UPDATE card_in SET wavelog_synced = 0, wavelog_sync_error = ?, updated_at = ? WHERE id = ? AND ' . $this->ownerSql()
            )->execute([$error, now_utc(), $id]);
            return ['synced' => false, 'error' => $error, 'count' => 0];
        }
        $errors = [];
        $synced = 0;
        $via = qsl_via_code((string) $cardIn['method']);
        foreach ($items as $item) {
            $qsoRef = (string) ($item['qso_ref'] ?? '');
            if ($qsoRef === '') {
                continue;
            }
            if (!$this->isDemo() && !ctype_digit($qsoRef)) {
                $errors[] = "QSO {$qsoRef} 不是数字 id";
                continue;
            }
            try {
                $this->wavelog->markQslRcvd($qsoRef, (string) $cardIn['recv_date'], $via);
                $synced++;
            } catch (WavelogException $e) {
                $errors[] = 'QSO ' . $qsoRef . '：' . $e->getMessage();
            }
        }
        $ok = $errors === [];
        $error = implode('；', $errors);
        $this->pdo->prepare(
            'UPDATE card_in SET wavelog_synced = ?, wavelog_sync_error = ?, updated_at = ? WHERE id = ? AND ' . $this->ownerSql()
        )->execute([$ok ? 1 : 0, $error, now_utc(), $id]);
        if (!empty($cardIn['card_out_id'])) {
            $this->pdo->prepare(
                'UPDATE card_out SET wavelog_synced_at = ?, wavelog_sync_error = ? WHERE id = ? AND ' . $this->ownerSql()
            )->execute([$ok ? now_utc() : null, $error, (int) $cardIn['card_out_id']]);
        }
        if ($ok) {
            $this->event('card_in.sync', "收卡 #{$id} 已回写 Wavelog（{$synced} 个 QSO）", 'card_in', $id);
        } else {
            $this->event('card_in.sync_error', "收卡 #{$id} 回写失败：" . $error, 'card_in', $id);
        }
        return ['synced' => $ok, 'error' => $error, 'count' => $synced];
    }
}
