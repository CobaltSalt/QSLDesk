<?php
declare(strict_types=1);

/** Public self-service QSL request handling. No authenticated session required. */
final class PublicRequestService
{
    public const DEFAULT_EYEBALL_NOTICE = 'EyeBall 卡仅受理已线下会面并完成 EyeBall QSO 的补充申请。未实际会面或无法核对呼号的申请，将不予通过。';
    private PDO $pdo;
    private array $config;

    public function __construct(PDO $pdo, array $config)
    {
        $this->pdo = $pdo;
        $this->config = $config;
    }

    public function owner(string $callsign): ?array
    {
        $call = norm_callsign($callsign);
        if ($call === '' || !valid_callsign($call)) {
            return null;
        }
        $row = Db::one(
            $this->pdo,
            "SELECT id, callsign, name, station_callsign, station_name, wavelog_url, wavelog_token, role, group_id, public_qsl_enabled, public_eyeball_enabled, public_faces_json, public_qsl_notice, public_eyeball_notice, public_postcard_enabled, public_postcard_notice
             FROM app_user WHERE UPPER(callsign) = ? AND role IN ('admin', 'operator') LIMIT 1",
            [$call]
        );
        if (!$row) {
            return null;
        }
        if (trim((string) $row['station_callsign']) === '') {
            $row['station_callsign'] = (string) $row['callsign'];
        }
        return $row;
    }

    public function notice(array $owner, string $kind): string
    {
        $value = trim((string) ($kind === 'eyeball' ? ($owner['public_eyeball_notice'] ?? '') : ($kind === 'postcard' ? ($owner['public_postcard_notice'] ?? '') : ($owner['public_qsl_notice'] ?? ''))));
        if ($value === '' && $kind === 'eyeball') {
            return self::DEFAULT_EYEBALL_NOTICE;
        }
        return $value;
    }

    public function enabled(array $owner, string $kind): bool
    {
        $key = $kind === 'eyeball' ? 'public_eyeball_enabled' : ($kind === 'postcard' ? 'public_postcard_enabled' : 'public_qsl_enabled');
        return (int) ($owner[$key] ?? 0) === 1;
    }

    /** @return array<int,array<string,mixed>> */
    public function facesForKind(array $owner, string $kind): array
    {
        $faces = $this->ensureFaces($owner);
        $qsl = QslCard::templates($this->pdo, (int) $owner['id']);
        $eb = QslCard::ebTemplates($this->pdo, (int) $owner['id']);
        $out = [];
        foreach ($faces as $face) {
            if (!is_array($face) || (string) ($face['kind'] ?? '') !== $kind) {
                continue;
            }
            $tid = (string) ($face['template_id'] ?? '');
            $template = $kind === 'eyeball' ? ($eb[$tid] ?? null) : ($qsl[$tid] ?? null);
            if (!$template) {
                continue;
            }
            $summary = $kind === 'eyeball' ? QslCard::ebTemplateSummary($template) : QslCard::templateSummary($template);
            if (empty($summary['configured'])) {
                continue;
            }
            $out[] = [
                'id' => (string) ($face['id'] ?? ''),
                'name' => (string) ($face['name'] ?? $summary['name']),
                'template_id' => $tid,
                'width_mm' => (float) ($summary['width_mm'] ?? 0),
                'height_mm' => (float) ($summary['height_mm'] ?? 0),
                'image' => (string) ($face['image'] ?? ''),
                'back_image' => (string) ($face['back_image'] ?? ''),
                'back_image_url' => (string) ($face['back_image'] ?? '') !== '' ? 'request_image.php?u=' . rawurlencode((string) $owner['callsign']) . '&face=' . rawurlencode((string) ($face['id'] ?? '')) . '&side=back&w=700' : '',
                'satellite_only' => !empty($face['satellite_only']),
                'orientation' => $this->postcardOrientation($face),
                'stock' => max(0, (int) ($face['stock'] ?? 5)),
                'image_url' => (string) ($face['image'] ?? '') !== '' ? 'request_image.php?u=' . rawurlencode((string) $owner['callsign']) . '&face=' . rawurlencode((string) ($face['id'] ?? '')) . '&w=700' : '',
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function facesForSettings(array $owner): array
    {
        $faces = $this->ensureFaces($owner);
        $qsl = QslCard::templates($this->pdo, (int) $owner['id']);
        $eb = QslCard::ebTemplates($this->pdo, (int) $owner['id']);
        foreach ($faces as &$face) {
            $tid = (string) ($face['template_id'] ?? '');
            $kind = (string) ($face['kind'] ?? 'qsl');
            $template = $kind === 'eyeball' ? ($eb[$tid] ?? null) : ($qsl[$tid] ?? null);
            $face['template_name'] = $template ? (string) ($template['name'] ?? $tid) : $tid;
            $face['missing'] = !$template;
            $face['image'] = (string) ($face['image'] ?? '');
            $face['satellite_only'] = !empty($face['satellite_only']);
            $face['stock'] = max(0, (int) ($face['stock'] ?? 5));
            $face['low_stock'] = max(0, (int) ($face['low_stock'] ?? 2));
            $face['orientation'] = $this->postcardOrientation($face);
            $face['back_image'] = (string) ($face['back_image'] ?? '');
            $face['image_url'] = $face['image'] !== '' ? 'qsl_image.php?file=' . rawurlencode($face['image']) : '';
            $face['back_image_url'] = $face['back_image'] !== '' ? 'qsl_image.php?file=' . rawurlencode($face['back_image']) : '';
        }
        unset($face);
        return $faces;
    }

    public function saveFaces(array $owner, array $faces): array
    {
        $qsl = QslCard::templates($this->pdo, (int) $owner['id']);
        $eb = QslCard::ebTemplates($this->pdo, (int) $owner['id']);
        $out = [];
        foreach ($faces as $face) {
            if (!is_array($face)) {
                continue;
            }
            $kind = (string) ($face['kind'] ?? 'qsl');
            if (!in_array($kind, ['qsl', 'eyeball', 'postcard'], true)) {
                $kind = 'qsl';
            }
            $tid = trim((string) ($face['template_id'] ?? ''));
            $templates = $kind === 'eyeball' ? $eb : $qsl;
            if (!isset($templates[$tid])) {
                continue;
            }
            $name = mb_substr(trim((string) ($face['name'] ?? '')), 0, 80);
            if ($name === '') {
                $name = (string) ($templates[$tid]['name'] ?? $tid);
            }
            $image = basename(trim((string) ($face['image'] ?? '')));
            if ($image !== '' && (!preg_match('/^qsl_[A-Za-z0-9]+\.(jpg|png|webp)$/', $image) || !is_file(dirname(__DIR__) . '/data/qsl/' . $image))) {
                $image = '';
            }
            $backImage = basename(trim((string) ($face['back_image'] ?? '')));
            if ($backImage !== '' && (!preg_match('/^qsl_[A-Za-z0-9]+\.(jpg|png|webp)$/', $backImage) || !is_file(dirname(__DIR__) . '/data/qsl/' . $backImage))) {
                $backImage = '';
            }
            $faceId = trim((string) ($face['id'] ?? ''));
            if ($faceId === '') {
                $faceId = 'pf_' . bin2hex(random_bytes(4));
            }
            $out[] = ['id' => $faceId, 'kind' => $kind, 'name' => $name, 'template_id' => $tid, 'image' => $image, 'satellite_only' => !empty($face['satellite_only']), 'orientation' => $kind === 'postcard' ? ((in_array((string) ($face['orientation'] ?? ''), ['landscape', 'portrait'], true)) ? (string) $face['orientation'] : $this->postcardOrientation(['kind' => $kind, 'image' => $image])) : 'landscape', 'back_image' => $kind === 'postcard' ? $backImage : '', 'stock' => max(0, min(99999, (int) ($face['stock'] ?? 5))), 'low_stock' => max(0, min(9999, (int) ($face['low_stock'] ?? 2))) ];
        }
        $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->pdo->prepare('UPDATE app_user SET public_faces_json = ?, updated_at = ? WHERE id = ?')
            ->execute([$json, now_utc(), (int) $owner['id']]);
        $owner['public_faces_json'] = $json;
        return $this->facesForSettings($owner);
    }

    /** @return array<int,array<string,mixed>> */
    private function postcardOrientation(array $face): string
    {
        if ((string) ($face['kind'] ?? 'qsl') !== 'postcard') {
            return 'landscape';
        }
        $explicit = (string) ($face['orientation'] ?? '');
        if (in_array($explicit, ['landscape', 'portrait'], true)) {
            return $explicit;
        }
        $image = basename((string) ($face['image'] ?? ''));
        if ($image === '' || !preg_match('/^qsl_[A-Za-z0-9]+\.(jpg|png|webp)$/', $image)) {
            return (string) ($face['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
        }
        $size = @getimagesize(dirname(__DIR__) . '/data/qsl/' . $image);
        return is_array($size) && (int) $size[1] > (int) $size[0] ? 'portrait' : 'landscape';
    }

    private function ensureFaces(array $owner): array
    {
        $raw = trim((string) ($owner['public_faces_json'] ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return [];
            }
            $changed = false;
            foreach ($decoded as &$face) {
                if (!is_array($face)) {
                    continue;
                }
                if (trim((string) ($face['id'] ?? '')) === '') {
                    $face['id'] = 'pf_' . bin2hex(random_bytes(4));
                    $changed = true;
                }
                if ((int) ($face['stock'] ?? 5) === 999) {
                    $face['stock'] = 5;
                    $changed = true;
                }
                if ((string) ($face['kind'] ?? 'qsl') === 'postcard') {
                    $orientation = $this->postcardOrientation($face);
                    if ((string) ($face['orientation'] ?? '') !== $orientation) {
                        $face['orientation'] = $orientation;
                        $changed = true;
                    }
                }
            }
            unset($face);
            if ($changed) {
                $this->pdo->prepare('UPDATE app_user SET public_faces_json = ?, updated_at = ? WHERE id = ?')
                    ->execute([json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_utc(), (int) $owner['id']]);
            }
            return $decoded;
        }
        $faces = [];
        foreach (QslCard::templates($this->pdo, (int) $owner['id']) as $id => $template) {
            $summary = QslCard::templateSummary($template);
            if (empty($summary['configured'])) {
                continue;
            }
            $faces[] = ['id' => 'pf_' . bin2hex(random_bytes(4)), 'kind' => 'qsl', 'name' => (string) ($summary['name'] ?? $id), 'template_id' => (string) $id, 'image' => '', 'satellite_only' => false, 'stock' => 5, 'low_stock' => 2, 'orientation' => 'landscape'];
        }
        foreach (QslCard::ebTemplates($this->pdo, (int) $owner['id']) as $id => $template) {
            $summary = QslCard::ebTemplateSummary($template);
            if (empty($summary['configured'])) {
                continue;
            }
            $faces[] = ['id' => 'pf_' . bin2hex(random_bytes(4)), 'kind' => 'eyeball', 'name' => (string) ($summary['name'] ?? $id), 'template_id' => (string) $id, 'image' => '', 'satellite_only' => false, 'stock' => 5, 'low_stock' => 2, 'orientation' => 'landscape'];
        }
        $this->pdo->prepare('UPDATE app_user SET public_faces_json = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode($faces, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_utc(), (int) $owner['id']]);
        return $faces;
    }

    private function wavelogFor(array $owner): WavelogClient|DemoWavelog
    {
        $url = (string) ($owner['wavelog_url'] ?? '');
        $token = (string) ($owner['wavelog_token'] ?? '');
        $groupId = (int) ($owner['group_id'] ?? 0);
        if ($groupId > 0) {
            $group = Db::one($this->pdo, 'SELECT wavelog_url, wavelog_token FROM permission_group WHERE id = ?', [$groupId]);
            if ($group && trim((string) ($group['wavelog_url'] ?? '')) !== '' && trim((string) ($group['wavelog_token'] ?? '')) !== '') {
                $url = (string) $group['wavelog_url'];
                $token = (string) $group['wavelog_token'];
            }
        }
        return make_wavelog([
            'wavelog_url' => $url,
            'wavelog_token' => $token,
            'wavelog_timeout' => (int) ($this->config['wavelog_timeout'] ?? 15),
            'wavelog_verify_tls' => (bool) ($this->config['wavelog_verify_tls'] ?? true),
            'demo' => !empty($this->config['demo']),
        ]);
    }

    /** @return array{qsos:array<int,array<string,mixed>>,templates:array<int,array<string,mixed>>} */
    public function lookup(array $owner, string $callsign): array
    {
        if (!$this->enabled($owner, 'qsl')) {
            throw new ApiException(403, 'public_closed', '这个账号暂未开放 QSL 自助申请');
        }
        $available = $this->availableFull($owner, $callsign);
        return [
            'qsos' => array_map([$this, 'publicQso'], $available),
            'total' => count($available),
            'existing' => $this->existingForCallsign((int) $owner["id"], $callsign),
            'faces' => $this->facesForKind($owner, 'qsl'),
        ];
    }

    private function qsoCacheFile(array $owner, string $callsign): string
    {
        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'qsl_qso_' . sha1((string) $owner['id'] . '|' . $callsign) . '.json';
    }

    /** @return array<int,array<string,mixed>> */
    private function availableFull(array $owner, string $callsign): array
    {
        $call = norm_callsign($callsign);
        if ($call === '' || !valid_callsign($call)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $cacheFile = $this->qsoCacheFile($owner, $call);
        $items = null;
        if (is_file($cacheFile) && filemtime($cacheFile) >= time() - 30) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                $items = $cached;
            }
        }
        if (!is_array($items)) {
            $wavelog = $this->wavelogFor($owner);
            $result = $wavelog->listQsos($call, '', '', '', '', 1, 500);
            $items = [];
            foreach (($result['data'] ?? []) as $qso) {
            if (!is_array($qso) || strtoupper((string) ($qso['call'] ?? '')) !== $call) {
                continue;
            }
                $items[] = [
                    'id' => (string) ($qso['id'] ?? ''),
                    'call' => $call,
                    'band' => (string) ($qso['band'] ?? ''),
                    'mode' => (string) ($qso['mode'] ?? ''),
                    'qso_date' => (string) ($qso['qso_date'] ?? ''),
                    'sat_name' => (string) ($qso['sat_name'] ?? ''),
                    'raw' => is_array($qso['raw'] ?? null) ? $qso['raw'] : $qso,
                ];
            }
            @file_put_contents($cacheFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            @chmod($cacheFile, 0600);
        }
        $blocked = $this->blockedRefs((int) $owner['id'], $call);
        $available = [];
        foreach ($items as $item) {
            if ($item['id'] !== '' && !isset($blocked[$item['id']])) {
                $available[$item['id']] = $item;
            }
        }
        uasort($available, static fn (array $a, array $b): int => strcmp((string) $b['qso_date'], (string) $a['qso_date']));
        return array_slice(array_values($available), 0, 100);
    }

    /** @return array<int,array<string,mixed>> */
    public function templates(int $ownerId, string $ownerCallsign = ''): array
    {
        $out = [];
        foreach (QslCard::templates($this->pdo, $ownerId) as $id => $template) {
            $summary = QslCard::templateSummary($template);
            if (empty($summary['configured'])) {
                continue;
            }
            $out[] = [
                'id' => (string) $id,
                'name' => (string) ($summary['name'] ?? $id),
                'width_mm' => (float) ($summary['width_mm'] ?? 0),
                'height_mm' => (float) ($summary['height_mm'] ?? 0),
                'image_url' => 'request_image.php?u=' . rawurlencode($ownerCallsign) . '&id=' . rawurlencode((string) $id),
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function ebTemplates(int $ownerId, string $ownerCallsign = ''): array
    {
        $out = [];
        foreach (QslCard::ebTemplates($this->pdo, $ownerId) as $id => $template) {
            $summary = QslCard::ebTemplateSummary($template);
            if (empty($summary['configured'])) {
                continue;
            }
            $out[] = [
                'id' => (string) $id,
                'name' => (string) ($summary['name'] ?? $id),
                'width_mm' => (float) ($summary['width_mm'] ?? 0),
                'height_mm' => (float) ($summary['height_mm'] ?? 0),
                'image_url' => 'request_image.php?u=' . rawurlencode($ownerCallsign) . '&kind=eb&id=' . rawurlencode((string) $id),
            ];
        }
        return $out;
    }

    private function validateEmail(array $data): void
    {
        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(400, 'validation_error', '邮箱格式不正确');
        }
    }

    private function cleanData(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->cleanData($value);
            } elseif (is_string($value)) {
                $data[$key] = clean_text($value, 5000);
            }
        }
        return $data;
    }

    private function assertSubmissionRate(string $sourceIp): void
    {
        if ($sourceIp === '') {
            return;
        }
        $count = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM qsl_request WHERE source_ip = ? AND created_at >= ?', [$sourceIp, gmdate('Y-m-d\TH:i:s\Z', time() - 3600)]);
        if ($count >= 10) {
            throw new ApiException(429, 'rate_limited', '提交过于频繁，请稍后再试');
        }
    }

    public function submitPostcard(array $owner, array $data, string $sourceIp): array
    {
        $data = $this->cleanData($data);
        $this->validateEmail($data);
        if (!$this->enabled($owner, 'postcard')) {
            throw new ApiException(403, 'public_closed', '这个账号暂未开放明信片自助申请');
        }
        $this->assertSubmissionRate($sourceIp);
        $applicant = trim((string) ($data['applicant'] ?? ($data['callsign'] ?? '')));
        if ($applicant === '') {
            throw new ApiException(400, 'validation_error', '请填写申请人称呼、呼号或 ID');
        }
        $applicant = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $applicant) ?? '';
        $applicant = trim(preg_replace('/\s+/u', ' ', $applicant) ?? '');
        $call = mb_substr($applicant, 0, 64);
        $faces = $this->facesForKind($owner, 'postcard');
        $faceById = [];
        foreach ($faces as $face) {
            $faceById[(string) $face['id']] = $face;
        }
        $faceId = trim((string) ($data['face_id'] ?? ''));
        if ($faceId === '' && $faces) {
            $faceId = (string) $faces[0]['id'];
        }
        if ($faceId === '' || !isset($faceById[$faceId])) {
            throw new ApiException(400, 'validation_error', '请选择有效的明信片卡面');
        }
        if ((int) ($faceById[$faceId]['stock'] ?? 0) <= 0) {
            throw new ApiException(409, 'out_of_stock', '该卡面库存不足');
        }
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 100);
        $addr1 = mb_substr(trim((string) ($data['addr1'] ?? '')), 0, 200);
        $country = mb_substr(trim((string) ($data['country'] ?? '')), 0, 100);
        if ($addr1 === '' && $country === '') {
            throw new ApiException(400, 'validation_error', '请至少填写地址行 1 或国家');
        }
        $message = mb_substr(trim((string) ($data['message'] ?? '')), 0, 300);
        if ($message === '') {
            throw new ApiException(400, 'validation_error', '请填写明信片留言');
        }
        $address = [
            'callsign' => $call, 'name' => $name, 'addr1' => $addr1,
            'addr2' => mb_substr(trim((string) ($data['addr2'] ?? '')), 0, 200),
            'addr3' => mb_substr(trim((string) ($data['addr3'] ?? '')), 0, 200),
            'addr4' => mb_substr(trim((string) ($data['addr4'] ?? '')), 0, 200),
            'country' => $country,
            'postcode' => mb_substr(trim((string) ($data['postcode'] ?? '')), 0, 40),
            'email' => mb_substr(trim((string) ($data['email'] ?? '')), 0, 200),
            'source' => 'manual', 'verified' => false,
        ];
        $face = $faceById[$faceId];
        $postcard = ['face_id' => $faceId, 'message' => $message, 'template_id' => (string) $face['template_id'], 'applicant' => $call, 'face_image' => (string) ($face['image'] ?? ''), 'back_image' => (string) ($face['back_image'] ?? ''), 'orientation' => (string) ($face['orientation'] ?? 'landscape')];
        $token = bin2hex(random_bytes(16));
        $now = now_utc();
        $this->pdo->prepare(
            'INSERT INTO qsl_request (owner_user_id, token, callsign, kind, address_json, qso_json, template_id, eyeball_json, postcard_json, status, note, card_ids_json, print_job_ids_json, source_ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $owner['id'], $token, $call, 'postcard',
            json_encode($address, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '[]',
            $postcard['template_id'], '{}', json_encode($postcard, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'pending', mb_substr(trim((string) ($data['note'] ?? '')), 0, 1000), '[]', '[]', $sourceIp, $now,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        Db::addEvent($this->pdo, 'qsl_request.submit', '收到 ' . $call . ' 的明信片自助申请', 'qsl_request', $id, ['owner_user_id' => (int) $owner['id'], 'kind' => 'postcard']);
        Mailer::requestSubmitted($this->pdo, $this->config, $owner, $id, $call, 'postcard', $address, 1);
        return ['id' => $id, 'token' => $token, 'status' => 'pending'];
    }

    public function submitEyeball(array $owner, array $data, string $sourceIp): array
    {
        $data = $this->cleanData($data);
        $this->validateEmail($data);
        if (!$this->enabled($owner, 'eyeball')) {
            throw new ApiException(403, 'public_closed', '这个账号暂未开放 EyeBall 自助申请');
        }
        $this->assertSubmissionRate($sourceIp);
        $call = norm_callsign((string) ($data['callsign'] ?? ''));
        if ($call === '' || !valid_callsign($call)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $location = mb_substr(trim((string) ($data['location'] ?? '')), 0, 100);
        if ($location === '') {
            throw new ApiException(400, 'validation_error', '请填写见面地点');
        }
        $date = trim((string) ($data['qso_date'] ?? ''));
        $date = $date !== '' && valid_date($date) ? $date : today();
        $time = trim((string) ($data['time_on'] ?? ''));
        $time = preg_match('/^\d{1,2}:\d{2}$/', $time) ? $time : gmdate('H:i');
        $faces = $this->facesForKind($owner, 'eyeball');
        $faceById = [];
        $faceByTemplate = [];
        foreach ($faces as $face) {
            $faceById[(string) $face['id']] = $face;
            $faceByTemplate[(string) $face['template_id']] = $face;
        }
        $faceId = trim((string) ($data['face_id'] ?? ''));
        if ($faceId === '' && isset($faceByTemplate[(string) ($data['template_id'] ?? '')])) {
            $faceId = (string) $faceByTemplate[(string) $data['template_id']]['id'];
        }
        if ($faceId === '' && $faces) {
            $faceId = (string) $faces[0]['id'];
        }
        if ($faceId === '' || !isset($faceById[$faceId])) {
            throw new ApiException(400, 'validation_error', '请选择有效的 EyeBall 卡面');
        }
        $templateId = (string) $faceById[$faceId]['template_id'];
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 100);
        $addr1 = mb_substr(trim((string) ($data['addr1'] ?? '')), 0, 200);
        $country = mb_substr(trim((string) ($data['country'] ?? '')), 0, 100);
        if ($addr1 === '' && $country === '') {
            throw new ApiException(400, 'validation_error', '请至少填写地址行 1 或国家');
        }
        $address = [
            'callsign' => $call, 'name' => $name, 'addr1' => $addr1,
            'addr2' => mb_substr(trim((string) ($data['addr2'] ?? '')), 0, 200),
            'addr3' => mb_substr(trim((string) ($data['addr3'] ?? '')), 0, 200),
            'addr4' => mb_substr(trim((string) ($data['addr4'] ?? '')), 0, 200),
            'country' => $country,
            'postcode' => mb_substr(trim((string) ($data['postcode'] ?? '')), 0, 40),
            'phone' => mb_substr(trim((string) ($data['phone'] ?? '')), 0, 40),
            'email' => mb_substr(trim((string) ($data['email'] ?? '')), 0, 200),
            'notes' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 500),
            'source' => 'manual', 'verified' => false,
        ];
        if ((int) ($faceById[$faceId]['stock'] ?? 0) <= 0) {
            throw new ApiException(409, 'out_of_stock', '该卡面库存不足：' . $faceById[$faceId]['name']);
        }
        $eyeball = ['callsign' => $call, 'location' => $location, 'qso_date' => $date, 'time_on' => $time, 'notes' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 500), 'face_id' => $faceId];
        $token = bin2hex(random_bytes(16));
        $now = now_utc();
        $this->pdo->prepare(
            'INSERT INTO qsl_request (owner_user_id, token, callsign, kind, address_json, qso_json, template_id, eyeball_json, status, note, card_ids_json, print_job_ids_json, source_ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $owner['id'], $token, $call, 'eyeball',
            json_encode($address, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '[]',
            $templateId, json_encode($eyeball, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'pending', mb_substr(trim((string) ($data['note'] ?? '')), 0, 1000), '[]', '[]', $sourceIp, $now,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        Db::addEvent($this->pdo, 'qsl_request.submit', '收到 ' . $call . ' 的 EyeBall 自助申请', 'qsl_request', $id, ['owner_user_id' => (int) $owner['id'], 'kind' => 'eyeball']);
        Mailer::requestSubmitted($this->pdo, $this->config, $owner, $id, $call, 'eyeball', $address, 1);
        return ['id' => $id, 'token' => $token, 'status' => 'pending'];
    }

    public function submit(array $owner, string $callsign, array $data, string $sourceIp): array
    {
        $data = $this->cleanData($data);
        $this->validateEmail($data);
        if (!$this->enabled($owner, 'qsl')) {
            throw new ApiException(403, 'public_closed', '这个账号暂未开放 QSL 自助申请');
        }
        $call = norm_callsign($callsign);
        if ($call === '' || !valid_callsign($call)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $this->assertSubmissionRate($sourceIp);
        $ids = is_array($data['qso_ids'] ?? null) ? array_values(array_unique(array_filter(array_map('strval', $data['qso_ids'])))) : [];
        if (!$ids || count($ids) > 20) {
            throw new ApiException(400, 'validation_error', '请选择 1 到 20 个 QSO');
        }
        $available = [];
        foreach ($this->availableFull($owner, $call) as $qso) {
            $available[(string) $qso['id']] = $qso;
        }
        $faces = $this->facesForKind($owner, 'qsl');
        $faceById = [];
        $faceByTemplate = [];
        foreach ($faces as $face) {
            $faceById[(string) $face['id']] = $face;
            $faceByTemplate[(string) $face['template_id']] = $face;
        }
        $fallbackFace = trim((string) ($data['face_id'] ?? ''));
        $legacyTemplate = trim((string) ($data['template_id'] ?? ''));
        if ($fallbackFace === '' && $legacyTemplate !== '' && isset($faceByTemplate[$legacyTemplate])) {
            $fallbackFace = (string) $faceByTemplate[$legacyTemplate]['id'];
        }
        if ($fallbackFace === '' && $faces) {
            $fallbackFace = (string) $faces[0]['id'];
        }
        $byQso = [];
        foreach (is_array($data['selections'] ?? null) ? $data['selections'] : [] as $selection) {
            if (!is_array($selection)) {
                continue;
            }
            $qsoId = (string) ($selection['qso_id'] ?? '');
            $chosen = trim((string) ($selection['face_id'] ?? ''));
            if ($chosen === '' && isset($selection['template_id'])) {
                $chosen = (string) ($faceByTemplate[(string) $selection['template_id']]['id'] ?? '');
            }
            if ($qsoId !== '' && $chosen !== '') {
                $byQso[$qsoId] = $chosen;
            }
        }
        $selected = [];
        $firstTemplate = '';
        foreach ($ids as $id) {
            if (!isset($available[$id])) {
                throw new ApiException(409, 'qso_unavailable', 'QSO 已不可申请：' . $id);
            }
            $chosenFace = $byQso[$id] ?? $fallbackFace;
            if ($chosenFace === '' || !isset($faceById[$chosenFace])) {
                throw new ApiException(400, 'validation_error', '请为每张 QSO 选择有效的卡面');
            }
            if (!empty($faceById[$chosenFace]['satellite_only']) && trim((string) ($available[$id]['sat_name'] ?? '')) === '') {
                throw new ApiException(400, 'face_condition', '该卡面仅适用于卫星 QSO：' . $available[$id]['id']);
            }
            if ((int) ($faceById[$chosenFace]['stock'] ?? 0) <= 0) {
                throw new ApiException(409, 'out_of_stock', '该卡面库存不足：' . $faceById[$chosenFace]['name']);
            }
            $qso = $available[$id];
            $qso['template_id'] = (string) $faceById[$chosenFace]['template_id'];
            $qso['face_id'] = $chosenFace;
            $selected[$id] = $qso;
            if ($firstTemplate === '') {
                $firstTemplate = (string) $qso['template_id'];
            }
        }
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 100);
        $addr1 = mb_substr(trim((string) ($data['addr1'] ?? '')), 0, 200);
        $country = mb_substr(trim((string) ($data['country'] ?? '')), 0, 100);
        if ($addr1 === '' && $country === '') {
            throw new ApiException(400, 'validation_error', '请至少填写地址行 1 或国家');
        }
        $address = [
            'callsign' => $call,
            'name' => $name,
            'addr1' => $addr1,
            'addr2' => mb_substr(trim((string) ($data['addr2'] ?? '')), 0, 200),
            'addr3' => mb_substr(trim((string) ($data['addr3'] ?? '')), 0, 200),
            'addr4' => mb_substr(trim((string) ($data['addr4'] ?? '')), 0, 200),
            'country' => $country,
            'postcode' => mb_substr(trim((string) ($data['postcode'] ?? '')), 0, 40),
            'phone' => mb_substr(trim((string) ($data['phone'] ?? '')), 0, 40),
            'email' => mb_substr(trim((string) ($data['email'] ?? '')), 0, 200),
            'notes' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 500),
            'source' => 'manual',
            'verified' => false,
        ];
        $token = bin2hex(random_bytes(16));
        $now = now_utc();
        $this->pdo->prepare(
            'INSERT INTO qsl_request (owner_user_id, token, callsign, kind, address_json, qso_json, template_id, eyeball_json, status, note, card_ids_json, print_job_ids_json, source_ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $owner['id'], $token, $call, 'qsl',
            json_encode($address, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode(array_values($selected), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $firstTemplate, '{}', 'pending', mb_substr(trim((string) ($data['note'] ?? '')), 0, 1000), '[]', '[]', $sourceIp, $now,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        Db::addEvent($this->pdo, 'qsl_request.submit', '收到 ' . $call . ' 的自助 QSL 申请', 'qsl_request', $id, [
            'owner_user_id' => (int) $owner['id'],
            'qso_ids' => array_keys($selected),
        ]);
        Mailer::requestSubmitted($this->pdo, $this->config, $owner, $id, $call, 'qsl', $address, count($selected));
        return ['id' => $id, 'token' => $token, 'status' => 'pending'];
    }

    public function statusSearch(int $ownerId, string $contact, int $requestId = 0): array
    {
        $contact = trim($contact);
        if ($contact === '') {
            return [];
        }
        if ($requestId > 0) {
            $rows = Db::all($this->pdo, 'SELECT id, kind, status, callsign, address_json, admin_note, postcard_json, created_at, reviewed_at FROM qsl_request WHERE id = ? AND owner_user_id = ? LIMIT 1', [$requestId, $ownerId]);
        } else {
            $rows = Db::all($this->pdo, 'SELECT id, kind, status, callsign, address_json, admin_note, postcard_json, created_at, reviewed_at FROM qsl_request WHERE owner_user_id = ? ORDER BY id DESC LIMIT 100', [$ownerId]);
        }
        $out = [];
        foreach ($rows as $row) {
            $address = json_decode((string) ($row['address_json'] ?? '{}'), true);
            $email = is_array($address) ? (string) ($address['email'] ?? '') : '';
            if (strcasecmp($contact, (string) $row['callsign']) !== 0 && ($email === '' || strcasecmp($contact, $email) !== 0)) {
                continue;
            }
            $pc = json_decode((string) ($row['postcard_json'] ?? '{}'), true);
            $out[] = [
                'id' => (int) $row['id'],
                'kind' => (string) $row['kind'],
                'status' => (string) $row['status'],
                'callsign' => (string) $row['callsign'],
                'message' => is_array($pc) ? (string) ($pc['message'] ?? '') : '',
                'reason' => (string) ($row['admin_note'] ?? ''),
                'created_at' => (string) $row['created_at'],
                'reviewed_at' => (string) ($row['reviewed_at'] ?? ''),
            ];
            if (count($out) >= 10) {
                break;
            }
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function existingForCallsign(int $ownerId, string $callsign): array
    {
        $rows = Db::all(
            $this->pdo,
            'SELECT id, kind, status, note, admin_note, created_at, reviewed_at, qso_json, eyeball_json, postcard_json FROM qsl_request WHERE owner_user_id = ? AND UPPER(callsign) = ? ORDER BY id DESC LIMIT 10',
            [$ownerId, norm_callsign($callsign)]
        );
        $out = [];
        foreach ($rows as $row) {
            $qsos = json_decode((string) ($row['qso_json'] ?? '[]'), true);
            $eb = json_decode((string) ($row['eyeball_json'] ?? '{}'), true);
            $pc = json_decode((string) ($row['postcard_json'] ?? '{}'), true);
            $out[] = [
                'id' => (int) $row['id'],
                'kind' => (string) ($row['kind'] ?? 'qsl'),
                'status' => (string) $row['status'],
                'note' => (string) ($row['note'] ?? ''),
                'reason' => (string) ($row['admin_note'] ?? ''),
                'created_at' => (string) $row['created_at'],
                'reviewed_at' => (string) ($row['reviewed_at'] ?? ''),
                'qso_count' => is_array($qsos) ? count($qsos) : 0,
                'location' => is_array($eb) ? (string) ($eb['location'] ?? '') : '',
                'message' => is_array($pc) ? (string) ($pc['message'] ?? '') : '',
            ];
        }
        return $out;
    }

    /** @return array<string,true> */
    private function blockedRefs(int $ownerId, string $callsign): array
    {
        $blocked = [];
        $cards = Db::all(
            $this->pdo,
            "SELECT qso_ref FROM card_out WHERE owner_user_id = ? AND status NOT IN ('returned', 'cancelled') AND UPPER(qso_call) = ?",
            [$ownerId, $callsign]
        );
        foreach ($cards as $row) {
            $blocked[(string) $row['qso_ref']] = true;
        }
        $requests = Db::all(
            $this->pdo,
            "SELECT qso_json FROM qsl_request WHERE owner_user_id = ? AND status IN ('pending', 'approved') AND UPPER(callsign) = ?",
            [$ownerId, $callsign]
        );
        foreach ($requests as $row) {
            $items = json_decode((string) $row['qso_json'], true);
            foreach (is_array($items) ? $items : [] as $item) {
                if (is_array($item) && isset($item['id'])) {
                    $blocked[(string) $item['id']] = true;
                }
            }
        }
        return $blocked;
    }

    private function publicQso(array $qso): array
    {
        return [
            'id' => (string) ($qso['id'] ?? ''),
            'band' => (string) ($qso['band'] ?? ''),
            'mode' => (string) ($qso['mode'] ?? ''),
            'qso_date' => (string) ($qso['qso_date'] ?? ''),
            'sat_name' => (string) ($qso['sat_name'] ?? ''),
        ];
    }
}
