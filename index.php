<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$loginError = '';
$scan = normalize_scan_code((string) ($_GET['scan'] ?? ($_POST['scan'] ?? '')));
$postAction = (string) ($_POST['action'] ?? '');
$assetVersion = static fn (string $file): string => (string) @filemtime(__DIR__ . '/' . $file);
$appVersion = $assetVersion('assets/app.js');
$cssVersion = $assetVersion('assets/app.css');
$qrVersion = $assetVersion('assets/qrcode.js');
$guideVersion = $assetVersion('assets/guide.js');
$chunkVersions = [];
foreach (['out', 'in', 'print', 'settings', 'admin'] as $chunk) {
    $chunkVersions[$chunk] = $assetVersion('assets/app-' . $chunk . '.js');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $postAction === 'login') {
    try {
        check_csrf();
        $account = (string) ($_POST['callsign'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if (Auth::login($pdo, $config, $account, $password, client_ip())) {
            $target = 'index.php' . ($scan ? '?scan=' . rawurlencode($scan) : '');
            header('Location: ' . $target);
            exit;
        }
        $loginError = t('账号、呼号或别名与密码不匹配');
    } catch (ApiException $e) {
        $loginError = $e->getMessage();
    }
}

if (!Auth::check()) {
    $csrf = csrf_token();
    ?><!doctype html>
<html lang="<?= h(current_language()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h(t('登录')) ?> · <?= h((string) $config['app_name']) ?></title>
  <link rel="stylesheet" href="assets/app.css?v=<?= h($cssVersion) ?>">
</head>
<body class="login-page">
  <main class="login-card">
    <div class="login-brand">
      <span class="brand-mark">QSL</span>
      <div>
        <h1><?= h((string) $config['app_name']) ?></h1>
        <p><?= h(t('Wavelog 纸质 QSL 收发管理')) ?></p>
      </div>
    </div>
    <?php if ($loginError !== ''): ?>
      <div class="alert alert-error"><?= h($loginError) ?></div>
    <?php endif; ?>
    <form method="post" action="index.php" class="login-form" autocomplete="on">
      <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="login">
      <?php if ($scan): ?><input type="hidden" name="scan" value="<?= h($scan) ?>"><?php endif; ?>
      <label for="callsign"><?= h(t('账号 / 呼号 / 别名')) ?></label>
      <input id="callsign" name="callsign" type="text" inputmode="text" autocomplete="username" placeholder="<?= h(t('呼号或登录别名')) ?>" autocapitalize="none" spellcheck="false" required autofocus>
      <label for="password"><?= h(t('密码')) ?></label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="btn btn-primary btn-block" type="submit"><?= h(t('登录')) ?></button>
    </form>
    <p class="login-foot">
      <?php if ((string) Settings::get($pdo, 'registration_enabled') === '1'): ?><a href="register.php">注册账户</a> · <?php endif; ?>
      Copyright BD3RER 2026
    </p>
  </main>
</body>
</html>
    <?php
    exit;
}

$csrf = csrf_token();
$today = today();
$demo = make_wavelog(Auth::wavelogConfig($pdo, $config)) instanceof DemoWavelog;
$callsign = Settings::get($pdo, 'my_callsign');
$accountUser = Auth::user($pdo);
$accountCallsign = (string) ($accountUser['callsign'] ?? $callsign);
$currentStation = Auth::stationConfig($pdo, $config);
if (trim((string) ($currentStation['callsign'] ?? '')) !== '') {
    $callsign = (string) $currentStation['callsign'];
}
$printLabels = PrintSettings::get($pdo, 'print_labels');
$printMode = PrintSettings::get($pdo, 'print_mode') === 'envelope' ? 'envelope' : 'labels';
$envelopeProfiles = Envelope::profiles($pdo);
$envelopeDefault = Envelope::defaultKey($pdo);
$qslTemplates = [];
foreach (QslCard::templates($pdo) as $id => $template) {
    $summary = QslCard::templateSummary($template);
    if (!empty($summary['configured'])) {
        $qslTemplates[] = ['id' => $id, 'name' => $summary['name'], 'multi_qso' => !empty($summary['multi_qso']), 'qso_count' => (int) ($summary['qso_count'] ?? 1)];
    }
}
$qslDefault = QslCard::defaultId($pdo);
$ebTemplates = [];
foreach (QslCard::ebTemplates($pdo) as $id => $template) {
    $summary = QslCard::ebTemplateSummary($template);
    if (!empty($summary['configured'])) {
        $ebTemplates[] = ['id' => $id, 'name' => $summary['name']];
    }
}
$ebDefault = QslCard::ebDefaultId($pdo);
$currentRole = Auth::role($pdo);
$canWrite = Auth::canWrite($pdo);
$nowTime = gmdate('H:i');
$todayUtc = gmdate('Y-m-d');
$theme = Settings::get($pdo, 'theme');
$impersonator = Auth::impersonator();
$effectiveBase = trim(Settings::get($pdo, 'public_base_url')) ?: public_base($config);
?><!doctype html>
<html lang="<?= h(current_language()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h((string) $config['app_name']) ?> · <?= h($callsign) ?></title>
  <link rel="stylesheet" href="assets/app.css?v=<?= h($cssVersion) ?>">
</head>
<body class="app-page" data-csrf="<?= h($csrf) ?>" data-demo="<?= $demo ? '1' : '0' ?>"
      data-callsign="<?= h($callsign) ?>" data-account-callsign="<?= h($accountCallsign) ?>" data-version="0.1.0" data-asset-version="<?= h($appVersion) ?>"
      data-base="<?= h($effectiveBase) ?>" data-print-labels="<?= h($printLabels) ?>" data-print-mode="<?= h($printMode) ?>" data-envelope-profiles="<?= h(json_encode($envelopeProfiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-envelope-default="<?= h($envelopeDefault) ?>" data-qsl-templates="<?= h(json_encode($qslTemplates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-qsl-default="<?= h($qslDefault) ?>" data-eb-templates="<?= h(json_encode($ebTemplates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-eb-default="<?= h($ebDefault) ?>" data-role="<?= h($currentRole) ?>" data-can-write="<?= $canWrite ? '1' : '0' ?>" data-theme="<?= h($theme) ?>" data-scan="<?= h($scan ?? '') ?>" data-today="<?= h($today) ?>" data-today-utc="<?= h($todayUtc) ?>" data-now-time="<?= h($nowTime) ?>" data-guide-version="<?= h($guideVersion) ?>" data-chunk-versions="<?= h(json_encode($chunkVersions, JSON_UNESCAPED_SLASHES)) ?>" data-lang="<?= h(current_language()) ?>" data-i18n="<?= h(json_encode(i18n_messages(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
  <?php if ($impersonator): ?>
    <div class="impersonation-banner">
      <span>管理员 <strong><?= h((string) ($impersonator['callsign'] ?? '')) ?></strong> 正在以 <?= h($accountCallsign) ?> 身份浏览</span>
      <button class="btn btn-sm" type="button" id="stop-impersonate">返回管理员</button>
    </div>
  <?php endif; ?>
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <span class="brand-mark">QSL</span>
      <div>
        <strong>QSL Desk</strong>
        <span><?= h($accountCallsign) ?> · <?= h($currentRole === 'admin' ? '管理员' : ($currentRole === 'viewer' ? '只读' : '操作员')) ?></span>
      </div>
    </div>
    <nav class="nav" aria-label="主导航">
      <div class="nav-group-title">工作台</div>
      <a href="#/dashboard" data-nav="dashboard" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h8v8H3zM13 3h8v5h-8zM13 10h8v11h-8zM3 13h8v8H3z"/></svg><?= h(t('总览')) ?></a>
      <div class="nav-group-title">收发管理</div>
      <a href="#/out" data-nav="out" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v14H3zM3 6l9 7 9-7"/></svg><?= h(t('发卡记录')) ?></a>
      <a href="#/in" data-nav="in" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/></svg><?= h(t('收卡登记')) ?></a>
      <a href="#/addresses" data-nav="addresses" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM8 9h8M8 13h5"/></svg><?= h(t('地址簿')) ?></a>
      <div class="nav-group-title">申请与打印</div>
      <?php if ($canWrite): ?><a href="#/requests" data-nav="requests" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM8 9h8M8 13h5M8 17h3"/></svg>申请审核</a><?php endif; ?>
      <a href="#/batches" data-nav="batches" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16v13H4zM7 7V4h10v3M8 12h8M8 16h5"/></svg><?= h(t('交寄批次')) ?></a>
      <a href="#/print" data-nav="print" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v5H6zM4 8h16v8h-4v5H8v-5H4zM8 16h8"/></svg><?= h(t('打印队列')) ?></a>
      <div class="nav-group-title">EyeBall</div>
      <a href="#/eb" data-nav="eb" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4zM7 8h10M7 12h10M7 16h6"/></svg><?= h(t('EyeBall 卡')) ?></a>
      <div class="nav-group-title">账户与系统</div>
      <a href="#/settings" data-nav="settings" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8a4 4 0 100 8 4 4 0 000-8zM4 12h2M18 12h2M12 4v2M12 18v2M6.3 6.3l1.4 1.4M16.3 16.3l1.4 1.4M17.7 6.3l-1.4 1.4M7.7 16.3l-1.4 1.4"/></svg><?= h(t('个人设置')) ?></a>
      <?php if ($currentRole === 'admin'): ?><a href="#/system" data-nav="system" class="nav-link"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 4v5c0 5-3.4 8.2-8 9-4.6-.8-8-4-8-9V7zM9 12l2 2 4-4"/></svg><?= h(t('系统设置')) ?></a><?php endif; ?>
    </nav>
    <div class="sidebar-foot">
      <?php if ($demo): ?><span class="tag tag-amber">演示数据</span><?php else: ?><span class="tag tag-green">Wavelog API</span><?php endif; ?>
      <a class="sidebar-guide" href="#/guide" data-nav="guide"><?= h(t('使用指南')) ?></a>
      <form method="post" action="logout.php">
        <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
        <button type="submit" class="link-btn"><?= h(t('退出登录')) ?></button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-toggle" id="menu-toggle" aria-label="菜单" aria-expanded="false">
        <svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>
      <div>
        <h1 id="page-title"><?= h(t('总览')) ?></h1>
        <p id="page-subtitle" class="muted"><?= h(t('今天')) ?> <?= h($today) ?></p>
      </div>
      <div class="topbar-actions">
        <a class="btn btn-ghost" href="#/in" id="quick-scan">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M7 12h10"/></svg>
          <?= h(t('扫码收卡')) ?>
        </a>
        <?php if ($canWrite): ?><a class="btn btn-primary" href="#/out/new">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          <?= h(t('新建发卡')) ?>
        </a><?php endif; ?>
        <button class="icon-btn theme-toggle" id="theme-toggle" type="button" aria-label="切换明亮/黑暗模式" title="切换明亮/黑暗模式">
          <svg class="theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
          <svg class="theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A8.5 8.5 0 1 1 11.2 3 6.5 6.5 0 0 0 21 12.8z"/></svg>
        </button>
      </div>
    </header>
    <main id="view" class="view" aria-live="polite">
      <div class="loading">加载中…</div>
    </main>
  </div>

  <div id="modal-root"></div>
  <div id="toast-root" class="toast-root" aria-live="polite"></div>
  <script src="assets/qrcode.js?v=<?= h($qrVersion) ?>" defer></script>
  <script src="assets/app.js?v=<?= h($appVersion) ?>" defer></script>
</body>
</html>
