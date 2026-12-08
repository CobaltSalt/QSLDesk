<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
if (!Auth::check()) { header('Location: index.php'); exit; }
if (!Auth::canWrite($pdo)) { http_response_code(403); exit('只读账户不能预览模板'); }
$ownerId = Auth::ownerId($pdo);
$owner = Db::one($pdo, 'SELECT * FROM app_user WHERE id = ?', [$ownerId]);
if (!$owner) { http_response_code(404); exit('账户不存在'); }
$service = new PublicRequestService($pdo, $config);
$faces = array_values(array_filter($service->facesForSettings($owner), static fn (array $f): bool => (string) ($f['kind'] ?? '') === 'postcard'));
$requestId = (int) ($_GET['request'] ?? 0);
$request = null;
if ($requestId > 0) {
    try {
        $request = (new QslService($pdo, $config))->requestGet($requestId);
    } catch (Throwable $e) {
        http_response_code(404);
        exit('申请不存在');
    }
    if ((string) ($request['kind'] ?? '') !== 'postcard') {
        http_response_code(409);
        exit('这条申请不是明信片');
    }
}
$face = null;
$requested = $request ? (string) ($request['postcard']['face_id'] ?? '') : trim((string) ($_GET['face'] ?? ''));
foreach ($faces as $item) {
    if ($requested !== '' && (string) ($item['id'] ?? '') === $requested) { $face = $item; break; }
}
if (!$face && $faces) { $face = $faces[0]; }
if (!$face && $request) {
    $face = ['name' => '已删除卡面（使用申请快照）', 'template_id' => (string) ($request['postcard']['template_id'] ?? $request['template_id'] ?? ''), 'image' => (string) ($request['postcard']['face_image'] ?? ''), 'orientation' => (string) ($request['postcard']['orientation'] ?? 'landscape')];
}
if (!$face) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">还没有明信片卡面，请先在个人设置中添加。</p>';
    exit;
}
$template = PostcardTemplate::get($pdo);
$w = (float) ($template['width_mm'] ?? 150);
$h = (float) ($template['height_mm'] ?? 100);
$orientation = (string) ($request['postcard']['orientation'] ?? ($face['orientation'] ?? ($template['orientation'] ?? 'landscape')));
$orientation = $orientation === 'portrait' ? 'portrait' : 'landscape';
if ($orientation === 'portrait' && $w > $h) { [$w, $h] = [$h, $w]; }
if ($orientation === 'landscape' && $h > $w) { [$w, $h] = [$h, $w]; }
$pcCss = PostcardTemplate::css(array_merge($template, ['width_mm' => $w, 'height_mm' => $h]));
$image = (string) ($request['postcard']['face_image'] ?? ($face['image'] ?? ''));
$imageUrl = $image !== '' ? 'qsl_image.php?file=' . rawurlencode(basename($image)) : '';
$backImage = (string) ($request['postcard']['back_image'] ?? ($face['back_image'] ?? ''));
$backImageUrl = $backImage !== '' ? 'qsl_image.php?file=' . rawurlencode(basename($backImage)) : '';
if ($request) {
    $addr = is_array($request['address'] ?? null) ? $request['address'] : [];
    $sample = [
        'message' => (string) ($request['postcard']['message'] ?? ''),
        'name' => (string) ($addr['name'] ?? ''),
        'addr1' => (string) ($addr['addr1'] ?? ''),
        'addr2' => (string) ($addr['addr2'] ?? ''),
        'addr3' => (string) ($addr['addr3'] ?? ''),
        'addr4' => (string) ($addr['addr4'] ?? ''),
        'country' => (string) ($addr['country'] ?? ''),
        'postcode' => (string) ($addr['postcode'] ?? ''),
    ];
} else {
    $sample = [
        'message' => "您好，这是一张明信片留言示例。\n感谢通联，73！",
        'name' => '张三',
        'addr1' => '1-2-3 示例町',
        'addr2' => '示例区',
        'addr3' => 'Tokyo',
        'addr4' => '100-0001',
        'country' => 'Japan',
        'postcode' => '100-0001',
    ];
}
$station = (string) (($owner['station_callsign'] ?? '') !== '' ? $owner['station_callsign'] : ($owner['callsign'] ?? ''));
$pcValues = [
    'message' => (string) ($sample['message'] ?? ''),
    'name' => (string) ($sample['name'] ?? ''),
    'addr1' => (string) ($sample['addr1'] ?? ''),
    'addr2' => (string) ($sample['addr2'] ?? ''),
    'addr3' => (string) ($sample['addr3'] ?? ''),
    'addr4' => (string) ($sample['addr4'] ?? ''),
    'postcode' => (string) ($sample['postcode'] ?? ''),
    'country' => (string) ($sample['country'] ?? ''),
    'station' => $station,
];
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $request ? '明信片申请预览' : '明信片模板预览' ?></title>
<style>
*{box-sizing:border-box}html,body{margin:0;padding:0}body{background:#e8edf4;color:#0f172a;font-family:"Noto Sans SC","Microsoft YaHei",sans-serif}
.top{position:sticky;top:0;z-index:5;display:flex;gap:12px;align-items:center;padding:12px 18px;background:#0f172a;color:#e2e8f0;flex-wrap:wrap}.top h1{font-size:15px;margin:0 0 2px}.top p{font-size:11px;margin:0;color:#94a3b8}.top .grow{flex:1}.btn{border:1px solid #cbd5e1;border-radius:8px;padding:8px 13px;background:#fff;color:#0f172a;font-size:13px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center}.btn-primary{background:#14b8a6;border-color:#14b8a6;color:#04211d}
.sheets{padding:20px;display:flex;flex-wrap:wrap;justify-content:center;gap:18px;overflow-x:auto}.postcard{position:relative;width:min(var(--pc-w),42vw);aspect-ratio:var(--pc-ar);height:auto;flex:0 1 auto;overflow:hidden;background:#fff;box-shadow:0 8px 22px rgba(15,23,42,.16);<?= $pcCss ?>}
.postcard.front{background:#eef2f7}.postcard-front-img{width:100%;height:100%;object-fit:cover;display:block}
.postcard.back{position:relative}.postcard-back-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none}
.pc-field{position:absolute;transform:translateY(-50%);z-index:1;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.4;overflow:hidden}
.pc-field.postcode{font-family:"DejaVu Sans Mono",monospace;font-weight:700}
.pc-stamp{position:absolute;transform:translateY(-50%);border:.3mm dashed #64748b;display:grid;place-items:center;color:#64748b;font-size:7pt;z-index:1}
.pc-line{position:absolute;transform:translateY(-50%);border-top:.3mm solid #334155;z-index:1}
.badge-page{position:absolute;left:4mm;top:3mm;background:rgba(15,23,42,.72);color:#fff;font-size:8pt;padding:1mm 2mm;border-radius:2mm}
.note{max-width:760px;margin:0 auto 20px;text-align:center;color:#475569;font-size:12px;padding:0 20px}
@media(max-width:700px){.sheets{padding:12px;gap:10px}.postcard{width:88vw}}
</style></head><body>
<div class="top"><div class="grow"><h1><?= $request ? '明信片申请预览' : '明信片模板预览' ?></h1><p><?= h((string) ($face['name'] ?? '明信片')) ?> · <?= h($orientation) ?> · <?= $w ?> × <?= $h ?> mm · <?= $request ? '申请数据' : '示例数据' ?></p></div><a class="btn" href="index.php#/settings">返回设置</a></div>
<div class="sheets">
  <div class="postcard front"><span class="badge-page">正面 / FRONT</span><?php if ($imageUrl !== ''): ?><img class="postcard-front-img" src="<?= h($imageUrl) ?>" alt=""><?php endif; ?></div>
  <div class="postcard back"><?php if ($backImageUrl !== ''): ?><img class="postcard-back-bg" src="<?= h($backImageUrl) ?>" alt=""><?php endif; ?><span class="badge-page">背面 / BACK</span>
    <?php foreach ($template['fields'] as $field): ?>
      <?php
        $ft = (string) ($field['type'] ?? 'field');
        $val = $ft === 'field' ? trim((string) ($pcValues[$field['key'] ?? ''] ?? '')) : '';
        if ($ft === 'field' && $val === '') continue;
        $style = 'left:' . h((string) $field['x']) . '%;top:' . h((string) $field['y']) . '%;width:' . h((string) $field['width']) . '%;font-size:' . h((string) $field['size']) . 'pt;text-align:' . h((string) $field['align']) . ';';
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
<p class="note">正面为卡面图片；背面独立排版，包含留言、地址、邮编、国家、邮票框和本台信息。<?= $request ? '当前显示该申请的实际数据。' : '当前为示例数据；打开申请详情可预览实际申请。' ?></p>
</body></html>
