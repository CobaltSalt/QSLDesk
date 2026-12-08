<?php
declare(strict_types=1);
// SQLite: VACUUM INTO；MySQL: mysqldump --single-transaction。
// 可由 cron 以 www-data 运行。
$configArg = null;
foreach ($argv ?? [] as $i => $arg) {
    if ($arg === '--config' && isset($argv[$i + 1])) {
        $configArg = $argv[$i + 1];
    }
}
if ($configArg) {
    putenv('QSL_CONFIG=' . $configArg);
}
require dirname(__DIR__) . '/inc/bootstrap.php';

$driver = Db::driver($pdo);
$backupDir = getenv('QSL_BACKUP_DIR') ?: dirname(__DIR__) . '/data/backups';
@mkdir($backupDir, 0750, true);
if (!is_dir($backupDir) || !is_writable($backupDir)) {
    fwrite(STDERR, "备份目录不可写：{$backupDir}\n");
    exit(2);
}

if ($driver === 'mysql') {
    $dump = trim((string) shell_exec('command -v mysqldump 2>/dev/null'));
    if ($dump === '') {
        fwrite(STDERR, "MySQL 备份需要 mysqldump，但系统里找不到。\n");
        exit(2);
    }
    $file = $backupDir . '/qsl-' . date('Ymd-His') . '.sql';
    $cmd = [
        $dump,
        '--host=' . (string) ($config['db_host'] ?? '127.0.0.1'),
        '--port=' . (string) ($config['db_port'] ?? 3306),
        '--user=' . (string) ($config['db_user'] ?? ''),
        '--single-transaction', '--quick', '--no-tablespaces', '--default-character-set=utf8mb4',
        (string) ($config['db_name'] ?? ''),
    ];
    $env = getenv();
    $env['MYSQL_PWD'] = (string) ($config['db_pass'] ?? '');
    $proc = proc_open($cmd, [1 => ['file', $file, 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($proc)) {
        fwrite(STDERR, "无法启动 mysqldump。\n");
        exit(2);
    }
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) {
        @unlink($file);
        fwrite(STDERR, "mysqldump 失败：{$stderr}\n");
        exit(2);
    }
    @chmod($file, 0640);
    echo "backup: {$file}\n";
} else {
    $file = $backupDir . '/qsl-' . date('Ymd-His') . '.sqlite';
    $pdo->exec('VACUUM INTO ' . $pdo->quote($file));
    @chmod($file, 0640);
    echo "backup: {$file}\n";
}

$files = array_merge(glob($backupDir . '/qsl-*.sqlite') ?: [], glob($backupDir . '/qsl-*.sql') ?: []);
usort($files, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
foreach (array_slice($files, 30) as $old) {
    @unlink($old);
}
