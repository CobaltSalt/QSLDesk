<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

$u = trim((string) ($_GET['u'] ?? ''));
$service = new PublicRequestService($pdo, $config);
$owner = $service->owner($u);
if (!$owner || !$service->enabled($owner, 'qsl')) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">This callsign has no public QSL request page.</p>';
    exit;
}
$csrf = csrf_token();
$station = (string) ($owner['station_callsign'] ?: $owner['callsign']);
$notice = $service->notice($owner, 'qsl');
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>QSL Request · <?= h($station) ?></title>
<script>try{document.documentElement.setAttribute('data-theme',(localStorage.getItem('qsl-public-theme')||'dark'));}catch(e){document.documentElement.setAttribute('data-theme','dark');}</script>
<link rel="stylesheet" href="assets/request.css?v=<?= (int) filemtime(__DIR__ . '/assets/request.css') ?>">
</head>
<body data-u="<?= h((string) $owner['callsign']) ?>" data-station="<?= h($station) ?>" data-csrf="<?= h($csrf) ?>">
<main class="request-shell">
  <header class="request-head">
    <div class="request-kicker">QSL REQUEST · 自助申请</div>
    <h1>向 <span><?= h($station) ?></span> 申请 QSL 卡</h1>
    <h2>Request a QSL Card</h2>
    <p>四步完成：匹配 QSO → 选择 QSO → 选择卡面 → 填写地址。</p>
  </header>
  <div class="request-typebar"><a class="typebar-back" href="apply.php?u=<?= rawurlencode((string) $owner['callsign']) ?>">← 申请类别</a><span class="typebar-current">QSL 卡</span><a class="typebar-link" href="status.php?u=<?= rawurlencode((string) $owner['callsign']) ?>">申请进度查询</a></div>

  <?php if ($notice !== ''): ?><div class="request-notice"><strong>申请须知</strong><span><?= nl2br(h($notice)) ?></span></div><?php endif; ?>
  <section class="request-card">
    <div class="steps" aria-label="Steps">
      <span class="step active" data-step-label="1"><b>1</b> 呼号 <small>Callsign</small></span>
      <span class="step" data-step-label="2"><b>2</b> QSO</span>
      <span class="step" data-step-label="3"><b>3</b> 卡面 <small>Card face</small></span>
      <span class="step" data-step-label="4"><b>4</b> 地址 <small>Address</small></span>
    </div>

    <div id="error" class="error" role="alert"></div>
    <div id="progress-overlay" class="progress-overlay hidden">
      <div class="progress-card">
        <div class="progress-head"><h2>申请进度 / Request status</h2><button type="button" id="progress-close" class="icon-btn" aria-label="关闭">✕</button></div>
        <div id="progress-body"></div>
        <div class="form-actions"><button type="button" id="progress-continue" class="btn hidden">继续申请 / Apply again</button></div>
      </div>
    </div>

    <section class="step-panel" data-step-panel="1">
      <h2 class="step-title">查找申请人 QSO <small>Find your QSOs</small></h2>
      <p class="hint">输入申请人呼号；仅显示未发卡、无待审核申请的 QSO。</p>
      <div class="lookup-row">
        <label for="callsign">呼号 / Callsign</label>
        <div class="lookup-controls">
          <input id="callsign" type="text" placeholder="示例 BD3RER / e.g. BD3RER" autocomplete="off" autocapitalize="characters" maxlength="20">
          <button id="lookup" class="btn btn-primary" type="button">查找 QSO / Find</button>
        </div>
      </div>
    </section>

    <section class="step-panel hidden" hidden data-step-panel="2">
      <h2 class="step-title">选择 QSO <small>Choose QSOs</small></h2>
      <p class="hint" id="qso-hint"></p>
      <div id="qso-list" class="qso-list"></div>
      <div id="qso-pager" class="qso-pager"></div>
      <div class="nav-row">
        <button class="btn" type="button" data-back="1">← 上一步 / Back</button>
        <button id="to-card" class="btn btn-primary" type="button" disabled>下一步：选卡面 / Next</button>
      </div>
    </section>

    <section class="step-panel hidden" hidden data-step-panel="3">
      <h2 class="step-title">选择卡面 <small>Choose card faces</small></h2>
      <p class="hint">每张 QSO 可单独选择卡面。</p>
      <div id="template-gallery" class="template-gallery"></div>
      <div id="qso-card-list" class="qso-card-list"></div>
      <div class="nav-row">
        <button class="btn" type="button" data-back="2">← 上一步 / Back</button>
        <button id="to-address" class="btn btn-primary" type="button">下一步：地址 / Next</button>
      </div>
    </section>

    <section class="step-panel hidden" hidden data-step-panel="4">
      <h2 class="step-title">收件地址</h2>
      <div class="form-grid">
        <div class="field span-2"><label>姓名 / Name</label><input id="name" type="text" maxlength="100" autocomplete="name"></div>
        <div class="field span-2"><label>地址行 1 / Address line 1 *</label><input id="addr1" type="text" maxlength="200" autocomplete="address-line1"></div>
        <div class="field span-2"><label>地址行 2 / Address line 2</label><input id="addr2" type="text" maxlength="200" autocomplete="address-line2"></div>
        <div class="field"><label>国家 / Country *</label><input id="country" type="text" maxlength="100" autocomplete="country-name"></div>
        <div class="field"><label>邮编 / Postcode</label><input id="postcode" type="text" maxlength="40" autocomplete="postal-code"></div>
      </div>
      <details class="optional-fields"><summary>补充信息（地区、电话、邮箱、备注）</summary><div class="form-grid">
        <div class="field"><label>州 / 省 / 地区</label><input id="addr3" type="text" maxlength="200"></div>
        <div class="field"><label>地址行 4</label><input id="addr4" type="text" maxlength="200"></div>
        <div class="field"><label>电话（挂号邮件）</label><input id="phone" type="tel" maxlength="40" autocomplete="tel"></div>
        <div class="field"><label>邮箱</label><input id="email" type="email" maxlength="200" autocomplete="email"></div>
        <div class="field span-2"><label>备注</label><textarea id="note" maxlength="1000" rows="2"></textarea></div>
      </div></details>
      <label class="honeypot" aria-hidden="true">Website<input id="website" type="text" tabindex="-1" autocomplete="off"></label>
      <div class="nav-row"><button class="btn" type="button" data-back="3">← 上一步</button><button id="submit" class="btn btn-primary" type="button">提交申请</button></div>
      <p class="hint">提交后进入人工审核；通过后创建发卡和打印任务。</p>
    </section>

    <section id="success" class="success hidden">
      <h2>申请已提交 / Request submitted</h2>
      <p>等待 <?= h($station) ?> 审核；通过后加入发卡和打印队列。</p>
      <p class="muted">申请编号 / Request: <strong id="request-id"></strong></p>
      <button id="again" class="btn" type="button">再申请一次</button>
    </section>
  </section>

  <footer class="request-foot">
    <span><?= h((string) $config['app_name']) ?> · Self-service QSL</span>
    <span>地址仅用于本次 QSL 寄送 / Address used only for this QSL</span>
  </footer>
</main>
<script src="assets/request.js?v=<?= (int) filemtime(__DIR__ . '/assets/request.js') ?>"></script>
<script src="assets/public-theme.js?v=<?= (int) filemtime(__DIR__ . '/assets/public-theme.js') ?>"></script></body>
</html>
