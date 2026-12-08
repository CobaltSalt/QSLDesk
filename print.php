<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

if (!Auth::check()) {
    header('Location: index.php');
    exit;
}

$jobId = (int) ($_GET['job'] ?? 0);
$service = new QslService($pdo, $config);
try {
    $job = $service->printJobGet($jobId, true);
} catch (ApiException $e) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">打印任务不存在。 <a href="index.php#/print">返回</a></p>';
    exit;
}
if ((string) ($job['status'] ?? '') === 'cancelled') {
    http_response_code(410);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">这个打印任务已取消。 <a href="index.php#/print">返回打印队列</a></p>';
    exit;
}
$payload = $job['payload'];
if (($payload['mode'] ?? '') === 'postcard') { header('Location: print_postcard.php?job=' . $jobId); exit; }
if (($payload['mode'] ?? '') === 'envelope') {
    header('Location: print_envelope.php?job=' . (int) $job['id'] . (isset($_GET['auto']) ? '&auto=1' : ''));
    exit;
}
if (($payload['mode'] ?? '') === 'qsl_card') {
    header('Location: print_qsl.php?job=' . (int) $job['id'] . (isset($_GET['auto']) ? '&auto=1' : ''));
    exit;
}
$labels = $payload['labels'] ?? [];
$labelProfiles = LabelProfile::profiles($pdo);
$labelProfileKey = (string) ($payload['label_profile']['key'] ?? LabelProfile::defaultKey($pdo));
if (!isset($labelProfiles[$labelProfileKey])) {
    $labelProfileKey = LabelProfile::defaultKey($pdo);
}
$labelProfile = $labelProfiles[$labelProfileKey];
$geo = LabelProfile::geometry($labelProfile);
$w = (float) ($geo['width_mm'] ?? 75);
$h = (float) ($geo['height_mm'] ?? 50);
$scale = max(0.5, min($w / 75, 2.0));
$u = static fn (float $n): string => rtrim(rtrim(number_format($n * $scale, 2, '.', ''), '0'), '.') . 'mm';
$auto = isset($_GET['auto']) && $_GET['auto'] === '1';
$offsetX = max(-20, min(20, (float) PrintSettings::get($pdo, 'print_offset_x_mm')));
$offsetY = max(-20, min(20, (float) PrintSettings::get($pdo, 'print_offset_y_mm')));
$missingReturnAddress = false;
foreach ($labels as $label) {
    if (($label['kind'] ?? '') === 'reply' && empty($label['address_lines'])) {
        $missingReturnAddress = true;
        break;
    }
}
$csrf = csrf_token();
?><!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>打印标签 · <?= h((string) $job['id']) ?></title>
  <style>
    :root {
      --pw: <?= $w ?>mm; --ph: <?= $h ?>mm;
      --pad: <?= $u(2.5) ?>; --head: <?= $u(2.4) ?>; --badge: <?= $u(2.1) ?>;
      --call: <?= $u(10.5) ?>; --name: <?= $u(3.5) ?>; --addr: <?= $u(2.6) ?>; --country: <?= $u(3.2) ?>;
      --foot-qso: <?= $u(1.95) ?>; --foot-return: <?= $u(1.7) ?>; --foot-bottom: <?= $u(2.5) ?>;
      --reply-call: <?= $u(8.2) ?>; --reply-name: <?= $u(3.2) ?>; --reply-addr: <?= $u(2.4) ?>; --to: <?= $u(2.1) ?>;
      --qr: <?= $u(22) ?>; --qr-code: <?= $u(1.25) ?>; --qr-hint: <?= $u(1.4) ?>;
      --u04: <?= $u(0.4) ?>; --u08: <?= $u(0.8) ?>; --u1: <?= $u(1) ?>; --u12: <?= $u(1.2) ?>;
      --u13: <?= $u(1.3) ?>; --u14: <?= $u(1.4) ?>; --u15: <?= $u(1.5) ?>; --u18: <?= $u(1.8) ?>; --u150: <?= $u(15) ?>; --u180: <?= $u(18) ?>;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { background: #e8edf4; font-family: "Noto Sans SC", "Noto Sans CJK SC", "Microsoft YaHei", system-ui, sans-serif; color: #0b1220; }
    .controls { position: sticky; top: 0; z-index: 10; display: flex; gap: 10px; align-items: center; padding: 12px 18px; background: #0f172a; color: #e2e8f0; box-shadow: 0 2px 10px rgba(15,23,42,.25); }
    .controls .grow { flex: 1; }
    .controls h1 { font-size: 15px; margin: 0 0 2px; font-weight: 700; }
    .controls p { font-size: 12px; margin: 0; color: #94a3b8; }
    .btn { border: 1px solid transparent; border-radius: 8px; padding: 9px 14px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
    .btn-primary { background: #14b8a6; color: #04211d; }
    .btn-ghost { background: rgba(255,255,255,.08); color: #e2e8f0; border-color: rgba(255,255,255,.16); }
    .btn-light { background: #fff; color: #0f172a; border-color: #cbd5e1; }
    .sheet { padding: 24px 16px 60px; display: flex; flex-direction: column; align-items: center; gap: 20px; }
    .label { width: var(--pw); height: var(--ph); background: #fff; color: #000; position: relative; overflow: hidden; padding: var(--pad); border: 0.4mm solid #000; box-shadow: 0 8px 22px rgba(15,23,42,.18); page-break-after: always; break-after: page; display: flex; flex-direction: column; }
    .label:last-child { page-break-after: auto; break-after: auto; }
    .lab-head { flex: none; display: flex; justify-content: space-between; align-items: center; font-size: var(--head); font-weight: 700; letter-spacing: .02em; line-height: 1.1; }
    .lab-badge { border: 0.3mm solid #000; border-radius: 1mm; padding: 0.3mm 1.2mm; font-size: var(--badge); line-height: 1.3; }
    .lab-body { flex: 1 1 auto; min-height: 0; overflow: hidden; }
    .lab-call { font-family: "DejaVu Sans", "Noto Sans", sans-serif; font-weight: 800; font-size: var(--call); line-height: 1.02; margin-top: var(--u1); letter-spacing: -0.01em; white-space: nowrap; overflow: hidden; }
    .lab-name { font-weight: 700; font-size: var(--name); line-height: 1.15; margin-top: var(--u08); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lab-address { font-size: var(--addr); line-height: 1.25; margin-top: var(--u08); max-height: var(--u150); overflow: hidden; word-break: break-word; }
    .lab-country { font-weight: 800; font-size: var(--country); line-height: 1.1; margin-top: var(--u04); }
    .lab-mail { display: flex; flex-wrap: wrap; gap: 0.6mm; margin-top: var(--u08); }
    .lab-mail span { border: 0.25mm solid #000; border-radius: 0.8mm; padding: 0.2mm 0.9mm; font-size: var(--badge); font-weight: 700; line-height: 1.2; }
    .lab-to { font-size: var(--to); font-weight: 800; letter-spacing: .12em; margin-top: var(--u1); line-height: 1.1; }
    .lab-foot { flex: none; border-top: 0.25mm solid #000; padding-top: var(--u08); }
    .lab-qso { font-size: var(--foot-qso); line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lab-return { font-size: var(--foot-return); line-height: 1.2; margin-top: var(--u04); color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .reply-grid { display: flex; gap: var(--u12); height: 100%; }
    .reply-text { flex: 1 1 auto; min-width: 0; overflow: hidden; }
    .reply-text .lab-call { font-size: var(--reply-call); margin-top: 0; }
    .reply-text .lab-name { font-size: var(--reply-name); }
    .reply-text .lab-address { font-size: var(--reply-addr); line-height: 1.25; max-height: var(--u180); }
    .reply-text .lab-country { font-size: var(--reply-addr); }
    .lab-to { font-size: var(--to); font-weight: 700; letter-spacing: .08em; margin-top: var(--u1); line-height: 1.1; }
    .qr-wrap { flex: 0 0 var(--qr); display: flex; flex-direction: column; align-items: center; }
    .qr-box { width: var(--qr); height: var(--qr); }
    .qr-box svg { width: 100%; height: 100%; display: block; }
    .qr-code { font-family: "DejaVu Sans Mono", monospace; font-weight: 600; font-size: var(--qr-code); line-height: 1.2; margin-top: var(--u04); white-space: nowrap; max-width: 100%; overflow: hidden; }
    .qr-hint { font-size: var(--qr-hint); margin-top: 0.2mm; }
    .print-note { font-size: 12px; color: #64748b; text-align: center; max-width: 460px; line-height: 1.6; }
    .print-warning { max-width: 620px; margin: 14px auto 0; background: #fff7ed; border: 1px solid #fdba74; color: #9a3412; border-radius: 9px; padding: 10px 14px; font-size: 13px; line-height: 1.6; }
    /* 每个标签独立一页，纸张大小与实际标签一致 */
    @page { size: <?= $w ?>mm <?= $h ?>mm; margin: 0; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .sheet { padding: 0; gap: 0; display: block; }
      .label { box-shadow: none; margin: 0; page-break-after: always; break-after: page; transform: translate(<?= $offsetX ?>mm, <?= $offsetY ?>mm); }
      .label:last-child { page-break-after: auto; break-after: auto; }
    }
  </style>
</head>
<body data-job="<?= (int) $job['id'] ?>" data-csrf="<?= h($csrf) ?>" data-auto="<?= $auto ? '1' : '0' ?>">
  <div class="controls no-print">
    <div class="grow">
      <h1>打印标签 · 任务 #<?= (int) $job['id'] ?></h1>
      <p><?= count($labels) ?> 张 · <?= h((string) $w) ?> × <?= h((string) $h) ?> mm · <?= (int) ($geo['dpi'] ?? 203) ?> dpi
        · 偏移 X <?= ($offsetX >= 0 ? '+' : '') . h((string) $offsetX) ?> mm / Y <?= ($offsetY >= 0 ? '+' : '') . h((string) $offsetY) ?> mm
        <?= $job['status'] === 'printed' ? ' · 已确认打印' : '' ?></p>
    </div>
    <a class="btn btn-ghost" href="index.php#/guide" target="_blank">使用指南</a>
    <a class="btn btn-ghost" href="index.php#/print">返回队列</a>
    <button class="btn btn-light" id="btn-mark" type="button">标记已打印</button>
    <button class="btn btn-primary" id="btn-print" type="button">打印 / Ctrl+P</button>
  </div>
  <?php if ($missingReturnAddress): ?>
    <div class="print-warning no-print">
      这个打印任务生成时「设置 → 本台信息」里的回邮地址还是空的，所以回邮标签没有地址。请到发卡详情点「打印标签 → 仅回邮」重新生成，不要打这个旧任务。
    </div>
  <?php endif; ?>
  <div class="sheet">
    <?php foreach ($labels as $label): ?>
      <?php if (($label['kind'] ?? 'dest') === 'from'): ?>
        <section class="label label-from" aria-label="FROM 发信地址">
          <div class="lab-head"><span><?= !empty($label['international']) ? 'FROM · SENDER' : 'FROM · 发信地址' ?></span><span class="lab-badge">FROM</span></div>
          <div class="lab-body">
            <div class="lab-call"><?= h((string) ($label['call'] ?? '')) ?></div>
            <?php if (!empty($label['name'])): ?><div class="lab-name"><?= h((string) $label['name']) ?></div><?php endif; ?>
            <div class="lab-address">
              <?php foreach (($label['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?>
            </div>
            <div class="lab-country"><?= h((string) ($label['country'] ?? '')) ?></div>
          </div>
          <div class="lab-foot"><div class="lab-qso">FROM</div></div>
        </section>
      <?php elseif (($label['kind'] ?? 'dest') === 'reply'): ?>
        <section class="label label-reply" aria-label="回邮标签 <?= h((string) ($label['call'] ?? '')) ?>">
          <div class="lab-head"><span><?= !empty($label['international']) ? 'RETURN · RETURN LABEL' : 'RETURN · 回邮标签' ?></span><span class="lab-badge">RETURN</span></div>
          <div class="lab-body">
          <div class="reply-grid">
            <div class="reply-text">
              <div class="lab-to">TO</div>
              <div class="lab-call"><?= h((string) ($label['call'] ?? '')) ?></div>
              <?php if (!empty($label['name'])): ?><div class="lab-name"><?= h((string) $label['name']) ?></div><?php endif; ?>
              <div class="lab-address">
                <?php foreach (($label['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?>
              </div>
              <div class="lab-country"><?= h((string) ($label['country'] ?? '')) ?></div>
            </div>
            <div class="qr-wrap">
              <div class="qr-box" data-qr="<?= h((string) ($label['qr_payload'] ?? '')) ?>"></div>
              <div class="qr-code"><?= h((string) ($label['code'] ?? '')) ?></div>
              <div class="qr-hint">扫码 / SCAN</div>
            </div>
          </div>
          </div>
          <div class="lab-foot">
            <div class="lab-qso">请贴在回邮信封上 · affix to return envelope</div>
            <div class="lab-return"><?= h(implode(' · ', $label['qso_lines'] ?? [])) ?></div>
          </div>
        </section>
      <?php else: ?>
        <section class="label label-dest" aria-label="TO <?= h((string) ($label['call'] ?? '')) ?>">
          <div class="lab-head"><span><?= !empty($label['international']) ? 'TO · RECIPIENT' : 'TO · 收件地址' ?></span><span class="lab-badge"><?= h((string) ($label['method'] ?? 'DIRECT')) ?></span></div>
          <div class="lab-body">
            <div class="lab-call"><?= h((string) ($label['call'] ?? '')) ?></div>
            <?php if (!empty($label['name'])): ?><div class="lab-name"><?= h((string) $label['name']) ?></div><?php endif; ?>
            <div class="lab-address">
              <?php foreach (($label['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?>
            </div>
            <div class="lab-country"><?= h((string) ($label['country'] ?? '')) ?></div>
            <?php if (!empty($label['mail_lines'])): ?><div class="lab-mail"><?php foreach ($label['mail_lines'] as $mailLine): ?><span><?= h((string) $mailLine) ?></span><?php endforeach; ?></div><?php endif; ?>
          </div>
          <div class="lab-foot">
            <div class="lab-qso"><?= h(implode(' · ', $label['qso_lines'] ?? [])) ?><?= !empty($label['via']) ? ' · via ' . h((string) $label['via']) : '' ?></div>
          </div>
        </section>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <p class="print-note no-print">
    打印设置请选择实际标签尺寸 <?= h((string) $w) ?> × <?= h((string) $h) ?> mm、100%（实际大小）、无页边距。<br>
    此页面由浏览器直接发送到本机打印机；服务器不接触打印机。
  </p>
  <script src="assets/qrcode.js"></script>
  <script src="assets/print.js"></script>
</body>
</html>
