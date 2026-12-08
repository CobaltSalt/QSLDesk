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
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">打印任务不存在。</p>';
    exit;
}
if ((string) $job['status'] === 'cancelled') {
    http_response_code(410);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">这个打印任务已取消。</p>';
    exit;
}
$payload = $job['payload'];
if (($payload['mode'] ?? '') !== 'qsl_card') {
    header('Location: print.php?job=' . $jobId);
    exit;
}
$template = QslCard::normalize(is_array($payload['template'] ?? null) ? $payload['template'] : []);
$cards = is_array($payload['cards'] ?? null) ? $payload['cards'] : [];
$w = (float) $template['width_mm'];
$h = (float) $template['height_mm'];
$offsetX = max(-20, min(20, (float) PrintSettings::get($pdo, 'print_offset_x_mm')));
$offsetY = max(-20, min(20, (float) PrintSettings::get($pdo, 'print_offset_y_mm')));
$imageUrl = (string) $template['image'] !== '' ? 'qsl_image.php?file=' . rawurlencode((string) $template['image']) : '';
$fontFile = (string) ($template['font'] ?? '');
$fontInfo = $fontFile !== '' && FontLibrary::path($fontFile) ? FontLibrary::describe($fontFile) : null;
$fontFamily = $fontInfo ? (string) $fontInfo['family'] : '';
$fontExt = $fontInfo ? (string) ($fontInfo['ext'] ?? '') : '';
$fontFormat = ['ttf' => 'truetype', 'otf' => 'opentype', 'woff' => 'woff', 'woff2' => 'woff2'][$fontExt] ?? 'truetype';
$auto = isset($_GET['auto']) && $_GET['auto'] === '1';
$csrf = csrf_token();
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>打印 QSL 卡 · <?= (int) $job['id'] ?></title>
<style>
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body { background: #e8edf4; color: #000; font-family: "Noto Sans SC", "Microsoft YaHei", monospace, sans-serif; }
  <?php if ($fontInfo): ?>@font-face { font-family: "<?= h($fontFamily) ?>"; src: url("font.php?file=<?= h(rawurlencode((string) $fontInfo['file'])) ?>") format("<?= h($fontFormat) ?>"); font-display: swap; }<?php endif; ?>
  .controls { position: sticky; top: 0; z-index: 10; display: flex; gap: 10px; align-items: center; padding: 12px 18px; background: #0f172a; color: #e2e8f0; }
  .controls .grow { flex: 1; }
  .controls h1 { font-size: 15px; margin: 0 0 2px; }
  .controls p { font-size: 12px; margin: 0; color: #94a3b8; }
  .btn { border: 1px solid transparent; border-radius: 8px; padding: 9px 14px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
  .btn-ghost { background: rgba(255,255,255,.08); color: #e2e8f0; border-color: rgba(255,255,255,.16); }
  .btn-light { background: #fff; color: #0f172a; border-color: #cbd5e1; }
  .btn-primary { background: #14b8a6; color: #04211d; }
  .sheet { padding: 20px; display: flex; flex-direction: column; align-items: center; gap: 20px; }
  .qsl-page { position: relative; width: <?= $w ?>mm; height: <?= $h ?>mm; overflow: hidden; background: #fff; page-break-after: always; break-after: page; box-shadow: 0 8px 22px rgba(15,23,42,.16); }
  .qsl-page:last-child { page-break-after: auto; break-after: auto; }
  .qsl { position: absolute; left: 0; top: 0; width: <?= $w ?>mm; height: <?= $h ?>mm; background: #fff; color: #000; overflow: hidden; <?= $fontFamily !== '' ? "font-family:'" . h($fontFamily) . "', sans-serif;" : '' ?> }
  .qsl-bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: fill; opacity: .35; pointer-events: none; }
  .qsl-field { position: absolute; white-space: pre-wrap; line-height: 1.15; transform: translateY(-50%); }
  .qsl-field.qsl-status-block { background: #000; color: transparent; padding: 0; min-width: 0; min-height: 0; line-height: 0; font-size: 0; aspect-ratio: 1; box-sizing: border-box; }
  .qsl-widget { position: absolute; transform: translateY(-50%); white-space: pre-wrap; }
  .qsl-rmks { position:absolute; transform:translateY(-50%); display:flex; align-items:center; gap:2mm; line-height:1.35; }
  .qsl-rmks-icon { flex:0 0 auto; display:inline-grid; place-items:center; min-width:1.6em; font-size:1.15em; }
  .qsl-rmks-text { flex:1 1 auto; white-space:normal; overflow-wrap:anywhere; line-height:1.35; }
  .qsl-blank-marker { position:absolute; transform:translateY(-50%); display:flex; align-items:center; gap:2mm; color:#000; font-size:9pt; line-height:1.2; letter-spacing:.03em; }
  .qsl-widget-line { position: absolute; transform: translateY(-50%); border-top: 2px solid #000; }
  .qsl-widget-block { position: absolute; transform: translateY(-50%); background: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .qsl-qso-list { position:absolute; transform:translateY(-50%); border-collapse:collapse; color:#000; }
  .qsl-qso-list .qso-head { display:grid; grid-template-columns:1.2fr .8fr .8fr 1.4fr 1.2fr; gap:1mm; border-bottom:.25mm solid #000; padding-bottom:.6mm; margin-bottom:.5mm; font-weight:700; }
  .qsl-qso-list .qso-row { display:grid; grid-template-columns:1.2fr .8fr .8fr 1.4fr 1.2fr; gap:1mm; padding:.35mm 0; border-bottom:.15mm dotted #64748b; }
  .qsl-qso-list .qso-row span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .print-note { max-width: 720px; margin: 0 auto 24px; text-align: center; color: #475569; font-size: 12px; line-height: 1.6; }
  @page { size: <?= $w ?>mm <?= $h ?>mm; margin: 0; }
  @media print {
    body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .no-print { display: none !important; }
    .sheet { padding: 0; display: block; }
    .qsl-page { box-shadow: none; margin: 0; page-break-after: always; break-after: page; }
    .qsl-page:last-child { page-break-after: auto; break-after: auto; }
    .qsl { left: <?= $offsetX ?>mm; top: <?= $offsetY ?>mm; }
    .qsl-bg { display: none !important; }
  }
</style>
</head>
<body data-job="<?= (int) $job['id'] ?>" data-csrf="<?= h($csrf) ?>" data-auto="<?= $auto ? '1' : '0' ?>">
  <div class="controls no-print">
    <div class="grow">
      <h1>打印 QSL 卡 · 任务 #<?= (int) $job['id'] ?></h1>
      <p><?= count($cards) ?> 张 · <?= $w ?> × <?= $h ?> mm · 图片仅用于定位，打印只输出文字 · 偏移 X <?= ($offsetX >= 0 ? '+' : '') . h((string) $offsetX) ?> mm / Y <?= ($offsetY >= 0 ? '+' : '') . h((string) $offsetY) ?> mm</p>
    </div>
    <a class="btn btn-ghost" href="index.php#/print">返回队列</a>
    <button class="btn btn-light" id="btn-mark" type="button">确认已打印</button>
    <button class="btn btn-primary" id="btn-print" type="button">打印 / Ctrl+P</button>
  </div>
  <div class="sheet">
    <?php foreach ($cards as $card): ?>
    <div class="qsl-page">
    <?php $blankMarker = QslCard::blankMarkerPosition($template, count(is_array($card['qsos'] ?? null) ? $card['qsos'] : [])); ?>
    <div class="qsl">
      <?php if ($imageUrl !== ''): ?><img class="qsl-bg" src="<?= h($imageUrl) ?>" alt=""><?php endif; ?>
      <?php foreach (QslCard::FIELDS as $key => $label): $f = $template['fields'][$key] ?? null; if (!$f): continue; endif; ?>
        <?php $value = trim((string) ($card['values'][$key] ?? '')); if ($value === '') continue; ?>
        <?php $statusBlock = in_array($key, ['pse', 'tnx'], true); ?>
        <div class="qsl-field<?= $statusBlock ? ' qsl-status-block' : '' ?>" style="left:<?= h((string) $f['x']) ?>%;top:<?= h((string) $f['y']) ?>%;<?= $statusBlock ? 'width:' . h((string) $f['size']) . 'mm;height:' . h((string) $f['size']) . 'mm;' : 'font-size:' . h((string) $f['size']) . 'pt;text-align:' . h((string) $f['align']) . ';' ?>"><?= $statusBlock ? '' : h($value) ?></div>
      <?php endforeach; ?>
      <?php foreach ($template['widgets'] as $widget): $wt = (string) ($widget['type'] ?? ''); ?>
        <?php if ($wt === 'line' || $wt === 'strike'): ?>
        <div class="qsl-widget-line" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;width:<?= h((string) $widget['width']) ?>%;border-top-width:<?= max(2, (float) $widget['size'] / 4) ?>px;<?= $wt === 'strike' ? 'border-top-style:double;' : '' ?>"></div>
        <?php elseif ($wt === 'block'): ?>
        <div class="qsl-widget-block" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;width:<?= h((string) ($widget['size_mm'] ?? 10)) ?>mm;height:<?= h((string) ($widget['size_mm'] ?? 10)) ?>mm"><svg viewBox="0 0 100 100" preserveAspectRatio="none" style="display:block;width:100%;height:100%"><rect width="100" height="100" fill="#000"/></svg></div>
        <?php elseif ($wt === 'rmks'): ?>
        <?php $rmks = is_array($card['rmks'] ?? null) ? $card['rmks'] : []; $rmksText = trim((string) ($rmks['text'] ?? '')); if ($rmksText === '') continue; ?>
        <div class="qsl-rmks" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;width:<?= h((string) $widget['width']) ?>%;font-size:<?= h((string) $widget['size']) ?>pt"><span class="qsl-rmks-text"><?= h($rmksText) ?></span></div>
        <?php elseif ($wt === 'field'): ?>
        <?php
          $qsoIndex = (int) ($widget['qso_index'] ?? 0);
          $fieldValue = QslCard::qsoFieldValue($card, $qsoIndex, (string) ($widget['field'] ?? ''));
          if ($fieldValue === '') continue;
        ?>
        <div class="qsl-widget" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;font-size:<?= h((string) $widget['size']) ?>pt"><?= h($fieldValue) ?></div>
        <?php else: ?>
        <div class="qsl-widget" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;font-size:<?= h((string) $widget['size']) ?>pt"><?= h($wt === 'check' ? (($widget['text'] ?? '') !== '' ? $widget['text'] : '✓') : (string) ($widget['text'] ?? '')) ?></div>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if ($blankMarker): ?><div class="qsl-blank-marker" style="left:<?= h((string) $blankMarker['x']) ?>%;top:<?= h((string) $blankMarker['y']) ?>%;width:<?= h((string) $blankMarker['width']) ?>%"><?= h(QslCard::blankMarkerText((float) $blankMarker['width'])) ?></div><?php endif; ?>
    </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="print-note no-print">打印前请选择实际卡片尺寸 <?= $w ?> × <?= $h ?> mm、100%、无页边距。页面中的卡片图片仅用于屏幕预览，打印时不会输出；服务器不连接打印机。</p>
  <script src="assets/print.js"></script>
</body>
</html>
