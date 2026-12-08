<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
$u = trim((string) ($_GET['u'] ?? ''));
$service = new PublicRequestService($pdo, $config);
$owner = $service->owner($u);
if (!$owner || !$service->enabled($owner, 'postcard')) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">This callsign has no public postcard request page.</p>';
    exit;
}
$station = (string) ($owner['station_callsign'] ?: $owner['callsign']);
$notice = $service->notice($owner, 'postcard');
$hitokotoEnabled = (string) Settings::get($pdo, 'hitokoto_enabled') === '1';
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>明信片申请 · <?= h($station) ?></title><script>try{document.documentElement.setAttribute('data-theme',(localStorage.getItem('qsl-public-theme')||'dark'));}catch(e){document.documentElement.setAttribute('data-theme','dark');}</script>
<link rel="stylesheet" href="assets/request.css?v=<?= (int) filemtime(__DIR__ . '/assets/request.css') ?>"></head>
<body data-u="<?= h((string) $owner['callsign']) ?>" data-station="<?= h($station) ?>" data-csrf="<?= h(csrf_token()) ?>">
<main class="request-shell">
  <header class="request-head"><div class="request-kicker">POSTCARD · 明信片申请</div><h1>向 <span><?= h($station) ?></span> 申请明信片</h1><h2>Request a Postcard</h2><p>三步完成：填写留言 → 选择卡面 → 填写收件地址。</p></header>
  <div class="request-typebar"><a class="typebar-back" href="apply.php?u=<?= rawurlencode((string) $owner['callsign']) ?>">← 申请类别</a><span class="typebar-current">明信片</span><a class="typebar-link" href="status.php?u=<?= rawurlencode((string) $owner['callsign']) ?>">申请进度查询</a></div>
  <?php if ($notice !== ''): ?><div class="request-notice"><strong>申请须知</strong><span><?= nl2br(h($notice)) ?></span></div><?php endif; ?>
  <section class="request-card">
    <div class="steps steps-3"><span class="step active" data-step-label="1"><b>1</b> 留言 <small>Message</small></span><span class="step" data-step-label="2"><b>2</b> 卡面 <small>Card</small></span><span class="step" data-step-label="3"><b>3</b> 地址 <small>Address</small></span></div>
    <div id="error" class="error" role="alert"></div>
    <div id="progress-overlay" class="progress-overlay hidden"><div class="progress-card"><div class="progress-head"><h2>申请进度 / Request status</h2><button type="button" id="progress-close" class="icon-btn" aria-label="关闭">✕</button></div><div id="progress-body"></div><div class="form-actions"><button type="button" id="progress-continue" class="btn hidden">继续申请 / Apply again</button></div></div></div>
    <section class="step-panel" data-step-panel="1"><h2 class="step-title">留言与申请人信息 <small>Message and applicant</small></h2><div class="form-grid">
      <div class="field span-2"><label>申请人称呼 / 呼号 / ID *</label><input id="applicant" type="text" placeholder="姓名、昵称、呼号或其他便于识别的 ID" maxlength="64"></div>
      <div class="field span-2"><label>姓名 / Name（可选）</label><input id="name" type="text" maxlength="100"></div>
      <div class="field span-2"><label>明信片留言 / Message *</label><textarea id="message" rows="3" maxlength="300" placeholder="请填写希望写在明信片上的留言。"></textarea><?php if ($hitokotoEnabled): ?><div class="message-tools"><button class="btn btn-sm hitokoto-btn" type="button" id="hitokoto-btn">↻ 换一换</button><span class="hint" id="hitokoto-state"></span><span class="message-count" id="message-count">0 / 300</span></div><?php endif; ?></div>
    </div><div class="nav-row"><span class="hint">明信片无需匹配日志。</span><button id="to-card" class="btn btn-primary" type="button">下一步：选择卡面 / Next</button></div></section>
    <section class="step-panel hidden" hidden data-step-panel="2"><h2 class="step-title">选择明信片卡面 <small>Choose a postcard</small></h2><p class="hint">库存为 0 的卡面不可选择。</p><div id="template-gallery" class="template-gallery"></div><div class="nav-row"><button class="btn" type="button" data-back="1">← 上一步 / Back</button><button id="to-address" class="btn btn-primary" type="button">下一步：地址 / Next</button></div></section>
    <section class="step-panel hidden" hidden data-step-panel="3"><h2 class="step-title">收件地址</h2><div class="form-grid">
      <div class="field span-2"><label>地址行 1 / Address line 1 *</label><input id="addr1" type="text" maxlength="200"></div><div class="field span-2"><label>地址行 2 / Address line 2</label><input id="addr2" type="text" maxlength="200"></div>
      <div class="field"><label>国家 / Country *</label><input id="country" type="text" maxlength="100"></div><div class="field"><label>邮编 / Postcode</label><input id="postcode" type="text" maxlength="40"></div>
    </div><details class="optional-fields"><summary>补充信息（地区、邮箱、备注）</summary><div class="form-grid">
      <div class="field"><label>州 / 省 / 地区</label><input id="addr3" type="text" maxlength="200"></div><div class="field"><label>地址行 4</label><input id="addr4" type="text" maxlength="200"></div>
      <div class="field"><label>邮箱</label><input id="email" type="email" maxlength="200"></div><div class="field span-2"><label>备注</label><textarea id="note" rows="2" maxlength="500"></textarea></div>
    </div></details><label class="honeypot">Website<input id="website" type="text" tabindex="-1" autocomplete="off"></label><div class="nav-row"><button class="btn" type="button" data-back="2">← 上一步</button><button id="submit" class="btn btn-primary" type="button">提交申请</button></div><p class="hint">提交后进入人工审核。</p></section>
    <section id="success" class="success hidden"><h2>申请已提交 / Request submitted</h2><p>等待 <?= h($station) ?> 审核。</p><p class="muted">申请编号 / Request: <strong id="request-id"></strong></p><button id="again" class="btn" type="button">再申请一次</button></section>
  </section>
  <footer class="request-foot"><span><?= h((string) $config['app_name']) ?> · Self-service Postcard</span><span>地址仅用于本次寄送 / Address used only for this mailing</span></footer>
</main><script src="assets/postcard_request.js?v=<?= (int) filemtime(__DIR__ . '/assets/postcard_request.js') ?>"></script><script src="assets/public-theme.js?v=<?= (int) filemtime(__DIR__ . '/assets/public-theme.js') ?>"></script></body></html>
