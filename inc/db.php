<?php
declare(strict_types=1);

/**
 * PDO subclass so every statement can pass through the small SQLite -> MySQL
 * compatibility layer below. SQLite remains the default and is unchanged.
 */
final class QslPdo extends PDO
{
    public string $qslDriver;

    public function __construct(string $driver, string $dsn, ?string $username = null, ?string $password = null, ?array $options = null)
    {
        $this->qslDriver = $driver;
        parent::__construct($dsn, $username, $password, $options ?? []);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(Db::translate($query, $this->qslDriver), $options);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec(Db::translate($statement, $this->qslDriver));
    }
}

final class Db
{
    public const SCHEMA_VERSION = 23;
    /**
     * @param string|array{db_driver?:string,db_path?:string,db_host?:string,db_port?:int|string,db_name?:string,db_user?:string,db_pass?:string} $config
     */
    public static function connect(string|array $config): PDO
    {
        if (is_string($config)) {
            $config = ['db_driver' => 'sqlite', 'db_path' => $config];
        }
        $driver = strtolower((string) ($config['db_driver'] ?? 'sqlite'));
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($driver === 'mysql') {
            $options[PDO::ATTR_TIMEOUT] = 10;
            if (!extension_loaded('pdo_mysql')) {
                throw new RuntimeException('PHP 没有启用 pdo_mysql 扩展，无法连接 MySQL/MariaDB。');
            }
            $host = trim((string) ($config['db_host'] ?? '127.0.0.1'));
            $port = max(1, min((int) ($config['db_port'] ?? 3306), 65535));
            $name = trim((string) ($config['db_name'] ?? ''));
            $user = (string) ($config['db_user'] ?? '');
            $pass = (string) ($config['db_pass'] ?? '');
            if ($host === '' || $name === '' || $user === '') {
                throw new RuntimeException('MySQL 连接信息不完整：需要主机、数据库名和用户名。');
            }
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
            if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
                $options[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = true;
            }
            $pdo = new QslPdo('mysql', $dsn, $user, $pass, $options);
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
            return $pdo;
        }

        if ($driver !== 'sqlite') {
            throw new RuntimeException("不支持的数据库驱动：{$driver}");
        }
        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('PHP 没有启用 pdo_sqlite 扩展。');
        }
        $path = (string) ($config['db_path'] ?? '');
        if ($path === '') {
            throw new RuntimeException('SQLite 数据库路径为空。');
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new RuntimeException("数据库目录不可写：{$dir}");
        }
        $pdo = new QslPdo('sqlite', 'sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('PRAGMA busy_timeout = 15000');
        return $pdo;
    }

    public static function driver(PDO $pdo): string
    {
        if ($pdo instanceof QslPdo) {
            return $pdo->qslDriver;
        }
        return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    /**
     * Tiny SQLite/MySQL compatibility translation. Keep this list explicit:
     * silently rewriting arbitrary SQL is more dangerous than a small, known set.
     */
    public static function translate(string $sql, string $driver): string
    {
        if ($driver !== 'mysql') {
            return $sql;
        }
        $sql = preg_replace('/\bINSERT\s+OR\s+IGNORE\b/i', 'INSERT IGNORE', $sql) ?? $sql;
        $sql = preg_replace('/\bINSERT\s+OR\s+REPLACE\b/i', 'REPLACE', $sql) ?? $sql;
        $sql = preg_replace(
            '/ON\s+CONFLICT\s*\([^)]*\)\s*DO\s+UPDATE\s+SET\s+`?value`?\s*=\s*excluded\.`?value`?\s*,\s*updated_at\s*=\s*excluded\.updated_at/i',
            'ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = VALUES(updated_at)',
            $sql
        ) ?? $sql;
        $sql = preg_replace(
            '/ON\s+CONFLICT\s*\([^)]*\)\s*DO\s+NOTHING/i',
            'ON DUPLICATE KEY UPDATE `key` = `key`',
            $sql
        ) ?? $sql;
        // SQLite string concatenation; only used for notes appends in this codebase.
        $sql = str_replace("notes || ?", "CONCAT(COALESCE(notes, ''), ?)", $sql);
        $sql = preg_replace('/^BEGIN\s+IMMEDIATE$/i', 'START TRANSACTION', trim($sql)) ?? $sql;
        return $sql;
    }

    public static function init(PDO $pdo, string $schemaFile): void
    {
        $driver = self::driver($pdo);
        if ($driver === 'mysql') {
            try {
                $version = (int) (self::scalar($pdo, "SELECT `value` FROM setting WHERE `key` = 'schema_version'") ?: 0);
            } catch (Throwable $e) {
                $version = 0;
            }
            if ($version >= self::SCHEMA_VERSION) {
                return;
            }
            self::initMysql($pdo, dirname($schemaFile) . '/schema.mysql.sql');
            $pdo->prepare("INSERT INTO setting (`key`, `value`, updated_at) VALUES ('schema_version', ?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = VALUES(updated_at)")
                ->execute([(string) self::SCHEMA_VERSION, now_utc()]);
            return;
        }
        $version = (int) ($pdo->query('PRAGMA user_version')->fetchColumn() ?: 0);
        if ($version >= self::SCHEMA_VERSION) {
            return;
        }
        $sql = file_get_contents($schemaFile);
        if ($sql === false) {
            throw new RuntimeException("无法读取 schema：{$schemaFile}");
        }
        $pdo->exec($sql);
        // 轻量升级：给已有库补地址手机号
        $addressColumns = array_column($pdo->query('PRAGMA table_info(address)')->fetchAll(), 'name');
        if (!in_array('phone', $addressColumns, true)) {
            $pdo->exec("ALTER TABLE address ADD COLUMN phone TEXT NOT NULL DEFAULT ''");
        }
        // 轻量升级：账户角色（管理员/操作员/只读）
        $userColumns = array_column($pdo->query('PRAGMA table_info(app_user)')->fetchAll(), 'name');
        if (!in_array('role', $userColumns, true)) {
            $pdo->exec("ALTER TABLE app_user ADD COLUMN role TEXT NOT NULL DEFAULT 'operator'");
            $pdo->exec("UPDATE app_user SET role = CASE WHEN is_admin = 1 THEN 'admin' ELSE 'operator' END");
        }
        foreach (['wavelog_url' => "TEXT NOT NULL DEFAULT ''", 'wavelog_token' => "TEXT NOT NULL DEFAULT ''"] as $column => $definition) {
            if (!in_array($column, $userColumns, true)) {
                $pdo->exec("ALTER TABLE app_user ADD COLUMN {$column} {$definition}");
            }
        }
        if (!in_array('login_alias', $userColumns, true)) {
            $pdo->exec("ALTER TABLE app_user ADD COLUMN login_alias TEXT NOT NULL DEFAULT ''");
        }
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS ux_app_user_login_alias ON app_user(login_alias) WHERE login_alias <> ''");
        foreach ([
            'station_callsign' => "TEXT NOT NULL DEFAULT ''", 'station_name' => "TEXT NOT NULL DEFAULT ''",
            'station_addr1' => "TEXT NOT NULL DEFAULT ''", 'station_addr2' => "TEXT NOT NULL DEFAULT ''",
            'station_addr3' => "TEXT NOT NULL DEFAULT ''", 'station_addr4' => "TEXT NOT NULL DEFAULT ''",
            'station_country' => "TEXT NOT NULL DEFAULT ''", 'station_postcode' => "TEXT NOT NULL DEFAULT ''", 'station_grid' => "TEXT NOT NULL DEFAULT ''",
            'print_settings_json' => "TEXT NOT NULL DEFAULT ''",
            'public_qsl_enabled' => "INTEGER NOT NULL DEFAULT 1", 'public_eyeball_enabled' => "INTEGER NOT NULL DEFAULT 0", 'public_faces_json' => "TEXT NOT NULL DEFAULT ''", 'public_qsl_notice' => "TEXT NOT NULL DEFAULT ''", 'public_eyeball_notice' => "TEXT NOT NULL DEFAULT ''", 'public_postcard_enabled' => "INTEGER NOT NULL DEFAULT 0", 'public_postcard_notice' => "TEXT NOT NULL DEFAULT ''", 'group_id' => "INTEGER NOT NULL DEFAULT 0", 'email' => "TEXT NOT NULL DEFAULT ''", 'notify_email' => "TEXT NOT NULL DEFAULT ''", 'smtp_enabled' => "INTEGER NOT NULL DEFAULT 0", 'smtp_host' => "TEXT NOT NULL DEFAULT ''", 'smtp_port' => "INTEGER NOT NULL DEFAULT 587", 'smtp_secure' => "TEXT NOT NULL DEFAULT 'tls'", 'smtp_user' => "TEXT NOT NULL DEFAULT ''", 'smtp_pass' => "TEXT NOT NULL DEFAULT ''", 'smtp_from' => "TEXT NOT NULL DEFAULT ''", 'smtp_from_name' => "TEXT NOT NULL DEFAULT 'QSL Desk'", 'invite_quota' => "INTEGER NOT NULL DEFAULT 1",
        ] as $column => $definition) {
            if (!in_array($column, $userColumns, true)) {
                $pdo->exec("ALTER TABLE app_user ADD COLUMN {$column} {$definition}");
            }
        }
        // qsl_request 后续增加的多打印任务字段
        $requestColumns = array_column($pdo->query('PRAGMA table_info(qsl_request)')->fetchAll(), 'name');
        if (!in_array('print_job_ids_json', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN print_job_ids_json TEXT NOT NULL DEFAULT '[]'");
        }
        if (!in_array('kind', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN kind TEXT NOT NULL DEFAULT 'qsl'");
        }
        if (!in_array('eyeball_json', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN eyeball_json TEXT NOT NULL DEFAULT '{}'");
        }
        if (!in_array('postcard_json', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN postcard_json TEXT NOT NULL DEFAULT '{}'");
        }
        // 初始化本台信息：管理员从旧全局设置迁移，其他账户使用登录呼号/姓名
        $adminStation = self::one($pdo, 'SELECT id, station_callsign FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
        if ($adminStation && trim((string) $adminStation['station_callsign']) === '') {
            $settingValue = static function (PDO $pdo, string $key): string {
                try {
                    return (string) (self::scalar($pdo, 'SELECT value FROM setting WHERE `key` = ?', [$key]) ?: '');
                } catch (Throwable $e) {
                    return '';
                }
            };
            $pdo->prepare('UPDATE app_user SET station_callsign=?, station_name=?, station_addr1=?, station_addr2=?, station_addr3=?, station_addr4=?, station_country=?, station_postcode=? WHERE id=?')
                ->execute([
                    $settingValue($pdo, 'my_callsign'), $settingValue($pdo, 'my_name'),
                    $settingValue($pdo, 'return_addr1'), $settingValue($pdo, 'return_addr2'),
                    $settingValue($pdo, 'return_addr3'), $settingValue($pdo, 'return_addr4'),
                    $settingValue($pdo, 'my_country'), $settingValue($pdo, 'my_postcode'),
                    (int) $adminStation['id'],
                ]);
        }
        $pdo->exec("UPDATE app_user SET station_callsign = callsign WHERE station_callsign = ''");
        $pdo->exec("UPDATE app_user SET station_name = name WHERE station_name = ''");
        // 轻量升级：所有业务数据按账户隔离
        $adminId = (int) (self::scalar($pdo, 'SELECT id FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1') ?: 0);
        $demoId = (int) (self::scalar($pdo, "SELECT id FROM app_user WHERE callsign = 'DEMO1' LIMIT 1") ?: 0);
        foreach (['address', 'card_out', 'card_in', 'eb_card', 'print_job', 'mailing_batch', 'event'] as $ownerTable) {
            $cols = array_column($pdo->query('PRAGMA table_info(' . $ownerTable . ')')->fetchAll(), 'name');
            if (!in_array('owner_user_id', $cols, true)) {
                $pdo->exec("ALTER TABLE {$ownerTable} ADD COLUMN owner_user_id INTEGER NOT NULL DEFAULT 0");
                if ($adminId > 0) {
                    $pdo->prepare("UPDATE {$ownerTable} SET owner_user_id = ? WHERE owner_user_id = 0")->execute([$adminId]);
                }
            }
        }
        if ($adminId > 0) {
            foreach (['address', 'card_out', 'card_in', 'eb_card', 'print_job', 'mailing_batch', 'event'] as $ownerTable) {
                $pdo->prepare("UPDATE {$ownerTable} SET owner_user_id = ? WHERE owner_user_id = 0")->execute([$adminId]);
            }
        }
        if ($demoId > 0) {
            $pdo->prepare("UPDATE address SET owner_user_id = ? WHERE callsign IN ('JA1DEMO','DL1DEMO','K1DEMO','BD3DEMO')")->execute([$demoId]);
            $pdo->prepare("UPDATE card_out SET owner_user_id = ? WHERE qso_ref LIKE 'DEMO-QSO-%'")->execute([$demoId]);
            $pdo->prepare("UPDATE card_in SET owner_user_id = ? WHERE notes LIKE 'DEMO%'")->execute([$demoId]);
            $pdo->prepare("UPDATE eb_card SET owner_user_id = ? WHERE notes LIKE 'DEMO%'")->execute([$demoId]);
            $pdo->prepare("UPDATE print_job SET owner_user_id = ? WHERE payload_json LIKE '%DEMO-QSO-%'")->execute([$demoId]);
            $pdo->prepare("UPDATE event SET owner_user_id = ? WHERE message LIKE '%DEMO%'")->execute([$demoId]);
        }
        // 轻量升级：EyeBall 卡片增加 UTC 时间列，并把旧 BJT 时间一次性换算为 UTC
        $ebColumns = array_column($pdo->query('PRAGMA table_info(eb_card)')->fetchAll(), 'name');
        if (!in_array('time_utc', $ebColumns, true)) {
            $pdo->exec("ALTER TABLE eb_card ADD COLUMN time_utc TEXT NOT NULL DEFAULT ''");
            $legacy = $pdo->query("SELECT id, time_on FROM eb_card WHERE time_utc = '' AND time_on <> ''")->fetchAll();
            foreach ($legacy as $row) {
                if (preg_match('/^(\d{2}):(\d{2})$/', (string) $row['time_on'], $m)) {
                    $total = ((int) $m[1] * 60 + (int) $m[2] - 480) % 1440;
                    if ($total < 0) { $total += 1440; }
                    $utc = sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
                    $pdo->prepare('UPDATE eb_card SET time_on = ?, time_utc = ? WHERE id = ?')->execute([$utc, $utc, (int) $row['id']]);
                }
            }
        }
        // 轻量升级：给已有库补发卡邮件标记列（不改旧数据）
        $columns = array_column($pdo->query('PRAGMA table_info(card_out)')->fetchAll(), 'name');
        foreach ([
            'mail_scope' => "TEXT NOT NULL DEFAULT ''",
            'mail_type' => "TEXT NOT NULL DEFAULT ''",
            'transport' => "TEXT NOT NULL DEFAULT ''",
            'receipt' => 'INTEGER NOT NULL DEFAULT 0',
            'weight_g' => 'INTEGER NOT NULL DEFAULT 20',
            'postage_cents' => 'INTEGER NOT NULL DEFAULT 0',
            'postage_group' => "TEXT NOT NULL DEFAULT ''",
            'postage_provider' => "TEXT NOT NULL DEFAULT ''",
            'same_envelope' => 'INTEGER NOT NULL DEFAULT 0',
            'extra_qsos_json' => "TEXT NOT NULL DEFAULT '[]'",
            'rmks_json' => "TEXT NOT NULL DEFAULT ''",
        ] as $column => $definition) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec("ALTER TABLE card_out ADD COLUMN {$column} {$definition}");
            }
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS ix_card_out_mail ON card_out (mail_scope, mail_type, transport)');
        $pdo->exec("UPDATE card_out SET transport = '' WHERE mail_scope = 'domestic'");
        // 兼容旧库：把单条 card_in.card_out_id 回填到多对多关联表
        $pdo->exec(
            'INSERT OR IGNORE INTO card_in_card_out (card_in_id, card_out_id, created_at)
             SELECT id, card_out_id, COALESCE(updated_at, created_at)
             FROM card_in WHERE card_out_id IS NOT NULL'
        );
        $rmksColumns = array_column($pdo->query('PRAGMA table_info(rmks_entry)')->fetchAll(), 'name');
        foreach ([
            'owner_user_id' => 'INTEGER NOT NULL DEFAULT 0',
            'calendar' => "TEXT NOT NULL DEFAULT 'solar'",
            'start_month' => 'INTEGER NOT NULL DEFAULT 0',
            'start_day' => 'INTEGER NOT NULL DEFAULT 0',
            'end_month' => 'INTEGER NOT NULL DEFAULT 0',
            'end_day' => 'INTEGER NOT NULL DEFAULT 0',
        ] as $column => $definition) {
            if (!in_array($column, $rmksColumns, true)) {
                $pdo->exec("ALTER TABLE rmks_entry ADD COLUMN {$column} {$definition}");
            }
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS ix_rmks_owner ON rmks_entry (owner_user_id, enabled)');
        $pdo->exec("DELETE FROM print_job WHERE status = 'cancelled'");
        $pdo->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
    }

    private static function initMysql(PDO $pdo, string $mysqlSchemaFile): void
    {
        $sql = file_get_contents($mysqlSchemaFile);
        if ($sql === false) {
            throw new RuntimeException("无法读取 MySQL schema：{$mysqlSchemaFile}");
        }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
        }
        $userColumns = array_column($pdo->query('SHOW COLUMNS FROM app_user')->fetchAll(), 'Field');
        if (!in_array('role', $userColumns, true)) {
            $pdo->exec("ALTER TABLE app_user ADD COLUMN role VARCHAR(16) NOT NULL DEFAULT 'operator'");
            $pdo->exec("UPDATE app_user SET role = CASE WHEN is_admin = 1 THEN 'admin' ELSE 'operator' END");
        }
        foreach (['wavelog_url' => "VARCHAR(255) NOT NULL DEFAULT ''", 'wavelog_token' => "VARCHAR(255) NOT NULL DEFAULT ''"] as $column => $definition) {
            if (!in_array($column, $userColumns, true)) {
                $pdo->exec("ALTER TABLE app_user ADD COLUMN {$column} {$definition}");
            }
        }
        if (!in_array('login_alias', $userColumns, true)) {
            $pdo->exec("ALTER TABLE app_user ADD COLUMN login_alias VARCHAR(64) NOT NULL DEFAULT ''");
        }
        foreach ([
            'station_callsign' => "VARCHAR(64) NOT NULL DEFAULT ''", 'station_name' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'station_addr1' => "VARCHAR(255) NOT NULL DEFAULT ''", 'station_addr2' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'station_addr3' => "VARCHAR(255) NOT NULL DEFAULT ''", 'station_addr4' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'station_country' => "VARCHAR(100) NOT NULL DEFAULT ''", 'station_postcode' => "VARCHAR(40) NOT NULL DEFAULT ''", 'station_grid' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'print_settings_json' => "TEXT NULL",
            'public_qsl_enabled' => "TINYINT NOT NULL DEFAULT 1", 'public_eyeball_enabled' => "TINYINT NOT NULL DEFAULT 0", 'public_faces_json' => "LONGTEXT NULL", 'public_qsl_notice' => "LONGTEXT NULL", 'public_eyeball_notice' => "LONGTEXT NULL", 'public_postcard_enabled' => "TINYINT NOT NULL DEFAULT 0", 'public_postcard_notice' => "LONGTEXT NULL", 'group_id' => "BIGINT NOT NULL DEFAULT 0", 'email' => "VARCHAR(255) NOT NULL DEFAULT ''", 'notify_email' => "VARCHAR(255) NOT NULL DEFAULT ''", 'smtp_enabled' => "TINYINT NOT NULL DEFAULT 0", 'smtp_host' => "VARCHAR(255) NOT NULL DEFAULT ''", 'smtp_port' => "INT NOT NULL DEFAULT 587", 'smtp_secure' => "VARCHAR(16) NOT NULL DEFAULT 'tls'", 'smtp_user' => "VARCHAR(255) NOT NULL DEFAULT ''", 'smtp_pass' => "VARCHAR(255) NOT NULL DEFAULT ''", 'smtp_from' => "VARCHAR(255) NOT NULL DEFAULT ''", 'smtp_from_name' => "VARCHAR(255) NOT NULL DEFAULT 'QSL Desk'", 'invite_quota' => "INT NOT NULL DEFAULT 1",
        ] as $column => $definition) {
            if (!in_array($column, $userColumns, true)) {
                $pdo->exec("ALTER TABLE app_user ADD COLUMN {$column} {$definition}");
            }
        }
        $requestColumns = array_column($pdo->query('SHOW COLUMNS FROM qsl_request')->fetchAll(), 'Field');
        if (!in_array('print_job_ids_json', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN print_job_ids_json TEXT NULL");
        }
        if (!in_array('kind', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN kind VARCHAR(16) NOT NULL DEFAULT 'qsl'");
        }
        if (!in_array('eyeball_json', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN eyeball_json LONGTEXT NULL");
        }
        if (!in_array('postcard_json', $requestColumns, true)) {
            $pdo->exec("ALTER TABLE qsl_request ADD COLUMN postcard_json LONGTEXT NULL");
        }
        $adminStation = self::one($pdo, 'SELECT id, station_callsign FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1');
        if ($adminStation && trim((string) $adminStation['station_callsign']) === '') {
            $settingValue = static function (PDO $pdo, string $key): string {
                try {
                    return (string) (self::scalar($pdo, 'SELECT value FROM setting WHERE `key` = ?', [$key]) ?: '');
                } catch (Throwable $e) {
                    return '';
                }
            };
            $pdo->prepare('UPDATE app_user SET station_callsign=?, station_name=?, station_addr1=?, station_addr2=?, station_addr3=?, station_addr4=?, station_country=?, station_postcode=? WHERE id=?')
                ->execute([
                    $settingValue($pdo, 'my_callsign'), $settingValue($pdo, 'my_name'),
                    $settingValue($pdo, 'return_addr1'), $settingValue($pdo, 'return_addr2'),
                    $settingValue($pdo, 'return_addr3'), $settingValue($pdo, 'return_addr4'),
                    $settingValue($pdo, 'my_country'), $settingValue($pdo, 'my_postcode'),
                    (int) $adminStation['id'],
                ]);
        }
        $pdo->exec("UPDATE app_user SET station_callsign = callsign WHERE station_callsign = ''");
        $pdo->exec("UPDATE app_user SET station_name = name WHERE station_name = ''");
        $addressColumns = array_column($pdo->query('SHOW COLUMNS FROM address')->fetchAll(), 'Field');
        if (!in_array('phone', $addressColumns, true)) {
            $pdo->exec("ALTER TABLE address ADD COLUMN phone VARCHAR(60) NOT NULL DEFAULT ''");
        }
        $adminId = (int) (self::scalar($pdo, 'SELECT id FROM app_user WHERE is_admin = 1 ORDER BY id LIMIT 1') ?: 0);
        $demoId = (int) (self::scalar($pdo, "SELECT id FROM app_user WHERE callsign = 'DEMO1' LIMIT 1") ?: 0);
        foreach (['address', 'card_out', 'card_in', 'eb_card', 'print_job', 'mailing_batch', 'event'] as $ownerTable) {
            $cols = array_column($pdo->query('SHOW COLUMNS FROM `' . $ownerTable . '`')->fetchAll(), 'Field');
            if (!in_array('owner_user_id', $cols, true)) {
                $pdo->exec("ALTER TABLE `{$ownerTable}` ADD COLUMN owner_user_id BIGINT NOT NULL DEFAULT 0");
                if ($adminId > 0) {
                    $pdo->prepare("UPDATE `{$ownerTable}` SET owner_user_id = ? WHERE owner_user_id = 0")->execute([$adminId]);
                }
            }
        }
        if ($adminId > 0) {
            foreach (['address', 'card_out', 'card_in', 'eb_card', 'print_job', 'mailing_batch', 'event'] as $ownerTable) {
                $pdo->prepare("UPDATE `{$ownerTable}` SET owner_user_id = ? WHERE owner_user_id = 0")->execute([$adminId]);
            }
        }
        if ($demoId > 0) {
            $pdo->prepare("UPDATE address SET owner_user_id = ? WHERE callsign IN ('JA1DEMO','DL1DEMO','K1DEMO','BD3DEMO')")->execute([$demoId]);
            $pdo->prepare("UPDATE card_out SET owner_user_id = ? WHERE qso_ref LIKE 'DEMO-QSO-%'")->execute([$demoId]);
            $pdo->prepare("UPDATE card_in SET owner_user_id = ? WHERE notes LIKE 'DEMO%'")->execute([$demoId]);
            $pdo->prepare("UPDATE eb_card SET owner_user_id = ? WHERE notes LIKE 'DEMO%'")->execute([$demoId]);
            $pdo->prepare("UPDATE print_job SET owner_user_id = ? WHERE payload_json LIKE '%DEMO-QSO-%'")->execute([$demoId]);
            $pdo->prepare("UPDATE event SET owner_user_id = ? WHERE message LIKE '%DEMO%'")->execute([$demoId]);
        }
        $ebColumns = array_column($pdo->query('SHOW COLUMNS FROM eb_card')->fetchAll(), 'Field');
        if (!in_array('time_utc', $ebColumns, true)) {
            $pdo->exec("ALTER TABLE eb_card ADD COLUMN time_utc VARCHAR(20) NOT NULL DEFAULT ''");
            $legacy = $pdo->query("SELECT id, time_on FROM eb_card WHERE time_utc = '' AND time_on <> ''")->fetchAll();
            foreach ($legacy as $row) {
                if (preg_match('/^(\d{2}):(\d{2})$/', (string) $row['time_on'], $m)) {
                    $total = ((int) $m[1] * 60 + (int) $m[2] - 480) % 1440;
                    if ($total < 0) { $total += 1440; }
                    $utc = sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
                    $pdo->prepare('UPDATE eb_card SET time_on = ?, time_utc = ? WHERE id = ?')->execute([$utc, $utc, (int) $row['id']]);
                }
            }
        }
        $rmksColumns = array_column($pdo->query('SHOW COLUMNS FROM rmks_entry')->fetchAll(), 'Field');
        foreach ([
            'owner_user_id' => 'BIGINT NOT NULL DEFAULT 0',
            'calendar' => "VARCHAR(16) NOT NULL DEFAULT 'solar'",
            'start_month' => 'INT NOT NULL DEFAULT 0',
            'start_day' => 'INT NOT NULL DEFAULT 0',
            'end_month' => 'INT NOT NULL DEFAULT 0',
            'end_day' => 'INT NOT NULL DEFAULT 0',
        ] as $column => $definition) {
            if (!in_array($column, $rmksColumns, true)) {
                $pdo->exec("ALTER TABLE rmks_entry ADD COLUMN {$column} {$definition}");
            }
        }
        $rmksIndex = self::scalar(
            $pdo,
            "SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'rmks_entry' AND index_name = 'ix_rmks_owner'"
        );
        if ((int) $rmksIndex === 0) {
            $pdo->exec('CREATE INDEX ix_rmks_owner ON rmks_entry (owner_user_id, enabled)');
        }
        $columns = array_column($pdo->query('SHOW COLUMNS FROM card_out')->fetchAll(), 'Field');
        foreach ([
            'mail_scope' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'mail_type' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'transport' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'receipt' => 'TINYINT NOT NULL DEFAULT 0',
            'weight_g' => 'INT NOT NULL DEFAULT 20',
            'postage_cents' => 'INT NOT NULL DEFAULT 0',
            'postage_group' => "VARCHAR(100) NOT NULL DEFAULT ''",
            'postage_provider' => "VARCHAR(32) NOT NULL DEFAULT ''",
            'same_envelope' => 'TINYINT NOT NULL DEFAULT 0',
            'extra_qsos_json' => "LONGTEXT NULL",
            'rmks_json' => "LONGTEXT NULL",
        ] as $column => $definition) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec("ALTER TABLE card_out ADD COLUMN {$column} {$definition}");
            }
        }
        $index = self::scalar(
            $pdo,
            "SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'card_out' AND index_name = 'ix_card_out_mail'"
        );
        if ((int) $index === 0) {
            $pdo->exec('CREATE INDEX ix_card_out_mail ON card_out (mail_scope, mail_type, transport)');
        }
        $pdo->exec("UPDATE card_out SET transport = '' WHERE mail_scope = 'domestic'");
        $pdo->exec(
            'INSERT IGNORE INTO card_in_card_out (card_in_id, card_out_id, created_at)
             SELECT id, card_out_id, COALESCE(updated_at, created_at)
             FROM card_in WHERE card_out_id IS NOT NULL'
        );
        $pdo->exec("DELETE FROM print_job WHERE status = 'cancelled'");
    }

    /** @template T @param callable(PDO):T $fn @return T */
    public static function tx(PDO $pdo, callable $fn): mixed
    {
        if (self::driver($pdo) === 'mysql') {
            $pdo->beginTransaction();
            try {
                $result = $fn($pdo);
                $pdo->commit();
                return $result;
            } catch (Throwable $e) {
                try {
                    $pdo->rollBack();
                } catch (Throwable) {
                    // ignore rollback errors
                }
                throw $e;
            }
        }
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $fn($pdo);
            $pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
                // ignore rollback errors
            }
            throw $e;
        }
    }

    public static function one(PDO $pdo, string $sql, array $params = []): ?array
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function all(PDO $pdo, string $sql, array $params = []): array
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function scalar(PDO $pdo, string $sql, array $params = []): mixed
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public static function addEvent(PDO $pdo, string $kind, string $message, string $entity = '', string|int $entityId = '', array $data = []): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO `event` (owner_user_id, ts, kind, entity, entity_id, message, data_json) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) ($_SESSION['qsl_user_id'] ?? 0),
            now_utc(),
            $kind,
            $entity,
            (string) $entityId,
            $message,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
}
