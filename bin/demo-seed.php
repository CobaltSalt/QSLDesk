<?php
declare(strict_types=1);

/**
 * Create a read-only demo account and a small, clearly marked demo data set.
 *
 * Usage:
 *   php bin/demo-seed.php [--config /etc/qsl-manager/config.php] [--password Demo12345!]
 *
 * The demo data is stored in the same database as real data. It is prefixed
 * with DEMO-QSO / DEMO markers so it can be identified and removed manually.
 */

$configArg = '';
$password = 'Demo12345!';
foreach ($argv ?? [] as $i => $arg) {
    if ($arg === '--config' && isset($argv[$i + 1])) {
        $configArg = (string) $argv[$i + 1];
    }
    if ($arg === '--password' && isset($argv[$i + 1])) {
        $password = (string) $argv[$i + 1];
    }
}
if ($configArg !== '') {
    putenv('QSL_CONFIG=' . $configArg);
}
require dirname(__DIR__) . '/inc/bootstrap.php';

if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

$service = new QslService($pdo, $config);
$now = now_utc();
$demoCall = 'DEMO1';
$demoName = '演示账号';

$account = Db::one($pdo, 'SELECT id, callsign FROM app_user WHERE callsign = ?', [$demoCall]);
if (!$account) {
    $pdo->prepare(
        'INSERT INTO app_user (callsign, name, password_hash, is_admin, role, wavelog_url, wavelog_token, created_at, updated_at)
         VALUES (?, ?, ?, 0, ?, ?, ?, ?, ?)'
    )->execute([
        $demoCall,
        $demoName,
        password_hash($password, PASSWORD_DEFAULT),
        'operator',
        '',
        '',
        $now,
        $now,
    ]);
    $demoUserId = (int) $pdo->lastInsertId();
    Db::addEvent($pdo, 'demo.seed', '创建演示账户 ' . $demoCall, 'app_user', $demoUserId);
} else {
    $demoUserId = (int) $account['id'];
}
$_SESSION['qsl_user_id'] = $demoUserId;
$demoStation = Db::one($pdo, 'SELECT station_addr1 FROM app_user WHERE id = ?', [$demoUserId]);
if (!$demoStation || trim((string) ($demoStation['station_addr1'] ?? '')) === '') {
    Auth::setStation($pdo, $demoUserId, [
        'callsign' => $demoCall,
        'name' => $demoName,
        'addr1' => '河北省秦皇岛市海港区演示路 1 号',
        'addr2' => '',
        'addr3' => '',
        'addr4' => '066000',
        'country' => 'China',
        'postcode' => '066000',
    ]);
}

// Demo account gets private copies of the admin's templates so its EB cards
// continue to print after template ownership was introduced.
$templateMaps = ['qsl' => [], 'eb' => []];
foreach (['qsl' => 'qsl_templates', 'eb' => 'eb_templates'] as $kind => $setting) {
    $raw = Settings::get($pdo, $setting);
    $items = $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($items)) {
        $items = [];
    }
    $hasOwn = false;
    foreach ($items as $item) {
        if (is_array($item) && (int) ($item['owner_user_id'] ?? 0) === $demoUserId) {
            $hasOwn = true;
            break;
        }
    }
    if (!$hasOwn) {
        foreach ($items as $oldId => $item) {
            if (!is_array($item) || (int) ($item['owner_user_id'] ?? 0) === $demoUserId) {
                continue;
            }
            $newId = $kind . 'demo' . bin2hex(random_bytes(3));
            $item['id'] = $newId;
            $item['owner_user_id'] = $demoUserId;
            $items[$newId] = $item;
            $templateMaps[$kind][(string) $oldId] = $newId;
        }
        Settings::setMany($pdo, [$setting => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
}
if ($templateMaps['eb']) {
    foreach ($templateMaps['eb'] as $oldId => $newId) {
        $pdo->prepare('UPDATE eb_card SET template_id = ? WHERE owner_user_id = ? AND template_id = ?')
            ->execute([$newId, $demoUserId, $oldId]);
    }
}

$existingCards = (int) Db::scalar($pdo, "SELECT COUNT(*) FROM card_out WHERE qso_ref LIKE 'DEMO-QSO-%'");
$created = ['addresses' => 0, 'cards' => 0, 'incoming' => 0, 'eb' => 0, 'print_jobs' => 0];

if ($existingCards === 0) {
    $people = [
        [
            'callsign' => 'JA1DEMO', 'name' => 'Taro Yamada', 'addr1' => '1-2-3 Shinjuku',
            'addr2' => 'Shinjuku-ku', 'addr3' => 'Tokyo', 'addr4' => '160-0022', 'country' => 'Japan', 'phone' => '',
            'qso_date' => '2026-11-20', 'time' => '12:34', 'band' => '20m', 'mode' => 'FT8', 'scope' => 'international', 'type' => 'ordinary', 'transport' => 'air',
        ],
        [
            'callsign' => 'DL1DEMO', 'name' => 'Max Mustermann', 'addr1' => 'Musterstraße 12',
            'addr2' => '10115 Berlin', 'addr3' => '', 'addr4' => '', 'country' => 'Germany', 'phone' => '',
            'qso_date' => '2026-11-18', 'time' => '08:12', 'band' => '40m', 'mode' => 'SSB', 'scope' => 'international', 'type' => 'registered', 'transport' => 'air',
        ],
        [
            'callsign' => 'K1DEMO', 'name' => 'John Smith', 'addr1' => '77 Beacon Street',
            'addr2' => 'Boston, MA 02108', 'addr3' => '', 'addr4' => '', 'country' => 'United States', 'phone' => '',
            'qso_date' => '2026-11-15', 'time' => '21:05', 'band' => '15m', 'mode' => 'CW', 'scope' => 'international', 'type' => 'ordinary', 'transport' => 'air',
        ],
        [
            'callsign' => 'BD3DEMO', 'name' => '演示地址', 'addr1' => '河北省秦皇岛市海港区演示路 1 号',
            'addr2' => '', 'addr3' => '', 'addr4' => '066000', 'country' => 'China', 'phone' => '13800000000',
            'qso_date' => '2026-11-12', 'time' => '03:40', 'band' => '2m', 'mode' => 'SSB', 'scope' => 'domestic', 'type' => 'registered', 'transport' => '',
        ],
    ];

    $addresses = [];
    foreach ($people as $person) {
        $existing = Db::one($pdo, 'SELECT id FROM address WHERE callsign = ?', [$person['callsign']]);
        if ($existing) {
            $addresses[$person['callsign']] = (int) $existing['id'];
            continue;
        }
        $address = $service->addressSave([
            'callsign' => $person['callsign'],
            'name' => $person['name'],
            'addr1' => $person['addr1'],
            'addr2' => $person['addr2'],
            'addr3' => $person['addr3'],
            'addr4' => $person['addr4'],
            'country' => $person['country'],
            'phone' => $person['phone'],
            'source' => 'demo',
            'verified' => true,
            'notes' => 'DEMO 演示数据',
        ]);
        $addresses[$person['callsign']] = (int) $address['id'];
        $created['addresses']++;
    }

    $cardIds = [];
    foreach ($people as $index => $person) {
        $qsoId = 'DEMO-QSO-' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
        $qso = [
            'id' => $qsoId,
            'call' => $person['callsign'],
            'band' => $person['band'],
            'mode' => $person['mode'],
            'qso_date' => $person['qso_date'],
            'raw' => [
                'time_on' => $person['time'],
                'rst_sent' => $person['mode'] === 'CW' ? '599' : '+05',
                'rst_rcvd' => $person['mode'] === 'CW' ? '599' : '-10',
                'country' => $person['country'],
                'name' => $person['name'],
                'qth' => $person['addr2'] !== '' ? $person['addr2'] : $person['addr1'],
                'qsl_via' => 'direct',
            ],
        ];
        $result = $service->createCardsOut([
            'qsos' => [$qso],
            'address_id' => $addresses[$person['callsign']],
            'method' => 'direct',
            'mail_scope' => $person['scope'],
            'mail_type' => $person['type'],
            'transport' => $person['transport'],
            'weight_g' => 20,
            'create_print' => false,
            'sync' => false,
            'notes' => 'DEMO 演示数据',
        ]);
        $card = $result['cards'][0];
        $cardIds[] = (int) $card['id'];
        $created['cards']++;
    }

    // One queued label job so the demo shows a print queue entry.
    try {
        $job = $service->createPrintJob([$cardIds[0]], ['dest'], 'card_out');
        if ($job) {
            $created['print_jobs']++;
        }
    } catch (Throwable $e) {
        // Print settings may not be available in a minimal install; demo cards still work.
    }

    // Sent / incoming / returned states.
    try {
        $service->markSent($cardIds[1], ['sent_at' => '2026-11-21', 'sync' => false, 'tracking_no' => 'DEMO-RR123456789CN']);
        $service->markSent($cardIds[2], ['sent_at' => '2026-11-19', 'sync' => false]);
        $service->createCardIn([
            'card_out_id' => $cardIds[2],
            'recv_date' => '2026-11-28',
            'method' => 'direct',
            'sync' => false,
            'notes' => 'DEMO 演示回卡',
        ]);
        $created['incoming']++;
        $service->markSent($cardIds[3], ['sent_at' => '2026-11-16', 'sync' => false]);
        $service->markReturned($cardIds[3], ['reason' => 'DEMO 演示退信']);
    } catch (Throwable $e) {
        // Keep the demo usable even if one status transition is not applicable.
    }
}

// Demo envelopes: one SASE job and one batch envelope job.
$hasEnvelopeDemo = (int) Db::scalar($pdo, "SELECT COUNT(*) FROM print_job WHERE owner_user_id = ? AND payload_json LIKE '%\"mode\":\"envelope\"%'", [$demoUserId]);
if ($hasEnvelopeDemo === 0) {
    $oldPrintMode = Settings::get($pdo, 'print_mode');
    try {
        Settings::setMany($pdo, ['print_mode' => 'envelope']);
        $envCards = array_map(static fn ($row) => (int) $row['id'], Db::all($pdo, "SELECT id FROM card_out WHERE owner_user_id = ? AND status NOT IN ('returned','cancelled') ORDER BY id LIMIT 2", [$demoUserId]));
        if ($envCards) {
            $service->createEnvelopeJob($envCards[0], '', true, 'DEMO 演示 SASE 信封');
        }
        if (count($envCards) > 1) {
            $service->createBatchEnvelopeJob(array_slice($envCards, 0, 2), '', false, 'DEMO 演示批量信封');
        }
    } catch (Throwable $e) {
        // Envelope profile may not be available in a minimal install.
    } finally {
        Settings::setMany($pdo, ['print_mode' => $oldPrintMode]);
    }
}

// Supplementary demo data: all card statuses, a mailing batch and QSL/EB print jobs.
$demoAddress = function (string $callsign) use ($pdo, $demoUserId): array {
    $row = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ? AND owner_user_id = ? AND invalid = 0 ORDER BY id DESC LIMIT 1', [$callsign, $demoUserId]);
    if (!$row) {
        throw new RuntimeException('Demo address missing: ' . $callsign);
    }
    return $row;
};
$extra = [
    ['DEMO-QSO-005', 'DL1DEMO', '2026-11-22', '10:15', '20m', 'FT8', 'international', 'ordinary', 'air', 'printed'],
    ['DEMO-QSO-006', 'JA1DEMO', '2026-11-24', '15:40', '40m', 'SSB', 'international', 'ordinary', 'air', 'cancelled'],
    ['DEMO-QSO-007', 'K1DEMO', '2026-11-25', '09:20', '15m', 'CW', 'international', 'ordinary', 'air', 'printed'],
];
$extraPrinted = [];
foreach ($extra as $row) {
    [$qsoRef, $call, $date, $time, $band, $mode, $scope, $type, $transport, $target] = $row;
    $existing = Db::one($pdo, 'SELECT id, status FROM card_out WHERE qso_ref = ? AND owner_user_id = ? LIMIT 1', [$qsoRef, $demoUserId]);
    if ($existing) {
        $cardId = (int) $existing['id'];
    } else {
        $address = $demoAddress($call);
        $result = $service->createCardsOut([
            'qsos' => [[
                'id' => $qsoRef, 'call' => $call, 'band' => $band, 'mode' => $mode, 'qso_date' => $date,
                'raw' => ['time_on' => $time, 'rst_sent' => $mode === 'CW' ? '599' : '+05', 'rst_rcvd' => $mode === 'CW' ? '599' : '-10', 'country' => $address['country'], 'name' => $address['name'], 'qth' => $address['addr1']],
            ]],
            'address_id' => (int) $address['id'],
            'method' => 'direct', 'mail_scope' => $scope, 'mail_type' => $type, 'transport' => $transport,
            'create_print' => false, 'sync' => false, 'notes' => 'DEMO 演示数据',
        ]);
        $cardId = (int) $result['cards'][0]['id'];
    }
    if ($target === 'printed' && (string) ($existing['status'] ?? '') !== 'printed') {
        $pdo->prepare("UPDATE card_out SET status='printed', updated_at=? WHERE id=? AND owner_user_id=?")->execute([now_utc(), $cardId, $demoUserId]);
        $extraPrinted[] = $cardId;
    } elseif ($target === 'cancelled' && !in_array((string) ($existing['status'] ?? ''), ['cancelled', 'replied', 'returned'], true)) {
        try { $service->cancelCardOut($cardId); } catch (Throwable $e) { /* keep demo usable */ }
    }
}

$hasBatch = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM mailing_batch WHERE owner_user_id = ?', [$demoUserId]);
if ($hasBatch === 0 && $extraPrinted) {
    try {
        $service->batchCreate([
            'card_ids' => array_values(array_unique($extraPrinted)),
            'title' => 'DEMO 演示交寄批次',
            'note' => '演示数据：已打印、待交寄',
        ]);
    } catch (Throwable $e) {
        // keep demo usable
    }
}

// One QSL and one EyeBall print job in the demo queue, plus the label job.
try {
    $qslCard = Db::one($pdo, "SELECT id FROM card_out WHERE owner_user_id = ? AND qso_ref LIKE 'DEMO-QSO-%' AND status NOT IN ('cancelled','returned') ORDER BY id LIMIT 1", [$demoUserId]);
    if ($qslCard) {
        $service->createQslJob([(int) $qslCard['id']]);
    }
} catch (Throwable $e) {
    // no configured demo QSL template/image
}
try {
    $demoEbIds = array_map(static fn ($row) => (int) $row['id'], Db::all($pdo, 'SELECT id FROM eb_card WHERE owner_user_id = ? ORDER BY id LIMIT 3', [$demoUserId]));
    if ($demoEbIds) {
        $service->createEbPrintJob($demoEbIds);
    }
} catch (Throwable $e) {
    // no configured demo EB template/image
}

$existingEb = (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM eb_card WHERE notes LIKE ?', ['DEMO%']);
if ($existingEb === 0) {
    try {
        $result = $service->createEbCards([
            'callsigns' => ['JA1DEMO', 'DL1DEMO', 'BD3DEMO'],
            'location' => 'Ham Fair Demo',
            'qso_date' => '2026-11-23',
            'time_on' => '02:30',
            'notes' => 'DEMO 演示 EyeBall 卡',
        ]);
        $created['eb'] = (int) ($result['count'] ?? 0);
    } catch (Throwable $e) {
        // No EyeBall template configured; skip.
    }
}

$counts = [
    'address' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM address'),
    'card_out' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM card_out'),
    'card_in' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM card_in'),
    'eb_card' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM eb_card'),
    'print_job' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM print_job'),
];
echo "DEMO_ACCOUNT={$demoCall}\n";
echo "DEMO_PASSWORD={$password}\n";
echo "DEMO_ROLE=operator\n";
echo 'DEMO_CREATED=' . json_encode($created, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
echo 'DEMO_COUNTS=' . json_encode($counts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
