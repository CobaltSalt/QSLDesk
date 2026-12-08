<?php
declare(strict_types=1);

trait RequestTrait
{
    public function requestsList(string $status = '', int $limit = 100, string $q = '', int $offset = 0): array
    {
        $where = 'owner_user_id = ?';
        $params = [$this->ownerId()];
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        $q = trim($q);
        if ($q !== '') {
            $where .= ' AND (callsign LIKE ? OR CAST(id AS CHAR) = ?)';
            $params[] = '%' . $q . '%';
            $params[] = $q;
        }
        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);
        $total = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM qsl_request WHERE ' . $where, $params);
        $rows = Db::all($this->pdo, 'SELECT * FROM qsl_request WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset, $params);
        $templates = $this->requestTemplateMaps();
        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'all' => 0];
        foreach (Db::all($this->pdo, 'SELECT status, COUNT(*) AS n FROM qsl_request WHERE owner_user_id = ? GROUP BY status', [$this->ownerId()]) as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
            $counts['all'] += (int) $row['n'];
        }
        return ['items' => array_map(fn (array $row) => $this->decorateRequest($row, $templates), $rows), 'total' => $total, 'limit' => $limit, 'offset' => $offset, 'counts' => $counts];
    }

    public function requestGet(int $id): array
    {
        $row = Db::one($this->pdo, 'SELECT * FROM qsl_request WHERE id = ? AND ' . $this->ownerSql(), [$id]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '申请不存在');
        }
        return $this->decorateRequest($row, $this->requestTemplateMaps());
    }

    public function approveRequest(int $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有审核权限');
        }
        $request = $this->requestGet($id);
        if ((string) $request['status'] !== 'pending') {
            throw new ApiException(409, 'invalid_transition', '这个申请已经处理过');
        }
        if ((string) ($request['kind'] ?? 'qsl') === 'postcard') {
            $postcard = is_array($request['postcard'] ?? null) ? $request['postcard'] : [];
            $address = is_array($request['address'] ?? null) ? $request['address'] : [];
            $address['callsign'] = (string) $request['callsign'];
            $address['source'] = 'manual';
            $address['verified'] = true;
            if (valid_callsign((string) ($address['callsign'] ?? '')) && (trim((string) ($address['addr1'] ?? '')) !== '' || trim((string) ($address['country'] ?? '')) !== '')) {
                $this->addressSave($address);
            }
            $station = Auth::stationConfig($this->pdo, $this->config);
            $job = $this->createPostcardPrintJob($id, [
                'request_id' => $id,
                'callsign' => (string) $request['callsign'],
                'station' => (string) ($station['callsign'] ?? ''),
                'address' => $address,
                'message' => (string) ($postcard['message'] ?? ''),
                'template_id' => 'postcard',
                'face_image' => (string) ($postcard['face_image'] ?? ''),
                'orientation' => (string) ($postcard['orientation'] ?? 'landscape'),
            ]);
            $faceId = (string) ($postcard['face_id'] ?? '');
            if ($faceId !== '') {
                $this->consumeFaceStock([$faceId => 1]);
            }
            $now = now_utc();
            $this->pdo->prepare(
                'UPDATE qsl_request SET status = ?, print_job_id = ?, print_job_ids_json = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND ' . $this->ownerSql()
            )->execute(['approved', (int) $job['id'], json_encode([(int) $job['id']]), $now, Auth::id(), $id]);
            $this->event('qsl_request.approve', '通过明信片自助申请 #' . $id, 'qsl_request', $id);
            return $this->requestGet($id);
        }
        if ((string) ($request['kind'] ?? 'qsl') === 'eyeball') {
            $templateId = (string) ($request['template_id'] ?? '');
            $templates = QslCard::ebTemplates($this->pdo);
            if (!isset($templates[$templateId]) || !QslCard::ebTemplateSummary($templates[$templateId])['configured']) {
                throw new ApiException(409, 'template_missing', '申请选择的 EyeBall 卡面已不可用');
            }
            $eyeball = is_array($request['eyeball'] ?? null) ? $request['eyeball'] : [];
            $address = is_array($request['address'] ?? null) ? $request['address'] : [];
            $address['callsign'] = (string) $request['callsign'];
            $address['source'] = 'manual';
            $address['verified'] = true;
            if (trim((string) ($address['addr1'] ?? '')) !== '' || trim((string) ($address['country'] ?? '')) !== '') {
                $this->addressSave($address);
            }
            $card = $this->createEbCard([
                'callsign' => (string) $request['callsign'],
                'location' => (string) ($eyeball['location'] ?? ''),
                'qso_date' => (string) ($eyeball['qso_date'] ?? today()),
                'time_on' => (string) ($eyeball['time_on'] ?? gmdate('H:i')),
                'notes' => (string) ($eyeball['notes'] ?? ''),
                'template_id' => $templateId,
            ]);
            $ebId = (int) $card['id'];
            $jobIds = [];
            $note = '';
            try {
                $job = $this->createEbPrintJob([$ebId], $templateId);
                $jobIds[] = (int) $job['id'];
            } catch (Throwable $e) {
                $note = $e->getMessage();
            }
            $jobId = $jobIds[0] ?? 0;
            $faceId = (string) ($eyeball['face_id'] ?? '');
            if ($faceId !== '') {
                $this->consumeFaceStock([$faceId => 1]);
            }
            $now = now_utc();
            $this->pdo->prepare(
                'UPDATE qsl_request SET status = ?, card_ids_json = ?, print_job_id = ?, print_job_ids_json = ?, admin_note = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND ' . $this->ownerSql()
            )->execute(['approved', json_encode([$ebId]), $jobId ?: null, json_encode($jobIds), $note, $now, Auth::id(), $id]);
            $this->event('qsl_request.approve', '通过 EyeBall 自助申请 #' . $id . '，创建 EyeBall 卡', 'qsl_request', $id, ['eb_card_id' => $ebId, 'print_job_ids' => $jobIds]);
            return $this->requestGet($id);
        }
        $templates = QslCard::templates($this->pdo);
        $qsos = is_array($request['qsos'] ?? null) ? $request['qsos'] : [];
        if (!$qsos) {
            throw new ApiException(409, 'invalid_request', '申请没有有效 QSO');
        }
        $fallbackTemplate = (string) ($request['template_id'] ?? '');
        $byTemplate = [];
        foreach ($qsos as $qso) {
            $templateId = (string) ($qso['template_id'] ?? $fallbackTemplate);
            if (!isset($templates[$templateId]) || !QslCard::configured($this->pdo, $templateId)) {
                throw new ApiException(409, 'template_missing', '申请选择的卡面已不可用：' . $templateId);
            }
            $byTemplate[$templateId] = true;
        }
        $address = is_array($request['address'] ?? null) ? $request['address'] : [];
        $address['callsign'] = (string) $request['callsign'];
        $address['source'] = 'manual';
        $address['verified'] = true;
        $result = $this->createCardsOut([
            'qsos' => $qsos,
            'address' => $address,
            'same_envelope' => count($qsos) > 1,
            'create_print' => false,
            'print_qsl' => false,
            'method' => (string) ($this->settings['default_method'] ?? 'direct'),
            'notes' => '自助 QSL 申请 #' . $id,
            'sync' => false,
        ]);
        $cardIds = array_map(static fn ($card) => (int) $card['id'], $result['cards']);
        $cardByQso = [];
        foreach ($result['cards'] as $card) {
            $cardByQso[(string) ($card['qso_ref'] ?? '')] = (int) $card['id'];
        }
        $jobIds = [];
        $warnings = [];
        foreach (array_keys($byTemplate) as $templateId) {
            $templateCardIds = [];
            foreach ($qsos as $qso) {
                if ((string) ($qso['template_id'] ?? $fallbackTemplate) !== $templateId) {
                    continue;
                }
                $cardId = $cardByQso[(string) ($qso['id'] ?? '')] ?? 0;
                if ($cardId > 0) {
                    $templateCardIds[] = $cardId;
                }
            }
            if (!$templateCardIds) {
                continue;
            }
            try {
                $job = $this->createQslJob($templateCardIds, $templateId);
                $jobIds[] = (int) $job['id'];
            } catch (Throwable $e) {
                $warnings[] = $templateId . '：' . $e->getMessage();
            }
        }
        $jobId = $jobIds[0] ?? 0;
        $note = implode('；', $warnings);
        $faceCounts = [];
        foreach ($qsos as $qso) {
            $faceId = (string) ($qso['face_id'] ?? '');
            if ($faceId !== '') {
                $faceCounts[$faceId] = ($faceCounts[$faceId] ?? 0) + 1;
            }
        }
        if ($faceCounts) {
            $this->consumeFaceStock($faceCounts);
        }
        $now = now_utc();
        $this->pdo->prepare(
            'UPDATE qsl_request SET status = ?, card_ids_json = ?, print_job_id = ?, print_job_ids_json = ?, admin_note = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND ' . $this->ownerSql()
        )->execute([
            'approved', json_encode($cardIds), $jobId ?: null, json_encode($jobIds), $note, $now, Auth::id(), $id,
        ]);
        $this->event('qsl_request.approve', '通过自助 QSL 申请 #' . $id . '，创建 ' . count($cardIds) . ' 张卡', 'qsl_request', $id, [
            'card_ids' => $cardIds,
            'print_job_id' => $jobId,
        ]);
        return $this->requestGet($id);
    }

    public function requestQsoDetail(int $id, string $qsoId): array
    {
        $request = $this->requestGet($id);
        if ((string) ($request['kind'] ?? 'qsl') !== 'qsl') {
            throw new ApiException(409, 'not_qsl', '只有 QSL 申请可以查询 QSO 详情');
        }
        if ($qsoId === '') {
            throw new ApiException(400, 'validation_error', 'QSO 编号为空');
        }
        $stored = null;
        foreach (($request['qsos'] ?? []) as $qso) {
            if ((string) ($qso['id'] ?? '') === $qsoId) {
                $stored = $qso;
                break;
            }
        }
        if (!$stored) {
            throw new ApiException(404, 'not_found', '该 QSO 不属于这条申请');
        }
        try {
            $live = $this->wavelog()->getQso($qsoId);
            return ['qso' => $live, 'stored' => $stored, 'live' => true, 'warning' => ''];
        } catch (Throwable $e) {
            return ['qso' => $stored, 'stored' => $stored, 'live' => false, 'warning' => '实时 QSO 查询失败，显示申请时保存的快照。'];
        }
    }

    public function requestDelete(int $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有删除申请的权限');
        }
        $request = $this->requestGet($id);
        $status = (string) ($request['status'] ?? 'pending');
        if ((array) ($request['card_ids'] ?? []) || (array) ($request['print_job_ids'] ?? [])) {
            throw new ApiException(409, 'request_in_use', '该申请存在关联发卡或打印记录，不能直接删除');
        }
        $this->pdo->prepare('DELETE FROM qsl_request WHERE id = ? AND ' . $this->ownerSql())->execute([$id]);
        $this->event('request.delete', '删除申请 #' . $id . '（' . (string) ($request['callsign'] ?? '') . '）', 'qsl_request', $id);
        return ['deleted' => true, 'id' => $id];
    }

    public function requestPreview(int $id): array
    {
        $request = $this->requestGet($id);
        if ((string) ($request['kind'] ?? 'qsl') !== 'qsl') {
            throw new ApiException(400, 'invalid_type', 'EyeBall 申请没有 QSL 卡预览');
        }
        $cards = [];
        foreach (($request['qsos'] ?? []) as $qso) {
            $templateId = (string) ($qso['template_id'] ?? $request['template_id'] ?? '');
            if ($templateId === '') {
                continue;
            }
            $template = QslCard::template($this->pdo, $templateId);
            $card = [
                'id' => 0,
                'call' => (string) ($qso['call'] ?? $request['callsign'] ?? ''),
                'qso_ref' => (string) ($qso['id'] ?? ''),
                'qso_date' => (string) ($qso['qso_date'] ?? ''),
                'qso' => is_array($qso['raw'] ?? null) ? $qso['raw'] : $qso,
                'template_id' => $templateId,
            ];
            $cards[] = ['template' => QslCard::normalize($template), 'values' => $this->qslValuesForCard($card)];
        }
        return ['request' => $request, 'cards' => $cards];
    }

    public function rejectRequest(int $id, string $note = ''): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有审核权限');
        }
        $request = $this->requestGet($id);
        if ((string) $request['status'] !== 'pending') {
            throw new ApiException(409, 'invalid_transition', '这个申请已经处理过');
        }
        $note = clean_text($note, 1000);
        $this->pdo->prepare(
            'UPDATE qsl_request SET status = ?, admin_note = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND ' . $this->ownerSql()
        )->execute(['rejected', $note, now_utc(), Auth::id(), $id]);
        $this->event('qsl_request.reject', '拒绝自助 QSL 申请 #' . $id, 'qsl_request', $id);
        return $this->requestGet($id);
    }

    private function consumeFaceStock(array $counts): void
    {
        $row = Db::one($this->pdo, 'SELECT public_faces_json FROM app_user WHERE id = ?', [$this->ownerId()]);
        if (!$row) {
            return;
        }
        $faces = json_decode((string) ($row['public_faces_json'] ?? ''), true);
        if (!is_array($faces)) {
            return;
        }
        $changed = false;
        $logs = [];
        foreach ($faces as &$face) {
            $id = (string) ($face['id'] ?? '');
            if ($id === '' || empty($counts[$id])) {
                continue;
            }
            $before = max(0, (int) ($face['stock'] ?? 5));
            $after = max(0, $before - max(0, (int) $counts[$id]));
            if ($after === $before) {
                continue;
            }
            $face['stock'] = $after;
            $logs[] = [$id, (string) ($face['name'] ?? ''), $after - $before, $before, $after];
            $changed = true;
        }
        unset($face);
        if ($changed) {
            $this->pdo->prepare('UPDATE app_user SET public_faces_json = ?, updated_at = ? WHERE id = ?')
                ->execute([json_encode($faces, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_utc(), $this->ownerId()]);
            foreach ($logs as $log) {
                $this->pdo->prepare('INSERT INTO inventory_log (owner_user_id, face_id, face_name, delta, stock_before, stock_after, reason, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$this->ownerId(), $log[0], $log[1], $log[2], $log[3], $log[4], 'request_approved', '申请审核通过自动扣减', Auth::id(), now_utc()]);
            }
        }
    }

    private function requestTemplateMaps(): array
    {
        if (!$this->requestTemplateCache) {
            $this->requestTemplateCache = [
                'qsl' => QslCard::templates($this->pdo),
                'eb' => QslCard::ebTemplates($this->pdo),
            ];
        }
        return $this->requestTemplateCache;
    }

    private function decorateRequest(array $row, ?array $templateMaps = null): array
    {
        $row['qsos'] = json_decode((string) ($row['qso_json'] ?? '[]'), true) ?: [];
        $row['address'] = json_decode((string) ($row['address_json'] ?? '{}'), true) ?: [];
        $row['card_ids'] = json_decode((string) ($row['card_ids_json'] ?? '[]'), true) ?: [];
        $row['print_job_ids'] = json_decode((string) ($row['print_job_ids_json'] ?? '[]'), true) ?: [];
        $row['eyeball'] = json_decode((string) ($row['eyeball_json'] ?? '{}'), true) ?: [];
        $row['postcard'] = json_decode((string) ($row['postcard_json'] ?? '{}'), true) ?: [];
        $templateMaps = $templateMaps ?? $this->requestTemplateMaps();
        $templates = (string) ($row['kind'] ?? 'qsl') === 'eyeball' ? $templateMaps['eb'] : $templateMaps['qsl'];
        $row['template_name'] = isset($templates[(string) $row['template_id']]) ? (string) $templates[(string) $row['template_id']]['name'] : (string) $row['template_id'];
        foreach ($row['qsos'] as &$qso) {
            $tid = (string) ($qso['template_id'] ?? $row['template_id']);
            $qso['template_name'] = isset($templates[$tid]) ? (string) $templates[$tid]['name'] : $tid;
        }
        unset($qso);
        unset($row['qso_json'], $row['address_json'], $row['card_ids_json'], $row['print_job_ids_json'], $row['eyeball_json'], $row['postcard_json']);
        return $row;
    }
}
