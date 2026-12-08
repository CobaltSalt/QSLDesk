<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

$u = trim((string) ($_GET['u'] ?? ''));
$service = new PublicRequestService($pdo, $config);
$owner = $service->owner($u);
if (!$owner) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">This callsign has no public application page.</p>';
    exit;
}
$station = (string) ($owner['station_callsign'] ?: $owner['callsign']);
$categories = [
    [
        'key' => 'qsl', 'title' => 'QSL 卡', 'en' => 'QSL Card',
        'desc' => '根据 Wavelog QSO 记录申请 QSL 卡，可为每张 QSO 选择卡面。',
        'endesc' => 'Request a QSL card based on your Wavelog QSOs.',
        'url' => 'request.php?u=' . rawurlencode((string) $owner['callsign']),
        'enabled' => $service->enabled($owner, 'qsl'),
    ],
    [
        'key' => 'eyeball', 'title' => 'EyeBall 卡', 'en' => 'EyeBall QSO Card',
        'desc' => '仅限已线下会面并完成 EyeBall QSO 的补充申请。未实际会面或无法核对呼号的申请，将不予通过。',
        'endesc' => 'Supplementary requests for completed in-person EyeBall QSOs only.',
        'url' => 'eyeball_request.php?u=' . rawurlencode((string) $owner['callsign']),
        'enabled' => $service->enabled($owner, 'eyeball'),
    ],
    [
        'key' => 'postcard', 'title' => '明信片', 'en' => 'Postcard',
        'desc' => '申请一张由本台寄出的明信片，填写留言、选择卡面并提交收件地址。',
        'endesc' => 'Request a postcard with your message and mailing address.',
        'url' => 'postcard_request.php?u=' . rawurlencode((string) $owner['callsign']),
        'enabled' => $service->enabled($owner, 'postcard'),
    ],
];
$openCount = count(array_filter($categories, static fn (array $c): bool => $c['enabled']));
if ($openCount === 0) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">This callsign has no open application type.</p>';
    exit;
}
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>申请类别 · <?= h($station) ?></title>
<script>try{document.documentElement.setAttribute('data-theme',(localStorage.getItem('qsl-public-theme')||'dark'));}catch(e){document.documentElement.setAttribute('data-theme','dark');}</script>
<link rel="stylesheet" href="assets/request.css?v=<?= (int) filemtime(__DIR__ . '/assets/request.css') ?>">
</head>
<body>
<main class="request-shell">
  <header class="request-head">
    <div class="request-kicker">QSL REQUEST · 自助申请</div>
    <h1>向 <span><?= h($station) ?></span> 申请</h1>
    <h2>Choose a request type</h2>
    <p>请先选择申请类别，再填写对应表单。<br><span>Select a category before completing the form.</span></p>
    <div class="request-head-actions"><a class="btn btn-head" href="status.php?u=<?= rawurlencode((string) $owner['callsign']) ?>">申请进度查询 / Check status</a></div>
  </header>
  <section class="request-card">
    <div class="apply-grid">
      <?php foreach ($categories as $category): ?>
      <div class="apply-card apply-<?= h($category['key']) ?><?= $category['enabled'] ? '' : ' disabled' ?>">
        <div class="apply-card-head"><span class="apply-icon"><?= h($category['key'] === 'qsl' ? 'QSL' : ($category['key'] === 'eyeball' ? 'EB' : 'PC')) ?></span><span class="apply-status <?= $category['enabled'] ? 'open' : 'paused' ?>"><?= $category['enabled'] ? '开放申请' : '暂停申请' ?></span></div>
        <div class="apply-kicker"><?= h($category['en']) ?></div>
        <h2><?= h($category['title']) ?></h2>
        <p><?= h($category['desc']) ?></p>
        <p class="apply-en"><?= h($category['endesc']) ?></p>
        <?php if ($category['enabled']): ?>
        <a class="btn btn-primary apply-btn" href="<?= h($category['url']) ?>">进入申请表 / Continue</a>
        <?php else: ?>
        <span class="btn apply-btn" aria-disabled="true">暂停申请 / Paused</span>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="hint" style="margin-top:14px">申请提交后进入人工审核。审核通过后才会创建发卡、EyeBall 卡或明信片打印任务。</p>
  </section>
  <footer class="request-foot"><span><?= h((string) $config['app_name']) ?> · Self-service</span><span>Copyright BD3RER 2026</span></footer>
</main>
<script src="assets/public-theme.js?v=<?= (int) filemtime(__DIR__ . '/assets/public-theme.js') ?>"></script></body>
</html>
