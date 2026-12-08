<?php
declare(strict_types=1);

trait StatusTrait
{
    private function uniqueScanCode(PDO $pdo): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = generate_scan_code();
            $exists = Db::scalar($pdo, 'SELECT 1 FROM card_out WHERE reply_scan_code = ?', [$code]);
            if (!$exists) {
                return $code;
            }
        }
        throw new RuntimeException('无法生成唯一二维码，请重试');
    }

    private function mailValue(array $data, string $key, array $allowed, string $default): string
    {
        if (!array_key_exists($key, $data)) {
            return in_array($default, $allowed, true) ? $default : '';
        }
        $value = str_field($data, $key);
        if (!in_array($value, $allowed, true)) {
            throw new ApiException(400, 'validation_error', $key . ' 取值不正确');
        }
        return $value;
    }

    private function normalizePrintKinds(mixed $input): array
    {
        if (is_string($input) && $input !== '') {
            if ($input === 'both') {
                return ['dest', 'reply'];
            }
            if ($input === 'all') {
                return ['dest', 'from', 'reply'];
            }
            if ($input === 'dest_from') {
                return ['dest', 'from'];
            }
            $parts = array_map('trim', explode(',', $input));
        } elseif (is_array($input)) {
            return array_values(array_intersect(['dest', 'from', 'reply'], array_map('strval', $input)));
        } else {
            $setting = $this->settings['print_labels'] ?? 'all';
            if (str_contains($setting, ',')) {
                $parts = array_values(array_intersect(['dest', 'from', 'reply'], explode(',', $setting)));
                return $parts;
            }
            return [
                'none' => [],
                'dest' => ['dest'],
                'from' => ['from'],
                'reply' => ['reply'],
                'dest_from' => ['dest', 'from'],
                'dest_reply' => ['dest', 'reply'],
                'both' => ['dest', 'reply'],
                'all' => ['dest', 'from', 'reply'],
            ][$setting] ?? ['dest', 'from', 'reply'];
        }
        $parts = array_values(array_intersect(['dest', 'from', 'reply'], array_map('strval', $parts)));
        return $parts === [] && $input === 'none' ? [] : ($parts ?: ['dest', 'reply']);
    }

    private function queuedPrintJobsForCard(int $id): array
    {
        $jobs = Db::all($this->pdo, "SELECT id, payload_json FROM print_job WHERE status = 'queued' AND " . $this->ownerSql());
        $matched = [];
        foreach ($jobs as $job) {
            $payload = self::decode((string) $job['payload_json']);
            foreach (($payload['labels'] ?? []) as $label) {
                if ((int) ($label['card_out_id'] ?? 0) === $id) {
                    $matched[] = (int) $job['id'];
                    break;
                }
            }
        }
        return $matched;
    }

    private function openBatchForCard(int $id): ?array
    {
        return Db::one(
            $this->pdo,
            "SELECT b.id, b.code FROM mailing_batch_card l JOIN mailing_batch b ON b.id = l.batch_id
             WHERE l.card_out_id = ? AND b.status = 'open' AND b." . $this->ownerSql() . " LIMIT 1",
            [$id]
        );
    }

    public function markSent(int $id, array $data = []): array
    {
        $card = $this->cardOutGet($id);
        if (in_array($card['status'], ['replied', 'returned', 'cancelled'], true)) {
            throw new ApiException(409, 'invalid_transition', '当前状态不能标记为已寄出');
        }
        $method = strtolower(str_field($data, 'method', $card['method']));
        if ($method === 'buro') {
            $method = 'bureau';
        }
        if (!in_array($method, ['direct', 'bureau', 'manager', 'electronic', 'other'], true)) {
            $method = 'direct';
        }
        $sentAt = date_or_today(str_field($data, 'sent_at'));
        $days = $method === 'bureau'
            ? max(1, (int) ($this->settings['bureau_days'] ?? 180))
            : max(1, (int) ($this->settings['direct_days'] ?? 60));
        $remindAt = add_days($sentAt, $days);
        $tracking = str_field($data, 'tracking_no', $card['tracking_no']);
        $mailScope = $this->mailValue($data, 'mail_scope', ['', 'domestic', 'international'], (string) $card['mail_scope']);
        $mailType = $this->mailValue($data, 'mail_type', ['', 'ordinary', 'registered'], (string) $card['mail_type']);
        $transport = $this->mailValue($data, 'transport', ['', 'air', 'surface'], (string) $card['transport']);
        if ($mailScope === 'domestic') {
            $transport = '';
        }
        $now = now_utc();
        $this->pdo->prepare(
            "UPDATE card_out SET status = 'sent', sent_at = ?, remind_at = ?, method = ?, mail_scope = ?, mail_type = ?, transport = ?, tracking_no = ?, updated_at = ? WHERE id = ? AND " . $this->ownerSql()
        )->execute([$sentAt, $remindAt, $method, $mailScope, $mailType, $transport, $tracking, $now, $id]);
        if (int_field($data, 'cost_cents') > 0) {
            $this->pdo->prepare('UPDATE card_out SET cost_cents = ? WHERE id = ? AND ' . $this->ownerSql())
                ->execute([int_field($data, 'cost_cents'), $id]);
        }
        $this->event('card_out.sent', "发卡 #{$id} 标记已寄出（{$method}）", 'card_out', $id, [
            'sent_at' => $sentAt,
            'remind_at' => $remindAt,
        ]);
        $warning = '';
        if (!bool_field($data, 'skip_wavelog', false)) {
            $result = $this->syncCardOut($id);
            if (!$result['synced']) {
                $warning = $result['error'];
            }
        }
        $fresh = $this->cardOutGet($id);
        $fresh['sync_warning'] = $warning;
        return $fresh;
    }

    public function markBatchSent(string $batchId, array $data = []): array
    {
        $rows = Db::all($this->pdo, 'SELECT id FROM card_out WHERE batch_id = ? AND ' . $this->ownerSql(), [$batchId]);
        if (!$rows) {
            throw new ApiException(404, 'not_found', '批次不存在');
        }
        $cards = [];
        foreach ($rows as $row) {
            $cards[] = $this->markSent((int) $row['id'], $data);
        }
        return ['cards' => $cards];
    }

    public function markReplied(int $id, array $data = []): array
    {
        $card = $this->cardOutGet($id);
        if (!in_array($card['status'], ['sent', 'replied'], true)) {
            throw new ApiException(409, 'invalid_transition', '只有已寄出的卡可以标记回卡');
        }
        $openBatch = $this->openBatchForCard($id);
        if ($openBatch) {
            throw new ApiException(409, 'card_in_open_batch', '这张卡还在待交寄批次 ' . $openBatch['code'] . ' 里，请先登记或删除批次');
        }
        $replyAt = date_or_today(str_field($data, 'reply_at'));
        $now = now_utc();
        $this->pdo->prepare(
            "UPDATE card_out SET status = 'replied', reply_at = ?, updated_at = ? WHERE id = ? AND " . $this->ownerSql()
        )->execute([$replyAt, $now, $id]);
        $this->event('card_out.replied', "发卡 #{$id} 手动标记回卡", 'card_out', $id, ['reply_at' => $replyAt]);
        if ($this->autoSyncEnabled() && bool_field($data, 'sync', true)) {
            $this->syncCardOut($id);
        }
        return $this->cardOutGet($id);
    }

    public function markReturned(int $id, array $data = []): array
    {
        $card = $this->cardOutGet($id);
        if ((string) $card['status'] !== 'sent') {
            throw new ApiException(409, 'invalid_transition', '只有已寄出的卡可以标记退信');
        }
        $openBatch = $this->openBatchForCard($id);
        if ($openBatch) {
            throw new ApiException(409, 'card_in_open_batch', '这张卡还在待交寄批次 ' . $openBatch['code'] . ' 里，请先登记或删除批次');
        }
        $reason = str_field($data, 'reason');
        $now = now_utc();
        $this->pdo->prepare(
            "UPDATE card_out SET status = 'returned', updated_at = ?, notes = TRIM(notes || ?) WHERE id = ? AND " . $this->ownerSql()
        )->execute([$now, ($reason !== '' ? "\n退信：" . $reason : ''), $id]);
        if (!empty($card['address_id'])) {
            $this->pdo->prepare(
                'UPDATE address SET invalid = 1, notes = TRIM(notes || ?), updated_at = ? WHERE id = ?'
            )->execute(["\n退信 " . today() . ($reason !== '' ? '：' . $reason : ''), $now, (int) $card['address_id']]);
        }
        $this->event('card_out.returned', "发卡 #{$id} 退信", 'card_out', $id, ['reason' => $reason]);
        return $this->cardOutGet($id);
    }

    public function cancelCardOut(int $id): array
    {
        $card = $this->cardOutGet($id);
        if (!in_array($card['status'], ['draft', 'printed'], true)) {
            throw new ApiException(409, 'invalid_transition', '只有待打印/已打印的卡可以取消');
        }
        $queuedJobs = $this->queuedPrintJobsForCard($id);
        if ($queuedJobs) {
            throw new ApiException(409, 'card_has_print_job', '这张卡还有待打印任务 #' . implode('、#', $queuedJobs) . '，请先在打印队列取消');
        }
        $openBatch = $this->openBatchForCard($id);
        if ($openBatch) {
            throw new ApiException(409, 'card_in_open_batch', '这张卡还在待交寄批次 ' . $openBatch['code'] . ' 里，请先删除批次');
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM card_in_card_out WHERE card_out_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM mailing_batch_card WHERE card_out_id = ?')->execute([$id]);
            $this->pdo->prepare("DELETE FROM print_job WHERE " . $this->ownerSql() . " AND payload_json LIKE ?")->execute(['%"card_out_id":' . $id . '%']);
            $this->pdo->prepare('DELETE FROM card_out WHERE id = ? AND ' . $this->ownerSql())->execute([$id]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $this->event('card_out.cancel', "发卡 #{$id} 已取消并删除", 'card_out', $id);
        return ['id' => $id, 'deleted' => true];
    }

    private function autoSyncEnabled(): bool
    {
        return !empty($this->config['auto_sync_wavelog']) && ($this->settings['auto_sync_wavelog'] ?? '1') === '1';
    }

    public function syncCardOut(int $id, bool $throw = false): array
    {
        $card = $this->cardOutGet($id);
        if ((string) $card['status'] === 'cancelled') {
            $error = '已取消的发卡不能回写 Wavelog';
            if ($throw) {
                throw new WavelogException($error);
            }
            return ['synced' => false, 'error' => $error];
        }
        $qsoRefs = [];
        foreach (($card['qsos'] ?? []) as $qsoItem) {
            $ref = (string) ($qsoItem['id'] ?? '');
            if ($ref !== '') { $qsoRefs[] = $ref; }
        }
        if (!$qsoRefs) {
            $qsoRefs[] = (string) $card['qso_ref'];
        }
        $qsoRefs = array_values(array_unique($qsoRefs));
        if (!$this->isDemo()) {
            foreach ($qsoRefs as $qsoRef) {
                if (!ctype_digit($qsoRef)) {
                    $error = 'QSO 编号不是 Wavelog 数字 id，无法回写';
                    $this->pdo->prepare('UPDATE card_out SET wavelog_sync_error = ? WHERE id = ? AND ' . $this->ownerSql())->execute([$error, $id]);
                    if ($throw) { throw new WavelogException($error); }
                    return ['synced' => false, 'error' => $error];
                }
            }
        }
        try {
            $via = qsl_via_code((string) $card['method']);
            $sentOn = $card['sent_at'] ?: today();
            foreach ($qsoRefs as $qsoRef) {
                $this->wavelog->markQslSent($qsoRef, $sentOn, $via);
                if (!empty($card['reply_at'])) {
                    $this->wavelog->markQslRcvd($qsoRef, (string) $card['reply_at'], $via);
                }
            }
            $this->pdo->prepare(
                'UPDATE card_out SET wavelog_synced_at = ?, wavelog_sync_error = ? WHERE id = ? AND ' . $this->ownerSql()
            )->execute([now_utc(), '', $id]);
            $this->event('card_out.sync', "发卡 #{$id} 已回写 Wavelog", 'card_out', $id);
            return ['synced' => true, 'error' => ''];
        } catch (WavelogException $e) {
            $this->pdo->prepare('UPDATE card_out SET wavelog_sync_error = ? WHERE id = ? AND ' . $this->ownerSql())
                ->execute([$e->getMessage(), $id]);
            $this->event('card_out.sync_error', "发卡 #{$id} 回写失败：" . $e->getMessage(), 'card_out', $id);
            if ($throw) {
                throw $e;
            }
            return ['synced' => false, 'error' => $e->getMessage()];
        }
    }

    public function pullCardQsl(int $id): array
    {
        $card = $this->cardOutGet($id);
        if ($this->isDemo()) {
            throw new ApiException(409, 'demo_mode', '演示模式没有 Wavelog 数据可拉取');
        }
        $qsoRef = (string) $card['qso_ref'];
        if (!ctype_digit($qsoRef)) {
            throw new ApiException(400, 'invalid_qso', 'QSO 编号不是 Wavelog 数字 id');
        }
        $qso = $this->wavelog->getQso($qsoRef);
        $sent = strtoupper(trim((string) ($qso['qsl_sent'] ?? '')));
        $rcvd = strtoupper(trim((string) ($qso['qsl_rcvd'] ?? '')));
        if ($sent === '' && $rcvd === '') {
            throw new ApiException(502, 'qsl_status_missing', 'Wavelog 没有返回 QSL 状态字段，无法拉取箭头');
        }
        if (in_array($card['status'], ['returned', 'cancelled'], true) && ($sent === 'Y' || $rcvd === 'Y')) {
            throw new ApiException(409, 'invalid_transition', '退信/取消的卡不能从 Wavelog 拉回已寄/已回状态');
        }
        if ($rcvd === 'Y') {
            if (!in_array($card['status'], ['sent', 'replied'], true)) {
                $this->markSent($id, [
                    'sent_at' => qso_date_only((string) ($qso['qslsdate'] ?? '')) ?: today(),
                    'method' => $card['method'],
                    'sync' => false,
                    'skip_wavelog' => true,
                ]);
            }
            $fresh = $this->cardOutGet($id);
            if ($fresh['status'] !== 'replied') {
                $this->markReplied($id, [
                    'reply_at' => qso_date_only((string) ($qso['qslrdate'] ?? '')) ?: today(),
                    'sync' => false,
                ]);
            }
        } elseif ($sent === 'Y' && in_array($card['status'], ['draft', 'printed'], true)) {
            $this->markSent($id, [
                'sent_at' => qso_date_only((string) ($qso['qslsdate'] ?? '')) ?: today(),
                'method' => $card['method'],
                'sync' => false,
                'skip_wavelog' => true,
            ]);
        }
        $this->event('card_out.pull_qsl', "从 Wavelog 拉取发卡 #{$id} 的 QSL 状态", 'card_out', $id, [
            'qsl_sent' => $sent,
            'qsl_rcvd' => $rcvd,
        ]);
        return [
            'card' => $this->cardOutGet($id),
            'wavelog' => [
                'qsl_sent' => $sent,
                'qsl_rcvd' => $rcvd,
                'qslsdate' => (string) ($qso['qslsdate'] ?? ''),
                'qslrdate' => (string) ($qso['qslrdate'] ?? ''),
            ],
        ];
    }

    public function pullAllCardQsl(): array
    {
        $rows = Db::all($this->pdo, "SELECT id FROM card_out WHERE status NOT IN ('cancelled') AND " . $this->ownerSql() . " ORDER BY id");
        $updated = 0;
        $failed = [];
        foreach ($rows as $row) {
            try {
                $this->pullCardQsl((int) $row['id']);
                $updated++;
            } catch (Throwable $e) {
                $failed[] = ['id' => (int) $row['id'], 'error' => $e->getMessage()];
            }
        }
        return ['updated' => $updated, 'failed' => $failed];
    }

    public function updateCardOut(int $id, array $data): array
    {
        $card = $this->cardOutGet($id);
        $method = array_key_exists('method', $data) ? strtolower(str_field($data, 'method', $card['method'])) : $card['method'];
        if ($method === 'buro') {
            $method = 'bureau';
        }
        if (!in_array($method, ['direct', 'bureau', 'manager', 'electronic', 'other'], true)) {
            throw new ApiException(400, 'validation_error', '寄送方式不正确');
        }
        $tracking = array_key_exists('tracking_no', $data) ? str_field($data, 'tracking_no') : $card['tracking_no'];
        $notes = array_key_exists('notes', $data) ? str_field($data, 'notes') : $card['notes'];
        $cost = array_key_exists('cost_cents', $data) ? max(0, int_field($data, 'cost_cents')) : (int) $card['cost_cents'];
        $mailScope = $this->mailValue($data, 'mail_scope', ['', 'domestic', 'international'], (string) $card['mail_scope']);
        $mailType = $this->mailValue($data, 'mail_type', ['', 'ordinary', 'registered'], (string) $card['mail_type']);
        $transport = $this->mailValue($data, 'transport', ['', 'air', 'surface'], (string) $card['transport']);
        if ($mailScope === 'domestic') {
            $transport = '';
        }
        if ($mailScope !== '' && $mailType === '') {
            $mailType = 'ordinary';
        }
        if ($mailScope === 'domestic' && $mailType === 'registered' && (string) $card['mail_type'] !== 'registered'
            && trim((string) ($card['address']['phone'] ?? '')) === '') {
            throw new ApiException(400, 'phone_required', '改成挂号需要收件人手机号，请先在地址簿补上');
        }
        $receipt = array_key_exists('receipt', $data) ? bool_field($data, 'receipt') : (bool) $card['receipt'];
        if ($mailType !== 'registered') {
            $receipt = false;
        }
        $weight = array_key_exists('weight_g', $data) ? max(1, min(int_field($data, 'weight_g', 20), 2000)) : (int) $card['weight_g'];
        $postage = array_key_exists('postage_cents', $data) ? max(0, int_field($data, 'postage_cents')) : (int) $card['postage_cents'];
        $postageGroup = array_key_exists('postage_group', $data) ? str_field($data, 'postage_group') : (string) $card['postage_group'];
        $postageProvider = array_key_exists('postage_provider', $data) ? str_field($data, 'postage_provider') : (string) $card['postage_provider'];
        $oldPostage = (int) $card['postage_cents'];
        $tagsChanged = $mailScope !== (string) $card['mail_scope']
            || $mailType !== (string) $card['mail_type']
            || $transport !== (string) $card['transport']
            || ($receipt ? 1 : 0) !== (int) $card['receipt']
            || $weight !== (int) $card['weight_g'];
        $remindAt = $card['remind_at'];
        if ($method !== $card['method'] && $card['status'] === 'sent' && !empty($card['sent_at'])) {
            $days = $method === 'bureau'
                ? max(1, (int) ($this->settings['bureau_days'] ?? 180))
                : max(1, (int) ($this->settings['direct_days'] ?? 60));
            $remindAt = add_days((string) $card['sent_at'], $days);
        }
        $this->pdo->prepare(
            'UPDATE card_out SET method = ?, mail_scope = ?, mail_type = ?, transport = ?, receipt = ?, weight_g = ?,
             postage_cents = ?, postage_group = ?, postage_provider = ?, tracking_no = ?, notes = ?, cost_cents = ?,
             remind_at = ?, updated_at = ? WHERE id = ? AND ' . $this->ownerSql()
        )->execute([$method, $mailScope, $mailType, $transport, $receipt ? 1 : 0, $weight, $postage, $postageGroup, $postageProvider, $tracking, $notes, $cost, $remindAt, now_utc(), $id]);
        if ($tagsChanged) {
            try {
                $this->recalcCardPostage($id, false, $oldPostage);
            } catch (Throwable $e) {
                // 缺少国内/国际或国家时保留原值，不阻塞保存
            }
        }
        $this->event('card_out.update', "更新发卡 #{$id} 的物流编码/备注", 'card_out', $id, [
            'tracking_no' => $tracking,
        ]);
        return $this->cardOutGet($id);
    }

    public function recalcCardPostage(int $id, bool $updateCost = false, ?int $autoCostFrom = null): array
    {
        $card = $this->cardOutGet($id);
        $address = is_array($card['address'] ?? null) ? $card['address'] : [];
        $qso = is_array($card['qso'] ?? null) ? $card['qso'] : [];
        $country = trim((string) ($address['country'] ?? ($qso['country'] ?? '')));
        $scope = (string) $card['mail_scope'];
        if ($scope === '') {
            if (in_array(mb_strtolower($country), ['china', '中国', 'cn', 'prc'], true)) {
                $scope = 'domestic';
            } elseif ($country !== '') {
                $scope = 'international';
            }
        }
        if (!in_array($scope, ['domestic', 'international'], true)) {
            throw new ApiException(409, 'postage_scope_missing', '这张卡还没有国内/国际标记，无法估算邮资');
        }
        $mailType = in_array($card['mail_type'], ['ordinary', 'registered'], true) ? (string) $card['mail_type'] : 'ordinary';
        $transport = $scope === 'domestic' ? '' : (in_array($card['transport'], ['air', 'surface'], true) ? (string) $card['transport'] : 'air');
        $receipt = (bool) $card['receipt'] && $mailType === 'registered';
        $dxcc = (string) ($qso['dxcc'] ?? $qso['dxcc_id'] ?? $qso['dxcc_name'] ?? '');
        $quote = Postage::quote($this->pdo, [
            'scope' => $scope,
            'transport' => $transport,
            'mail_type' => $mailType,
            'receipt' => $receipt,
            'weight_g' => (int) $card['weight_g'],
            'country' => $country,
            'dxcc' => $dxcc,
        ]);
        $postage = (int) $quote['amount_cents'];
        $cost = (int) $card['cost_cents'];
        if ($updateCost || $cost === 0 || ($autoCostFrom !== null && $cost === $autoCostFrom)) {
            $cost = $postage;
        }
        $this->pdo->prepare(
            'UPDATE card_out SET mail_scope = ?, mail_type = ?, transport = ?, receipt = ?, postage_cents = ?, postage_group = ?, postage_provider = ?, cost_cents = ?, updated_at = ? WHERE id = ? AND ' . $this->ownerSql()
        )->execute([
            $scope, $mailType, $transport, $receipt ? 1 : 0, $postage,
            (string) ($quote['group_name'] ?? ''), (string) ($quote['provider'] ?? ''), $cost, now_utc(), $id,
        ]);
        $this->event('card_out.postage', "重新估算发卡 #{$id} 邮资", 'card_out', $id, [
            'amount_cents' => $postage,
            'provider' => $quote['provider'] ?? '',
        ]);
        return $this->cardOutGet($id);
    }

    public function recalcAllPostage(): array
    {
        $ids = Db::all($this->pdo, "SELECT id FROM card_out WHERE status NOT IN ('cancelled') AND " . $this->ownerSql() . " ORDER BY id");
        $updated = 0;
        $failed = [];
        foreach ($ids as $row) {
            try {
                $this->recalcCardPostage((int) $row['id']);
                $updated++;
            } catch (Throwable $e) {
                $failed[] = ['id' => (int) $row['id'], 'error' => $e->getMessage()];
            }
        }
        return ['updated' => $updated, 'failed' => $failed];
    }
}
