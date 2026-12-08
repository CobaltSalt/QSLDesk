<?php
declare(strict_types=1);
// 由 deploy/install.sh 调用；通过环境变量接收敏感值，避免 shell 引号问题。
$path = (string) getenv('QSL_CONF_PATH');
if ($path === '' || !str_starts_with($path, '/')) {
    fwrite(STDERR, "QSL_CONF_PATH 无效\n");
    exit(2);
}
$driver = strtolower((string) (getenv('QSL_DB_DRIVER') ?: 'sqlite'));
$config = [
    'db_driver' => $driver,
    'db_path' => (string) getenv('QSL_DB_PATH'),
    'db_host' => (string) (getenv('QSL_DB_HOST') ?: '127.0.0.1'),
    'db_port' => (int) (getenv('QSL_DB_PORT') ?: 3306),
    'db_name' => (string) getenv('QSL_DB_NAME'),
    'db_user' => (string) getenv('QSL_DB_USER'),
    'db_pass' => (string) getenv('QSL_DB_PASS'),
    'password_hash' => (string) getenv('QSL_PW_HASH'),
    'login_callsign' => (string) getenv('QSL_MY_CALL'),
    'password' => '',
    'timezone' => (string) (getenv('QSL_TIMEZONE') ?: 'Asia/Shanghai'),
    'app_name' => 'QSL Desk',
    'session_days' => 7,
    'public_url' => (string) getenv('QSL_PUBLIC_URL'),
    'wavelog_url' => (string) getenv('QSL_WL_URL'),
    'wavelog_token' => (string) getenv('QSL_WL_TOKEN'),
    'wavelog_timeout' => 15,
    'wavelog_verify_tls' => true,
    'auto_sync_wavelog' => true,
];
$dir = dirname($path);
if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
    fwrite(STDERR, "无法创建配置目录 {$dir}\n");
    exit(2);
}
$content = "<?php\n// 由 deploy/install.sh 生成；含密码哈希与 Wavelog token，请勿公开。\nreturn "
    . var_export($config, true) . ";\n";
if (file_put_contents($path, $content) === false) {
    fwrite(STDERR, "无法写入 {$path}\n");
    exit(2);
}
chmod($path, 0640);
echo "config written: {$path}\n";
