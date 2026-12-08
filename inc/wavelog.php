<?php
declare(strict_types=1);

final class WavelogClient
{
    public string $source = 'wavelog';
    private string $api;
    private string $token;
    private int $timeout;
    private bool $verifyTls;

    public function __construct(string $baseUrl, string $token, int $timeout = 15, bool $verifyTls = true)
    {
        $base = rtrim($baseUrl, '/');
        $this->api = str_ends_with($base, '/api/v2')
            ? $base
            : (str_ends_with($base, '/index.php') ? $base . '/api/v2' : $base . '/index.php/api/v2');
        $this->token = $token;
        $this->timeout = max(3, $timeout);
        $this->verifyTls = $verifyTls;
    }

    private function request(string $method, string $path, array $query = [], ?array $body = null): mixed
    {
        $url = $this->api . '/' . ltrim($path, '/');
        if ($query) {
            $url .= '?' . http_build_query($query);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new WavelogException('无法初始化 HTTP 客户端', code: 'connection_error');
        }
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Accept: application/json',
            'User-Agent: qsl-desk/0.1 (Wavelog API v2)',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => min(8, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => $this->verifyTls,
            CURLOPT_SSL_VERIFYHOST => $this->verifyTls ? 2 : 0,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($raw === false || $errno !== 0) {
            throw new WavelogException(
                $errno === CURLE_OPERATION_TIMEDOUT
                    ? "Wavelog 请求超时（{$this->timeout}s）"
                    : "无法连接 Wavelog：{$error}",
                code: $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'connection_error'
            );
        }
        if ($status === 204) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if ($status >= 400) {
            $err = is_array($decoded) ? ($decoded['error'] ?? []) : [];
            throw new WavelogException(
                (string) ($err['message'] ?? "Wavelog 返回 HTTP {$status}"),
                $status,
                (string) ($err['code'] ?? 'http_error'),
                is_array($err['details'] ?? null) ? $err['details'] : []
            );
        }
        if (!is_array($decoded)) {
            throw new WavelogException('Wavelog 返回了非 JSON 响应', $status, 'invalid_response');
        }
        return $decoded;
    }

    public function ping(): array
    {
        $status = $this->request('GET', 'status');
        $who = $this->request('GET', 'token');
        return [
            'connected' => true,
            'source' => 'wavelog',
            'api' => (string) (($status['data']['name'] ?? 'Wavelog API')),
            'token' => $who['data'] ?? [],
        ];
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
        $params = ['page' => max(1, $page), 'per_page' => max(1, min($perPage, 5000))];
        if ($callsign !== '') {
            $params['callsign'] = strtoupper($callsign);
        }
        if ($band !== '') {
            $params['band'] = $band;
        }
        if ($mode !== '') {
            $params['mode'] = $mode;
        }
        if ($since !== '') {
            $params['qso_since'] = $since;
        }
        if ($until !== '') {
            $params['qso_until'] = $until;
        }
        if ($limit !== null && $limit > 0) {
            $params = ['limit' => min($limit, 5000)];
            if ($callsign !== '') {
                $params['callsign'] = strtoupper($callsign);
            }
            if ($band !== '') {
                $params['band'] = $band;
            }
            if ($mode !== '') {
                $params['mode'] = $mode;
            }
        }
        $body = $this->request('GET', 'qso', $params);
        $rows = is_array($body['data'] ?? null) ? $body['data'] : [];
        return [
            'data' => array_map([self::class, 'normalizeQso'], $rows),
            'meta' => is_array($body['meta'] ?? null) ? $body['meta'] : [],
            'source' => $this->source,
        ];
    }

    /**
     * Resolve the DXCC country/state for a callsign via API v2 Lookup.
     * Requires the token scope lookup:read; QSO objects themselves are slim
     * and normally do not include country/state.
     */
    public function lookupCallsign(string $callsign, string $date = ''): array
    {
        $query = ['callsign' => strtoupper(trim($callsign)), 'detail' => 'basic'];
        if ($date !== '' && valid_date($date)) {
            $query['date'] = $date;
        }
        $body = $this->request('GET', 'lookup', $query);
        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    public function listStations(): array
    {
        $body = $this->request('GET', 'station');
        $rows = is_array($body['data'] ?? null) ? $body['data'] : [];
        return array_values(array_filter($rows, 'is_array'));
    }

    public function getStation(string|int $id): array
    {
        $body = $this->request('GET', 'station/' . rawurlencode((string) $id));
        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    public function getQso(string|int $id): array
    {
        $body = $this->request('GET', 'qso/' . rawurlencode((string) $id));
        return self::normalizeQso(is_array($body['data'] ?? null) ? $body['data'] : []);
    }

    public function patchQso(string|int $id, array $fields): array
    {
        $body = $this->request('PATCH', 'qso/' . rawurlencode((string) $id), [], $fields);
        return self::normalizeQso(is_array($body['data'] ?? null) ? $body['data'] : []);
    }

    public function markQslSent(string|int $qsoId, string $sentOn, string $via): array
    {
        return $this->patchQso($qsoId, ['qsl_sent' => 'Y', 'qsl_sent_via' => $via, 'qslsdate' => $sentOn]);
    }

    public function markQslRcvd(string|int $qsoId, string $recvDate, string $via): array
    {
        return $this->patchQso($qsoId, ['qsl_rcvd' => 'Y', 'qsl_rcvd_via' => $via, 'qslrdate' => $recvDate]);
    }

    public static function normalizeQso(array $raw): array
    {
        $qsoDate = qso_date_only((string) ($raw['qso_date'] ?? ''));
        $timeOn = (string) ($raw['time_on'] ?? '');
        if ($timeOn === '' && str_contains((string) ($raw['qso_date'] ?? ''), ' ')) {
            $timeOn = substr(explode(' ', (string) $raw['qso_date'], 2)[1], 0, 8);
        }
        return [
            'id' => (string) ($raw['id'] ?? ''),
            'call' => strtoupper((string) ($raw['call'] ?? ($raw['callsign'] ?? ''))),
            'band' => (string) ($raw['band'] ?? ''),
            'mode' => (string) ($raw['mode'] ?? ''),
            'submode' => $raw['submode'] ?? null,
            'freq' => $raw['freq'] ?? null,
            'freq_rx' => $raw['freq_rx'] ?? null,
            'freq_tx' => $raw['freq_tx'] ?? null,
            'sat_name' => (string) ($raw['sat_name'] ?? $raw['satname'] ?? $raw['satellite'] ?? ''),
            'sat_mode' => (string) ($raw['sat_mode'] ?? $raw['satmode'] ?? ''),
            'uplink_freq' => $raw['uplink_freq'] ?? $raw['freq_tx'] ?? null,
            'downlink_freq' => $raw['downlink_freq'] ?? $raw['freq_rx'] ?? null,
            'prop_mode' => (string) ($raw['prop_mode'] ?? $raw['propmode'] ?? ''),
            'station_grid' => (string) ($raw['station_gridsquare'] ?? $raw['station_grid'] ?? $raw['my_gridsquare'] ?? ''),
            'my_gridsquare' => (string) ($raw['my_gridsquare'] ?? $raw['station_gridsquare'] ?? ''),
            'qso_date' => $qsoDate,
            'time_on' => $timeOn,
            'rst_sent' => (string) ($raw['rst_sent'] ?? ''),
            'rst_rcvd' => (string) ($raw['rst_rcvd'] ?? ''),
            'gridsquare' => (string) ($raw['gridsquare'] ?? ''),
            'name' => (string) ($raw['name'] ?? ''),
            'qth' => (string) ($raw['qth'] ?? ''),
            'state' => (string) ($raw['state'] ?? $raw['us_state'] ?? ''),
            'country' => (string) ($raw['country'] ?? ''),
            'dxcc' => $raw['dxcc'] ?? $raw['dxcc_id'] ?? $raw['dxccid'] ?? '',
            'dxcc_name' => (string) ($raw['dxcc_name'] ?? $raw['dxccname'] ?? ''),
            'qsl_sent' => (string) ($raw['qsl_sent'] ?? ''),
            'qsl_sent_via' => (string) ($raw['qsl_sent_via'] ?? ''),
            'qslsdate' => (string) ($raw['qslsdate'] ?? ''),
            'qsl_rcvd' => (string) ($raw['qsl_rcvd'] ?? ''),
            'qsl_rcvd_via' => (string) ($raw['qsl_rcvd_via'] ?? ''),
            'qslrdate' => (string) ($raw['qslrdate'] ?? ''),
            'qsl_via' => (string) ($raw['qsl_via'] ?? ''),
            'station_id' => $raw['station_id'] ?? null,
            'raw' => $raw,
        ];
    }
}
