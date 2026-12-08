<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$configPath = getenv('QSL_CONFIG') ?: (is_file('/etc/qsl-manager/config.php')
    ? '/etc/qsl-manager/config.php'
    : $root . '/config.php');

if (!is_file($configPath)) {
    if (PHP_SAPI !== 'cli' && !defined('QSL_TEST')) {
        header('Location: install.php');
        exit;
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "QSL Desk 尚未配置。\n请打开 install.php 完成安装。\n";
    exit;
}

/** @var array $config */
$config = require $configPath;
$config = array_merge([
    'db_driver' => 'sqlite',
    'db_path' => $root . '/data/qsl.sqlite',
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',
    'password_hash' => '',
    'password' => '',
    'timezone' => 'UTC',
    'app_name' => 'QSL Desk',
    'session_days' => 7,
    'public_url' => '',
    'wavelog_url' => '',
    'wavelog_token' => '',
    'wavelog_timeout' => 15,
    'wavelog_verify_tls' => true,
    'auto_sync_wavelog' => true,
    'demo' => false,
], $config);

date_default_timezone_set((string) $config['timezone']);

if (PHP_SAPI !== 'cli' && !defined('QSL_TEST') && !getenv('QSL_DEBUG')) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require_once $root . '/inc/helpers.php';
require_once $root . '/inc/db.php';
require_once $root . '/inc/settings.php';
require_once $root . '/inc/i18n.php';
require_once $root . '/inc/envelope.php';
require_once $root . '/inc/label_profile.php';
require_once $root . '/inc/print_settings.php';
require_once $root . '/inc/fonts.php';
require_once $root . '/inc/qsl_card.php';
require_once $root . '/inc/auth.php';
require_once $root . '/inc/postcard_template.php';
require_once $root . '/inc/template_repository.php';
require_once $root . '/inc/wavelog.php';
require_once $root . '/inc/demo.php';
require_once $root . '/inc/postage.php';
require_once $root . '/inc/chinese_calendar.php';
require_once $root . '/inc/rmks.php';
require_once $root . '/inc/services.php';
require_once $root . '/inc/public_request.php';
require_once $root . '/inc/mailer.php';

if (PHP_SAPI !== 'cli') {
    $cspNonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    if (!defined('CSP_NONCE')) {
        define('CSP_NONCE', $cspNonce);
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-{$cspNonce}'; connect-src 'self'; font-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if (!headers_sent()) {
        header('Cache-Control: no-store, max-age=0');
    }
    Auth::start($config);
}

try {
    $pdo = Db::connect($config);
    Db::init($pdo, $root . '/schema.sql');
    RmksLibrary::seedDefaults($pdo);
        RmksLibrary::migrateLegacy($pdo);
        Settings::ensure($pdo);
    i18n_init($pdo);
    Auth::ensureAdmin($pdo, $config);
    Auth::ensureWavelogMigration($pdo, $config);
    QslCard::migrateTemplateOwners($pdo);
    TemplateRepository::migrate($pdo);
    if (Settings::get($pdo, 'cancelled_cleanup_v1') !== '1') {
        $pdo->exec("DELETE FROM card_in_card_out WHERE card_out_id IN (SELECT id FROM card_out WHERE status = 'cancelled')");
        $pdo->exec("DELETE FROM mailing_batch_card WHERE card_out_id IN (SELECT id FROM card_out WHERE status = 'cancelled')");
        $pdo->exec("DELETE FROM print_job WHERE status = 'cancelled'");
        $pdo->exec("DELETE FROM card_out WHERE status = 'cancelled'");
        Settings::setMany($pdo, ['cancelled_cleanup_v1' => '1']);
    }
    if (make_wavelog($config) instanceof DemoWavelog
        && (int) Db::scalar($pdo, 'SELECT COUNT(*) FROM address') === 0) {
        $owner = (int) (Db::scalar($pdo, 'SELECT id FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1') ?: 0);
        seed_demo_addresses($pdo, $owner);
    }
} catch (Throwable $e) {
    error_log('[qsl-desk] ' . $e->getMessage());
    if (defined('QSL_API')) {
        json_err(500, 'database_error', '数据库不可用，请检查 data 目录权限或 QSL_CONFIG');
    }
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>QSL Desk</title>';
    echo '<div style="font-family:system-ui;max-width:640px;margin:80px auto;line-height:1.7">';
    echo '<h1>QSL Desk 无法启动</h1><p>数据库不可用：' . h($e->getMessage()) . '</p>';
    echo '<p>请检查 <code>config.php</code> 里的数据库配置（<code>db_driver</code> / <code>db_path</code> 或 MySQL 连接），以及 SQLite 目录是否可被 PHP 进程写入。</p></div>';
    exit;
}
