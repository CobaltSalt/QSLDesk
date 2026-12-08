<?php
declare(strict_types=1);

trait BatchTrait
{
    private function batchSummary(array $cards): array
    {
        $envelopes = [];
        foreach ($cards as $card) {
            $envelopeKey = ((int) ($card['same_envelope'] ?? 0) === 1 && (string) ($card['batch_id'] ?? '') !== '')
                ? 'E:' . $card['batch_id']
                : 'C:' . $card['id'];
            if (!isset($envelopes[$envelopeKey])) {
                $envelopes[$envelopeKey] = ['card' => $card, 'cards' => 1];
            } else {
                $envelopes[$envelopeKey]['cards']++;
            }
        }
        $postage = 0;
        $cost = 0;
        $registered = 0;
        $receipt = 0;
        $countries = [];
        $tracking = [];
        foreach ($envelopes as $envelope) {
            $card = $envelope['card'];
            $postage += (int) $card['postage_cents'];
            $cost += (int) $card['cost_cents'];
            if ((string) $card['mail_type'] === 'registered') {
                $registered++;
            }
            if ((int) $card['receipt'] === 1) {
                $receipt++;
            }
            $country = trim((string) ($card['address']['country'] ?? ''));
            if ($country !== '') {
                $countries[$country] = ($countries[$country] ?? 0) + 1;
            }
            $no = trim((string) $card['tracking_no']);
            if ($no !== '') {
                $tracking[$no] = true;
            }
        }
        arsort($countries);
        return [
            'card_count' => count($cards),
            'envelope_count' => count($envelopes),
            'postage_cents' => $postage,
            'cost_cents' => $cost,
            'registered_count' => $registered,
            'receipt_count' => $receipt,
            'countries' => $countries,
            'tracking_numbers' => array_keys($tracking),
        ];
    }

    public function batchesList(int $limit = 50, int $offset = 0): array
    {
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);
        $rows = Db::all(
            $this->pdo,
            'SELECT b.*, (SELECT COUNT(*) FROM mailing_batch_card l WHERE l.batch_id = b.id) AS card_count
             FROM mailing_batch b WHERE ' . $this->ownerSql('b') . ' ORDER BY b.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $total = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM mailing_batch WHERE ' . $this->ownerSql());
        return ['items' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function batchGet(int $id): array
    {
        $row = Db::one($this->pdo, 'SELECT * FROM mailing_batch WHERE id = ? AND ' . $this->ownerSql(), [$id]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '交寄批次不存在');
        }
        $ids = Db::all(
            $this->pdo,
            'SELECT card_out_id FROM mailing_batch_card WHERE batch_id = ? ORDER BY card_out_id',
            [$id]
        );
        $cards = [];
        foreach ($ids as $link) {
            $cards[] = $this->cardOutGet((int) $link['card_out_id']);
        }
        $row['cards'] = $cards;
        $row['summary'] = $this->batchSummary($cards);
        return $row;
    }

    public function batchCreate(array $data): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($data['card_ids'] ?? [])), static fn ($id) => $id > 0)));
        if (!$ids) {
            throw new ApiException(400, 'validation_error', '请至少选择一张卡');
        }
        foreach ($ids as $id) {
            $card = $this->cardOutGet($id);
            if ((string) $card['status'] !== 'printed') {
                throw new ApiException(409, 'invalid_card', '只有已打印的卡可以加入交寄批次', ['card_out_id' => $id, 'status' => $card['status']]);
            }
            $existing = Db::one($this->pdo, 'SELECT batch_id FROM mailing_batch_card WHERE card_out_id = ?', [$id]);
            if ($existing) {
                throw new ApiException(409, 'already_batched', '发卡 #' . $id . ' 已在另一个批次中', ['batch_id' => (int) $existing['batch_id']]);
            }
            if ((int) $card['same_envelope'] === 1 && (string) $card['batch_id'] !== '') {
                $group = Db::all(
                    $this->pdo,
                    'SELECT id, status FROM card_out WHERE batch_id = ? AND same_envelope = 1 AND ' . $this->ownerSql() . ' ORDER BY id',
                    [(string) $card['batch_id']]
                );
                foreach ($group as $member) {
                    if (!in_array((int) $member['id'], $ids, true)) {
                        throw new ApiException(409, 'envelope_group_required', '同信封的卡必须整组加入批次', ['card_out_id' => (int) $member['id']]);
                    }
                    if ((string) $member['status'] !== 'printed') {
                        throw new ApiException(409, 'invalid_card', '同信封里有卡不是已打印状态', ['card_out_id' => (int) $member['id']]);
                    }
                }
            }
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $title = '交寄批次 ' . today();
        }
        $note = trim((string) ($data['note'] ?? ''));
        $now = now_utc();
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $candidate = 'PB-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            if (!Db::scalar($this->pdo, 'SELECT 1 FROM mailing_batch WHERE code = ?', [$candidate])) {
                $code = $candidate;
                break;
            }
        }
        if ($code === '') {
            throw new RuntimeException('无法生成批次号');
        }
        $batchId = Db::tx($this->pdo, function (PDO $pdo) use ($ids, $code, $title, $note, $now) {
            $stmt = $pdo->prepare(
                "INSERT INTO mailing_batch (owner_user_id, code, title, note, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'open', ?, ?)"
            );
            $stmt->execute([$this->ownerId(), $code, $title, $note, $now, $now]);
            $id = (int) $pdo->lastInsertId();
            $link = $pdo->prepare('INSERT INTO mailing_batch_card (batch_id, card_out_id, created_at) VALUES (?, ?, ?)');
            foreach ($ids as $cardId) {
                $link->execute([$id, $cardId, $now]);
            }
            return $id;
        });
        $this->event('batch.create', '创建交寄批次 ' . $code, 'mailing_batch', $batchId, ['cards' => count($ids)]);
        return $this->batchGet($batchId);
    }

    public function batchRecord(int $id, array $data): array
    {
        $batch = $this->batchGet($id);
        if ((string) $batch['status'] !== 'open') {
            throw new ApiException(409, 'invalid_transition', '这个批次已经交寄，不能重复登记');
        }
        $batchIds = array_map(static fn ($c) => (int) $c['id'], $batch['cards']);
        $groups = is_array($data['groups'] ?? null) ? $data['groups'] : [];
        if (!$groups) {
            throw new ApiException(400, 'validation_error', '缺少交寄分组');
        }
        foreach ($batch['cards'] as $card) {
            if (!in_array((string) $card['status'], ['printed', 'sent'], true)) {
                throw new ApiException(409, 'invalid_card', '批次里的发卡 #' . $card['id'] . ' 状态已变化，不能登记交寄');
            }
        }
        $sentAt = date_or_today(str_field($data, 'sent_at'));
        $sync = bool_field($data, 'sync', true);
        $pending = [];
        $seen = [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($group['card_ids'] ?? [])), static fn ($v) => $v > 0)));
            if (!$ids) {
                continue;
            }
            foreach ($ids as $cardId) {
                if (!in_array($cardId, $batchIds, true)) {
                    throw new ApiException(400, 'validation_error', '批次里没有发卡 #' . $cardId);
                }
                if (isset($seen[$cardId])) {
                    throw new ApiException(400, 'validation_error', '发卡 #' . $cardId . ' 重复分组');
                }
                $seen[$cardId] = true;
            }
            $pending[] = ['ids' => $ids, 'tracking_no' => trim((string) ($group['tracking_no'] ?? ''))];
        }
        if (count($seen) !== count($batchIds)) {
            throw new ApiException(400, 'validation_error', '还有卡没有填交寄分组');
        }
        $groupIndexByCard = [];
        foreach ($pending as $index => $group) {
            foreach ($group['ids'] as $cardId) {
                $groupIndexByCard[$cardId] = $index;
            }
        }
        foreach ($batch['cards'] as $card) {
            if ((int) $card['same_envelope'] !== 1 || (string) $card['batch_id'] === '') {
                continue;
            }
            $members = array_values(array_filter($batch['cards'], static fn ($c) => (string) $c['batch_id'] === (string) $card['batch_id'] && (int) $c['same_envelope'] === 1));
            $indices = [];
            foreach ($members as $member) {
                $indices[] = $groupIndexByCard[(int) $member['id']] ?? -1;
            }
            if (count(array_unique($indices)) !== 1) {
                throw new ApiException(400, 'validation_error', '同信封的卡必须使用同一个物流编码');
            }
        }
        $warnings = [];
        foreach ($pending as $group) {
            foreach ($group['ids'] as $cardId) {
                $card = $this->cardOutGet($cardId);
                $result = $this->markSent($cardId, [
                    'sent_at' => $sentAt,
                    'tracking_no' => $group['tracking_no'],
                    'method' => $card['method'],
                    'sync' => $sync,
                ]);
                if (!empty($result['sync_warning'])) {
                    $warnings[] = '发卡 #' . $cardId . '：' . $result['sync_warning'];
                }
            }
        }
        $this->pdo->prepare("UPDATE mailing_batch SET status = 'submitted', updated_at = ? WHERE id = ? AND " . $this->ownerSql())
            ->execute([now_utc(), $id]);
        $this->event('batch.record', '批次 ' . $batch['code'] . ' 已登记物流编码并确认寄出', 'mailing_batch', $id, [
            'cards' => count($seen),
            'warnings' => count($warnings),
        ]);
        return ['batch' => $this->batchGet($id), 'warnings' => $warnings];
    }

    public function batchDelete(int $id): void
    {
        $batch = $this->batchGet($id);
        if ((string) $batch['status'] !== 'open') {
            throw new ApiException(409, 'invalid_transition', '已交寄的批次不能删除');
        }
        Db::tx($this->pdo, function (PDO $pdo) use ($id) {
            $pdo->prepare('DELETE FROM mailing_batch_card WHERE batch_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM mailing_batch WHERE id = ? AND ' . $this->ownerSql())->execute([$id]);
        });
        $this->event('batch.delete', '删除交寄批次 ' . $batch['code'], 'mailing_batch', $id);
    }
}
