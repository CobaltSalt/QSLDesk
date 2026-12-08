<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
if (!Auth::check()) {
    http_response_code(401);
    exit('Login required');
}
$service = new QslService($pdo, $config);
try {
    $preview = $service->requestPreview((int) ($_GET['id'] ?? 0));
} catch (Throwable $e) {
    http_response_code(404);
    exit('Preview unavailable');
}
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'self'");
$cards = $preview['cards'];
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>QSL Preview</title>
<style>
  * { box-sizing: border-box; }
  html, body { margin:0; padding:0; background:#eef2f7; color:#000; font-family:"Noto Sans SC","Microsoft YaHei",monospace,sans-serif; }
  .preview-sheet { padding:14px; display:flex; flex-direction:column; align-items:center; gap:14px; }
  .preview-label { align-self:stretch; color:#475569; font-size:11px; text-align:center; }
  .qsl-page { position:relative; width:var(--w); height:var(--h); overflow:hidden; background:#fff; box-shadow:0 8px 22px rgba(15,23,42,.16); }
  .qsl { position:absolute; inset:0; background:#fff; color:#000; overflow:hidden; }
  .qsl-bg { position:absolute; inset:0; width:100%; height:100%; object-fit:fill; opacity:.35; pointer-events:none; }
  .qsl-field { position:absolute; white-space:pre-wrap; line-height:1.15; transform:translateY(-50%); }
  .qsl-field.qsl-status-block { background:#000; color:transparent; padding:0; min-width:0; min-height:0; line-height:0; font-size:0; aspect-ratio:1; }
  .qsl-widget { position:absolute; transform:translateY(-50%); white-space:pre-wrap; }
  .qsl-widget-line { position:absolute; transform:translateY(-50%); border-top:2px solid #000; }
  .qsl-widget-block { position:absolute; transform:translateY(-50%); background:#000; }
</style>
</head>
<body>
<div class="preview-sheet">
  <div class="preview-label">按 Wavelog QSO 数据生成的预览 / Preview from Wavelog QSO data</div>
  <?php foreach ($cards as $index => $card): $template = $card['template']; $values = $card['values']; $w = (float) $template['width_mm']; $h = (float) $template['height_mm']; $image = (string) ($template['image'] ?? ''); ?>
  <div class="qsl-page" style="--w:<?= $w ?>mm;--h:<?= $h ?>mm">
    <div class="qsl">
      <?php if ($image !== ''): ?><img class="qsl-bg" src="qsl_image.php?file=<?= rawurlencode($image) ?>" alt=""><?php endif; ?>
      <?php foreach (QslCard::FIELDS as $key => $label): $f = $template['fields'][$key] ?? null; if (!$f): continue; endif; $value = trim((string) ($values[$key] ?? '')); if ($value === '') continue; $statusBlock = in_array($key, ['pse', 'tnx'], true); ?>
      <div class="qsl-field<?= $statusBlock ? ' qsl-status-block' : '' ?>" style="left:<?= h((string) $f['x']) ?>%;top:<?= h((string) $f['y']) ?>%;<?= $statusBlock ? 'width:' . h((string) $f['size']) . 'mm;height:' . h((string) $f['size']) . 'mm;' : 'font-size:' . h((string) $f['size']) . 'pt;text-align:' . h((string) $f['align']) . ';' ?>"><?= $statusBlock ? '' : h($value) ?></div>
      <?php endforeach; ?>
      <?php foreach ($template['widgets'] as $widget): $wt = (string) ($widget['type'] ?? ''); ?>
        <?php if ($wt === 'line' || $wt === 'strike'): ?>
        <div class="qsl-widget-line" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;width:<?= h((string) $widget['width']) ?>%;border-top-width:<?= max(1, (float) $widget['size'] / 4) ?>px;<?= $wt === 'strike' ? 'border-top-style:double;' : '' ?>"></div>
        <?php elseif ($wt === 'block'): ?>
        <div class="qsl-widget-block" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;width:<?= h((string) ($widget['size_mm'] ?? 10)) ?>mm;height:<?= h((string) ($widget['size_mm'] ?? 10)) ?>mm"></div>
        <?php elseif ($wt === 'field'): ?>
        <?php $fieldValue = trim((string) ($values[$widget['field'] ?? ''] ?? '')); if ($fieldValue === '') continue; ?>
        <div class="qsl-widget" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;font-size:<?= h((string) $widget['size']) ?>pt"><?= h($fieldValue) ?></div>
        <?php else: ?>
        <div class="qsl-widget" style="left:<?= h((string) $widget['x']) ?>%;top:<?= h((string) $widget['y']) ?>%;font-size:<?= h((string) $widget['size']) ?>pt"><?= h($wt === 'check' ? (($widget['text'] ?? '') !== '' ? $widget['text'] : '✓') : (string) ($widget['text'] ?? '')) ?></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <?php if (!$cards): ?><div class="preview-label">没有可预览的 QSO。</div><?php endif; ?>
</div>
</body>
</html>
