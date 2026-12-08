<?php
declare(strict_types=1);

$configArg = null;
$callArg = '';
foreach ($argv ?? [] as $i => $arg) {
    if ($arg === '--config' && isset($argv[$i + 1])) {
        $configArg = $argv[$i + 1];
    }
    if ($arg === '--callsign' && isset($argv[$i + 1])) {
        $callArg = $argv[$i + 1];
    }
}
if ($configArg) {
    putenv('QSL_CONFIG=' . $configArg);
}

require dirname(__DIR__) . '/inc/bootstrap.php';

$myCall = norm_callsign($callArg !== '' ? $callArg : (string) (getenv('QSL_MY_CALL') ?: ''));
if ($myCall !== '' && valid_callsign($myCall)) {
    Settings::setMany($pdo, ['my_callsign' => $myCall]);
}
$dbLabel = (($config['db_driver'] ?? 'sqlite') === 'mysql')
    ? 'mysql://' . ($config['db_user'] ?? '') . '@' . ($config['db_host'] ?? '') . ':' . ($config['db_port'] ?? 3306) . '/' . ($config['db_name'] ?? '')
    : (string) $config['db_path'];
$demo = make_wavelog($config) instanceof DemoWavelog;
$counts = [
    'address' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM address'),
    'card_out' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM card_out'),
    'card_in' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM card_in'),
    'print_job' => (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM print_job'),
];

echo "QSL Desk 初始化完成\n";
echo "  数据库: {$dbLabel}\n";
echo "  模式:   " . ($demo ? '演示数据（未配置 Wavelog）' : 'Wavelog API') . "\n";
echo "  地址:   {$counts['address']}\n";
echo "  发卡:   {$counts['card_out']}\n";
echo "  收卡:   {$counts['card_in']}\n";
echo "  打印:   {$counts['print_job']}\n";
if ($demo) {
    echo "\n提示：在 config.php 填入 wavelog_url 与 wavelog_token 后即可使用真实日志。\n";
}
