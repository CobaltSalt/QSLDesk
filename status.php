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
$requestId = max(0, (int) ($_GET['id'] ?? 0));
$contact = trim((string) ($_GET['contact'] ?? ''));
$results = $contact !== '' ? $service->statusSearch((int) $owner['id'], $contact, $requestId) : [];
$labels = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝'];
$kindLabels = ['qsl' => 'QSL 卡', 'eyeball' => 'EyeBall 卡', 'postcard' => '明信片'];
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>申请进度 · <?= h($station) ?></title><script>try{document.documentElement.setAttribute('data-theme',(localStorage.getItem('qsl-public-theme')||'dark'));}catch(e){document.documentElement.setAttribute('data-theme','dark');}</script>
<link rel="stylesheet" href="assets/request.css?v=<?= (int) filemtime(__DIR__ . '/assets/request.css') ?>"></head>
<body><main class="request-shell">
  <header class="request-head"><div class="request-kicker">REQUEST STATUS · 申请进度</div><h1>向 <span><?= h($station) ?></span> 提交的申请</h1><h2>Check request status</h2><p>填写申请时使用的呼号、姓名/ID 或邮箱；申请编号为可选项。</p></header>
  <div class="request-typebar"><a class="typebar-back" href="apply.php?u=<?= rawurlencode((string) $owner['callsign']) ?>">← 返回申请类别</a><span class="typebar-current">申请进度查询</span></div>
  <section class="request-card">
    <form method="get" action="status.php" class="form-grid">
      <input type="hidden" name="u" value="<?= h((string) $owner['callsign']) ?>">
      <div class="field"><label>申请编号 / Request ID（可选）</label><input type="number" min="1" name="id" value="<?= $requestId > 0 ? (int) $requestId : '' ?>"><div class="hint">不知道编号可留空，按联系信息查询最近申请。</div></div>
      <div class="field"><label>呼号、姓名/ID 或邮箱 / Contact *</label><input type="text" name="contact" value="<?= h($contact) ?>" required placeholder="申请时填写的信息"></div>
      <div class="field span-2"><button class="btn btn-primary" type="submit">查询进度 / Check</button><a class="btn" href="apply.php?u=<?= rawurlencode((string) $owner['callsign']) ?>" style="margin-left:8px">返回申请</a></div>
    </form>
    <?php if ($contact !== ''): ?>
      <?php if ($results): ?>
        <div class="status-result-list">
        <?php foreach ($results as $result): ?>
          <div class="status-result">
            <div class="status-result-head"><strong>#<?= (int) $result['id'] ?> · <?= h($kindLabels[$result['kind']] ?? $result['kind']) ?></strong><span class="progress-status <?= h($result['status']) ?>"><?= h($labels[$result['status']] ?? $result['status']) ?></span></div>
            <div class="kv"><span class="k">申请人</span><span class="v"><?= h($result['callsign']) ?></span></div>
            <div class="kv"><span class="k">提交时间</span><span class="v"><?= h($result['created_at']) ?></span></div>
            <?php if ($result['reviewed_at'] !== ''): ?><div class="kv"><span class="k">审核时间</span><span class="v"><?= h($result['reviewed_at']) ?></span></div><?php endif; ?>
            <?php if ($result['reason'] !== ''): ?><div class="alert alert-warn" style="margin-top:10px"><?= nl2br(h($result['reason'])) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
        <p class="hint">显示最近 <?= count($results) ?> 条匹配申请。填写申请编号可缩小范围。</p>
      <?php else: ?>
      <div class="alert alert-warn" style="margin-top:14px">未找到匹配的申请。请核对申请时填写的呼号、姓名/ID 或邮箱；如已知申请编号，可一并填写。</div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
  <footer class="request-foot"><span><?= h((string) $config['app_name']) ?> · Request status</span><span>Copyright BD3RER 2026</span></footer>
</main><script src="assets/public-theme.js?v=<?= (int) filemtime(__DIR__ . '/assets/public-theme.js') ?>"></script></body></html>
