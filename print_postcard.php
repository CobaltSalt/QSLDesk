<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
if (!Auth::check()) { header('Location: index.php'); exit; }
$jobId = (int) ($_GET['job'] ?? 0);
$service = new QslService($pdo, $config);
try { $job = $service->printJobGet($jobId, true); } catch (Throwable $e) { http_response_code(404); exit('打印任务不存在'); }
$payload = $job['payload'];
if (($payload['mode'] ?? '') !== 'postcard') { header('Location: print.php?job=' . $jobId); exit; }
$template = PostcardTemplate::normalize(is_array($payload['template'] ?? null) ? $payload['template'] : []);
$pc = is_array($payload['postcard'] ?? null) ? $payload['postcard'] : [];
$w = (float) $template['width_mm']; $h = (float) $template['height_mm'];
$orientation = (string) ($pc['orientation'] ?? ($template['orientation'] ?? 'landscape'));
$orientation = $orientation === 'portrait' ? 'portrait' : 'landscape';
if ($orientation === 'portrait' && $w > $h) { [$w, $h] = [$h, $w]; }
if ($orientation === 'landscape' && $h > $w) { [$w, $h] = [$h, $w]; }
$pcCss = PostcardTemplate::css(array_merge($template, ['width_mm' => $w, 'height_mm' => $h]));
$image = (string) ($pc['face_image'] ?? '');
$imageUrl = $image !== '' ? 'qsl_image.php?file=' . rawurlencode(basename($image)) : '';
$backImage = (string) ($pc['back_image'] ?? '');
$backImageUrl = $backImage !== '' ? 'qsl_image.php?file=' . rawurlencode(basename($backImage)) : '';
$address = is_array($pc['address'] ?? null) ? $pc['address'] : [];
$lines = array_values(array_filter([
    (string) ($address['addr1'] ?? ''),
    (string) ($address['addr2'] ?? ''),
    (string) ($address['addr3'] ?? ''),
    (string) ($address['addr4'] ?? ''),
]));
$country = (string) ($address['country'] ?? '');
$postcode = (string) ($address['postcode'] ?? '');
$applicant = (string) ($pc['callsign'] ?? '');
$pcValues = [
    'message' => (string) ($pc['message'] ?? ''),
    'name' => (string) ($address['name'] ?? $applicant),
    'addr1' => (string) ($address['addr1'] ?? ''),
    'addr2' => (string) ($address['addr2'] ?? ''),
    'addr3' => (string) ($address['addr3'] ?? ''),
    'addr4' => (string) ($address['addr4'] ?? ''),
    'postcode' => (string) ($address['postcode'] ?? ''),
    'country' => (string) ($address['country'] ?? ''),
    'station' => (string) ($pc['station'] ?? ''),
];
?><!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>打印明信片 · <?= (int) $job['id'] ?></title>
<style>
  *{box-sizing:border-box} html,body{margin:0;padding:0} body{background:#e8edf4;color:#000;font-family:"Noto Sans SC","Microsoft YaHei",sans-serif}
  .controls{position:sticky;top:0;z-index:10;display:flex;gap:10px;align-items:center;padding:12px 18px;background:#0f172a;color:#e2e8f0}
  .controls .grow{flex:1}.controls h1{font-size:15px;margin:0 0 2px}.controls p{font-size:12px;margin:0;color:#94a3b8}
  .btn{border:1px solid transparent;border-radius:8px;padding:9px 14px;font-size:13px;font-weight:600;text-decoration:none;display:inline-flex;cursor:pointer}.btn-ghost{background:rgba(255,255,255,.08);color:#e2e8f0;border-color:rgba(255,255,255,.16)}.btn-light{background:#fff;color:#0f172a}.btn-primary{background:#14b8a6;color:#04211d}
  .sheets{padding:20px;display:flex;flex-direction:column;align-items:center;gap:18px}.postcard{position:relative;width:<?= $w ?>mm;height:<?= $h ?>mm;overflow:hidden;background:#fff;box-shadow:0 8px 22px rgba(15,23,42,.16);page-break-after:always;break-after:page;<?= $pcCss ?>}
  .postcard.front{background:#eef2f7}.postcard-front-img{width:100%;height:100%;object-fit:cover;display:block}
  .postcard.back{position:relative}.postcard-back-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none}
  .pc-field{position:absolute;transform:translateY(-50%);z-index:1;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.4;overflow:hidden}
  .pc-field.postcode{font-family:"DejaVu Sans Mono",monospace;font-weight:700}
  .pc-stamp{position:absolute;transform:translateY(-50%);border:.3mm dashed #64748b;display:grid;place-items:center;color:#64748b;font-size:7pt;z-index:1}
  .pc-line{position:absolute;transform:translateY(-50%);border-top:.3mm solid #334155;z-index:1}
  .badge-page{position:absolute;left:5mm;top:4mm;background:rgba(15,23,42,.72);color:#fff;font-size:8pt;padding:1mm 2mm;border-radius:2mm;z-index:2}
  .print-note{max-width:720px;margin:18px auto;text-align:center;color:#475569;font-size:12px}
  @page{size:<?= $w ?>mm <?= $h ?>mm;margin:0}
  @media print{body{background:#fff}.no-print{display:none!important}.sheets{padding:0;display:block;gap:0}.postcard{box-shadow:none;margin:0}.postcard:last-child{page-break-after:auto;break-after:auto}.badge-page{display:none!important}}
</style></head>
<body data-job="<?= (int) $job['id'] ?>" data-csrf="<?= h(csrf_token()) ?>" data-auto="<?= isset($_GET['auto']) && $_GET['auto'] === '1' ? '1' : '0' ?>">
<div class="controls no-print"><div class="grow"><h1>打印明信片 · 任务 #<?= (int) $job['id'] ?></h1><p><?= $w ?> × <?= $h ?> mm · 双面 · 100% · 无页边距</p></div><a class="btn btn-ghost" href="index.php#/print">返回队列</a><button class="btn btn-light" id="btn-mark" type="button">确认已打印</button><button class="btn btn-primary" id="btn-print" type="button">打印</button></div>
<div class="sheets">
  <div class="postcard front">
    <span class="badge-page">正面 / FRONT</span>
    <?php if ($imageUrl !== ''): ?><img class="postcard-front-img" src="<?= h($imageUrl) ?>" alt=""><?php endif; ?>
  </div>
  <div class="postcard back">
    <?php if ($backImageUrl !== ''): ?><img class="postcard-back-bg" src="<?= h($backImageUrl) ?>" alt=""><?php endif; ?>
    <span class="badge-page">背面 / BACK</span>
    <?php foreach ($template['fields'] as $field): ?>
      <?php
        $ft = (string) ($field['type'] ?? 'field');
        $val = $ft === 'field' ? trim((string) ($pcValues[$field['key'] ?? ''] ?? '')) : '';
        if ($ft === 'field' && $val === '') continue;
        $style = 'left:' . h((string) $field['x']) . '%;top:' . h((string) $field['y']) . '%;width:' . h((string) $field['width']) . '%;' . 'font-size:' . h((string) $field['size']) . 'pt;text-align:' . h((string) $field['align']) . ';';
        if ($ft === 'field') $style .= 'letter-spacing:' . h((string) $field['spacing']) . 'mm;height:' . h((string) $field['height']) . '%;';
      ?>
      <?php if ($ft === 'stamp'): ?>
      <div class="pc-stamp" style="left:<?= h((string) $field['x']) ?>%;top:<?= h((string) $field['y']) ?>%;width:<?= h((string) $field['width']) ?>%;height:<?= h((string) $field['height']) ?>%"><?= h((string) ($field['text'] ?? '邮票 / STAMP')) ?></div>
      <?php elseif ($ft === 'line'): ?>
      <div class="pc-line" style="left:<?= h((string) $field['x']) ?>%;top:<?= h((string) $field['y']) ?>%;width:<?= h((string) $field['width']) ?>%"></div>
      <?php elseif ($ft === 'text'): ?>
      <div class="pc-field" style="<?= $style ?>"><?= h((string) ($field['text'] ?? '')) ?></div>
      <?php else: ?>
      <div class="pc-field <?= h((string) $field['key']) ?>" style="<?= $style ?>"><?= h($val) ?></div>
      <?php endif; ?>
    <?php endforeach; ?>
    </div>
</div>
<p class="print-note no-print">明信片按正面图片和背面地址分两页打印。请选择实际卡片尺寸、100%（实际大小）并关闭页边距；双面打印请按打印机说明翻转纸张。</p>
<script src="assets/print.js"></script>
</body></html>
