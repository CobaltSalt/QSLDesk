<?php
declare(strict_types=1);

$root = __DIR__;
require_once $root . '/inc/helpers.php';
require_once $root . '/inc/db.php';

$configPath = getenv('QSL_CONFIG') ?: (is_file('/etc/qsl-manager/config.php') ? '/etc/qsl-manager/config.php' : $root . '/config.php');
$alreadyInstalled = false;
if (is_file($configPath)) {
    $existing = @include $configPath;
    if (is_array($existing)) {
        try {
            $probe = Db::connect($existing);
            $count = (int) $probe->query('SELECT COUNT(*) FROM app_user')->fetchColumn();
            $alreadyInstalled = $count > 0;
        } catch (Throwable $e) {
            // 配置存在但数据库尚未建好，继续安装
        }
    }
}
if ($alreadyInstalled) {
    header('Location: index.php');
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('QSLDESK_INSTALL');
    session_set_cookie_params(['path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
}

$errors = [];
$configDir = dirname($configPath);
$configWritable = is_dir($configDir) && is_writable($configDir);
$requirements = [
    'PHP 8.2+' => version_compare(PHP_VERSION, '8.2.0', '>='),
    'curl' => extension_loaded('curl'),
    'mbstring' => extension_loaded('mbstring'),
    'session' => extension_loaded('session'),
    'json' => extension_loaded('json'),
    '配置目录可写（写 config.php）' => $configWritable,
    '至少一个数据库驱动' => extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'),
];
$driverStatus = [
    'pdo_sqlite（本地 SQLite）' => extension_loaded('pdo_sqlite'),
    'pdo_mysql（远程 MySQL/MariaDB）' => extension_loaded('pdo_mysql'),
];
$requirementsOk = !in_array(false, $requirements, true);

$defaults = [
    'app_name' => 'QSL Desk',
    'timezone' => 'UTC',
    'callsign' => '',
    'name' => '',
    'db_mode' => extension_loaded('pdo_sqlite') ? 'new' : 'mysql',
    'db_path' => $root . '/data/qsl.sqlite',
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'qsl_desk',
    'db_user' => 'qsl',
    'db_pass' => '',
    'wavelog_url' => '',
    'wavelog_token' => '',
    'public_url' => '',
];
$form = $defaults;

function install_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $requirementsOk) {
    foreach ($defaults as $key => $default) {
        $form[$key] = $key === 'db_pass' ? (string) ($_POST[$key] ?? '') : trim((string) ($_POST[$key] ?? $default));
    }
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');
    if (!hash_equals((string) $_SESSION['install_csrf'], (string) ($_POST['_csrf'] ?? ''))) {
        $errors[] = '安装会话已过期，请刷新页面重试。';
    }
    if ($form['callsign'] === '' || !valid_callsign(norm_callsign($form['callsign']))) {
        $errors[] = '管理员呼号格式不正确。';
    }
    if (strlen($password) < 8) {
        $errors[] = '管理员密码至少 8 位。';
    } elseif ($password !== $password2) {
        $errors[] = '两次密码不一致。';
    }
    if ($form['app_name'] === '') {
        $errors[] = '应用名称不能为空。';
    }
    if (!in_array($form['db_mode'], ['new', 'existing', 'mysql'], true)) {
        $errors[] = '数据库方式不正确。';
    }
    if (!in_array($form['timezone'], timezone_identifiers_list(), true)) {
        $errors[] = '时区不正确。';
    }

    $dbConfig = ['db_driver' => 'sqlite', 'db_path' => $form['db_path']];
    if ($form['db_mode'] === 'mysql') {
        if (!extension_loaded('pdo_mysql')) {
            $errors[] = 'PHP 没有启用 pdo_mysql，不能使用远程 MySQL。';
        }
        if ($form['db_port'] === '') {
            $form['db_port'] = '3306';
        }
        $form['db_port'] = (string) max(1, min((int) $form['db_port'], 65535));
        foreach (['db_host' => 'MySQL 主机', 'db_name' => '数据库名', 'db_user' => '用户名'] as $field => $label) {
            if ($form[$field] === '') {
                $errors[] = $label . '不能为空。';
            }
        }
        $dbConfig = [
            'db_driver' => 'mysql',
            'db_host' => $form['db_host'],
            'db_port' => (int) $form['db_port'],
            'db_name' => $form['db_name'],
            'db_user' => $form['db_user'],
            'db_pass' => $form['db_pass'],
        ];
        if (empty($errors)) {
            try {
                Db::connect($dbConfig);
            } catch (Throwable $e) {
                $errors[] = 'MySQL 连接失败：' . $e->getMessage();
            }
        }
    } else {
        if (!extension_loaded('pdo_sqlite')) {
            $errors[] = 'PHP 没有启用 pdo_sqlite，不能使用本地 SQLite。';
        }
        if ($form['db_path'] === '') {
            $errors[] = '请填写 SQLite 数据库文件路径。';
        }
        if ($form['db_mode'] === 'existing' && $form['db_path'] !== '' && !is_file($form['db_path'])) {
            $errors[] = '已有 SQLite 数据库文件不存在。';
        }
        if ($form['db_mode'] === 'new' && $form['db_path'] !== '') {
            $dir = dirname($form['db_path']);
            if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
                $errors[] = '无法创建数据库目录：' . $dir;
            }
        }
    }

    if (empty($errors)) {
        $adminCallsign = norm_callsign($form['callsign']);
        $config = array_merge($dbConfig, [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'password' => '',
            'login_callsign' => $adminCallsign,
            'timezone' => $form['timezone'],
            'app_name' => $form['app_name'],
            'session_days' => 7,
            'public_url' => $form['public_url'],
            'wavelog_url' => $form['wavelog_url'],
            'wavelog_token' => $form['wavelog_token'],
            'wavelog_timeout' => 15,
            'wavelog_verify_tls' => true,
            'auto_sync_wavelog' => true,
            'cookie_path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/',
        ]);
        $php = "<?php\n// QSL Desk 安装器生成；请勿放入版本库。\nreturn " . var_export($config, true) . ";\n";
        // 先写临时配置；数据库初始化成功后再原子替换。失败时不会留下
        // 一个指向半初始化数据库的 config.php。
        $configTmp = $configPath . '.tmp-' . bin2hex(random_bytes(6)) . '.php';
        if (@file_put_contents($configTmp, $php) === false) {
            @unlink($configTmp);
            $errors[] = '无法写入 config.php，请检查配置目录写权限。';
        } else {
            @chmod($configTmp, 0640);
            try {
                require_once $root . '/inc/settings.php';
                $pdo = Db::connect($config);
                Db::init($pdo, $root . '/schema.sql');
                Settings::ensure($pdo);
                Settings::setMany($pdo, [
                    'my_callsign' => $adminCallsign,
                    'my_name' => $form['name'],
                    'my_country' => 'China',
                    'theme' => 'light',
                    'postage_provider' => 'CN',
                ]);
                $now = now_utc();
                $stmt = $pdo->prepare(
                    'INSERT INTO app_user (callsign, name, password_hash, is_admin, role, wavelog_url, wavelog_token, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$adminCallsign, $form['name'], password_hash($password, PASSWORD_DEFAULT), 'admin', trim($form['wavelog_url']), trim($form['wavelog_token']), $now, $now]);
                if (!@rename($configTmp, $configPath)) {
                    @unlink($configTmp);
                    throw new RuntimeException('无法写入 config.php，请检查配置目录写权限。');
                }
                @chmod($configPath, 0640);
                header('Location: index.php?installed=1');
                exit;
            } catch (Throwable $e) {
                @unlink($configTmp);
                $errors[] = '数据库初始化失败：' . $e->getMessage();
            }
        }
    }
}
?><!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>安装 QSL Desk</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #0b1220; color: #e2e8f0; font-family: "Noto Sans SC", "Microsoft YaHei", system-ui, sans-serif; font-size: 14px; }
    .wrap { max-width: 720px; margin: 32px auto; padding: 0 16px 40px; }
    .brand { display: flex; gap: 12px; align-items: center; margin-bottom: 18px; }
    .mark { width: 48px; height: 48px; border-radius: 12px; display: grid; place-items: center; background: #111c31; color: #5eead4; font-family: monospace; font-weight: 800; }
    h1 { font-size: 22px; margin: 0; }
    .sub { color: #94a3b8; font-size: 13px; margin-top: 3px; }
    .panel { background: #111c31; border: 1px solid #243247; border-radius: 13px; padding: 20px; margin-top: 14px; }
    h2 { font-size: 14px; margin: 0 0 12px; }
    .req { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 14px; font-size: 12px; color: #94a3b8; }
    .req .ok { color: #5eead4; } .req .bad { color: #fca5a5; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .full { grid-column: 1 / -1; }
    label { display: block; font-size: 12px; color: #cbd5e1; font-weight: 700; margin-bottom: 5px; }
    input, select { width: 100%; background: #0f1a2e; color: #e5edf8; border: 1px solid #334155; border-radius: 8px; padding: 9px 10px; font: inherit; }
    .hint { color: #64748b; font-size: 11px; margin-top: 4px; line-height: 1.6; }
    .alert { background: #3b1717; border: 1px solid #7f1d1d; color: #fca5a5; border-radius: 9px; padding: 10px 12px; margin-bottom: 12px; font-size: 12.5px; }
    .btn { width: 100%; border: 0; background: #14b8a6; color: #04211d; border-radius: 9px; padding: 11px; font-weight: 800; font-size: 14px; cursor: pointer; margin-top: 14px; }
    .btn:disabled { opacity: .5; cursor: not-allowed; }
    .foot { color: #64748b; font-size: 11px; text-align: center; margin-top: 16px; line-height: 1.7; }
    @media (max-width: 560px) { .grid, .req { grid-template-columns: 1fr; } }
  </style>
</head>
<body>
<div class="wrap">
  <div class="brand"><div class="mark">QSL</div><div><h1>安装 QSL Desk</h1><div class="sub">拖到服务器目录后，填完这一页即可使用</div></div></div>

  <div class="panel">
    <h2>环境检查</h2>
    <div class="req">
      <?php foreach ($requirements as $name => $ok): ?>
        <div class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✓' : '✗' ?> <?= install_h($name) ?></div>
      <?php endforeach; ?>
    </div>
    <?php foreach ($driverStatus as $name => $ok): ?>
      <div class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✓' : '✗' ?> <?= install_h($name) ?></div>
    <?php endforeach; ?>
    <?php if (!$requirementsOk): ?><div class="hint" style="margin-top:10px">请先安装缺失的 PHP 扩展，并确保项目目录可写。</div><?php endif; ?>
  </div>

  <?php if ($errors): ?><div class="alert"><?= install_h(implode(' ', $errors)) ?></div><?php endif; ?>

  <form method="post" action="install.php">
    <input type="hidden" name="_csrf" value="<?= install_h($_SESSION['install_csrf']) ?>">
    <div class="panel">
      <h2>站点</h2>
      <div class="grid">
        <div><label>应用名称</label><input name="app_name" value="<?= install_h($form['app_name']) ?>" required></div>
        <div><label>时区</label><input name="timezone" value="<?= install_h($form['timezone']) ?>" required></div>
        <div class="full"><label>二维码外部地址（可留空自动推导）</label><input name="public_url" value="<?= install_h($form['public_url']) ?>" placeholder="https://example.com/qsl"></div>
      </div>
    </div>

    <div class="panel">
      <h2>第一个管理员账户</h2>
      <div class="grid">
        <div><label>呼号（登录账号）</label><input name="callsign" value="<?= install_h($form['callsign']) ?>" placeholder="BD3RER" required></div>
        <div><label>姓名（可空）</label><input name="name" value="<?= install_h($form['name']) ?>"></div>
        <div><label>密码（至少 8 位）</label><input type="password" name="password" required autocomplete="new-password"></div>
        <div><label>再输一次密码</label><input type="password" name="password2" required autocomplete="new-password"></div>
        <div class="full"><div class="hint">第一个账户自动是管理员，登录后可图形化创建/修改/删除其他账户，也可以改自己的密码。</div></div>
      </div>
    </div>

    <div class="panel">
      <h2>QSL 数据库</h2>
      <div class="grid">
        <div class="full"><label>数据库方式</label><select name="db_mode" id="db-mode">
          <option value="new" <?= $form['db_mode'] === 'new' ? 'selected' : '' ?><?= extension_loaded('pdo_sqlite') ? '' : ' disabled' ?>>新建本地 SQLite<?= extension_loaded('pdo_sqlite') ? '（默认）' : '（未启用 pdo_sqlite）' ?></option>
          <option value="existing" <?= $form['db_mode'] === 'existing' ? 'selected' : '' ?><?= extension_loaded('pdo_sqlite') ? '' : ' disabled' ?>>使用已有 SQLite 文件<?= extension_loaded('pdo_sqlite') ? '' : '（未启用 pdo_sqlite）' ?></option>
          <option value="mysql" <?= $form['db_mode'] === 'mysql' ? 'selected' : '' ?>>远程 MySQL / MariaDB 服务器</option>
        </select></div>
        <div class="full" data-db-group="sqlite"><label>SQLite 文件路径</label><input name="db_path" value="<?= install_h($form['db_path']) ?>">
          <div class="hint">新建时目录必须可写；已有文件会直接使用。也可以用网络挂载路径。</div></div>
        <div class="full" data-db-group="mysql">
          <div class="grid">
            <div><label>MySQL 主机</label><input name="db_host" value="<?= install_h($form['db_host']) ?>" placeholder="127.0.0.1"></div>
            <div><label>端口</label><input name="db_port" type="number" min="1" max="65535" value="<?= install_h($form['db_port']) ?>"></div>
            <div><label>数据库名</label><input name="db_name" value="<?= install_h($form['db_name']) ?>" placeholder="qsl_desk"></div>
            <div><label>用户名</label><input name="db_user" value="<?= install_h($form['db_user']) ?>" placeholder="qsl"></div>
            <div class="full"><label>密码</label><input type="password" name="db_pass" value="<?= install_h($form['db_pass']) ?>" autocomplete="new-password"></div>
          </div>
          <div class="hint">需要 PHP 的 pdo_mysql 扩展；数据库必须已存在，安装器只建表，不自动 CREATE DATABASE。支持 MySQL 8 / MariaDB 10.6+。</div>
        </div>
        <div class="full"><div class="hint">两种方式都只保存连接配置，不会把数据库文件放进项目；SQLite 默认 data/qsl.sqlite。</div></div>
      </div>
    </div>

    <div class="panel">
      <h2>Wavelog（可稍后填）</h2>
      <div class="grid">
        <div class="full"><label>Wavelog 根地址（管理员初始配置，可稍后为每个用户单独设置）</label><input name="wavelog_url" value="<?= install_h($form['wavelog_url']) ?>" placeholder="http://127.0.0.1/wavelog"></div>
        <div class="full"><label>API v2 token</label><input name="wavelog_token" value="<?= install_h($form['wavelog_token']) ?>" placeholder="wl2_...（可留空进入演示模式）"></div>
      </div>
    </div>

    <button class="btn" type="submit" <?= $requirementsOk ? '' : 'disabled' ?>>开始安装</button>
  </form>
  <div class="foot">安装完成后请删除 install.php 或保留它（安装后会自动跳转登录）。</div>
</div>
<script>
(function () {
  var mode = document.getElementById('db-mode');
  function sync() {
    var m = mode.value;
    document.querySelectorAll('[data-db-group]').forEach(function (el) {
      el.hidden = el.getAttribute('data-db-group') !== 'sqlite' ? true : (m === 'mysql');
    });
    document.querySelectorAll('[data-db-group="mysql"]').forEach(function (el) { el.hidden = m !== 'mysql'; });
    document.querySelectorAll('[data-db-group="sqlite"]').forEach(function (el) { el.hidden = m === 'mysql'; });
  }
  mode.addEventListener('change', sync);
  sync();
})();
</script>
</body>
</html>
