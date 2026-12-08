<?php
declare(strict_types=1);

define('QSL_TEST', true);
$root = dirname(__DIR__);
@mkdir($root . '/data', 0777, true);
@mkdir($root . '/tests', 0777, true);
foreach (['/data/test.sqlite', '/data/test.sqlite-wal', '/data/test.sqlite-shm'] as $suffix) {
    @unlink($root . $suffix);
}
$config = [
    'db_path' => $root . '/data/test.sqlite',
    'password_hash' => password_hash('test-password', PASSWORD_DEFAULT),
    'timezone' => 'Asia/Shanghai',
    'public_url' => 'http://example.test/qsl',
    'wavelog_url' => '',
    'wavelog_token' => '',
    'demo' => true,
    'auto_sync_wavelog' => true,
];
file_put_contents($root . '/tests/test-config.php', "<?php\nreturn " . var_export($config, true) . ";\n");
putenv('QSL_CONFIG=' . $root . '/tests/test-config.php');
$_SERVER['SCRIPT_NAME'] = '/qsl/index.php';
$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require $root . '/inc/bootstrap.php';

$pass = 0;
$fail = 0;
function check(bool $ok, string $name, string $extra = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "PASS {$name}\n";
    } else {
        $fail++;
        echo "FAIL {$name}" . ($extra !== '' ? " — {$extra}" : '') . "\n";
    }
}
function expect_api(callable $fn, int $status, string $name): void
{
    try {
        $fn();
        check(false, $name, '没有抛出异常');
    } catch (ApiException $e) {
        check($e->status === $status, $name, "HTTP {$e->status}: {$e->getMessage()}");
    } catch (Throwable $e) {
        check(false, $name, get_class($e) . ': ' . $e->getMessage());
    }
}

check(Db::driver($pdo) === 'sqlite', '默认测试库使用 SQLite');
check(make_wavelog(['url' => 'http://example.test/wavelog', 'token' => 'wl2_test']) instanceof WavelogClient, 'Wavelog 工厂接受账户配置键');
$scanCode = generate_scan_code();
check((bool) preg_match('/^QSL1-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', $scanCode), 'QSL 返回码格式与字符集正确');
check(normalize_scan_code(strtolower($scanCode)) === $scanCode, 'QSL 返回码可大小写归一化');
check(str_contains(Db::translate('INSERT OR IGNORE INTO t VALUES (?)', 'mysql'), 'INSERT IGNORE INTO'), 'MySQL 翻译 INSERT OR IGNORE');
check(str_contains(Db::translate('ON CONFLICT(`key`) DO NOTHING', 'mysql'), 'ON DUPLICATE KEY UPDATE'), 'MySQL 翻译 ON CONFLICT DO NOTHING');
check(str_contains(Db::translate('ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`, updated_at = excluded.updated_at', 'mysql'), 'VALUES(`value`)'), 'MySQL 翻译 ON CONFLICT DO UPDATE');
check(str_contains(Db::translate("UPDATE card_out SET notes = TRIM(notes || ?) WHERE id = ?", 'mysql'), 'CONCAT(COALESCE(notes'), 'MySQL 翻译 notes 拼接');
check(str_contains((string) file_get_contents($root . '/schema.mysql.sql'), 'CREATE TABLE IF NOT EXISTS `setting`'), 'MySQL schema 存在');
$rmksDefaults = RmksLibrary::all($pdo);
check(count($rmksDefaults) >= 5, 'RMKS 默认寄语库已播种');
$rmksNormal = RmksLibrary::pickForTime($pdo, now_utc());
check(($rmksNormal['source'] ?? '') === 'normal' && ($rmksNormal['text'] ?? '') !== '', 'RMKS 无定时区间时随机普通寄语');
$lunarMid = ChineseCalendar::lunarMonthDay('2026-09-25T12:00:00Z');
$lunarDragon = ChineseCalendar::lunarMonthDay('2026-06-19T12:00:00Z');
$lunarNewYear = ChineseCalendar::lunarMonthDay('2026-02-17T12:00:00Z');
check(($lunarMid['month'] ?? 0) === 8 && ($lunarMid['day'] ?? 0) === 15, '农历换算：2026 中秋为八月十五');
check(($lunarDragon['month'] ?? 0) === 5 && ($lunarDragon['day'] ?? 0) === 5, '农历换算：2026 端午为五月初五');
check(($lunarNewYear['month'] ?? 0) === 1 && ($lunarNewYear['day'] ?? 0) === 1, '农历换算：2026 春节为正月初一');
$rmksNow = now_utc();
$pdo->prepare('INSERT INTO rmks_entry (owner_user_id, icon, text, kind, calendar, start_month, start_day, end_month, end_day, enabled, created_at, updated_at) VALUES (0,?,?,?,?,?,?,?,?,?,?,?)')->execute(['◆', '中秋定时', 'scheduled', 'lunar', 8, 15, 8, 15, 1, $rmksNow, $rmksNow]);
$rmksScheduled = RmksLibrary::pickForTime($pdo, '2026-09-25T12:00:00Z');
$rmksNotScheduled = RmksLibrary::pickForTime($pdo, '2026-09-26T12:00:00Z');
$pdo->exec("DELETE FROM rmks_entry WHERE text = '中秋定时'");
check(($rmksScheduled['source'] ?? '') === 'scheduled' && ($rmksScheduled['text'] ?? '') === '中秋定时', 'RMKS 按每年农历月日命中中秋');
check(($rmksNotScheduled['source'] ?? '') !== 'scheduled', 'RMKS 非节日日期不使用定时寄语');
$rmksTemplate = QslCard::normalize(['id' => 'rmks-test', 'name' => 'RMKS 模板', 'width_mm' => 140, 'height_mm' => 90, 'widgets' => [['type' => 'rmks', 'x' => 10, 'y' => 80, 'width' => 50, 'size' => 10]]]);
check(($rmksTemplate['widgets'][0]['type'] ?? '') === 'rmks', 'QSL 模板保留 RMKS 组件');
$multiTemplateTest = QslCard::normalize([
    'id' => 'multi-test', 'name' => '多 QSO 模板', 'width_mm' => 140, 'height_mm' => 90,
    'multi_qso' => true, 'qso_count' => 3,
    'widgets' => [['type' => 'field', 'field' => 'call', 'x' => 10, 'y' => 10, 'size' => 12, 'width' => 30, 'qso_index' => 2]],
]);
check(!empty($multiTemplateTest['multi_qso']) && (int) $multiTemplateTest['qso_count'] === 3, 'QSL 模板保存多 QSO 开关和数量');
$maxMulti = QslCard::normalize(['multi_qso' => true, 'qso_count' => 20]);
check((int) ($maxMulti['qso_count'] ?? 0) === 20, 'QSL 模板支持 20 条 QSO');
check((int) ($multiTemplateTest['widgets'][0]['qso_index'] ?? 0) === 2, 'QSL 字段保存 QSO 序号');
$dedupeTemplate = QslCard::normalize([
    'multi_qso' => true, 'qso_count' => 3, 'width_mm' => 140, 'height_mm' => 90,
    'widgets' => [
        ['id' => 'dup', 'type' => 'field', 'field' => 'qso_date', 'qso_index' => 2, 'x' => 10, 'y' => 20, 'size' => 10, 'width' => 20, 'height' => 10],
        ['id' => 'dup', 'type' => 'field', 'field' => 'qso_date', 'qso_index' => 2, 'x' => 10, 'y' => 30, 'size' => 10, 'width' => 20, 'height' => 10],
    ],
]);
check(count($dedupeTemplate['widgets']) === 1, 'QSL 模板自动去除重复字段行');
$blankTemplate = QslCard::normalize([
    'multi_qso' => true, 'qso_count' => 3, 'auto_direction' => 'horizontal', 'auto_gap' => 18, 'blank_width' => 70, 'width_mm' => 140, 'height_mm' => 90,
    'widgets' => [
        ['type' => 'field', 'field' => 'call', 'qso_index' => 1, 'x' => 10, 'y' => 20, 'size' => 12, 'width' => 30],
        ['type' => 'field', 'field' => 'call', 'qso_index' => 2, 'x' => 10, 'y' => 40, 'size' => 12, 'width' => 30],
        ['type' => 'field', 'field' => 'call', 'qso_index' => 3, 'x' => 10, 'y' => 60, 'size' => 12, 'width' => 30],
    ],
]);
$blankMarker = QslCard::blankMarkerPosition($blankTemplate, 2);
check(($blankMarker['y'] ?? 0) === 60.0 && ($blankMarker['width'] ?? 0) === 70.0, '部分 QSO 空白标记按下一 QSO 位置和宽度生成');
check(($blankTemplate['auto_direction'] ?? '') === 'horizontal' && ($blankTemplate['auto_gap'] ?? 0) === 18.0, '多 QSO 占位方向和间距可保存');
check(QslCard::blankMarkerPosition($blankTemplate, 3) === null, 'QSO 满额时不生成空白标记');

$service = new QslService($pdo, $config);
$admin = Db::one($pdo, 'SELECT * FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
$_SESSION['qsl_user_id'] = (int) ($admin['id'] ?? 0);
$_SESSION['qsl_admin'] = true;
$personalRmks = RmksLibrary::save($pdo, (int) $admin['id'], 0, '个人寄语测试', 'normal', 'solar', 0, 0, 0, 0, true);
$personalPick = RmksLibrary::pickForTime($pdo, now_utc(), (int) $admin['id']);
$globalPick = RmksLibrary::pickForTime($pdo, now_utc(), 0);
check(($personalPick['text'] ?? '') === '个人寄语测试' && ($personalPick['owner_user_id'] ?? 0) === (int) $admin['id'], '个人 RMKS 优先于系统默认');
check(($globalPick['text'] ?? '') !== '个人寄语测试', '系统默认 RMKS 不读取个人寄语');
RmksLibrary::delete($pdo, (int) $personalRmks['id'], (int) $admin['id']);

$fuzzyQsos = $service->qsosList(['callsign' => 'JA1']);
check(!empty($fuzzyQsos['data']) && !empty($fuzzyQsos['meta']['fuzzy']), '呼号部分匹配返回模糊 QSO');
$fullLookup = $service->lookupCallsign('JA1ABC');
check(($fullLookup['wavelog_lookup']['dxcc'] ?? '') === 'Japan', 'Wavelog Lookup 返回国家/地区');
$partialLookup = $service->lookupCallsign('JA1');
check($partialLookup['partial'] === true && in_array('JA1ABC', $partialLookup['matches'], true), '收卡手动匹配支持呼号前缀');
$addrFuzzy = $service->addressesList('Hauptstraße', true);
check(count($addrFuzzy) > 0, '地址搜索覆盖地址行');
$normalizedQso = WavelogClient::normalizeQso(['id' => '1', 'call' => 'JA1ABC', 'qth' => 'Tokyo', 'state' => 'Tokyo', 'country' => '', 'dxcc_name' => 'Japan']);
check($normalizedQso['state'] === 'Tokyo' && $normalizedQso['dxcc_name'] === 'Japan', 'Wavelog QSO 保留州/省和 DXCC 名称');

$qsoList = $service->qsosList(['limit' => 50]);
check(count($qsoList['data']) === 12, '演示模式返回 12 个 QSO', (string) count($qsoList['data']));
check($qsoList['source'] === 'demo', '数据源标记为 demo');

$addresses = $service->addressesList('', true);
check(count($addresses) === 12, '演示地址已播种 12 条', (string) count($addresses));
$ja = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ?', ['JA1ABC']);
check($ja !== null, 'JA1ABC 地址存在');

$alt = $service->addressSave([
    'callsign' => 'JA1ABC', 'name' => 'Taro / QTH 2', 'addr1' => '3-2-1 Minato',
    'country' => 'Japan', 'phone' => '13800000000', 'verified' => true,
]);
check($alt['phone'] === '13800000000', '地址手机号保存');
$ja = $service->addressSave([
    'id' => (int) $ja['id'], 'callsign' => 'JA1ABC', 'name' => $ja['name'],
    'addr1' => $ja['addr1'], 'addr2' => $ja['addr2'], 'addr3' => $ja['addr3'], 'addr4' => $ja['addr4'],
    'country' => $ja['country'], 'qsl_via' => $ja['qsl_via'], 'phone' => '13800000001', 'verified' => true,
]);
$jaAddresses = $service->addressesList('JA1ABC', true);
check(count($jaAddresses) >= 2, '同一呼号可以有多条地址');
$admin = Db::one($pdo, 'SELECT * FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
check($admin !== null, '安装/升级自动创建管理员账户');
$_SESSION['qsl_user_id'] = (int) $admin['id'];
$_SESSION['qsl_admin'] = true;
$_SESSION['qsl_callsign'] = (string) $admin['callsign'];
$newAccount = $service->accountCreate(['callsign' => 'TEST1', 'name' => '测试账户', 'password' => 'testpass123', 'is_admin' => false]);
$aliasAccount = $service->accountCreate(['callsign' => 'ALIAS1', 'login_alias' => 'desk-login', 'name' => 'Alias', 'password' => 'alias-pass-1', 'is_admin' => false]);
$sessionBefore = $_SESSION;
$aliasLogin = Auth::login($pdo, $config, 'desk-login', 'alias-pass-1', '127.0.0.1');
$_SESSION = $sessionBefore;
check($aliasLogin && ($aliasAccount['login_alias'] ?? '') === 'desk-login', '账户别名可登录');
$pcOriginal = PostcardTemplate::get($pdo);
$pcSaved = PostcardTemplate::save($pdo, ['name' => '明信片测试模板', 'orientation' => 'portrait', 'width_mm' => 148, 'height_mm' => 98, 'fields' => [
    ['id' => 'pc-postcode-test', 'type' => 'field', 'key' => 'postcode', 'x' => 55, 'y' => 60, 'size' => 14, 'width' => 30, 'height' => 8, 'align' => 'left', 'spacing' => 2.5],
]]);
check(($pcSaved['width_mm'] ?? 0) === 98.0 && ($pcSaved['height_mm'] ?? 0) === 148.0, '明信片模板竖版自动整理宽高');
check((float) ($pcSaved['fields'][0]['spacing'] ?? 0) === 2.5, '明信片邮政编码字间距可保存');
PostcardTemplate::save($pdo, $pcOriginal);
$service->accountDelete((int) $aliasAccount['id']);
check($newAccount['callsign'] === 'TEST1' && (int) $newAccount['is_admin'] === 0, '管理员可创建普通账户');
$changedAccount = $service->accountUpdate((int) $newAccount['id'], ['name' => '测试账户 2', 'is_admin' => false]);
check($changedAccount['name'] === '测试账户 2', '管理员可修改账户');
check(count($service->accountsList()['items']) >= 2, '账户列表包含管理员和普通账户');
$service->accountDelete((int) $newAccount['id']);
check(count($service->accountsList()['items']) === 1, '管理员可删除其他账户');
$shared = $service->addressSave([
    'callsign' => 'VK2XYZ', 'name' => 'Jack Miller', 'addr1' => '14 Harbour Road',
    'addr2' => 'Sydney NSW 2000', 'country' => 'Australia', 'verified' => true,
]);
check((string) $shared['addr1'] === '14 Harbour Road', '同一地址可以复制到另一个呼号');
$service->addressDelete((int) $alt['id']);
$service->addressDelete((int) $shared['id']);

$created = $service->createCardsOut([
    'qsos' => [[
        'id' => '90001',
        'call' => 'JA1ABC',
        'band' => '20m',
        'mode' => 'FT8',
        'qso_date' => date('Y-m-d', strtotime('-34 days')),
    ]],
    'address_id' => (int) $ja['id'],
    'method' => 'direct',
    'mail_scope' => 'international',
    'mail_type' => 'registered',
    'transport' => 'air',
    'receipt' => true,
    'weight_g' => 20,
    'postage_cents' => 2600,
    'postage_group' => '第一组',
    'postage_provider' => 'CN',
    'tracking_no' => 'RR123456789CN',
    'print_kinds' => ['dest', 'reply'],
]);
check(count($created['cards']) === 1, '创建 1 张发卡');
$card = $created['cards'][0];
check($card['status'] === 'draft', '初始状态 draft');check(($card['rmks']['text'] ?? '') !== '', '发卡生成 RMKS 寄语快照');
check(($card['rmks']['source'] ?? '') === 'normal', '发卡 RMKS 快照来源普通库');
check(Settings::get($pdo, 'print_labels') === 'all', '默认打印 TO + FROM + RETURN');
check($card['mail_scope'] === 'international' && $card['mail_type'] === 'registered' && $card['transport'] === 'air', '发卡邮件标记保存');
check($card['mail_scope_text'] === '国际' && $card['transport_text'] === '航空', '发卡邮件标记中文文本');
$cardFuzzy = $service->cardsOutList(['q' => '90001']);
check(!empty($cardFuzzy['items']), '发卡搜索覆盖 QSO 编号');
$multiQsoCard = $service->createCardsOut([
    'qsos' => [
        ['id' => '93001', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-20'],
        ['id' => '93002', 'call' => 'JA1ABC', 'band' => '15m', 'mode' => 'CW', 'qso_date' => '2026-09-21'],
    ],
    'address_id' => (int) $ja['id'], 'method' => 'direct', 'multi_qso' => true, 'same_envelope' => true, 'print_kinds' => [],
]);
check(count($multiQsoCard['cards']) === 1 && count($multiQsoCard['cards'][0]['qsos']) === 2 && $multiQsoCard['same_envelope'] === false, '多 QSO 同卡只生成 1 张卡');
$service->cancelCardOut((int) $multiQsoCard['cards'][0]['id']);
$sameEnvelopeCards = $service->createCardsOut([
    'qsos' => [
        ['id' => '93003', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-22'],
        ['id' => '93004', 'call' => 'JA1ABC', 'band' => '15m', 'mode' => 'CW', 'qso_date' => '2026-09-23'],
    ],
    'address_id' => (int) $ja['id'], 'method' => 'direct', 'multi_qso' => false, 'same_envelope' => true, 'print_kinds' => [],
]);
check(count($sameEnvelopeCards['cards']) === 2 && $sameEnvelopeCards['same_envelope'] === true, '多卡同信封生成 2 张卡');
foreach ($sameEnvelopeCards['cards'] as $sameCard) { $service->cancelCardOut((int) $sameCard['id']); }
check($card['receipt'] === 1 && $card['weight_g'] === 20, '发卡回执/重量保存');
check($card['postage_cents'] === 2600, '发卡邮资估算保存');
check((bool) preg_match('/^QSL1-[0-9A-Z]{4}-[0-9A-Z]{4}$/', $card['reply_scan_code']), '二维码短码格式正确', $card['reply_scan_code']);
check($created['print_job'] !== null, '创建打印任务');
check(count($created['print_job']['payload']['labels']) === 2, '默认生成 TO + RETURN 两张标签');
check($created['print_job']['payload']['labels'][1]['qr_payload'] !== '', 'RETURN 标签带二维码 payload');
check(in_array('TEL 13800000001', $created['print_job']['payload']['labels'][0]['address_lines'], true), '国际标签手机号使用 TEL');
check($created['print_job']['payload']['labels'][0]['country'] === 'JAPAN', '国际标签国家大写');
check(in_array('INTERNATIONAL', $created['print_job']['payload']['labels'][0]['mail_lines'], true), '国际标签邮件标记英文');
check(in_array('REGISTERED', $created['print_job']['payload']['labels'][0]['mail_lines'], true), '国际标签显示挂号');
$fromReprint = $service->reprint((int) $card['id'], ['print_kinds' => ['from']]);
check($fromReprint['print_job']['payload']['labels'][0]['kind'] === 'from', '可单独打印 FROM 发信地址标签');
check($fromReprint['print_job']['payload']['labels'][0]['call'] === 'BD3RER', 'FROM 标签是我的呼号');
check($fromReprint['print_job']['payload']['labels'][0]['country'] === 'CHINA', '国际 FROM 标签国家大写');
check($created['print_job']['missing_return_address'] === true, '旧打印任务提示缺少回邮地址');
check(str_contains($created['print_job']['payload']['labels'][1]['qr_payload'], '/s.php?c=QSL1-'), '二维码是可直接打开的 URL');

$job = $service->markJobPrinted((int) $created['print_job']['id']);
check($job['status'] === 'printed', '打印任务标记完成');
$card = $service->cardOutGet((int) $card['id']);
check($card['status'] === 'printed', '打印后发卡状态 printed');$printedSearch = $service->printJobsList(50, 0, false, 'JA1ABC');
$printedHit = array_values(array_filter($printedSearch['items'], static fn (array $row): bool => (string) ($row['status'] ?? '') === 'printed'));
check($printedSearch['total'] > 0 && count($printedHit) > 0, '打印队列搜索包含已打印任务');

$card = $service->markSent((int) $card['id'], ['sent_at' => '2026-01-01', 'method' => 'direct', 'tracking_no' => 'RR123456789CN']);
check($card['status'] === 'sent', '寄出后状态 sent');
check($card['remind_at'] === '2026-03-02', 'Direct 60 天提醒日期正确', (string) $card['remind_at']);
check($card['wavelog_synced_at'] !== null, '演示模式回写 Wavelog 成功');
check($card['is_overdue'] === true, '历史寄出日期被判定超期');

$updated = $service->updateCardOut((int) $card['id'], ['tracking_no' => '1234567890123', 'notes' => '国内物流编码', 'mail_type' => 'ordinary']);
check($updated['tracking_no'] === '1234567890123', '寄出后可登记物流编码');
check($updated['mail_type'] === 'ordinary', '可修改邮件类型');
check((int) $updated['receipt'] === 0, '改为平信自动清除回执');
$mailFiltered = $service->cardsOutList(['mail_scope' => 'international', 'mail_type' => 'ordinary', 'limit' => 50]);
check(count($mailFiltered['items']) >= 1, '发卡列表可按邮件标记筛选');
$reprint = $service->reprint((int) $card['id'], ['print_kinds' => ['reply']]);
check($reprint['print_job'] !== null && $reprint['print_job']['label_count'] === 1, '可选择只补打RETURN 标签');
check($reprint['print_job']['payload']['labels'][0]['kind'] === 'reply', '补打内容只包含RETURN 标签');

$resolved = $service->resolveScan($card['reply_scan_code']);
check($resolved['matched'] === true, '扫码解析命中发卡');
check($resolved['card']['id'] === $card['id'], '扫码定位到正确 QSO');
check($resolved['already_received'] === false, '首次扫码未登记');

$in = $service->createCardIn([
    'card_out_id' => (int) $card['id'],
    'recv_date' => '2026-02-01',
    'method' => 'direct',
    'matched_by' => 'qr',
    'tracking_no' => 'INBOUND-001',
    'raw_scan' => 'http://example.test/qsl/s.php?c=' . $card['reply_scan_code'],
]);
check($in['recv_date'] === '2026-02-01', '收卡日期保存');
check($in['tracking_no'] === 'INBOUND-001', '收卡可登记可选物流物流编码');
check($in['item_count'] === 1, '收卡自动带出 QSO 明细');
check($in['wavelog_synced'] === 1, '收卡回写 Wavelog 成功');
$in = $service->addCardInItems((int) $in['id'], [
    ['qso_ref' => '90002', 'call' => 'DL1ABC', 'band' => '40m', 'mode' => 'SSB', 'qso_date' => '2026-09-02'],
]);
check(count($in['items']) === 2, '收卡可追加 QSO 明细', (string) count($in['items']));
$card = $service->cardOutGet((int) $card['id']);
check($card['status'] === 'replied', '收卡后发卡状态 replied');
check($card['reply_at'] === '2026-02-01', '回卡日期写入发卡记录');
check($card['incoming']['id'] === $in['id'], '发卡详情关联收卡记录');

$resolved2 = $service->resolveScan($card['reply_scan_code']);
check($resolved2['already_received'] === true, '重复扫码提示已登记');
expect_api(fn () => $service->createCardIn([
    'card_out_id' => (int) $card['id'],
    'recv_date' => '2026-02-02',
]), 409, '重复登记收卡被拒绝');

$service->deleteCardIn((int) $in['id']);
$card = $service->cardOutGet((int) $card['id']);
check($card['status'] === 'sent', '删除收卡后发卡恢复在途');
check($card['reply_at'] === null, '删除收卡后清空回卡日期');

// returned mail invalidates address
$dl = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ?', ['DL1ABC']);
$created2 = $service->createCardsOut([
    'qsos' => [['id' => '90002', 'call' => 'DL1ABC', 'band' => '40m', 'mode' => 'SSB', 'qso_date' => date('Y-m-d')]],
    'address_id' => (int) $dl['id'],
    'method' => 'bureau',
    'print_kinds' => ['dest'],
]);
$card2 = $service->markSent((int) $created2['cards'][0]['id'], ['sent_at' => '2026-01-01', 'method' => 'bureau']);
check($card2['remind_at'] === '2026-06-30', 'BURO 180 天提醒日期正确', (string) $card2['remind_at']);
$card2 = $service->markReturned((int) $card2['id'], ['reason' => '地址不详']);
check($card2['status'] === 'returned', '退信状态正确');
$repliedReturnedBlocked = false;
try { $service->markReplied((int) $card2['id']); } catch (ApiException $e) { $repliedReturnedBlocked = true; }
check($repliedReturnedBlocked, '退信卡不能直接标记回卡');
$dlAfter = $service->addressGet((int) $dl['id']);
check((int) $dlAfter['invalid'] === 1, '退信后地址被标记无效');
expect_api(fn () => $service->createCardsOut([
    'qsos' => [['id' => '90002', 'call' => 'DL1ABC', 'band' => '40m', 'mode' => 'SSB', 'qso_date' => date('Y-m-d')]],
    'address_id' => (int) $dl['id'],
]), 409, '无效地址默认阻止发卡');

// re-send after returned is allowed for the same QSO
$created3 = $service->createCardsOut([
    'qsos' => [['id' => '90002', 'call' => 'DL1ABC', 'band' => '40m', 'mode' => 'SSB', 'qso_date' => date('Y-m-d')]],
    'address' => ['callsign' => 'DL1ABC', 'name' => 'Anna Müller', 'addr1' => 'Neue Straße 1', 'country' => 'Germany', 'phone' => '13800000002'],
    'print_kinds' => ['reply'],
]);
check($created3['cards'][0]['status'] === 'draft', '退信后可用新地址重发同一 QSO');
$returnedDraftBlocked = false;
try { $service->markReturned((int) $created3['cards'][0]['id']); } catch (ApiException $e) { $returnedDraftBlocked = true; }
check($returnedDraftBlocked, '草稿卡不能标记退信');
$domestic = $service->updateCardOut((int) $created3['cards'][0]['id'], [
    'mail_scope' => 'domestic', 'mail_type' => 'registered', 'transport' => 'air',
]);
check($domestic['mail_scope'] === 'domestic' && $domestic['transport'] === '', '国内邮件强制清空运输方式');
check($domestic['mail_type'] === 'registered', '国内邮件保留平信/挂号');
$domesticPrint = $service->reprint((int) $domestic['id'], ['print_kinds' => ['dest']]);
$domesticLabel = $domesticPrint['print_job']['payload']['labels'][0];
check(in_array('电话 13800000002', $domesticLabel['address_lines'], true), '国内标签手机号使用 电话');
check(in_array('国内', $domesticLabel['mail_lines'], true), '国内标签保留中文邮件标记');


// CSV import
$csv = "callsign,name,addr1,addr2,country,qsl_via\nOK1ABC,Petr Novák,Dlouhá 1,Praha 1,Czechia,OK bureau\n";
$import = $service->addressImportCsv($csv);
check($import['created'] === 1, 'CSV 导入新增地址');
$ok = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ?', ['OK1ABC']);
check($ok !== null && $ok['name'] === 'Petr Novák', 'CSV 地址内容正确');

// 同物流编码多张卡：分开创建、同一 tracking，收卡时按 tracking 一并回卡
$w1 = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ?', ['W1AW']);
$vk = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ?', ['VK2XYZ']);
$c4 = $service->createCardsOut([
    'qsos' => [['id' => '90003', 'call' => 'W1AW', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-08-01']],
    'address_id' => (int) $w1['id'], 'print_kinds' => ['dest'],
]);
$c5 = $service->createCardsOut([
    'qsos' => [['id' => '90004', 'call' => 'VK2XYZ', 'band' => '15m', 'mode' => 'SSB', 'qso_date' => '2026-08-02']],
    'address_id' => (int) $vk['id'], 'print_kinds' => ['dest'],
]);
$c4 = $service->markSent((int) $c4['cards'][0]['id'], ['sent_at' => '2026-08-03', 'tracking_no' => 'SHIP-ONE', 'sync' => false]);
$c5 = $service->markSent((int) $c5['cards'][0]['id'], ['sent_at' => '2026-08-03', 'tracking_no' => 'SHIP-ONE', 'sync' => false]);
$scanGroup = $service->resolveScan($c4['reply_scan_code']);
check($scanGroup['related_count'] === 2, '同物流编码扫码返回 2 张关联卡', (string) $scanGroup['related_count']);
$groupIn = $service->createCardIn([
    'card_out_id' => (int) $c4['id'],
    'recv_date' => '2026-08-20',
    'tracking_no' => 'SHIP-ONE',
    'group_tracking' => true,
    'group_batch' => false,
    'sync' => false,
]);
check(count($groupIn['cards_out']) === 2, '收卡关联同物流编码的 2 张发卡', (string) count($groupIn['cards_out']));
check((string) $service->cardOutGet((int) $c5['id'])['status'] === 'replied', '同物流编码第二张卡也置为已回卡');
$service->deleteCardIn((int) $groupIn['id']);
check((string) $service->cardOutGet((int) $c4['id'])['status'] === 'sent', '删除收卡后第一张恢复在途');
check((string) $service->cardOutGet((int) $c5['id'])['status'] === 'sent', '删除收卡后第二张恢复在途');
$multiIn = $service->createCardIn([
    'card_out_ids' => [(int) $c4['id'], (int) $c5['id']],
    'recv_date' => '2026-08-21',
    'group_tracking' => false,
    'group_batch' => false,
    'sync' => false,
]);
check(count($multiIn['cards_out']) === 2, '收卡可显式多选同一信封的多张卡');
check((string) $service->cardOutGet((int) $c4['id'])['status'] === 'replied' && (string) $service->cardOutGet((int) $c5['id'])['status'] === 'replied', '多选收卡全部置为已回卡');
$service->deleteCardIn((int) $multiIn['id']);

// 中国香港 / 中国澳门：按国际邮件处理，航空第一组
$hk = $service->addressSave(['callsign' => 'VR2ABC', 'name' => 'HK Test', 'addr1' => '1 Harbour Road', 'country' => 'Hong Kong', 'verified' => true]);
$mo = $service->addressSave(['callsign' => 'XX9ABC', 'name' => 'Macau Test', 'addr1' => '1 Avenida', 'country' => 'Macau', 'verified' => true]);
$hkCard = $service->createCardsOut([
    'qsos' => [['id' => '90100', 'call' => 'VR2ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-08-01']],
    'address_id' => (int) $hk['id'], 'method' => 'direct',
    'mail_scope' => 'international', 'transport' => 'air', 'mail_type' => 'ordinary',
    'print_kinds' => ['dest'],
]);
$moCard = $service->createCardsOut([
    'qsos' => [['id' => '90101', 'call' => 'XX9ABC', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2026-08-02']],
    'address_id' => (int) $mo['id'], 'method' => 'direct',
    'mail_scope' => 'international', 'transport' => 'air', 'mail_type' => 'ordinary',
    'print_kinds' => ['dest'],
]);
check($hkCard['cards'][0]['postage_cents'] === 500, '中国香港航空平信按第一组 = 5.00', (string) $hkCard['cards'][0]['postage_cents']);
check($moCard['cards'][0]['postage_cents'] === 500, '中国澳门航空平信按第一组 = 5.00', (string) $moCard['cards'][0]['postage_cents']);
$service->markJobPrinted((int) $hkCard['print_job']['id']);
$service->markSent((int) $moCard['cards'][0]['id'], ['sent_at' => '2026-08-03', 'sync' => false]);
check((string) $service->cardOutGet((int) $hkCard['cards'][0]['id'])['status'] === 'printed', '测试数据包含 printed 状态');
check((string) $service->cardOutGet((int) $moCard['cards'][0]['id'])['status'] === 'sent', '测试数据包含 sent 状态');

// 同信封：多张同呼号卡只生成一套标签
$vkQso = [
    ['id' => '90020', 'call' => 'VK2XYZ', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-08-10'],
    ['id' => '90021', 'call' => 'VK2XYZ', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2026-08-11'],
    ['id' => '90022', 'call' => 'VK2XYZ', 'band' => '15m', 'mode' => 'FT8', 'qso_date' => '2026-08-12'],
];
$sameEnv = $service->createCardsOut([
    'qsos' => $vkQso,
    'address_id' => (int) $vk['id'],
    'method' => 'direct',
    'mail_scope' => 'international',
    'transport' => 'air',
    'mail_type' => 'ordinary',
    'same_envelope' => true,
    'print_kinds' => ['dest', 'reply'],
]);
check(count($sameEnv['cards']) === 3, '同信封一次创建 3 张卡');
check($sameEnv['same_envelope'] === true, '返回同信封标记');
check(count($sameEnv['print_job']['payload']['labels']) === 2, '同信封只生成一套标签');
check(count(array_unique(array_column($sameEnv['cards'], 'batch_id'))) === 1, '同信封共用 batch_id');
$sameJob = $service->markJobPrinted((int) $sameEnv['print_job']['id']);
foreach ($sameEnv['cards'] as $sc) {
    check((string) $service->cardOutGet((int) $sc['id'])['status'] === 'printed', '同信封打印后全部卡置为已打印');
}
$envBatch = $service->batchCreate([
    'card_ids' => array_map(static fn ($c) => (int) $c['id'], $sameEnv['cards']),
    'title' => '同信封测试',
]);
check($envBatch['summary']['card_count'] === 3 && $envBatch['summary']['envelope_count'] === 1, '同信封批次按 1 件统计');
check(count($envBatch['cards']) === 3 && count(array_unique(array_column($envBatch['cards'], 'batch_id'))) === 1, '同信封汇总单保留 3 张 QSL 明细');
check($envBatch['summary']['postage_cents'] === (int) $sameEnv['cards'][0]['postage_cents'], '同信封批次只计一次邮资');
$service->batchDelete((int) $envBatch['id']);
$draftRejected = false;
try {
    $service->batchCreate(['card_ids' => [(int) $created3['cards'][0]['id']], 'title' => '草稿不应进批次']);
} catch (ApiException $e) { $draftRejected = true; }
check($draftRejected, '草稿状态的卡不能加入交寄批次');

// 交寄批次：只允许已打印
$batch = $service->batchCreate([
    'card_ids' => array_map(static fn ($c) => (int) $c['id'], $sameEnv['cards']),
    'title' => '测试交寄批次',
    'note' => '邮局测试',
]);
check($batch['summary']['card_count'] === 3, '交寄批次包含 3 张已打印卡');
check($batch['summary']['postage_cents'] > 0, '交寄批次汇总邮资');
check(count($service->batchesList()['items']) >= 1, '交寄批次列表');
$batch = $service->batchRecord((int) $batch['id'], [
    'sent_at' => '2026-08-26',
    'sync' => false,
    'groups' => [['card_ids' => array_map(static fn ($c) => (int) $c['id'], $sameEnv['cards']), 'tracking_no' => 'ENV-PO-1']],
]);
check($batch['batch']['status'] === 'submitted', '批次登记后可标记已交寄');
$deleteBlocked = false;
try { $service->batchDelete((int) $batch['batch']['id']); } catch (ApiException $e) { $deleteBlocked = true; }
check($deleteBlocked, '已交寄批次不能删除');
$nine = Db::one($pdo, 'SELECT * FROM address WHERE callsign = ?', ['9A1ABC']);
$nine = $service->addressSave([
    'id' => (int) $nine['id'], 'callsign' => '9A1ABC', 'name' => $nine['name'],
    'addr1' => $nine['addr1'], 'addr2' => $nine['addr2'], 'addr3' => $nine['addr3'], 'addr4' => $nine['addr4'],
    'country' => $nine['country'], 'qsl_via' => $nine['qsl_via'], 'phone' => '13800000003', 'verified' => true,
]);
// 交寄后登记：补物流编码并标记寄出
$recordCard = $service->createCardsOut([
    'qsos' => [['id' => '90030', 'call' => '9A1ABC', 'band' => '40m', 'mode' => 'CW', 'qso_date' => '2026-08-25']],
    'address_id' => (int) $nine['id'],
    'method' => 'direct',
    'mail_scope' => 'international',
    'transport' => 'air',
    'mail_type' => 'ordinary',
    'print_kinds' => ['dest'],
]);
$service->markJobPrinted((int) $recordCard['print_job']['id']);
$recordBatch = $service->batchCreate(['card_ids' => [(int) $recordCard['cards'][0]['id']], 'title' => '登记测试']);
$recorded = $service->batchRecord((int) $recordBatch['id'], [
    'sent_at' => '2026-08-26',
    'sync' => false,
    'groups' => [['card_ids' => [(int) $recordCard['cards'][0]['id']], 'tracking_no' => 'PO-2026-001']],
]);
check($recorded['batch']['status'] === 'submitted', '交寄后登记并标记批次已交寄');
$freshRecord = $service->cardOutGet((int) $recordCard['cards'][0]['id']);
check($freshRecord['status'] === 'sent' && $freshRecord['tracking_no'] === 'PO-2026-001', '登记物流编码并标记发卡寄出');

// 邮资规则：中国邮政参考资费
$jp = $service->postageQuote(['scope' => 'international', 'country' => 'Japan', 'transport' => 'air', 'mail_type' => 'ordinary', 'receipt' => false, 'weight_g' => 20]);
check($jp['amount_cents'] === 500 && $jp['group'] === '1', '日本航空平信 20g = 5.00', (string) $jp['amount_cents']);
$jpReg = $service->postageQuote(['scope' => 'international', 'country' => 'Japan', 'transport' => 'air', 'mail_type' => 'registered', 'receipt' => true, 'weight_g' => 20]);
check($jpReg['amount_cents'] === 2600, '日本航空挂号+回执 = 26.00', (string) $jpReg['amount_cents']);
$dom = $service->postageQuote(['scope' => 'domestic', 'country' => 'China', 'mail_type' => 'registered', 'receipt' => true, 'weight_g' => 20]);
check($dom['amount_cents'] === 720, '国内挂号+回执 = 7.20', (string) $dom['amount_cents']);
$surface = $service->postageQuote(['scope' => 'international', 'country' => 'United States', 'transport' => 'surface', 'mail_type' => 'ordinary', 'weight_g' => 20]);
check($surface['amount_cents'] === 400, '美国水陆路 20g = 4.00', (string) $surface['amount_cents']);
$unknown = $service->postageQuote(['scope' => 'international', 'country' => 'Atlantis', 'transport' => 'air', 'mail_type' => 'ordinary', 'weight_g' => 20]);
check($unknown['amount_cents'] === 700 && $unknown['matched_by'] === 'default', '未知国家回退第四组');
$autoPost = $service->createCardsOut([
    'qsos' => [['id' => '90005', 'call' => '9A1ABC', 'band' => '40m', 'mode' => 'CW', 'qso_date' => '2026-08-05']],
    'address_id' => (int) $nine['id'],
    'method' => 'direct',
    'mail_scope' => 'international',
    'transport' => 'air',
    'mail_type' => 'ordinary',
    'weight_g' => 20,
    'print_kinds' => [],
]);
check($autoPost['cards'][0]['postage_cents'] === 600, '建卡时可按国家自动估算邮资', (string) $autoPost['cards'][0]['postage_cents']);
check($autoPost['print_job'] === null, '不勾选标签时不生成打印任务');
$autoReg = $service->updateCardOut((int) $autoPost['cards'][0]['id'], ['mail_type' => 'registered', 'receipt' => true]);
check($autoReg['postage_cents'] === 2700 && $autoReg['cost_cents'] === 2700, '改标签后自动重算邮资');
$autoSurface = $service->updateCardOut((int) $autoPost['cards'][0]['id'], ['transport' => 'surface']);
check($autoSurface['postage_cents'] === 2500, '改运输方式后自动重算邮资', (string) $autoSurface['postage_cents']);
$cancelCard = $service->createCardsOut([
    'qsos' => [['id' => '90999', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-08-30']],
    'address_id' => (int) $ja['id'], 'method' => 'direct',
    'mail_scope' => 'international', 'transport' => 'air', 'mail_type' => 'ordinary',
    'print_kinds' => ['dest'],
]);
$cancelJobId = (int) $cancelCard['print_job']['id'];
$service->cancelPrintJob($cancelJobId);
$afterCancel = $service->printJobsList(200, 0);
check(!in_array($cancelJobId, array_map('intval', array_column($afterCancel['items'], 'id')), true), '取消的打印任务不再出现在队列');
check((string) $service->cardOutGet((int) $cancelCard['cards'][0]['id'])['status'] === 'draft', '取消打印任务不会改变发卡状态');
expect_api(fn () => $service->markJobPrinted($cancelJobId), 404, '已删除的打印任务不能确认打印');
$printGuard = $service->createCardsOut([
    'qsos' => [['id' => '90998', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-08-31']],
    'address_id' => (int) $ja['id'], 'method' => 'direct',
    'mail_scope' => 'international', 'transport' => 'air', 'mail_type' => 'ordinary',
    'print_kinds' => ['dest'],
]);
expect_api(fn () => $service->cancelCardOut((int) $printGuard['cards'][0]['id']), 409, '有待打印任务的卡不能直接取消');
$service->cancelPrintJob((int) $printGuard['print_job']['id']);
$service->cancelCardOut((int) $printGuard['cards'][0]['id']);
expect_api(fn () => $service->cancelPrintJob((int) $created['print_job']['id']), 409, '已打印任务不能取消');
$guardBatch = $service->batchCreate(['card_ids' => [(int) $hkCard['cards'][0]['id']], 'title' => '状态保护测试']);
expect_api(fn () => $service->cancelCardOut((int) $hkCard['cards'][0]['id']), 409, '待交寄批次里的卡不能直接取消');
$service->batchDelete((int) $guardBatch['id']);

$service->cancelCardOut((int) $autoPost['cards'][0]['id']);
$envDefaults = Envelope::profiles($pdo);
check($envDefaults['DL']['width_mm'] === 220 && $envDefaults['ZL']['width_mm'] === 230, 'DL/ZL 信封预设可用');
$envSettings = $service->settingsSave([
    'my_postcode' => '100000',
    'return_addr4' => '100000',
    'print_mode' => 'envelope',
    'envelope_print_sender' => true,
    'envelope_print_postcode' => true,
    'env_DL_width_mm' => 225,
]);
check($envSettings['settings']['my_postcode'] === '100000', '寄件人邮政编码保存');
check((float) Envelope::profiles($pdo)['DL']['width_mm'] === 225.0, '信封规格可独立调整');
$autoEnv = $service->createCardsOut([
    'qsos' => [['id' => '91999', 'call' => 'W1AW', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-19']],
    'address_id' => (int) $w1['id'], 'method' => 'direct', 'print_kinds' => [],
    'create_envelope' => true, 'envelope_note' => '自动信封备注',
]);
check(($autoEnv['envelope_job']['mode'] ?? '') === 'envelope' && ($autoEnv['envelope_job']['envelope_count'] ?? 0) === 1, '信封模式新建发卡自动生成 1 封信封');
check(($autoEnv['envelope_job']['payload']['note'] ?? '') === '自动信封备注', '自动信封任务包含备注');
$service->cancelPrintJob((int) $autoEnv['envelope_job']['id']);
$service->cancelCardOut((int) $autoEnv['cards'][0]['id']);
$saseCreate = $service->createCardsOut([
    'qsos' => [['id' => '91997', 'call' => 'W1AW', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-17']],
    'address_id' => (int) $w1['id'], 'method' => 'direct', 'print_kinds' => [],
    'create_envelope' => true, 'envelope_profile' => 'ZL', 'envelope_sase' => true, 'envelope_note' => 'SASE 创建测试',
]);
check(($saseCreate['envelope_job']['envelope_count'] ?? 0) === 2, '发卡时可直接生成含 SASE 的信封任务');
check(($saseCreate['envelope_job']['payload']['envelope']['profile']['key'] ?? '') === 'ZL', '发卡时可选择信封规格');
$service->cancelPrintJob((int) $saseCreate['envelope_job']['id']);
$service->cancelCardOut((int) $saseCreate['cards'][0]['id']);
$envelopeJob = $service->createEnvelopeJob((int) $card['id'], 'DL', false, '请勿折弯');
check($envelopeJob['mode'] === 'envelope' && $envelopeJob['envelope_name'] !== '', '生成信封打印任务');
check(($envelopeJob['payload']['envelope']['from']['postcode'] ?? '') === '100000', '信封任务包含寄件人邮编');
check(($envelopeJob['payload']['envelope']['to']['recipient'] ?? '') === 'Taro Yamada', '收件人优先使用姓名');
check(!in_array('100000', $envelopeJob['payload']['envelope']['from']['address_lines'], true), '寄件人邮编不重复出现在地址行');
check(($envelopeJob['payload']['envelope']['print_sender'] ?? false) === true, '信封默认打印寄件人地址');
$sameEnvEnvelope = $service->createBatchEnvelopeJob(array_map(static fn ($c) => (int) $c['id'], $sameEnv['cards']), 'DL');
check($sameEnvEnvelope['envelope_count'] === 1, '同信封多 QSO 只生成 1 封信封');
check((int) ($sameEnvEnvelope['payload']['envelope']['card_count'] ?? 0) === 3, '同信封信封任务标明内含 3 张卡');
$service->cancelPrintJob((int) $sameEnvEnvelope['id']);
check(($envelopeJob['payload']['note'] ?? '') === '请勿折弯', '信封自定义备注进入打印 payload');
$queue = $service->printJobsList();
check(($queue['items'][0]['queue_no'] ?? 0) === 1, '打印队列显示序号从 1 开始');
$service->cancelPrintJob((int) $envelopeJob['id']);
$cnEnvelopeAddress = $service->addressSave([
    'callsign' => 'BY1TEST', 'name' => 'CN Test', 'addr1' => '建国路 88 号', 'addr2' => '3 号楼 501',
    'addr3' => '朝阳区', 'addr4' => '100022', 'country' => 'China', 'phone' => '13800000009', 'verified' => true,
]);
$cnEnvelopeCard = $service->createCardsOut([
    'qsos' => [['id' => '91001', 'call' => 'BY1TEST', 'band' => '40m', 'mode' => 'CW', 'qso_date' => '2026-09-01']],
    'address_id' => (int) $cnEnvelopeAddress['id'], 'method' => 'direct',
    'mail_scope' => 'domestic', 'mail_type' => 'ordinary', 'print_kinds' => [],
]);
$cnEnvelopeJob = $service->createEnvelopeJob((int) $cnEnvelopeCard['cards'][0]['id'], 'ZL');
check(($cnEnvelopeJob['payload']['envelope']['domestic'] ?? false) === true, '国内信封标记正确');
check(($cnEnvelopeJob['payload']['envelope']['to']['postcode'] ?? '') === '100022', '国内信封提取收件人邮编');
check(!in_array('100022', $cnEnvelopeJob['payload']['envelope']['to']['address_lines'], true), '收件人邮编不重复出现在地址行');
check(($cnEnvelopeJob['payload']['envelope']['to']['recipient'] ?? '') === 'CN Test', '国内收件人优先使用姓名');
check(($cnEnvelopeJob['payload']['envelope']['to']['phone'] ?? '') === '13800000009', '收件人电话从地址行拆出');
check(!in_array('电话 13800000009', $cnEnvelopeJob['payload']['envelope']['to']['address_lines'], true), '收件人电话不重复出现在地址行');
check(($cnEnvelopeJob['payload']['envelope']['from']['postcode'] ?? '') === '100000', '国内信封包含寄件人邮编');
$service->cancelPrintJob((int) $cnEnvelopeJob['id']);
$service->cancelCardOut((int) $cnEnvelopeCard['cards'][0]['id']);
$emptyNameAddress = $service->addressSave([
    'callsign' => 'BY1EMPTY', 'name' => '', 'addr1' => '测试路 1 号', 'addr2' => '', 'addr3' => '测试区',
    'addr4' => '100033', 'country' => 'China', 'phone' => '',
]);
$emptyNameCard = $service->createCardsOut([
    'qsos' => [['id' => '91002', 'call' => 'BY1EMPTY', 'band' => '40m', 'mode' => 'CW', 'qso_date' => '2026-09-02']],
    'address_id' => (int) $emptyNameAddress['id'], 'method' => 'direct',
    'mail_scope' => 'domestic', 'mail_type' => 'ordinary', 'print_kinds' => [],
]);
$emptyNameJob = $service->createEnvelopeJob((int) $emptyNameCard['cards'][0]['id'], 'DL');
check(($emptyNameJob['payload']['envelope']['to']['recipient'] ?? '') === 'BY1EMPTY', '收件人姓名为空时使用呼号');
$service->cancelPrintJob((int) $emptyNameJob['id']);
$service->cancelCardOut((int) $emptyNameCard['cards'][0]['id']);
$service->settingsSave(['print_mode' => 'envelope', 'my_name' => '张三', 'my_callsign' => 'BD3RER']);
$saseJob = $service->createEnvelopeJob((int) $card['id'], 'DL', true);
$saseEnvelopes = $saseJob['payload']['envelopes'] ?? [];
check(count($saseEnvelopes) === 2, 'SASE 任务同时包含寄出信封和回邮信封');
$saseEnv = array_values(array_filter($saseEnvelopes, static fn ($e) => !empty($e['sase'])))[0] ?? [];
check(($saseEnv['sase'] ?? false) === true, 'SASE 任务标记正确');
check(($saseEnv['to']['recipient'] ?? '') === '张三', 'SASE 收件人是我的姓名');
check(($saseEnv['to']['postcode'] ?? '') === '100000', 'SASE 收件人邮编是我的邮编');
check(($saseEnv['from']['address_lines'] ?? []) === [], 'SASE 寄件人地址留空');
check(($saseEnv['print_sender'] ?? true) === false, 'SASE 不打印寄件人');
check(($saseEnvelopes[0]['to']['call'] ?? '') === (string) $card['qso_call'], 'SASE 任务保留寄出信封');
$service->cancelPrintJob((int) $saseJob['id']);
$modeCard = $service->createCardsOut([
    'qsos' => [['id' => '91003', 'call' => 'BY1TEST', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-03']],
    'address_id' => (int) $cnEnvelopeAddress['id'], 'method' => 'direct',
    'mail_scope' => 'domestic', 'mail_type' => 'ordinary', 'print_kinds' => ['dest'],
]);
check($modeCard['print_job'] === null, '信封模式创建发卡不会自动生成标签任务');
$service->cancelCardOut((int) $modeCard['cards'][0]['id']);
$batchEnv = $service->createBatchEnvelopeJob([(int) $card['id'], (int) $hkCard['cards'][0]['id']], 'DL');
check($batchEnv['envelope_count'] === 2, '批量信封任务包含两封');
$service->cancelPrintJob((int) $batchEnv['id']);
$service->settingsSave(['print_mode' => 'labels']);
$batchLabels = $service->createBatchPrintJob([(int) $card['id'], (int) $hkCard['cards'][0]['id']], ['dest'], 'L75x50');
check($batchLabels['label_count'] === 2, '批量标签任务包含两张');
$service->cancelPrintJob((int) $batchLabels['id']);
$resetLabels = $service->settingsSave(['reset_label_profiles' => true]);
check($resetLabels['labels']['default'] === 'L75x50' && count($resetLabels['labels']['profiles']) === 4, '恢复默认标签规格');
$resetEnvelopes = $service->settingsSave(['reset_envelope_profiles' => true]);
check($resetEnvelopes['envelope']['default'] === 'DL', '恢复默认信封规格');
$service->settingsSave(['language' => 'en-US']);
i18n_init($pdo);
check(t('总览') === 'Dashboard' && current_language() === 'en-US', '语言文件可切换英文');
$service->settingsSave(['language' => 'zh-CN']);
i18n_init($pdo);
$separate = $service->createCardsOut([
    'qsos' => [
        ['id' => '91010', 'call' => 'VK2XYZ', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-10'],
        ['id' => '91011', 'call' => 'VK2XYZ', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-11'],
    ],
    'address_id' => (int) $vk['id'], 'method' => 'direct',
    'mail_scope' => 'international', 'transport' => 'air', 'mail_type' => 'ordinary',
    'print_kinds' => [],
]);
$firstSeparate = $separate['cards'][0];
$secondSeparate = $separate['cards'][1];
$service->markSent((int) $firstSeparate['id'], ['sent_at' => '2026-09-10', 'sync' => false]);
$service->markSent((int) $secondSeparate['id'], ['sent_at' => '2026-09-11', 'sync' => false]);
$separateIn = $service->createCardIn([
    'card_out_id' => (int) $firstSeparate['id'], 'recv_date' => '2026-09-20',
    'method' => 'direct', 'group_batch' => true, 'group_tracking' => false, 'sync' => false,
]);
check(count($separateIn['cards_out'] ?? []) === 1, '普通同批建卡不会误关联其他信封');
check((string) $service->cardOutGet((int) $secondSeparate['id'])['status'] === 'sent', '未关联卡保持已寄出');
$service->deleteCardIn((int) $separateIn['id']);
@mkdir($root . '/data/qsl', 0777, true);
file_put_contents($root . '/data/qsl/test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
$qslTemplate = $service->saveQslTemplate([
    'image' => 'test.png', 'width_mm' => 140, 'height_mm' => 90,
    'fields' => ['call' => ['x' => 10, 'y' => 10, 'size' => 16, 'align' => 'left']],
    'widgets' => [
        ['id' => 'wcheck', 'type' => 'check', 'x' => 80, 'y' => 20, 'size' => 16, 'width' => 10, 'text' => '✓'],
        ['id' => 'wline', 'type' => 'strike', 'x' => 20, 'y' => 70, 'size' => 8, 'width' => 40, 'text' => ''],
        ['id' => 'wblock', 'type' => 'block', 'x' => 60, 'y' => 20, 'size' => 10, 'width' => 12, 'height' => 2, 'size_mm' => 2, 'text' => ''],
        ['id' => 'wfield', 'type' => 'field', 'field' => 'call', 'x' => 20, 'y' => 20, 'size' => 12, 'width' => 10, 'height' => 10, 'text' => ''],
    ],
]);
check(($qslTemplate['configured'] ?? false) === true, 'QSL 卡模板保存并可定位图片');
check(count($qslTemplate['widgets'] ?? []) === 4, 'QSL 卡模板保存对钩、删除线、黑色方块和字段副本部件');
check(($qslTemplate['widgets'][3]['field'] ?? '') === 'call', '字段副本保存字段 key');
check((float) ($qslTemplate['widgets'][2]['size_mm'] ?? 0) === 2.0, '黑色方块支持 2 mm 绝对边长');
check(array_keys($qslTemplate['fields'] ?? []) === ['call'], 'QSL 卡模板只保存按需放置的字段');
$multiTemplate = $service->saveQslTemplate([
    'image' => 'test.png', 'name' => '多 QSO 自动匹配', 'width_mm' => 140, 'height_mm' => 90,
    'multi_qso' => true, 'qso_count' => 2,
    'fields' => [],
    'widgets' => [
        ['id' => 'wcall1', 'type' => 'field', 'field' => 'call', 'qso_index' => 1, 'x' => 10, 'y' => 20, 'size' => 12, 'width' => 30, 'height' => 10, 'text' => ''],
        ['id' => 'wcall2', 'type' => 'field', 'field' => 'call', 'qso_index' => 2, 'x' => 10, 'y' => 40, 'size' => 12, 'width' => 30, 'height' => 10, 'text' => ''],
    ],
]);
check(!empty($multiTemplate['multi_qso']) && (int) $multiTemplate['qso_count'] === 2, '多 QSO 模板可保存单卡数量');
$service->settingsSave(['print_mode' => 'envelope']);
$multiOutputs = $service->createCardsOut([
    'qsos' => [
        ['id' => '93007', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-26'],
        ['id' => '93008', 'call' => 'JA1ABC', 'band' => '15m', 'mode' => 'CW', 'qso_date' => '2026-09-27'],
    ],
    'address_id' => (int) $ja['id'], 'method' => 'direct', 'multi_qso' => true,
    'print_kinds' => [], 'print_qsl' => true, 'qsl_template' => (string) $multiTemplate['id'],
    'create_envelope' => true, 'envelope_profile' => 'DL', 'envelope_sase' => true,
]);
check(count($multiOutputs['cards']) === 1 && !empty($multiOutputs['qsl_job']) && !empty($multiOutputs['envelope_job']), '多 QSO 卡可同时生成 QSL 卡和 SASE 信封任务');
$service->cancelPrintJob((int) $multiOutputs['qsl_job']['id']);
$service->cancelPrintJob((int) $multiOutputs['envelope_job']['id']);
$service->cancelCardOut((int) $multiOutputs['cards'][0]['id']);
$service->settingsSave(['print_mode' => 'labels']);
$autoMultiCard = $service->createCardsOut([
    'qsos' => [
        ['id' => '93005', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'CW', 'qso_date' => '2026-09-24'],
        ['id' => '93006', 'call' => 'JA1ABC', 'band' => '15m', 'mode' => 'CW', 'qso_date' => '2026-09-25'],
    ],
    'address_id' => (int) $ja['id'], 'method' => 'direct', 'multi_qso' => true, 'print_kinds' => [],
    'print_qsl' => true, 'qsl_template' => '',
]);
check(($autoMultiCard['qsl_job']['payload']['template']['multi_qso'] ?? false) === true, '多 QSO 卡自动匹配多 QSO 模板');
check(count($autoMultiCard['qsl_job']['payload']['cards'][0]['qsos'] ?? []) === 2, '多 QSO 打印 payload 包含两条 QSO');
check((int) ($autoMultiCard['qsl_job']['payload']['template']['widgets'][1]['qso_index'] ?? 0) === 2, '打印模板保留 QSO 序号');
$service->cancelPrintJob((int) $autoMultiCard['qsl_job']['id']);
$service->cancelCardOut((int) $autoMultiCard['cards'][0]['id']);
$timeTemplate = $service->saveQslTemplate([
    'id' => (string) $qslTemplate['id'], 'name' => 'QSL 时间字段测试', 'image' => 'test.png',
    'width_mm' => 140, 'height_mm' => 90,
    'fields' => [
        'call' => ['x' => 10, 'y' => 10, 'size' => 16, 'align' => 'left'],
        'time_on' => ['x' => 30, 'y' => 30, 'size' => 10, 'align' => 'left'],
        'time_utc' => ['x' => 30, 'y' => 36, 'size' => 9, 'align' => 'left'],
        'time_bjt' => ['x' => 60, 'y' => 36, 'size' => 9, 'align' => 'left'],
    ],
    'widgets' => [],
]);
check(!isset($timeTemplate['fields']['time_on']) && isset($timeTemplate['fields']['time_utc'], $timeTemplate['fields']['time_bjt']), '模板只保留 UTC/BJT 时间字段');
$satValues = QslCard::values([
    'qso_date' => '2026-10-12', 'qso_call' => 'JA1ABC', 'qso_mode' => 'SSB', 'qso_band' => '2m',
    'qso' => ['raw' => ['time_on' => '12:34:56', 'satname' => 'FO-29', 'uplink_freq' => 145.9, 'downlink_freq' => 435.5, 'rst_sent' => '59', 'rst_rcvd' => '59']],
]);
check($satValues['year'] === '2026' && $satValues['month'] === '10' && $satValues['day'] === '12', 'QSL 卡日期可拆分年月日');
check($satValues['sat_freq'] === "↑145.900\n↓435.500", '卫星上下行频率合成分两行');
check($satValues['sat_freq_line'] === '↑145.900 ↓435.500', '卫星上下行频率可合成一行');
$gridValues = QslCard::values(['qso_date' => '2026-10-12', 'qso_call' => 'JA1ABC', 'qso' => ['raw' => ['gridsquare' => 'om89mh']]]);
check($gridValues['grid'] === 'OM89MH', 'QSO 网格取第一条日志的网格');
$gridList = QslCard::values(['qso_date' => '2026-10-12', 'qso_call' => 'JA1ABC', 'qso' => ['raw' => ['station_gridsquare' => 'NL96,NL97,OL06,OL07']]]);
check($gridList['station_grid'] === 'NL96,NL97,OL06,OL07', '台址网格保留第一条 QSO 的完整网格数据');
$extraTime = QslCard::values([
    'qso_call' => 'JA1ABC', 'qso_date' => '2025-07-17',
    'qso' => ['qso_date' => '2025-07-17', 'raw' => ['qso_date' => '2025-07-17 13:53:00']],
]);
check(($extraTime['time_on'] ?? '') === '13:53' && ($extraTime['time_bjt'] ?? '') === '21:53', '多 QSO 快照从原始时间恢复 UTC/BJT');
$noPhantom = QslCard::qsoFieldValue(['values' => ['time_on' => '13:15', 'freq' => '145.850'], 'qsos' => [['values' => ['time_on' => '13:15']]]], 2, 'time_on');
check($noPhantom === '', '没有第 2 条 QSO 时不复制第 1 条字段');
check($satValues['freq'] === "↑145.900\n↓435.500", '卫星 QSO 的普通频率字段自动变为上下行两行');
$normalFreqValues = QslCard::values(['qso_date' => '2026-10-12', 'qso_call' => 'JA1ABC', 'qso_mode' => 'FT8', 'qso_band' => '20m', 'qso' => ['raw' => ['freq' => 14.074, 'my_gridsquare' => 'OM89']]]);
check($normalFreqValues['freq'] === '14.074' && $normalFreqValues['sat_freq'] === '', '非卫星 QSO 频率字段保持单行');
check($normalFreqValues['station_grid'] === 'OM89', 'QSL 卡包含台址网格');
$bxbSat = QslCard::values(['qso_date' => '2026-06-07', 'qso_call' => 'JA1XYZ', 'qso_mode' => 'FM', 'qso_band' => '2m', 'qso' => ['raw' => ['qso_date' => '2026-06-07 10:50:00', 'freq' => '145850000', 'freq_rx' => '436795000', 'prop_mode' => 'SAT', 'sat_name' => 'SO-50']]]);
check($bxbSat['freq'] === "↑145.850\n↓436.795", 'Wavelog 卫星 QSO 的 freq 作为上行、freq_rx 作为下行');
check($bxbSat['time_utc'] === '10:50' && $bxbSat['time_bjt'] === '18:50', 'Wavelog QSO 日期时间可回退为 UTC 时间');
$pendingValues = QslCard::values(['status' => 'printed', 'qso' => ['raw' => ['qsl_rcvd' => 'N']]]);
$repliedValues = QslCard::values(['status' => 'replied', 'qso' => ['raw' => ['qsl_rcvd' => 'Y']]]);
check($pendingValues['pse'] === 'PSE' && $pendingValues['tnx'] === '', '未收到 QSL 时 PSE 显示、TNX 透明');
check($repliedValues['pse'] === '' && $repliedValues['tnx'] === 'TNX', '已收到 QSL 时 TNX 显示、PSE 透明');
check($satValues['sat_name'] === 'FO-29', 'QSL 卡包含卫星名称');
check($satValues['time_utc'] === '12:34' && $satValues['time_bjt'] === '20:34', 'QSL 卡区分 UTC 和 BJT 时间');
$qslJob = $service->createQslJob([(int) $card['id']]);
check(($qslJob['mode'] ?? '') === 'qsl_card' && ($qslJob['qsl_count'] ?? 0) === 1, '生成 QSL 卡打印任务');
check(($qslJob['payload']['cards'][0]['values']['call'] ?? '') === 'JA1ABC', 'QSL 卡包含 Wavelog QSO 字段');
$qslJobAgain = $service->createQslJob([(int) $card['id']]);
check((int) $qslJobAgain['id'] === (int) $qslJob['id'], '重复打印 QSL 卡复用原打印任务');
$service->saveQslTemplate([
    'id' => (string) $qslTemplate['id'], 'name' => 'QSL 同步测试', 'image' => 'test.png',
    'width_mm' => 140, 'height_mm' => 90,
    'fields' => ['call' => ['x' => 10, 'y' => 10, 'size' => 16, 'align' => 'left']],
    'widgets' => [],
]);
$syncedQslJob = $service->printJobGet((int) $qslJob['id'], true);
check(($syncedQslJob['payload']['template']['name'] ?? '') === 'QSL 同步测试', '修改 QSL 模板自动同步到待打印任务');
$reprintQsl = $service->reprintPrintJob((int) $qslJob['id']);
check((int) $reprintQsl['id'] !== (int) $qslJob['id'] && ($reprintQsl['mode'] ?? '') === 'qsl_card', '重打按钮创建独立打印任务');
$removed = $service->deletePrintJobs([(int) $reprintQsl['id']]);
check(($removed['deleted'] ?? 0) === 1, '批量删除打印任务');
$service->cancelPrintJob((int) $qslJob['id']);
$ebTemplate = $service->saveEbTemplate(['id' => 'eb1', 'name' => 'EyeBall A', 'image' => 'test.png', 'width_mm' => 140, 'height_mm' => 90]);
check(($ebTemplate['configured'] ?? false) === true, 'EyeBall 卡模板单独保存');
$ebTemplate2 = $service->saveEbTemplate(['id' => 'eb2', 'name' => 'EyeBall B', 'image' => 'test.png', 'width_mm' => 100, 'height_mm' => 70]);
check(count(QslCard::ebTemplates($pdo)) >= 2, 'EyeBall 卡支持多版模板');
$eb = $service->createEbCard(['callsign' => 'JA1ABC', 'location' => 'Tokyo', 'qso_date' => '2026-10-12', 'time_on' => '12:34', 'template_id' => 'eb2']);
check(str_starts_with($eb['serial'], 'EYEBALL-'), 'EyeBall 卡生成独立编号');
check(($eb['notes'] ?? '') === 'Eyeball QSO', 'EyeBall 卡无备注时默认 Eyeball QSO');
$ebValues = QslCard::ebValues($eb);
check($ebValues['time_on'] === '12:34' && $ebValues['time_bjt'] === '20:34' && $ebValues['time_utc'] === '12:34', 'EyeBall 卡按 UTC 输入并换算 BJT');
$legacyEbValues = QslCard::ebValues(['time_on' => '12:34', 'time_utc' => '', 'notes' => '']);
check($legacyEbValues['time_utc'] === '04:34' && $legacyEbValues['time_bjt'] === '12:34', '旧 EyeBall BJT 时间兼容换算');
$ebBatch = $service->createEbCards(['callsigns' => ['BD3RER', 'JA1ABC'], 'location' => 'Beijing', 'qso_date' => '2026-10-12', 'time_on' => '13:00', 'template_id' => 'eb2']);
check(($ebBatch['count'] ?? 0) === 2 && count($ebBatch['cards'] ?? []) === 2, '批量创建 EyeBall 卡');
$ebUpdated = $service->updateEbCard((int) $eb['id'], ['callsign' => 'JA1ABC', 'location' => 'Yokohama', 'qso_date' => '2026-10-12', 'time_on' => '12:40', 'notes' => 'Edited', 'template_id' => 'eb2']);
check(($ebUpdated['location'] ?? '') === 'Yokohama' && ($ebUpdated['time_on'] ?? '') === '12:40', 'EyeBall 卡可点开修改');
$ebJob = $service->createEbPrintJob([(int) $eb['id']]);
check(($ebJob['mode'] ?? '') === 'eb_card' && ($ebJob['eb_count'] ?? 0) === 1, '生成 EyeBall 卡打印任务');
check(($ebJob['payload']['template']['id'] ?? '') === 'eb2', 'EyeBall 打印使用记录选择的模板');
$ebJobAgain = $service->createEbPrintJob([(int) $eb['id']]);
check((int) $ebJobAgain['id'] === (int) $ebJob['id'], '重复打印 EyeBall 卡复用原打印任务');
$service->cancelPrintJob((int) $ebJob['id']);
$service->deleteEbCard((int) $eb['id']);
$clearEvents = $service->clearEvents();
check(isset($clearEvents['cleared']) && (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM `event`') === 0, '管理员可一键清空审计记录');
$offsetSaved = $service->settingsSave(['print_offset_x_mm' => 1.5, 'print_offset_y_mm' => 2]);
check((string) ($offsetSaved['settings']['print_offset_x_mm'] ?? '') === '1.5' && (string) ($offsetSaved['settings']['print_offset_y_mm'] ?? '') === '2', '打印机水平/垂直微调设置保存');
$service->settingsSave(['print_offset_x_mm' => 0, 'print_offset_y_mm' => 0]);
$labelSaved = $service->settingsSave([
    'label_profile_keys' => 'L75x50,CUSTOM',
    'label_default' => 'CUSTOM',
    'lp_L75x50_name' => '75 × 50',
    'lp_L75x50_width_mm' => 75, 'lp_L75x50_height_mm' => 50, 'lp_L75x50_dpi' => 203,
    'lp_CUSTOM_name' => '自定义 80 × 40',
    'lp_CUSTOM_width_mm' => 80, 'lp_CUSTOM_height_mm' => 40, 'lp_CUSTOM_dpi' => 300,
]);
check($labelSaved['labels']['default'] === 'CUSTOM', '可新建并选择标签规格');
check((float) $labelSaved['labels']['profiles']['CUSTOM']['width_mm'] === 80.0, '标签规格尺寸保存');
check($labelSaved['geometry']['dpi'] === 300, '默认标签规格同步几何参数');
$labelJob = $service->createPrintJob([(int) $card['id']], ['dest'], 'test', 'CUSTOM');
check(($labelJob['payload']['label_profile']['key'] ?? '') === 'CUSTOM', '打印任务保存标签规格');
$service->cancelPrintJob((int) $labelJob['id']);

$themeDark = $service->settingsSave(['theme' => 'dark']);
check($themeDark['settings']['theme'] === 'dark', '可切换黑暗主题');
$themeLight = $service->settingsSave(['theme' => 'light']);
check($themeLight['settings']['theme'] === 'light', '可切回明亮主题');
$rules = Postage::defaultRules();
$rules['providers']['TEST'] = $rules['providers']['CN'];
$rules['providers']['TEST']['name'] = '测试邮政';
$providerSaved = $service->settingsSave([
    'postage_rules' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    'postage_provider' => 'TEST',
]);
check($providerSaved['postage']['active'] === 'TEST', '可扩展其他国家/测试邮资规则');
$testQuote = $service->postageQuote(['scope' => 'international', 'country' => 'Japan', 'transport' => 'air', 'mail_type' => 'ordinary', 'weight_g' => 20]);
check($testQuote['provider'] === 'TEST', '扩展规则参与计算');
$service->settingsSave(['postage_rules' => Postage::defaultRulesJson(), 'postage_provider' => 'CN']);
// 旧卡重建估算：清空邮资后按当前规则重算
$pdo->prepare('UPDATE card_out SET postage_cents = 0, postage_group = \'\', postage_provider = \'\' WHERE id = ?')->execute([(int) $card['id']]);
$recalc = $service->recalcCardPostage((int) $card['id']);
check($recalc['postage_cents'] === 500, '已有国际卡可重新估算邮资', (string) $recalc['postage_cents']);
$recalcAll = $service->recalcAllPostage();
check($recalcAll['updated'] > 0, '可批量重新估算邮资');

// settings
$saved = $service->settingsSave([
    'my_callsign' => 'BD3RER',
    'my_name' => '张三',
    'return_addr1' => '北京市朝阳区建国路 1 号',
    'return_addr2' => '100022',
    'my_country' => 'China',
    'direct_days' => '45',
    'bureau_days' => '150',
    'label_width_mm' => '75',
    'label_height_mm' => '50',
    'label_dpi' => '203',
    'print_labels' => 'both',
    'auto_sync_wavelog' => true,
    'public_base_url' => 'http://example.test/qsl',
]);
check($saved['settings']['direct_days'] === '45', '设置保存 direct_days');
check($saved['geometry']['width_px'] === 600, '75mm @203dpi = 600px', (string) $saved['geometry']['width_px']);
check($saved['settings']['my_name'] === '张三', '回邮姓名支持中文');
check($saved['settings']['return_addr1'] === '北京市朝阳区建国路 1 号', '回邮地址支持中文');
$cnJob = $service->createPrintJob([(int) $card['id']], ['reply'], 'test');
check($cnJob['payload']['labels'][0]['name'] === '张三', '中文姓名进入标签 payload');
check(in_array('北京市朝阳区建国路 1 号', $cnJob['payload']['labels'][0]['address_lines'], true), '中文地址进入标签 payload');
check($cnJob['missing_return_address'] === false, '新打印任务包含回邮地址');

$card3 = $service->cardsOutList(['limit' => 10]);
check($card3['total'] >= 3, '发卡列表返回记录');
$inList = $service->cardsInList(['limit' => 10]);
check($inList['total'] === 0, '删除后收卡列表为空', (string) $inList['total']);
$dash = $service->dashboard();
check($dash['counts']['replied'] === 0, '总览已回卡计数正确');
check($dash['counts']['returned'] === 1, '总览退信计数正确', (string) $dash['counts']['returned']);
check($dash['demo'] === true, '总览标记演示模式');
$limited = $service->accountCreate(['callsign' => 'LIMITED1', 'name' => 'Limited', 'password' => 'limited-pass-1', 'is_admin' => false, 'role' => 'operator']);
check(($limited['role'] ?? '') === 'operator', '操作员角色保存');
$_SESSION['qsl_user_id'] = (int) $limited['id'];
$_SESSION['qsl_admin'] = false;
check(Auth::canWrite($pdo) === true, '操作员可执行日常写操作');
expect_api(fn () => $service->settingsSave(['theme' => 'dark']), 403, '操作员不能修改全局设置');
$operatorAddress = $service->addressSave(['callsign' => 'OP1DEMO', 'name' => 'Operator Address', 'addr1' => '1 Operator Road', 'country' => 'China']);
$service->accountStationSave(['callsign' => 'OP1DEMO', 'name' => 'Operator Station', 'addr1' => '9 Operator Lane', 'country' => 'China', 'postcode' => '100000']);
$operatorStation = Auth::stationConfig($pdo, $config);
check($operatorStation['callsign'] === 'OP1DEMO' && $operatorStation['addr1'] === '9 Operator Lane', '操作员可修改自己的本台信息');
$service->accountPrintSave([
    'print_mode' => 'envelope', 'print_offset_x_mm' => 3.5, 'print_offset_y_mm' => -2,
    'envelope_default' => 'C5', 'env_C5_width_mm' => 230, 'env_C5_height_mm' => 165,
    'envelope_rotation' => 90, 'envelope_offset_x_mm' => 1.5, 'envelope_offset_y_mm' => -0.5,
]);
check(PrintSettings::get($pdo, 'print_mode') === 'envelope' && (float) PrintSettings::get($pdo, 'print_offset_x_mm') === 3.5, '操作员可保存自己的打印方式和偏移');
check(PrintSettings::get($pdo, 'envelope_rotation') === '90', '操作员可保存自己的信封旋转');
check((float) PrintSettings::get($pdo, 'envelope_offset_x_mm') === 1.5 && (float) PrintSettings::get($pdo, 'envelope_offset_y_mm') === -0.5, '操作员可保存独立的信封偏移');
check((Envelope::profiles($pdo)['C5']['width_mm'] ?? 0) === 230.0, '操作员可保存自己的信封规格');
$operatorTemplate = $service->saveQslTemplate([
    'name' => 'Operator Private QSL', 'image' => 'test.png', 'width_mm' => 100, 'height_mm' => 70,
    'fields' => ['call' => ['x' => 10, 'y' => 10, 'size' => 16, 'align' => 'left']], 'widgets' => [],
]);
check(isset(QslCard::templates($pdo)[$operatorTemplate['id']]) && count(QslCard::templates($pdo)) === 1, '操作员可创建自己的 QSL 模板');
$_SESSION['qsl_user_id'] = (int) $admin['id'];
$adminOperatorAddresses = $service->addressesList('OP1DEMO', true);
check(count($adminOperatorAddresses) === 1 && ($adminOperatorAddresses[0]['owner_callsign'] ?? '') === (string) $limited['callsign'], '地址簿显示录入账号呼号');
$adminStation = Auth::stationConfig($pdo, $config);
check($adminStation['callsign'] !== 'OP1DEMO', '管理员本台信息不受操作员修改影响');
check(PrintSettings::get($pdo, 'print_mode') === 'labels', '管理员打印设置不受操作员修改影响');
check(!isset(QslCard::templates($pdo)[$operatorTemplate['id']]), '管理员看不到普通用户的模板');
$_SESSION['qsl_user_id'] = (int) $limited['id'];
check(count($service->addressesList('OP1DEMO', true)) === 1, '操作员只看到自己的地址');
$_SESSION['qsl_user_id'] = (int) $admin['id'];
$_SESSION['qsl_admin'] = true;
$viewer = $service->accountCreate(['callsign' => 'VIEWER1', 'name' => 'Viewer', 'password' => 'viewer-pass-1', 'role' => 'viewer']);
check(($viewer['role'] ?? '') === 'viewer', '只读角色保存');
$systemData = $service->systemOverview();
check(($systemData['counts']['users'] ?? 0) >= 2, '管理员可打开系统管理概览');
Auth::impersonate($pdo, (int) $viewer['id']);
check(Auth::id() === (int) $viewer['id'] && Auth::role($pdo) === 'viewer' && Auth::impersonator() !== null, '管理员可一键登录普通账户');
Auth::stopImpersonate($pdo);
check(Auth::id() === (int) $admin['id'] && Auth::isAdmin($pdo) === true, '管理员可返回自己的账户');
$roleCaps = Auth::CAPABILITIES;
check(in_array('global_settings', $roleCaps['admin'], true) && !in_array('global_settings', $roleCaps['operator'], true) && in_array('view', $roleCaps['viewer'], true), '权限矩阵区分管理员/操作员/只读');
$adminRow = Db::one($pdo, 'SELECT id FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
if ($adminRow) {
    $_SESSION['qsl_user_id'] = (int) $adminRow['id'];
    Auth::setWavelog($pdo, (int) $adminRow['id'], 'https://example.test/wavelog', 'wl2_test_token');
    $perUser = Auth::wavelogConfig($pdo, $config);
    check($perUser['url'] === 'https://example.test/wavelog' && $perUser['token'] === 'wl2_test_token', '每个用户可独立保存 Wavelog 地址和 Key');
    Auth::setWavelog($pdo, (int) $adminRow['id'], '', '');
    unset($_SESSION['qsl_user_id']);
}
$_SESSION['qsl_user_id'] = (int) $viewer['id'];
check(Auth::canWrite($pdo) === false, '只读账户不能写');
check($service->cardsOutList(['limit' => 10])['total'] === 0, '只读账户看不到管理员发卡');
check($service->addressesList('', true) === [], '只读账户看不到管理员地址簿');
check($service->printJobsList(10, 0)['total'] === 0, '只读账户看不到管理员打印队列');
check($service->ebCardsList('', 10, 0)['total'] === 0, '只读账户看不到管理员 EyeBall 卡');
expect_api(fn () => $service->saveQslTemplate(['name' => 'No', 'fields' => [], 'widgets' => []]), 403, '只读账户不能创建模板');
$adminCardId = (int) ($card3['items'][0]['id'] ?? 0);
if ($adminCardId > 0) {
    expect_api(fn () => $service->cardOutGet($adminCardId), 404, '只读账户不能直接读取管理员发卡');
}
$_SESSION['qsl_user_id'] = (int) $admin['id'];
$_SESSION['qsl_admin'] = true;
$service->markReplied((int) $moCard['cards'][0]['id'], ['reply_at' => '2026-08-20', 'sync' => false]);
check((string) $service->cardOutGet((int) $moCard['cards'][0]['id'])['status'] === 'replied', '测试数据包含 replied 状态');
$allStatuses = array_unique(array_column($service->cardsOutList(['limit' => 200])['items'], 'status'));
check(count(array_intersect(['draft', 'printed', 'sent', 'replied', 'returned'], $allStatuses)) === 5, '测试数据覆盖五种有效发卡状态');

// Public self-service QSL request -> approval creates card + QSL print job
$requestAddress = ['callsign' => 'JA1ABC', 'name' => 'Taro Yamada', 'addr1' => '2-1-1 Nishishinjuku', 'addr2' => 'Shinjuku-ku', 'addr3' => '', 'addr4' => '', 'country' => 'Japan', 'postcode' => '160-0023', 'phone' => '', 'email' => '', 'notes' => 'public request test'];
$requestQsos = [['id' => 'PUBTEST-1', 'call' => 'JA1ABC', 'band' => '20m', 'mode' => 'FT8', 'qso_date' => '2026-10-12', 'sat_name' => '', 'raw' => ['time_on' => '12:34', 'rst_sent' => '-05', 'rst_rcvd' => '-10']]];
$requestTemplate = (string) array_key_first(QslCard::templates($pdo));
$pdo->prepare('INSERT INTO qsl_request (owner_user_id, token, callsign, address_json, qso_json, template_id, status, note, source_ip, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([
    (int) $admin['id'], bin2hex(random_bytes(8)), 'JA1ABC', json_encode($requestAddress), json_encode($requestQsos), $requestTemplate, 'pending', 'public request test', '127.0.0.9', now_utc(),
]);
$requestId = (int) $pdo->lastInsertId();
check((int) ($service->requestsList('pending')['items'][0]['id'] ?? 0) === $requestId, 'QSL 申请列表读取待审核记录');
$approvedRequest = $service->approveRequest($requestId);
check(($approvedRequest['status'] ?? '') === 'approved' && count($approvedRequest['card_ids'] ?? []) === 1, '审核通过后创建发卡');
check((int) ($approvedRequest['print_job_id'] ?? 0) > 0, '审核通过后加入 QSL 打印队列');
$ebTemplateId = (string) array_key_first(QslCard::ebTemplates($pdo));
$ebRequestId = 0;
if ($ebTemplateId !== '') {
    $pdo->prepare('INSERT INTO qsl_request (owner_user_id, token, callsign, kind, address_json, qso_json, template_id, eyeball_json, status, note, card_ids_json, print_job_ids_json, source_ip, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
        (int) $admin['id'], bin2hex(random_bytes(8)), 'JA1ABC', 'eyeball', json_encode($requestAddress), '[]', $ebTemplateId,
        json_encode(['callsign' => 'JA1ABC', 'location' => 'Tokyo Hamfest', 'qso_date' => '2026-12-01', 'time_on' => '19:40', 'notes' => 'eyeball public test']),
        'pending', 'eyeball public test', '[]', '[]', '127.0.0.9', now_utc(),
    ]);
    $ebRequestId = (int) $pdo->lastInsertId();
    $approvedEb = $service->approveRequest($ebRequestId);
    check(($approvedEb['kind'] ?? '') === 'eyeball' && ($approvedEb['status'] ?? '') === 'approved', 'EyeBall 申请审核通过');
    check((int) ($approvedEb['print_job_id'] ?? 0) > 0 && !empty($approvedEb['eyeball']['location']), 'EyeBall 申请创建 EyeBall 卡和打印任务');
}

// settings get does not leak token
$sg = $service->settingsGet();
check(!array_key_exists('wavelog_token', $sg), '设置接口不泄露 token');
check(isset($sg['wavelog']['token_masked']), '设置接口提供脱敏 token');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
