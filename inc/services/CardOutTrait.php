<?php
declare(strict_types=1);

trait CardOutTrait
{
    private function decorateOut(array $row, ?bool $hasReply = null): array
    {
        $today = today();
        $isOverdue = $row['status'] === 'sent' && !empty($row['remind_at']) && $row['remind_at'] < $today;
        $row['is_overdue'] = $isOverdue;
        $row['status_effective'] = $isOverdue ? 'overdue' : $row['status'];
        $row['status_text'] = $isOverdue ? '超期' : status_text($row['status']);
        $row['days_out'] = null;
        if (!empty($row['sent_at'])) {
            $end = !empty($row['reply_at']) ? $row['reply_at'] : $today;
            $row['days_out'] = days_between($row['sent_at'], $end);
        }
        $row['days_left'] = !empty($row['remind_at']) ? days_between($today, $row['remind_at']) : null;
        $row['mail_scope_text'] = [
            'domestic' => '国内',
            'international' => '国际',
        ][$row['mail_scope'] ?? ''] ?? '';
        $row['mail_type_text'] = [
            'ordinary' => '平信',
            'registered' => '挂号',
        ][$row['mail_type'] ?? ''] ?? '';
        $row['transport_text'] = [
            'air' => '航空',
            'surface' => '水陆路',
        ][$row['transport'] ?? ''] ?? '';
        $row['receipt'] = (int) ($row['receipt'] ?? 0);
        $row['receipt_text'] = $row['receipt'] ? '回执' : '';
        $row['weight_g'] = (int) ($row['weight_g'] ?? 20);
        $row['postage_cents'] = (int) ($row['postage_cents'] ?? 0);
        $row['same_envelope'] = (int) ($row['same_envelope'] ?? 0);
        $row['address'] = self::decode($row['address_snapshot_json'] ?? '');
        $row['qso'] = self::decode($row['qso_snapshot_json'] ?? '');
        $row['extra_qsos'] = self::decode($row['extra_qsos_json'] ?? '');
        if (!is_array($row['extra_qsos'])) {
            $row['extra_qsos'] = [];
        }
        $row['rmks'] = is_array($row['rmks_json'] ?? null) ? $row['rmks_json'] : self::decode($row['rmks_json'] ?? '');
        if (!is_array($row['rmks'])) {
            $row['rmks'] = [];
        }
        $primaryQso = array_merge($row['qso'], [
            'id' => (string) ($row['qso_ref'] ?? ''),
            'call' => (string) ($row['qso_call'] ?? ''),
            'band' => (string) ($row['qso_band'] ?? ''),
            'mode' => (string) ($row['qso_mode'] ?? ''),
            'qso_date' => (string) ($row['qso_date'] ?? ''),
        ]);
        $row['qsos'] = array_merge([$primaryQso], array_values(array_filter($row['extra_qsos'], 'is_array')));
        if ($hasReply === null) {
            $hasReply = !empty(Db::scalar(
                $this->pdo,
                'SELECT 1 FROM card_in_card_out WHERE card_out_id = ? LIMIT 1',
                [$row['id']]
            )) || !empty(Db::scalar(
                $this->pdo,
                'SELECT 1 FROM card_in WHERE card_out_id = ? LIMIT 1',
                [$row['id']]
            ));
        }
        $row['has_reply'] = $hasReply;
        return $row;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function decorateOutRows(array $rows): array
    {
        $ids = array_values(array_filter(array_map(static fn ($row) => (int) ($row['id'] ?? 0), $rows)));
        $replies = [];
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            foreach (Db::all($this->pdo, "SELECT DISTINCT card_out_id FROM card_in_card_out WHERE card_out_id IN ({$marks})", $ids) as $hit) {
                $replies[(int) $hit['card_out_id']] = true;
            }
            foreach (Db::all($this->pdo, "SELECT DISTINCT card_out_id FROM card_in WHERE card_out_id IN ({$marks})", $ids) as $hit) {
                $replies[(int) $hit['card_out_id']] = true;
            }
        }
        return array_map(fn ($row) => $this->decorateOut($row, isset($replies[(int) $row['id']])), $rows);
    }

    public function cardsOutList(array $params): array
    {
        $where = [];
        $values = [];
        $q = trim((string) ($params['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(callsign LIKE ? OR qso_call LIKE ? OR tracking_no LIKE ? OR qso_ref LIKE ? OR qso_date LIKE ? OR qso_band LIKE ? OR qso_mode LIKE ? OR notes LIKE ?)';
            $like = '%' . $q . '%';
            array_push($values, $like, $like, $like, $like, $like, $like, $like, $like);
        }
        $status = trim((string) ($params['status'] ?? ''));
        if ($status !== '' && $status !== 'all') {
            $allowed = ['draft', 'printed', 'sent', 'replied', 'returned', 'cancelled'];
            $parts = array_values(array_filter(array_map('trim', explode(',', $status)), static fn ($s) => in_array($s, $allowed, true)));
            if ($parts) {
                $where[] = 'status IN (' . implode(',', array_fill(0, count($parts), '?')) . ')';
                array_push($values, ...$parts);
            }
        }
        foreach ([
            'mail_scope' => ['domestic', 'international'],
            'mail_type' => ['ordinary', 'registered'],
            'transport' => ['air', 'surface'],
        ] as $field => $allowed) {
            $value = trim((string) ($params[$field] ?? ''));
            if ($value !== '' && in_array($value, $allowed, true)) {
                $where[] = "{$field} = ?";
                $values[] = $value;
            }
        }
        if (bool_field($params, 'receipt')) {
            $where[] = 'receipt = 1';
        }
        if (bool_field($params, 'overdue')) {
            $where[] = "status = 'sent' AND remind_at IS NOT NULL AND remind_at < ?";
            $values[] = today();
        }
        $limit = max(1, min((int) ($params['limit'] ?? 100), 500));
        $offset = max(0, (int) ($params['offset'] ?? 0));
        $where[] = $this->ownerSql();
        $sql = 'SELECT * FROM card_out';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY CASE status WHEN \'sent\' THEN 0 WHEN \'draft\' THEN 1 WHEN \'printed\' THEN 2 WHEN \'replied\' THEN 3 WHEN \'returned\' THEN 4 ELSE 5 END,
                  COALESCE(sent_at, created_at) DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $rows = Db::all($this->pdo, $sql, $values);
        $countSql = 'SELECT COUNT(*) FROM card_out' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $total = (int) Db::scalar($this->pdo, $countSql, $values);
        return [
            'items' => $this->decorateOutRows($rows),
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'today' => today(),
        ];
    }

    public function cardOutGet(int $id): array
    {
        $row = Db::one($this->pdo, 'SELECT * FROM card_out WHERE id = ? AND ' . $this->ownerSql(), [$id]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '发卡记录不存在');
        }
        $card = $this->decorateOut($row);
        $incoming = $this->cardInForCardOut($id);
        if ($incoming) {
            $incoming = $this->cardInGet((int) $incoming['id'], false);
        }
        $card['incoming'] = $incoming;
        $card['events'] = Db::all(
            $this->pdo,
            "SELECT * FROM `event` WHERE (entity = 'card_out' AND entity_id = ?) OR (entity = 'card_in' AND entity_id = ?) ORDER BY id DESC LIMIT 20",
            [(string) $id, (string) ($incoming['id'] ?? 0)]
        );
        return $card;
    }

    public function createCardsOut(array $data): array
    {
        $qsos = $data['qsos'] ?? null;
        if (!is_array($qsos) || !$qsos) {
            if (is_array($data['qso'] ?? null)) {
                $qsos = [$data['qso']];
            }
        }
        if (!is_array($qsos) || !$qsos) {
            throw new ApiException(400, 'validation_error', '至少选择一个 QSO');
        }
        $normalized = [];
        foreach ($qsos as $qso) {
            if (!is_array($qso)) {
                continue;
            }
            $id = str_field($qso, 'id');
            $call = norm_callsign(str_field($qso, 'call'));
            if ($id === '') {
                throw new ApiException(400, 'validation_error', 'QSO 缺少 id');
            }
            if ($call === '' || !valid_callsign($call)) {
                $fetched = $this->wavelog->getQso($id);
                $call = $fetched['call'];
                $qso = array_merge($fetched, $qso, ['call' => $call]);
            }
            $normalized[] = [
                'id' => $id,
                'call' => $call,
                'band' => str_field($qso, 'band'),
                'mode' => str_field($qso, 'mode'),
                'qso_date' => qso_date_only(str_field($qso, 'qso_date')),
                'raw' => is_array($qso['raw'] ?? null) ? $qso['raw'] : $qso,
            ];
        }
        if (!$normalized) {
            throw new ApiException(400, 'validation_error', '没有有效的 QSO');
        }
        $callsigns = array_unique(array_column($normalized, 'call'));
        if (count($callsigns) > 1) {
            throw new ApiException(400, 'mixed_callsigns', '一批发卡只能使用同一个呼号');
        }
        $callsign = (string) reset($callsigns);
        $multiQso = bool_field($data, 'multi_qso', false) && count($normalized) > 1;
        if ($multiQso && count($normalized) > 20) {
            throw new ApiException(400, 'validation_error', '一张卡最多合并 20 条 QSO');
        }
        $method = strtolower(str_field($data, 'method', $this->settings['default_method'] ?? 'direct'));
        if ($method === 'buro') {
            $method = 'bureau';
        }
        if (!in_array($method, ['direct', 'bureau', 'manager', 'electronic', 'other'], true)) {
            $method = 'direct';
        }

        $mailScope = str_field($data, 'mail_scope');
        $mailType = str_field($data, 'mail_type');
        $transport = str_field($data, 'transport');
        if (!in_array($mailScope, ['', 'domestic', 'international'], true)) {
            throw new ApiException(400, 'validation_error', '邮件范围不正确');
        }
        if (!in_array($mailType, ['', 'ordinary', 'registered'], true)) {
            throw new ApiException(400, 'validation_error', '邮件类型不正确');
        }
        if (!in_array($transport, ['', 'air', 'surface'], true)) {
            throw new ApiException(400, 'validation_error', '运输方式不正确');
        }
        if ($mailScope === 'domestic') {
            $transport = '';
        }
        if ($mailScope !== '' && $mailType === '') {
            $mailType = 'ordinary';
        }

        $addressId = int_field($data, 'address_id');
        $addressData = is_array($data['address'] ?? null) ? $data['address'] : [];
        if ($addressId <= 0 && int_field($addressData, 'id') > 0) {
            $addressId = int_field($addressData, 'id');
        }
        if ($addressId > 0) {
            $address = $this->addressGet($addressId);
            if ((int) $address['invalid'] === 1 && !bool_field($data, 'allow_invalid_address')) {
                throw new ApiException(409, 'address_invalid', '该地址已标记为无效，请先修正或选择其他地址');
            }
        } elseif ($addressData) {
            if (trim((string) ($addressData['addr1'] ?? '')) === ''
                && trim((string) ($addressData['country'] ?? '')) === '') {
                throw new ApiException(400, 'address_required', '请至少填写地址行 1 或国家');
            }
            $addressData['callsign'] = $callsign;
            $addressData['source'] = $addressData['source'] ?? 'manual';
            $addressData['verified'] = $addressData['verified'] ?? true;
            $address = $this->addressSave($addressData);
        } else {
            $address = $this->findActiveAddress($callsign);
            if (!$address) {
                throw new ApiException(400, 'address_required', '该呼号还没有地址，请填写地址后再发卡', ['callsign' => $callsign]);
            }
        }
        if ($address['callsign'] !== $callsign) {
            throw new ApiException(400, 'address_mismatch', '地址与 QSO 呼号不一致');
        }
        if ($mailScope === 'domestic' && $mailType === 'registered' && trim((string) ($address['phone'] ?? '')) === '') {
            throw new ApiException(400, 'phone_required', '挂号邮件需要收件人手机号，请先在地址簿补上');
        }

        $batchId = 'B' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $createPrint = bool_field($data, 'create_print', true);
        if (PrintSettings::get($this->pdo, 'print_mode') === 'envelope') {
            $createPrint = false;
        }
        $sameEnvelope = !$multiQso && bool_field($data, 'same_envelope', false);
        $kinds = $this->normalizePrintKinds($data['print_kinds'] ?? null);
        $tracking = str_field($data, 'tracking_no');
        $notes = str_field($data, 'notes');
        $cost = max(0, int_field($data, 'cost_cents'));
        $receipt = bool_field($data, 'receipt') && $mailType === 'registered' ? 1 : 0;
        $weight = max(1, min(int_field($data, 'weight_g', 20), 2000));
        $postage = max(0, int_field($data, 'postage_cents'));
        $postageGroup = str_field($data, 'postage_group');
        $postageProvider = str_field($data, 'postage_provider', Settings::get($this->pdo, 'postage_provider'));
        $sameEnvelopeFlag = $sameEnvelope ? 1 : 0;
        $printQsl = bool_field($data, 'print_qsl');
        $qslManual = bool_field($data, 'qsl_manual');
        $createEnvelope = PrintSettings::get($this->pdo, 'print_mode') === 'envelope' && bool_field($data, 'create_envelope');
        if ($postage === 0 && in_array($mailScope, ['domestic', 'international'], true)) {
            try {
                $quote = Postage::quote($this->pdo, [
                    'scope' => $mailScope,
                    'transport' => $transport,
                    'mail_type' => $mailType,
                    'receipt' => (bool) $receipt,
                    'weight_g' => $weight,
                    'country' => (string) (($address['country'] ?? '') ?: ($normalized[0]['raw']['country'] ?? '')),
                    'dxcc' => (string) (($normalized[0]['raw']['dxcc'] ?? $normalized[0]['raw']['dxcc_id'] ?? '') ?: ($normalized[0]['raw']['dxcc_name'] ?? '')),
                ]);
                $postage = (int) $quote['amount_cents'];
                $postageGroup = (string) ($quote['group_name'] ?? '');
                $postageProvider = (string) ($quote['provider'] ?? $postageProvider);
            } catch (Throwable $e) {
                // 地址/规则不完整时不阻塞建卡，邮资留 0，用户可稍后补
            }
        }
        if ($cost === 0 && $postage > 0) {
            $cost = $postage;
        }

        $ids = Db::tx($this->pdo, function (PDO $pdo) use ($normalized, $multiQso, $address, $callsign, $method, $mailScope, $mailType, $transport, $batchId, $tracking, $notes, $cost, $receipt, $weight, $postage, $postageGroup, $postageProvider, $sameEnvelopeFlag) {
            $ids = [];
            $now = now_utc();
            foreach ($normalized as $qsoIndex => $qso) {
                $active = Db::one(
                    $pdo,
                    "SELECT id, status FROM card_out WHERE qso_ref = ? AND status NOT IN ('returned', 'cancelled') AND " . $this->ownerSql(),
                    [$qso['id']]
                );
                if ($active) {
                    throw new ApiException(409, 'qso_already_carded', '该 QSO 已有活动发卡记录', [
                        'qso_ref' => $qso['id'],
                        'card_out_id' => (int) $active['id'],
                        'status' => $active['status'],
                    ]);
                }
                if ($multiQso && $qsoIndex > 0) {
                    continue;
                }
                $code = $this->uniqueScanCode($pdo);
                $stmt = $pdo->prepare(
                    'INSERT INTO card_out
                     (owner_user_id, qso_ref, qso_call, qso_band, qso_mode, qso_date, qso_snapshot_json, extra_qsos_json,
                      callsign, address_id, address_snapshot_json, reply_scan_code, batch_id,
                      method, mail_scope, mail_type, transport, receipt, weight_g,
                      postage_cents, postage_group, postage_provider, same_envelope, tracking_no,
                      cost_cents, status, notes, created_at, updated_at)
                     VALUES (:owner_user_id, :qso_ref, :qso_call, :qso_band, :qso_mode, :qso_date, :snapshot, :extra_qsos,
                      :callsign, :address_id, :address_snapshot, :reply_scan_code, :batch_id,
                      :method, :mail_scope, :mail_type, :transport, :receipt, :weight_g,
                      :postage_cents, :postage_group, :postage_provider, :same_envelope, :tracking_no,
                      :cost_cents, :status, :notes, :created_at, :updated_at)'
                );
                $stmt->execute([
                    ':owner_user_id' => $this->ownerId(),
                    ':qso_ref' => $qso['id'],
                    ':qso_call' => $qso['call'],
                    ':qso_band' => $qso['band'],
                    ':qso_mode' => $qso['mode'],
                    ':qso_date' => $qso['qso_date'],
                    ':snapshot' => json_encode($qso['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':extra_qsos' => json_encode($multiQso ? array_slice($normalized, 1) : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':callsign' => $callsign,
                    ':address_id' => (int) $address['id'],
                    ':address_snapshot' => json_encode($address, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':reply_scan_code' => $code,
                    ':batch_id' => $batchId,
                    ':method' => $method,
                    ':mail_scope' => $mailScope,
                    ':mail_type' => $mailType,
                    ':transport' => $transport,
                    ':receipt' => $receipt,
                    ':weight_g' => $weight,
                    ':postage_cents' => $postage,
                    ':postage_group' => $postageGroup,
                    ':postage_provider' => $postageProvider,
                    ':same_envelope' => $sameEnvelopeFlag,
                    ':tracking_no' => $tracking,
                    ':cost_cents' => $cost,
                    ':status' => 'draft',
                    ':notes' => $notes,
                    ':created_at' => $now,
                    ':updated_at' => $now,
                ]);
                $ids[] = (int) $pdo->lastInsertId();
            }
            foreach ($ids as $newId) {
                $rmks = RmksLibrary::pickForTime($pdo, $now, (int) $this->ownerId());
                if ($rmks) {
                    $pdo->prepare('UPDATE card_out SET rmks_json = ? WHERE id = ?')->execute([json_encode($rmks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $newId]);
                }
            }
            return $ids;
        });

        $printIds = $sameEnvelope ? [$ids[0]] : $ids;
        $job = $createPrint ? $this->createPrintJob($printIds, $kinds, 'card_out') : null;
        $cards = array_map(fn ($id) => $this->cardOutGet($id), $ids);
        $envelopeJob = null;
        $envelopeWarning = '';
        if ($createEnvelope) {
            try {
                $envelopeProfile = clean_text($data['envelope_profile'] ?? '', 20, true);
                $envelopeSase = bool_field($data, 'envelope_sase', false);
                $envelopeJob = $this->createBatchEnvelopeJob($ids, $envelopeProfile, $envelopeSase, (string) ($data['envelope_note'] ?? ''));
            } catch (Throwable $e) {
                $envelopeWarning = $e->getMessage();
            }
        }
        $qslJob = null;
        $qslWarning = '';
        if ($qslManual) {
            $this->event('card_out.qsl_manual', 'QSL 卡已手动填写，跳过 ' . count($ids) . ' 张卡片的 QSL 打印', 'card_out', $ids[0]);
        } elseif ($printQsl) {
            try {
                $qslTemplate = clean_text($data['qsl_template'] ?? '', 80, true);
                if ($qslTemplate === '') {
                    $qslTemplate = QslCard::matchingTemplate($this->pdo, count($normalized), $multiQso);
                }
                $qslJob = $this->createQslJob($ids, $qslTemplate);
            } catch (Throwable $e) {
                $qslWarning = $e->getMessage();
            }
        }
        $this->event('card_out.create', '新建 ' . count($ids) . ' 张发卡，呼号 ' . $callsign, 'card_out', $ids[0], [
            'batch_id' => $batchId,
            'same_envelope' => $sameEnvelope,
            'qso_refs' => array_column($normalized, 'id'),
        ]);
        return [
            'batch_id' => $batchId,
            'same_envelope' => $sameEnvelope,
            'cards' => $cards,
            'print_job' => $job,
            'qsl_job' => $qslJob,
            'qsl_warning' => $qslWarning,
            'envelope_job' => $envelopeJob,
            'envelope_warning' => $envelopeWarning,
        ];
    }
}
