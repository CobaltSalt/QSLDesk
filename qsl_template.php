<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

if (!Auth::check()) {
    header('Location: index.php');
    exit;
}
if (!Auth::canWrite($pdo)) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">只读账户不能编辑模板。</p>';
    exit;
}
$kind = (string) ($_GET['kind'] ?? '') === 'eb' ? 'eb' : 'qsl';
$requestedId = trim((string) ($_GET['id'] ?? ''));
$isNew = isset($_GET['new']);
$scopeTemplates = $kind === 'eb' ? QslCard::ebTemplates($pdo) : QslCard::templates($pdo);
if ($requestedId !== '' && !$isNew && !isset($scopeTemplates[$requestedId])) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">模板不存在或不属于当前账户。</p>';
    exit;
}
if ($kind === 'eb') {
    $templates = QslCard::ebTemplates($pdo);
    if ($isNew || ($requestedId === '' && !$templates)) {
        $template = QslCard::normalize([], QslCard::ebDefaults());
        $template['id'] = '';
        $template['name'] = '新 EyeBall 卡模板';
    } else {
        $template = QslCard::ebTemplate($pdo, $requestedId);
    }
    $summary = QslCard::ebTemplateSummary($template);
    $fieldLabels = QslCard::EB_FIELDS;
    $fieldGroups = QslCard::EB_FIELD_GROUPS;
    $fieldDefaults = QslCard::ebDefaults()['fields'];
    $saveAction = 'eb.template.save';
    $editorTitle = 'EyeBall 卡模板';
} else {
    $templates = QslCard::templates($pdo);
    if ($isNew || ($requestedId === '' && !$templates)) {
        $template = QslCard::normalize([]);
        $template['id'] = '';
        $template['name'] = '新 QSL 模板';
    } else {
        $template = QslCard::template($pdo, $requestedId);
    }
    $summary = QslCard::templateSummary($template);
    $fieldLabels = QslCard::FIELDS;
    $fieldGroups = QslCard::FIELD_GROUPS;
    $fieldDefaults = QslCard::defaults()['fields'];
    $saveAction = 'qsl.template.save';
    $editorTitle = 'QSL 卡模板';
}

$csrf = csrf_token();
$timeUtcSample = gmdate('H:i');
$timeBjtSample = gmdate('H:i', time() + 8 * 3600);
$samples = [
    'qso_date' => '2026-12-31', 'year' => '2026', 'month' => '12', 'day' => '31',
    'time_on' => $timeUtcSample, 'time_utc' => $timeUtcSample, 'time_bjt' => $timeBjtSample, 'call' => 'BD3RER',
    'mode' => 'FT8', 'band' => '20m', 'freq' => '14.074', 'rst_sent' => '599', 'rst_rcvd' => '599',
    'sat_name' => 'FO-29', 'sat_freq' => '↑145.900/↓435.500', 'sat_freq_line' => '↑145.900 ↓435.500', 'uplink_freq' => '145.900', 'downlink_freq' => '435.500', 'station_grid' => 'OM89', 'pse' => 'PSE', 'tnx' => 'TNX',
];
if ($kind === 'eb') {
    $samples = [
        'serial' => 'EYEBALL-20261231-ABCD', 'callsign' => 'BD3RER', 'location' => 'Beijing',
        'qso_date' => '2026-12-31', 'year' => '2026', 'month' => '12', 'day' => '31',
        'time_on' => $timeUtcSample, 'time_utc' => $timeUtcSample, 'time_bjt' => $timeBjtSample,
        'notes' => 'Eyeball QSO',
    ];
}
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($editorTitle) ?></title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #eef2f7; color: #0f172a; font-family: "Noto Sans SC", "Microsoft YaHei", system-ui, sans-serif; }
  .top { position: sticky; top: 0; z-index: 5; display: flex; gap: 12px; align-items: center; padding: 12px 20px; background: #0f172a; color: #e2e8f0; }
  .top h1 { font-size: 16px; margin: 0 0 2px; }
  .top p { margin: 0; color: #94a3b8; font-size: 12px; }
  .top .grow { flex: 1; }
  .btn { border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 13px; background: #fff; color: #0f172a; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
  .btn-primary { background: #14b8a6; border-color: #14b8a6; color: #04211d; }
  .btn-ghost { background: rgba(255,255,255,.08); border-color: rgba(255,255,255,.18); color: #e2e8f0; }
  .wrap { max-width: 1120px; margin: 20px auto 50px; padding: 0 16px; display: grid; grid-template-columns: minmax(0, 1fr) 330px; gap: 18px; }
  .panel { background: #fff; border: 1px solid #dbe3ee; border-radius: 12px; padding: 16px; }
  .panel h2 { font-size: 14px; margin: 0 0 12px; }
  .canvas-wrap { background: #f8fafc; border: 1px dashed #94a3b8; border-radius: 8px; padding: 12px; }
  .canvas { position: relative; width: 100%; background-color: #fff; background-image: linear-gradient(#eef2f7 1px, transparent 1px), linear-gradient(90deg, #eef2f7 1px, transparent 1px); background-size: 5% 5%; border: 1px solid #cbd5e1; overflow: hidden; touch-action: none; }
  .canvas img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: fill; opacity: .55; pointer-events: none; }
  .canvas .placeholder { position: absolute; inset: 0; display: grid; place-items: center; color: #94a3b8; font-size: 13px; }
  .field-box { position: absolute; min-width: 20px; padding: 0; border: 1px solid transparent; background: transparent; color: #0f172a; cursor: move; user-select: none; white-space: nowrap; transform: translate(0, -50%); }
  .field-box::before, .widget-box::before { display: none !important; }
  .field-box:hover { outline: 1px dashed #f59e0b; outline-offset: 2px; }
  .field-box.active { border-color: transparent; box-shadow: none; outline: 2px solid #0ea5e9; outline-offset: 2px; }
  .field-box:focus { outline: 2px solid #0ea5e9; outline-offset: 2px; }
  .field-box.qsl-status-block { background: #000; padding: 0; border: 0; min-width: 0; min-height: 0; line-height: 0; font-size: 0; aspect-ratio: 1; box-sizing: border-box; }
  .field-remove { display: none; position: absolute; top: -9px; right: -9px; width: 16px; height: 16px; border: 1px solid #fff; border-radius: 50%; background: #dc2626; color: #fff; font-size: 12px; line-height: 12px; padding: 0; cursor: pointer; z-index: 2; }
  .field-box:hover .field-remove, .field-box.active .field-remove { display: block; }
  .widget-box { position: absolute; padding: 1px 3px; border: 1px dashed #0ea5e9; background: rgba(255,255,255,.75); cursor: move; user-select: none; transform: translateY(-50%); white-space: nowrap; }
  .widget-box.text-widget { border: 1px solid transparent; background: transparent; padding: 0; }
  .widget-box.text-widget:hover { outline: 1px dashed #0ea5e9; outline-offset: 2px; }
  .widget-box.line-widget { border: 0; background: transparent; padding: 0; }
  .widget-box.line-widget::before { top: -15px; }
  .widget-line { display: block; width: 100%; border-top: 2px solid #000; }
  .widget-box[data-type="strike"] .widget-line { border-top-style: double; }
  .widget-box.block-widget { border: 1px dashed #0ea5e9; background: transparent; padding: 0; }
  .widget-block { display: block; width: 100%; height: 100%; background: #000; }
  .palette { display: flex; gap: 6px; flex-wrap: wrap; margin: 10px 0; }
  .widget-row { display: grid; grid-template-columns: minmax(0, 1fr) 46px 46px 46px 72px 24px; gap: 3px; align-items: center; padding: 5px 0; border-bottom: 1px solid #e2e8f0; font-size: 11px; }
  .widget-row input[type=number] { width: 44px; }
  .widget-row .del { border: 0; background: #fee2e2; color: #b91c1c; border-radius: 4px; cursor: pointer; }
  .widget-row input:disabled { background: #f1f5f9; color: #94a3b8; }
  .widget-box.active { border-color: #0ea5e9; box-shadow: 0 0 0 2px rgba(14,165,233,.28); }
  .widget-box .resize-handle { position: absolute; right: -5px; bottom: -5px; width: 10px; height: 10px; border: 1px solid #fff; background: #0ea5e9; border-radius: 2px; cursor: nwse-resize; touch-action: none; }
  .widget-box.block-widget .resize-handle, .widget-box.block-widget .widget-remove { display: none !important; }
  .widget-remove { display: none; position: absolute; top: -9px; right: -9px; width: 16px; height: 16px; border: 1px solid #fff; border-radius: 50%; background: #dc2626; color: #fff; font-size: 12px; line-height: 12px; padding: 0; cursor: pointer; z-index: 2; }
  .widget-box:hover .widget-remove, .widget-box.active .widget-remove { display: block; }
  .widget-box:focus { outline: 2px solid #0ea5e9; outline-offset: 2px; }
  .widget-text { display: inline-block; }
  .rmks-box-icon, .rmks-box-text { display:inline-grid; place-items:center; min-height:1.5em; border:1px dashed #0ea5e9; border-radius:3px; padding:1px 4px; margin-right:3px; }
  .rmks-box-icon { min-width:1.6em; }
  .rmks-box-text { min-width:7em; }
  .widget-box.line-widget { min-height: 8px; }
  .widget-help { display: grid; grid-template-columns: minmax(0,1fr) 46px 46px 46px 72px 24px; gap: 3px; color: #64748b; font-size: 10px; padding: 4px 0; }
  .field-group { margin: 6px 0; }
  .field-group > summary { cursor: pointer; font-size: 12px; font-weight: 700; padding: 6px 2px; }
  .field-group.sub { margin: 4px 0 4px 8px; }
  .field-palette { display: flex; flex-wrap: wrap; gap: 5px; padding: 4px 0 8px; }
  .component-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:5px; margin:6px 0 4px; }
  .component-card { display:grid; grid-template-columns:24px minmax(0,1fr); grid-template-rows:auto auto; column-gap:6px; text-align:left; border:1px solid #dbe3ee; background:#fbfdff; color:#1e293b; border-radius:7px; padding:6px 7px; cursor:pointer; font:inherit; }
  .component-card b { grid-row:1 / span 2; align-self:center; display:grid; place-items:center; width:24px; height:24px; border-radius:5px; background:#e6f7f4; color:#0b7c72; font-size:13px; }
  .component-card strong { font-size:11.5px; line-height:1.3; }
  .component-card span { color:#64748b; font-size:9.5px; line-height:1.35; }
  .component-card:hover { border-color:#0f9d8f; background:#f0fdfa; }
  .field-chip { border: 1px solid #cbd5e1; background: #f8fafc; border-radius: 999px; padding: 4px 8px; font-size: 11px; cursor: grab; color: #0f172a; }
  .field-chip:active { cursor: grabbing; }
  .field-table .del { border: 0; background: #fee2e2; color: #b91c1c; border-radius: 4px; cursor: pointer; }
  .drop-hint { color: #0369a1; font-size: 11px; padding: 4px 0; }
  .field-scroll { max-height: 220px; overflow: auto; border: 1px solid #e2e8f0; border-radius: 6px; }
  .field-table { width: 100%; border-collapse: collapse; font-size: 12px; }
  .field-table th, .field-table td { padding: 6px 4px; border-bottom: 1px solid #e2e8f0; text-align: left; }
  .field-table input[type=number] { width: 58px; }
  .hint { color: #64748b; font-size: 12px; line-height: 1.6; }
  .row { display: flex; gap: 8px; align-items: center; }
  .row input[type=number] { width: 90px; }
  .msg { min-height: 20px; font-size: 12px; color: #047857; }
  .danger { color: #b91c1c; }
  @media (max-width: 900px) { .wrap { grid-template-columns: 1fr; } }
  body[data-theme="dark"] { background:#0b1220; color:#e5edf8; }
  body[data-theme="dark"] .panel { background:#111c31; border-color:#243247; }
  body[data-theme="dark"] .canvas-wrap { background:#0f1a2e; border-color:#334155; }
  body[data-theme="dark"] .hint, body[data-theme="dark"] .field-table th, body[data-theme="dark"] .widget-help { color:#94a3b8; }
  body[data-theme="dark"] .field-table td, body[data-theme="dark"] .widget-row { border-color:#243247; }
  body[data-theme="dark"] .field-scroll { border-color:#243247; }
  body[data-theme="dark"] .field-chip { background:#16243a; border-color:#334155; color:#e5edf8; }
  body[data-theme="dark"] .component-card { background:#16243a; border-color:#334155; color:#e5edf8; }
  body[data-theme="dark"] .component-card span { color:#94a3b8; }
  body[data-theme="dark"] input, body[data-theme="dark"] select, body[data-theme="dark"] textarea { background:#0f1a2e; color:#e5edf8; border-color:#334155; }
  body[data-theme="dark"] .field-table input, body[data-theme="dark"] .field-table select { background:#0f1a2e; color:#e5edf8; }
  body[data-theme="dark"] .canvas { background-color:#0f1a2e; background-image:linear-gradient(#1e293b 1px,transparent 1px),linear-gradient(90deg,#1e293b 1px,transparent 1px); border-color:#334155; }
  body[data-theme="dark"] .field-box { color:#e5edf8; }
  body[data-theme="dark"] .editor-meta > label { color:#cbd5e1; }
  body[data-theme="dark"] .widget-line { border-top-color:#e5edf8; }
  body[data-theme="dark"] .canvas img { opacity:.35; }
  body[data-theme="dark"] .placeholder { color:#64748b; }
  body[data-theme="dark"] .rmks-box-icon, body[data-theme="dark"] .rmks-box-text { border-color:#2dd4bf; color:#e5edf8; }
  body[data-theme="dark"] .widget-box { background:rgba(15,26,46,.78); }
  body[data-theme="dark"] .widget-box.text-widget { background:transparent; }
  .widget-box[data-type="rmks"] { white-space:normal; display:flex; align-items:center; gap:3px; }
  .rmks-box-text { flex:1 1 auto; white-space:normal; word-break:break-word; overflow-wrap:anywhere; line-height:1.35; text-align:left; min-width:0; }
  .rmks-box-icon { flex:0 0 auto; }
  .editor-meta { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:8px 12px; align-items:end; margin-bottom:10px; }
  .editor-meta > label { display:flex; align-items:center; gap:6px; color:#475569; font-size:11.5px; }
  .editor-meta > label input[type=text], .editor-meta > label input[type=number], .editor-meta > label select { width:100%; min-width:0; }
  .editor-meta > .check { align-self:center; }
  .editor-meta .grow-spacer { display:none; }
  .wrap { max-width:1240px; }
  .panel { box-shadow:0 1px 4px rgba(15,23,42,.04); }
  .field-group > summary { padding:8px 4px; }
  .field-scroll { max-height:260px; }
  @media (max-width:900px) { .editor-meta { grid-template-columns:1fr 1fr; } }
</style>
</head>
<body data-theme="<?= h((string) Settings::get($pdo, 'theme')) ?>">
<div class="top">
  <div class="grow"><h1><?= h($editorTitle) ?></h1><p>上传卡背图片后从字段库按需拖出字段；选中字段/部件按 Delete 删除，Ctrl+Z 撤销，Ctrl+C/V 复制粘贴。</p></div>
  <a class="btn btn-ghost" href="index.php#/settings">返回设置</a>
  <button class="btn" id="undo" type="button" title="撤销 Ctrl+Z">↶ 撤销</button>
  <button class="btn" id="redo" type="button" title="重做 Ctrl+Y">↷ 重做</button>
  <button class="btn btn-primary" id="save">保存模板</button>
</div>
<div class="wrap">
  <div class="panel">
    <div class="editor-meta">
      <label class="btn" style="cursor:pointer">上传卡背图片<input type="file" id="image-file" accept="image/jpeg,image/png,image/webp" style="display:none"></label>
      <span class="hint" id="image-state"><?= $summary['configured'] ? '已上传卡背' : '未上传卡背' ?></span>
      <span class="grow" style="flex:1"></span>
      <label class="hint">名称 <input id="card-name" type="text" value="<?= h((string) $template['name']) ?>" placeholder="例如 QSL 卡 A / EyeBall A" style="width:180px"></label>
      <label class="hint">宽 <input id="card-width" type="number" min="50" max="300" step="0.1" value="<?= h((string) $template['width_mm']) ?>"> mm</label>
      <label class="hint">高 <input id="card-height" type="number" min="40" max="250" step="0.1" value="<?= h((string) $template['height_mm']) ?>"> mm</label>
      <label class="hint">字体 <select id="card-font"><option value="">默认字体</option><?php foreach (FontLibrary::all() as $font): ?><option value="<?= h($font['file']) ?>" data-family="<?= h($font['family']) ?>" <?= (string) ($template['font'] ?? '') === $font['file'] ? 'selected' : '' ?>><?= h($font['name']) ?></option><?php endforeach; ?></select></label>
      <?php if ($kind === 'qsl'): ?>
      <label class="check"><input type="checkbox" id="multi-qso-enabled" <?= !empty($template['multi_qso']) ? 'checked' : '' ?>> 多 QSO 卡</label>
      <label class="hint">单卡 QSO 数量 <input id="qso-count" type="number" min="2" max="20" value="<?= h((string) max(2, (int) ($template['qso_count'] ?? 2))) ?>" style="width:64px" <?= empty($template['multi_qso']) ? 'disabled' : '' ?>></label>
      <label class="hint">占位方向 <select id="auto-direction" <?= empty($template['multi_qso']) ? 'disabled' : '' ?>><option value="vertical" <?= (string) ($template['auto_direction'] ?? 'vertical') === 'vertical' ? 'selected' : '' ?>>竖向</option><option value="horizontal" <?= (string) ($template['auto_direction'] ?? '') === 'horizontal' ? 'selected' : '' ?>>横向</option></select></label>
      <label class="hint">占位间距 % <input id="auto-gap" type="number" min="2" max="50" step="0.5" value="<?= h((string) ($template['auto_gap'] ?? 12)) ?>" style="width:64px" <?= empty($template['multi_qso']) ? 'disabled' : '' ?>></label>
      <label class="hint">空白线宽 % <input id="blank-width" type="number" min="20" max="98" step="1" value="<?= h((string) ($template['blank_width'] ?? 84)) ?>" style="width:64px" <?= empty($template['multi_qso']) ? 'disabled' : '' ?>></label>
      <button class="btn" id="apply-qso-gap" type="button" style="padding:6px 9px;font-size:11px">按间距重排占位</button>
      <label class="hint">预览 QSO 数 <input id="preview-qso" type="number" min="1" max="20" value="<?= h((string) max(1, (int) ($template['qso_count'] ?? 2) - 1)) ?>" style="width:64px" <?= empty($template['multi_qso']) ? 'disabled' : '' ?>><span class="hint">未使用的 QSO 占位会隐藏，只显示空白标记</span></label>
      <label class="hint">拖动方式 <select id="drag-scope"><option value="column">整列（同字段）</option><option value="row">整行（同 QSO）</option><option value="single">只拖一个</option></select></label>
      <?php endif; ?>
    </div>
    <div class="canvas-wrap">
      <div class="canvas" id="canvas">
        <?php if ($summary['image_url'] !== ''): ?><img id="card-image" src="<?= h($summary['image_url']) ?>" alt=""><?php endif; ?>
        <div class="placeholder" id="placeholder"<?= $summary['configured'] ? ' style="display:none"' : '' ?>>上传卡背图片后，在此拖动文字框</div>
        <?php foreach ($template['fields'] as $key => $f): $label = $fieldLabels[$key] ?? $key; ?>
        <?php $statusBlock = in_array($key, ['pse', 'tnx'], true); ?>
        <div class="field-box draggable<?= $statusBlock ? ' qsl-status-block' : '' ?>" tabindex="0" title="<?= h($label) ?>" data-field="<?= h($key) ?>" data-label="<?= h($label) ?>" style="left:<?= h((string) $f['x']) ?>%;top:<?= h((string) $f['y']) ?>%;<?= $statusBlock ? 'width:' . h((string) $f['size']) . 'mm;height:' . h((string) $f['size']) . 'mm;' : 'font-size:' . max(10, (float) $f['size'] * 1.6) . 'px;text-align:' . h((string) $f['align']) . ';' ?>"><?= $statusBlock ? '' : h($samples[$key] ?? $label) ?><button class="field-remove" type="button" data-remove-field-box="<?= h($key) ?>" title="删除字段">×</button></div>
        <?php endforeach; ?>
        <?php foreach ($template['widgets'] as $w): $wt = (string) $w['type']; $wField = (string) ($w['field'] ?? ''); $wQsoIndex = (int) ($w['qso_index'] ?? 0); $wLabel = $wt === 'field' ? '字段副本 · ' . ($fieldLabels[$wField] ?? $wField) : (['check' => '对钩', 'line' => '横线', 'strike' => '删除线', 'text' => '文字', 'block' => '黑色方块', 'rmks' => 'RMKS 寄语'][$wt] ?? '部件'); $wSample = $wt === 'field' ? ($samples[$wField] ?? ($fieldLabels[$wField] ?? $wField)) : ($w['text'] ?? ''); $blockSize = (float) ($w['size_mm'] ?? 10); $blockW = (float) $template['width_mm'] > 0 ? ($blockSize / (float) $template['width_mm'] * 100) : 10; $blockH = (float) $template['height_mm'] > 0 ? ($blockSize / (float) $template['height_mm'] * 100) : 10; ?>
        <div class="widget-box draggable<?= in_array($w['type'], ['line', 'strike'], true) ? ' line-widget' : ($w['type'] === 'block' ? ' block-widget' : ' text-widget') ?>" tabindex="0" title="<?= h($wLabel) ?>" data-id="<?= h($w['id']) ?>" data-type="<?= h($w['type']) ?>" data-field="<?= h($wField) ?>" data-size-mm="<?= h((string) $blockSize) ?>" data-qso-index="<?= h((string) $wQsoIndex) ?>" data-label="<?= h($wLabel) ?>" style="left:<?= h((string) $w['x']) ?>%;top:<?= h((string) $w['y']) ?>%;<?= in_array($w['type'], ['line', 'strike'], true) ? 'width:' . h((string) $w['width']) . '%;' : ($w['type'] === 'block' ? 'width:' . h((string) $blockW) . '%;height:' . h((string) $blockH) . '%;' : 'font-size:' . max(10, (float) $w['size'] * 1.6) . 'px;') ?>">
          <?php if (in_array($w['type'], ['line', 'strike'], true)): ?><span class="widget-line"></span><?php elseif ($w['type'] === 'block'): ?><span class="widget-block"></span><?php elseif ($w['type'] === 'field'): ?><span class="widget-text"><?= h($wSample) ?></span><?php elseif ($w['type'] === 'rmks'): ?><span class="rmks-box-text">RMKS 寄语</span><?php else: ?><span class="widget-text"><?= h($w['type'] === 'check' ? '✓' : ($w['text'] !== '' ? $w['text'] : '文字')) ?></span><?php endif; ?>
          <?php if ($wt !== 'block'): ?><button class="widget-remove" type="button" data-remove-widget="<?= h($w['id']) ?>" title="删除部件">×</button>
          <span class="resize-handle" data-resize-widget="<?= h($w['id']) ?>" title="拖动调整大小"></span><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if ($kind === 'qsl'): ?><div class="blank-preview" id="blank-preview" style="display:none">（以下空白）</div><?php endif; ?>
      </div>
    </div>
    <p class="hint" style="margin:10px 0 0">拖动字段和部件调整位置；字段默认折叠、按需拖出。图片不会打印，只作为卡背位置参考。建议先用普通纸试打。</p>
  </div>
  <div class="panel">
    <details class="field-group" id="active-fields">
      <summary>已放置字段（<?= count($template['fields']) ?>）</summary>
      <div style="text-align:right;margin:2px 0 6px"><button class="btn" type="button" id="field-clear" style="padding:4px 8px;font-size:11px">清空全部字段</button></div>
      <div class="field-scroll"><table class="field-table">
        <thead><tr><th>字段</th><th>字号/边长</th><th>对齐</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($template['fields'] as $key => $f): $label = $fieldLabels[$key] ?? $key; ?>
          <tr data-field-row="<?= h($key) ?>">
            <td><?= h($label) ?></td>
            <td><input type="number" data-size="<?= h($key) ?>" min="<?= in_array($key, ['pse', 'tnx'], true) ? 1 : 6 ?>" max="<?= in_array($key, ['pse', 'tnx'], true) ? 30 : 48 ?>" step="0.5" value="<?= h((string) $f['size']) ?>" title="<?= in_array($key, ['pse', 'tnx'], true) ? '黑色方块边长 mm' : '字号 pt' ?>"></td>
            <td><select data-align="<?= h($key) ?>"><option value="left" <?= $f['align'] === 'left' ? 'selected' : '' ?>>左</option><option value="center" <?= $f['align'] === 'center' ? 'selected' : '' ?>>中</option><option value="right" <?= $f['align'] === 'right' ? 'selected' : '' ?>>右</option></select></td>
            <td><button class="del" type="button" data-remove-field="<?= h($key) ?>" title="移除">×</button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </details>
    <details class="field-group">
      <summary>字段库（拖到卡片上）</summary>
      <?php foreach ($fieldGroups as $group => $keys): ?>
      <details class="field-group sub"><summary><?= h($group) ?></summary>
        <div class="field-palette">
          <?php foreach ($keys as $key): $label = $fieldLabels[$key] ?? $key; ?>
          <button class="field-chip" type="button" draggable="true" data-add-field="<?= h($key) ?>" data-label="<?= h($label) ?>" data-x="<?= h((string) ($fieldDefaults[$key]['x'] ?? 10)) ?>" data-y="<?= h((string) ($fieldDefaults[$key]['y'] ?? 10)) ?>" data-size="<?= h((string) ($fieldDefaults[$key]['size'] ?? 10)) ?>" data-align="<?= h((string) ($fieldDefaults[$key]['align'] ?? 'left')) ?>">＋ <?= h($label) ?></button>
          <?php endforeach; ?>
        </div>
      </details>
      <?php endforeach; ?>
    </details>
    <details class="field-group" id="widget-library">
      <summary>组件库</summary>
      <div class="component-grid">
        <button class="component-card" type="button" data-add-widget="text"><b>T</b><strong>文字</strong><span>固定文字或说明</span></button>
        <button class="component-card" type="button" data-add-widget="check"><b>✓</b><strong>对钩</strong><span>确认/已通联标记</span></button>
        <button class="component-card" type="button" data-add-widget="line"><b>—</b><strong>横线</strong><span>分隔线或填写线</span></button>
        <button class="component-card" type="button" data-add-widget="strike"><b>═</b><strong>删除线</strong><span>划除或装饰线</span></button>
        <button class="component-card" type="button" data-add-widget="block"><b>■</b><strong>黑色方块</strong><span>覆盖或定位色块</span></button>
        <button class="component-card" type="button" data-add-widget="rmks"><b>❞</b><strong>RMKS 寄语</strong><span>图标 + 文字，按卡片生成时间取库</span></button>
      </div>
      <p class="hint">「多 QSO 卡」开启后，字段副本可按 QSO 序号绑定；拖出两个「呼号」会自动分配 QSO 1 和 QSO 2，可在右侧下拉框手动修改。「RMKS 寄语」包含图标框和文字框。</p>
      <details class="field-group sub">
        <summary>已放置部件（<?= count($template['widgets']) ?>）</summary>
        <div class="widget-help"><span>内容</span><span>字号</span><span>宽/边长</span><span>高</span><span>QSO</span><span></span></div>
        <div id="widget-list">
      <?php foreach ($template['widgets'] as $w): ?>
      <?php $wt = (string) $w['type']; $wField = (string) ($w['field'] ?? ''); $wQsoIndex = (int) ($w['qso_index'] ?? 0); $wRowLabel = $wt === 'field' ? ($fieldLabels[$wField] ?? $wField) . ($wQsoIndex > 0 ? ' · QSO ' . $wQsoIndex : '') : (['check' => '对钩', 'text' => '文字', 'line' => '横线', 'strike' => '删除线', 'block' => '黑色方块', 'rmks' => 'RMKS 寄语'][$wt] ?? '部件'); ?>
      <div class="widget-row" data-widget-row="<?= h($w['id']) ?>">
        <input type="text" data-w-text="<?= h($w['id']) ?>" value="<?= h($w['text']) ?>" placeholder="<?= h($wRowLabel) ?>" title="<?= h($wRowLabel) ?>" <?= in_array($wt, ['line', 'strike', 'block', 'field'], true) ? 'disabled' : '' ?>>
        <input type="number" data-w-size="<?= h($w['id']) ?>" min="4" max="72" step="0.5" value="<?= h((string) $w['size']) ?>" title="字号/粗细" <?= $wt === 'block' ? 'disabled' : '' ?>>
        <input type="number" data-w-width="<?= h($w['id']) ?>" min="1" max="100" step="0.5" value="<?= h((string) ($wt === 'block' ? ($w['size_mm'] ?? 10) : $w['width'])) ?>" title="<?= $wt === 'block' ? '边长 mm（在右侧修改）' : '宽度百分比' ?>" <?= in_array($wt, ['check', 'text', 'field'], true) ? 'disabled' : '' ?>>
        <input type="number" data-w-height="<?= h($w['id']) ?>" min="1" max="100" step="1" value="<?= h((string) ($w['height'] ?? 10)) ?>" title="高度百分比" disabled>
        <select data-w-qso="<?= h($w['id']) ?>" title="绑定 QSO 序号" class="qso-index-select" <?= $wt !== 'field' ? 'disabled' : '' ?>><?php for ($qi = 1; $qi <= 20; $qi++): ?><option value="<?= $qi ?>" <?= $wQsoIndex === $qi ? 'selected' : '' ?>>QSO <?= $qi ?></option><?php endfor; ?></select>
        <button class="del" type="button" data-w-delete="<?= h($w['id']) ?>" title="删除部件">×</button>
      </div>
      <?php endforeach; ?>
        </div>
        <p class="hint">点击组件添加到画布；选中组件后按 Delete 删除；拖动右下角蓝色手柄调整字号、线长或方块尺寸。</p>
      </details>
    </details>
    <div class="msg" id="msg"></div>
  </div>
</div>
<script nonce="<?= h(defined('CSP_NONCE') ? CSP_NONCE : '') ?>">
(function () {
  var csrf = <?= json_encode($csrf) ?>;
  var image = <?= json_encode((string) $template['image']) ?>;
  var templateFont = <?= json_encode((string) ($template['font'] ?? '')) ?>;
  var templateId = <?= json_encode((string) $template['id']) ?>;
  var editorKind = <?= json_encode($kind) ?>;
  var canvas = document.getElementById('canvas');
  var fieldSamples = <?= json_encode($samples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var fieldLabels = {};
  document.querySelectorAll('[data-add-field]').forEach(function (chip) { fieldLabels[chip.dataset.addField] = chip.dataset.label; });
  var selected = null;
  function applyRatio() {
    var w = Number(document.getElementById('card-width').value) || 140;
    var h = Number(document.getElementById('card-height').value) || 90;
    canvas.style.aspectRatio = w + ' / ' + h;
  }
  function fieldBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.field-box'));
  }
  function updateActiveCount() {
    var summary = document.querySelector('#active-fields > summary');
    if (summary) summary.textContent = '已放置字段（' + fieldBoxes().length + '）';
  }
  function updateBoxStyle(box) {
    var key = box.dataset.field;
    var size = document.querySelector('[data-size="' + key + '"]');
    var align = document.querySelector('[data-align="' + key + '"]');
    if (key === 'pse' || key === 'tnx') {
      var mm = Math.max(1, Math.min(30, Number(size ? size.value : 4)));
      box.style.width = mm + 'mm';
      box.style.height = mm + 'mm';
      return;
    }
    if (size) box.style.fontSize = Math.max(10, Number(size.value) * 1.6) + 'px';
    if (align) box.style.textAlign = align.value;
  }
  function removeField(box) {
    var key = box.dataset.field;
    var row = document.querySelector('[data-field-row="' + key + '"]');
    box.remove();
    if (row) row.remove();
    if (selected === box) selected = null;
    updateActiveCount();
    if (!restoring) record();
  }
  function bindFieldRemove(box) {
    var remove = box.querySelector('[data-remove-field-box]');
    if (!remove) return;
    remove.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
    remove.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); removeField(box); });
  }
  function bindFieldDrag(box) {
    box.addEventListener('pointerdown', function (e) {
      if (e.target && e.target.classList.contains('field-remove')) return;
      selected = box;
      selectedWidget = null;
      document.querySelectorAll('.widget-box.active').forEach(function (b) { b.classList.remove('active'); });
      fieldBoxes().forEach(function (b) { b.classList.remove('active'); });
      box.classList.add('active');
      box.setAttribute('tabindex', '0');
      try { box.focus({ preventScroll: true }); } catch (err) { box.focus(); }
      box.setPointerCapture(e.pointerId);
      var rect = canvas.getBoundingClientRect();
      function move(ev) {
        var x = Math.max(0, Math.min(98, (ev.clientX - rect.left) / rect.width * 100));
        var y = Math.max(0, Math.min(98, (ev.clientY - rect.top) / rect.height * 100));
        box.style.left = x.toFixed(2) + '%';
        box.style.top = y.toFixed(2) + '%';
      }
      function up() {
        box.removeEventListener('pointermove', move);
        box.removeEventListener('pointerup', up);
        box.removeEventListener('pointercancel', up);
        record();
      }
      box.addEventListener('pointermove', move);
      box.addEventListener('pointerup', up);
      box.addEventListener('pointercancel', up);
    });
  }
  function bindFieldInputs(row, box) {
    var key = box.dataset.field;
    var size = row.querySelector('[data-size="' + key + '"]');
    var align = row.querySelector('[data-align="' + key + '"]');
    if (size) size.addEventListener('input', function () { updateBoxStyle(box); recordSoon(); });
    if (align) align.addEventListener('change', function () { updateBoxStyle(box); recordSoon(); });
    var remove = row.querySelector('[data-remove-field="' + key + '"]');
    if (remove) remove.addEventListener('click', function () { removeField(box); });
  }
  function addField(key, label, x, y, size, align, silent) {
    selectedWidget = null;
    document.querySelectorAll('.widget-box.active').forEach(function (b) { b.classList.remove('active'); });
    var existing = document.querySelector('.field-box[data-field="' + key + '"]');
    if (existing) {
      existing.classList.add('active');
      return existing;
    }
    var box = document.createElement('div');
    var statusBlock = key === 'pse' || key === 'tnx';
    box.className = 'field-box draggable active' + (statusBlock ? ' qsl-status-block' : '');
    box.dataset.field = key;
    box.dataset.label = label || key;
    box.title = label || key;
    box.style.left = Number(x || 10).toFixed(2) + '%';
    box.style.top = Number(y || 10).toFixed(2) + '%';
    if (statusBlock) {
      var blockMm = Math.max(1, Math.min(30, Number(size || 4)));
      box.style.width = blockMm + 'mm';
      box.style.height = blockMm + 'mm';
    } else {
      box.style.fontSize = Math.max(10, Number(size || 10) * 1.6) + 'px';
      box.style.textAlign = align || 'left';
      box.textContent = fieldSamples[key] || label || key;
    }
    updateQsoBadge(box);
    box.tabIndex = 0;
    box.insertAdjacentHTML('beforeend', '<button class="field-remove" type="button" data-remove-field-box="' + key + '" title="删除字段">×</button>');
    canvas.appendChild(box);
    bindFieldDrag(box);
    bindFieldRemove(box);
    if (!silent) {
      selected = box;
      selectedWidget = null;
      document.querySelectorAll('.widget-box.active').forEach(function (b) { b.classList.remove('active'); });
      fieldBoxes().forEach(function (b) { b.classList.remove('active'); });
      box.classList.add('active');
      try { box.focus({ preventScroll: true }); } catch (err) { box.focus(); }
    }
    var row = document.createElement('tr');
    row.dataset.fieldRow = key;
    row.innerHTML = '<td>' + label + '</td>' +
      '<td><input type="number" data-size="' + key + '" min="' + (statusBlock ? 1 : 6) + '" max="' + (statusBlock ? 30 : 48) + '" step="0.5" value="' + (size || (statusBlock ? 4 : 10)) + '" title="' + (statusBlock ? '黑色方块边长 mm' : '字号 pt') + '"></td>' +
      '<td><select data-align="' + key + '"><option value="left">左</option><option value="center">中</option><option value="right">右</option></select></td>' +
      '<td><button class="del" type="button" data-remove-field="' + key + '" title="移除">×</button></td>';
    var tbody = document.querySelector('#active-fields tbody');
    if (tbody) tbody.appendChild(row);
    var alignInput = row.querySelector('[data-align="' + key + '"]');
    if (alignInput) alignInput.value = align || 'left';
    bindFieldInputs(row, box);
    updateActiveCount();
    if (!silent) record();
    return box;
  }
  fieldBoxes().forEach(function (box) {
    bindFieldDrag(box);
    bindFieldRemove(box);
    var row = document.querySelector('[data-field-row="' + box.dataset.field + '"]');
    if (row) bindFieldInputs(row, box);
  });
  var clearFields = document.getElementById('field-clear');
  if (clearFields) clearFields.addEventListener('click', function () {
    if (!confirm('清空当前模板的所有字段？')) return;
    fieldBoxes().forEach(function (box) { box.remove(); });
    document.querySelectorAll('#active-fields tbody tr').forEach(function (row) { row.remove(); });
    updateActiveCount();
    record();
  });
  document.querySelectorAll('[data-add-field]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      addFieldAuto(chip.dataset.addField, chip.dataset.label, chip.dataset.x, chip.dataset.y, chip.dataset.size, chip.dataset.align);
    });
    chip.addEventListener('dragstart', function (e) {
      e.dataTransfer.setData('text/plain', chip.dataset.addField);
      e.dataTransfer.effectAllowed = 'copy';
    });
  });
  var selectedWidget = null;
  function selectWidget(box) {
    selectedWidget = box;
    document.querySelectorAll('.widget-box.active').forEach(function (b) { b.classList.remove('active'); });
    document.querySelectorAll('.field-box.active').forEach(function (b) { b.classList.remove('active'); });
    box.classList.add('active');
    box.setAttribute('tabindex', '0');
    try { box.focus({ preventScroll: true }); } catch (e) { box.focus(); }
  }
  function removeWidget(box) {
    var id = box.dataset.id;
    var row = document.querySelector('[data-widget-row="' + id + '"]');
    box.remove();
    if (row) row.remove();
    if (selectedWidget === box) selectedWidget = null;
    if (!restoring) record();
  }
  function dragScope() {
    var el = document.getElementById('drag-scope');
    return el ? el.value : 'column';
  }
  function bindWidgetDrag(box) {
    box.addEventListener('pointerdown', function (e) {
      if (e.target && e.target.classList.contains('resize-handle')) return;
      selectWidget(box);
      var scope = e.altKey ? 'single' : dragScope();
      var group = [box];
      if (scope === 'column' && box.dataset.type === 'field') {
        group = Array.prototype.slice.call(document.querySelectorAll('.widget-box[data-type="field"][data-field="' + box.dataset.field + '"]'));
      } else if (scope === 'row' && Number(box.dataset.qsoIndex || 0) > 0) {
        group = Array.prototype.slice.call(document.querySelectorAll('.widget-box[data-qso-index="' + box.dataset.qsoIndex + '"]'));
      }
      if (group.indexOf(box) < 0) group.push(box);
      var startX = parseFloat(box.style.left) || 0;
      var startY = parseFloat(box.style.top) || 0;
      var origin = group.map(function (b) { return { box: b, x: parseFloat(b.style.left) || 0, y: parseFloat(b.style.top) || 0 }; });
      if (scope === 'column') group.forEach(function (b) { b.style.left = startX + '%'; });
      if (scope === 'row') group.forEach(function (b) { b.style.top = startY + '%'; });
      box.setPointerCapture(e.pointerId);
      var rect = canvas.getBoundingClientRect();
      function move(ev) {
        var x = Math.max(0, Math.min(98, (ev.clientX - rect.left) / rect.width * 100));
        var y = Math.max(2, Math.min(98, (ev.clientY - rect.top) / rect.height * 100));
        var dx = x - startX;
        var dy = y - startY;
        origin.forEach(function (item) {
          if (scope === 'column') {
            item.box.style.left = x.toFixed(2) + '%';
            item.box.style.top = Math.max(2, Math.min(98, item.y + dy)).toFixed(2) + '%';
          } else if (scope === 'row') {
            item.box.style.top = y.toFixed(2) + '%';
            item.box.style.left = Math.max(0, Math.min(98, item.x + dx)).toFixed(2) + '%';
          } else {
            item.box.style.left = Math.max(0, Math.min(98, item.x + dx)).toFixed(2) + '%';
            item.box.style.top = Math.max(2, Math.min(98, item.y + dy)).toFixed(2) + '%';
          }
        });
      }
      function up() {
        box.removeEventListener('pointermove', move);
        box.removeEventListener('pointerup', up);
        box.removeEventListener('pointercancel', up);
        record();
      }
      box.addEventListener('pointermove', move);
      box.addEventListener('pointerup', up);
      box.addEventListener('pointercancel', up);
    });
  }
  function widgetLabel(type) {
    return { check: '对钩', line: '横线', strike: '删除线', text: '文字', block: '黑色方块', rmks: 'RMKS 寄语' }[type] || '部件';
  }
  function typeLabel(type, field) {
    return type === 'field' ? (fieldLabels[field] || field || '字段') : widgetLabel(type);
  }
  function multiQsoEnabled() {
    var el = document.getElementById('multi-qso-enabled');
    return !!(el && el.checked);
  }
  function qsoLimit() {
    var el = document.getElementById('qso-count');
    return Math.max(2, Math.min(20, Number(el ? el.value : 2) || 2));
  }
  function ensureQsoCount(n) {
    n = Math.max(2, Math.min(20, n));
    var el = document.getElementById('qso-count');
    if (el && n > Number(el.value || 2)) el.value = String(n);
  }
  function nextQsoIndex(field) {
    if (!multiQsoEnabled()) return 0;
    var used = Array.prototype.filter.call(document.querySelectorAll('.widget-box[data-type="field"][data-field="' + field + '"]'), function (box) { return Number(box.dataset.qsoIndex || 0) > 0; }).length;
    var next = used + 1;
    ensureQsoCount(next);
    return Math.min(qsoLimit(), next);
  }
  function updateQsoBadge(box) {
    var old = box.querySelector('.qso-index-badge');
    if (old) old.remove();
    var idx = Number(box.dataset.qsoIndex || 0);
    if (idx > 0 && box.dataset.type === 'field') {
      var badge = document.createElement('span');
      badge.className = 'qso-index-badge';
      badge.textContent = 'QSO ' + idx;
      box.appendChild(badge);
    }
  }
  function applyWidget(box) {
    var id = box.dataset.id;
    var type = box.dataset.type;
    var size = document.querySelector('[data-w-size="' + id + '"]');
    var width = document.querySelector('[data-w-width="' + id + '"]');
    var height = document.querySelector('[data-w-height="' + id + '"]');
    var text = document.querySelector('[data-w-text="' + id + '"]');
    if (type === 'line' || type === 'strike') {
      box.style.width = Math.max(1, Math.min(100, Number(width ? width.value : 30))) + '%';
      var line = box.querySelector('.widget-line');
      if (line) {
        line.style.borderTopWidth = Math.max(1, Number(size ? size.value : 8) / 4) + 'px';
        line.style.borderTopStyle = type === 'strike' ? 'double' : 'solid';
      }
    } else if (type === 'block') {
      var mm = Math.max(1, Math.min(100, Number(width ? width.value : 10)));
      var cardW = Number(document.getElementById('card-width').value) || 140;
      var cardH = Number(document.getElementById('card-height').value) || 90;
      box.style.width = (mm / cardW * 100) + '%';
      box.style.height = (mm / cardH * 100) + '%';
      box.dataset.sizeMm = String(mm);
    } else if (type === 'rmks') {
      box.style.fontSize = Math.max(10, Number(size ? size.value : 10) * 1.6) + 'px';
      box.style.width = Math.max(1, Math.min(100, Number(width ? width.value : (type === 'rmks' ? 50 : 50)))) + '%';
    } else {
      box.style.fontSize = Math.max(10, Number(size ? size.value : 14) * 1.6) + 'px';
      var content = box.querySelector('.widget-text');
      if (content && text && type !== 'field') content.textContent = text.value || (type === 'check' ? '✓' : '文字');
    }
  }
  function bindWidgetResize(box) {
    var handle = box.querySelector('.resize-handle');
    if (!handle) return;
    handle.addEventListener('pointerdown', function (e) {
      e.preventDefault();
      e.stopPropagation();
      selectWidget(box);
      handle.setPointerCapture(e.pointerId);
      var id = box.dataset.id;
      var type = box.dataset.type;
      var size = document.querySelector('[data-w-size="' + id + '"]');
      var width = document.querySelector('[data-w-width="' + id + '"]');
      var height = document.querySelector('[data-w-height="' + id + '"]');
      var startX = e.clientX;
      var startY = e.clientY;
      var rect = canvas.getBoundingClientRect();
      var baseSize = Number(size ? size.value : 10);
      var baseWidth = Number(width ? width.value : 10);
      var baseHeight = Number(height ? height.value : 10);
      function move(ev) {
        var dx = (ev.clientX - startX) / Math.max(1, rect.width) * 100;
        var dy = (ev.clientY - startY) / Math.max(1, rect.height) * 100;
        if (type === 'line' || type === 'strike') {
          if (width) width.value = String(Math.max(1, Math.min(100, baseWidth + dx)).toFixed(1));
          if (size) size.value = String(Math.max(4, Math.min(72, baseSize + dy * 2)).toFixed(1));
        } else if (type === 'block') {
          var cardW = Number(document.getElementById('card-width').value) || 140;
          var deltaMm = dx / 100 * cardW;
          if (width) width.value = String(Math.max(1, Math.min(100, baseWidth + deltaMm)).toFixed(1));
        } else {
          var delta = Math.max(dx, dy);
          if (size) size.value = String(Math.max(6, Math.min(48, baseSize + delta * 0.6)).toFixed(1));
        }
        applyWidget(box);
      }
      function up() {
        handle.removeEventListener('pointermove', move);
        handle.removeEventListener('pointerup', up);
        handle.removeEventListener('pointercancel', up);
        record();
      }
      handle.addEventListener('pointermove', move);
      handle.addEventListener('pointerup', up);
      handle.addEventListener('pointercancel', up);
    });
  }
  function bindWidgetRemove(box) {
    var remove = box.querySelector('[data-remove-widget]');
    if (!remove) return;
    remove.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
    remove.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); removeWidget(box); });
  }
  function bindWidgetInputs(scope, box) {
    var id = box.dataset.id;
    var size = scope.querySelector('[data-w-size="' + id + '"]');
    var width = scope.querySelector('[data-w-width="' + id + '"]');
    var height = scope.querySelector('[data-w-height="' + id + '"]');
    var text = scope.querySelector('[data-w-text="' + id + '"]');
    [size, width, height, text].forEach(function (input) {
      if (input) input.addEventListener('input', function () { applyWidget(box); recordSoon(); });
    });
    var qso = scope.querySelector('[data-w-qso="' + id + '"]');
    if (qso) qso.addEventListener('change', function () { if (Number(qso.value) > qsoLimit()) ensureQsoCount(Number(qso.value)); box.dataset.qsoIndex = qso.value; box.dataset.label = (typeLabel(box.dataset.type, box.dataset.field) || '部件') + ' · QSO ' + qso.value; box.title = box.dataset.label; updateQsoBadge(box); record(); });
    var del = scope.querySelector('[data-w-delete="' + id + '"]');
    if (del) del.addEventListener('click', function () { removeWidget(box); });
  }
  function addWidget(type, state, silent) {
    state = state || {};
    var id = state.id || '';
    if (!id) {
      do { id = 'w' + Date.now().toString(36).toUpperCase() + Math.random().toString(36).slice(2, 7).toUpperCase(); }
      while (document.querySelector('[data-id="' + id + '"]'));
    }
    var field = state.field || '';
    var text = state.text !== undefined ? state.text : (type === 'text' ? '文字' : (type === 'check' ? '✓' : ''));
    if (type === 'field') text = fieldSamples[field] || fieldLabels[field] || field || '字段';
    var x = state.x !== undefined ? state.x : 10;
    var y = state.y !== undefined ? state.y : 10;
    var size = state.size !== undefined ? state.size : 14;
    var width = state.width !== undefined ? state.width : 30;
    var height = state.height !== undefined ? state.height : 10;
    var sizeMm = state.size_mm !== undefined ? state.size_mm : (type === 'block' ? 10 : 0);
    var qsoIndex = Number(state.qso_index || 0);
    if (type === 'field' && !qsoIndex && multiQsoEnabled()) qsoIndex = nextQsoIndex(field);
    if (!multiQsoEnabled()) qsoIndex = 0;
    var box = document.createElement('div');
    box.className = 'widget-box draggable' + (type === 'line' || type === 'strike' ? ' line-widget' : (type === 'block' ? ' block-widget' : ' text-widget'));
    box.dataset.id = id;
    box.dataset.type = type;
    box.dataset.field = field;
    box.dataset.qsoIndex = String(qsoIndex);
    box.dataset.label = (type === 'field' ? ('字段副本 · ' + (fieldLabels[field] || field)) : widgetLabel(type)) + (qsoIndex > 0 ? ' · QSO ' + qsoIndex : '');
    box.title = box.dataset.label;
    box.style.left = Math.max(0, Math.min(98, Number(x))) + '%';
    box.style.top = Math.max(0, Math.min(98, Number(y))) + '%';
    if (type === 'line' || type === 'strike') {
      box.style.width = Math.max(1, Math.min(100, Number(width))) + '%';
      box.innerHTML = '<span class="widget-line"></span>';
    } else if (type === 'block') {
      box.style.width = Math.max(1, Math.min(100, Number(width))) + '%';
      box.style.height = Math.max(1, Math.min(100, Number(height))) + '%';
      box.innerHTML = '<span class="widget-block"></span>';
    } else if (type === 'rmks') {
      box.style.width = Math.max(1, Math.min(100, Number(width))) + '%';
      box.style.fontSize = Math.max(10, Number(size) * 1.6) + 'px';
      box.innerHTML = '<span class="rmks-box-text">RMKS 寄语</span>';
    } else {
      box.style.fontSize = Math.max(10, Number(size) * 1.6) + 'px';
      box.innerHTML = '<span class="widget-text">' + escHtml(text) + '</span>';
    }
    box.tabIndex = 0;
    if (type !== 'block') {
      box.insertAdjacentHTML('beforeend', '<button class="widget-remove" type="button" data-remove-widget="' + id + '" title="删除部件">×</button><span class="resize-handle" title="拖动调整大小"></span>');
    }
    canvas.appendChild(box);
    bindWidgetDrag(box);
    bindWidgetResize(box);
    bindWidgetRemove(box);
    var row = document.createElement('div');
    row.className = 'widget-row';
    row.dataset.widgetRow = id;
    row.innerHTML = '<input type="text" data-w-text="' + id + '" value="' + escHtml(text) + '" placeholder="' + escHtml((type === 'field' ? (fieldLabels[field] || field) : widgetLabel(type)) + (qsoIndex > 0 ? ' · QSO ' + qsoIndex : '')) + '" ' + (type === 'line' || type === 'strike' || type === 'block' || type === 'field' || type === 'rmks' ? 'disabled' : '') + '>' +
      '<input type="number" data-w-size="' + id + '" min="4" max="72" step="0.5" value="' + size + '" ' + (type === 'block' ? 'disabled' : '') + '>' +
      '<input type="number" data-w-width="' + id + '" min="1" max="100" step="0.5" value="' + (type === 'block' ? sizeMm : width) + '" ' + (type === 'check' || type === 'text' || type === 'field' ? 'disabled' : '') + ' title="' + (type === 'block' ? '边长 mm（在右侧修改）' : '宽度百分比') + '">' +
      '<input type="number" data-w-height="' + id + '" min="1" max="100" step="1" value="' + height + '" disabled>' +
      '<select data-w-qso="' + id + '" class="qso-index-select" title="绑定 QSO 序号" ' + (type !== 'field' ? 'disabled' : '') + '>' + Array.from({length:20}, function(_,i){var n=i+1;return '<option value="'+n+'"'+(qsoIndex===n?' selected':'')+'>QSO '+n+'</option>';}).join('') + '</select>' +
      '<button class="del" type="button" data-w-delete="' + id + '" title="删除部件">×</button>';
    document.getElementById('widget-list').appendChild(row);
    bindWidgetInputs(row, box);
    if (!silent) {
      selectWidget(box);
      record();
    }
    return box;
  }
  function autoDirection() {
    var el = document.getElementById('auto-direction');
    return el && el.value === 'horizontal' ? 'horizontal' : 'vertical';
  }
  function autoGap() {
    var el = document.getElementById('auto-gap');
    return Math.max(2, Math.min(50, Number(el ? el.value : 12) || 12));
  }
  function blankWidth() {
    var el = document.getElementById('blank-width');
    return Math.max(20, Math.min(98, Number(el ? el.value : 84) || 84));
  }
  function updateQsoVisibility() {
    var input = document.getElementById('preview-qso');
    var limit = multiQsoEnabled() ? Math.max(1, Math.min(qsoLimit(), Number(input ? input.value : 1) || 1)) : 0;
    document.querySelectorAll('.widget-box[data-type="field"]').forEach(function (box) {
      var idx = Number(box.dataset.qsoIndex || 0);
      box.classList.toggle('qso-unused', idx > 0 && idx > limit);
    });
  }
  function updateBlankPreview() {
    var preview = document.getElementById('blank-preview');
    if (!preview) return;
    if (!multiQsoEnabled()) { preview.style.display = 'none'; return; }
    updateQsoVisibility();
    var actual = Math.max(1, Math.min(qsoLimit(), Number((document.getElementById('preview-qso') || {}).value || 1)));
    if (actual >= qsoLimit()) { preview.style.display = 'none'; return; }
    var slot = actual + 1;
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.widget-box[data-type="field"]'));
    var next = boxes.filter(function (b) { return Number(b.dataset.qsoIndex || 0) === slot; });
    var used = boxes.filter(function (b) { return Number(b.dataset.qsoIndex || 0) >= 1 && Number(b.dataset.qsoIndex || 0) <= actual; });
    var gap = autoGap();
    var x = 10, y = 20;
    var lastY = used.length ? Math.max.apply(null, used.map(function (b) { return parseFloat(b.style.top) || 0; })) : null;
    if (next.length) {
      x = Math.min.apply(null, next.map(function (b) { return parseFloat(b.style.left) || 0; }));
      y = Math.min.apply(null, next.map(function (b) { return parseFloat(b.style.top) || 0; }));
      if (lastY !== null && y < lastY + gap) y = lastY + gap;
    } else {
      var current = boxes.filter(function (b) { return Number(b.dataset.qsoIndex || 0) === actual; });
      var prev = boxes.filter(function (b) { return Number(b.dataset.qsoIndex || 0) === actual - 1; });
      var rowY = current.length ? Math.min.apply(null, current.map(function (b) { return parseFloat(b.style.top) || 0; })) : (lastY === null ? 20 : lastY);
      var prevY = prev.length ? Math.min.apply(null, prev.map(function (b) { return parseFloat(b.style.top) || 0; })) : rowY - 12;
      y = rowY + Math.max(3, rowY - prevY, gap);
      x = 8;
    }
    var width = Math.min(blankWidth(), 98 - x);
    preview.style.display = '';
    preview.style.left = Math.max(2, Math.min(90, x)).toFixed(1) + '%';
    preview.style.top = Math.max(2, Math.min(92, y)).toFixed(1) + '%';
    preview.style.width = Math.max(20, width).toFixed(1) + '%';
    var count = Math.max(2, Math.min(24, Math.round(Math.max(20, width) / 12)));
    preview.textContent = '—'.repeat(count) + '（以下空白）' + '—'.repeat(count);
  }
  function addFieldAuto(key, label, x, y, size, align) {
    if (!multiQsoEnabled()) { addField(key, label, x, y, size, align); return; }
    var existing = Array.prototype.filter.call(document.querySelectorAll('.widget-box[data-type="field"][data-field="' + key + '"]'), function (b) { return Number(b.dataset.qsoIndex || 0) > 0; });
    if (existing.length) { selectWidget(existing[0]); return; }
    var n = qsoLimit();
    var dir = autoDirection();
    var gap = autoGap();
    for (var i = 0; i < n; i++) {
      addWidget('field', {
        field: key,
        x: Math.max(0, Math.min(98, Number(x) + (dir === 'horizontal' ? gap * i : 0))),
        y: Math.max(2, Math.min(98, Number(y) + (dir === 'vertical' ? gap * i : 0))),
        size: size,
        width: 30,
        height: 10,
        text: '',
        qso_index: i + 1
      }, true);
    }
    record();
  }
  function applyQsoSpacing() {
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.widget-box[data-type="field"]')).filter(function (b) { return Number(b.dataset.qsoIndex || 0) > 0; });
    var groups = {};
    boxes.forEach(function (b) {
      var key = b.dataset.field || '';
      if (!groups[key]) groups[key] = [];
      groups[key].push(b);
    });
    var dir = autoDirection();
    var gap = autoGap();
    Object.keys(groups).forEach(function (key) {
      var group = groups[key].sort(function (a, b) { return Number(a.dataset.qsoIndex) - Number(b.dataset.qsoIndex); });
      var base = group.filter(function (b) { return Number(b.dataset.qsoIndex) === 1; })[0] || group[0];
      var baseX = parseFloat(base.style.left) || 0;
      var baseY = parseFloat(base.style.top) || 0;
      group.forEach(function (b) {
        var idx = Math.max(1, Number(b.dataset.qsoIndex || 1));
        if (dir === 'horizontal') {
          b.style.left = Math.max(0, Math.min(98, baseX + gap * (idx - 1))).toFixed(2) + '%';
          b.style.top = baseY.toFixed(2) + '%';
        } else {
          b.style.left = baseX.toFixed(2) + '%';
          b.style.top = Math.max(2, Math.min(98, baseY + gap * (idx - 1))).toFixed(2) + '%';
        }
      });
    });
    record();
  }

  var blankPreviewQueued = false;
  function queueBlankPreview() {
    if (blankPreviewQueued) return;
    blankPreviewQueued = true;
    setTimeout(function () { blankPreviewQueued = false; updateBlankPreview(); }, 0);
  }
  function escHtml(value) {
    return String(value).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; });
  }
  var history = [];
  var historyIndex = -1;
  var restoring = false;
  var recordTimer = null;
  var clipboard = null;
  function fieldState(box) {
    var key = box.dataset.field;
    var size = document.querySelector('[data-size="' + key + '"]');
    var align = document.querySelector('[data-align="' + key + '"]');
    return {
      key: key,
      label: box.dataset.label || fieldLabels[key] || key,
      x: parseFloat(box.style.left) || 0,
      y: parseFloat(box.style.top) || 0,
      size: size ? Number(size.value) : 10,
      align: align ? align.value : 'left'
    };
  }
  function widgetState(box) {
    var id = box.dataset.id;
    var row = document.querySelector('[data-widget-row="' + id + '"]');
    function rowValue(name, fallback) {
      var input = row ? row.querySelector('[data-w-' + name + '="' + id + '"]') : null;
      return input ? input.value : fallback;
    }
    return {
      id: id,
      type: box.dataset.type,
      x: parseFloat(box.style.left) || 0,
      y: parseFloat(box.style.top) || 0,
      size: Number(rowValue('size', 14)),
      width: Number(rowValue('width', 10)),
      height: Number(rowValue('height', 10)),
      size_mm: box.dataset.type === 'block' ? Number(rowValue('width', 10)) : 0,
      text: rowValue('text', box.dataset.type === 'text' ? '文字' : '✓'),
      field: box.dataset.field || '',
      qso_index: Number(rowValue('qso', box.dataset.qsoIndex || 0))
    };
  }
  function editorState() {
    return {
      width: Number(document.getElementById('card-width').value) || 140,
      height: Number(document.getElementById('card-height').value) || 90,
      name: document.getElementById('card-name').value,
      multi_qso: multiQsoEnabled(),
      qso_count: multiQsoEnabled() ? qsoLimit() : 1,
      auto_direction: autoDirection(),
      auto_gap: autoGap(),
      blank_width: blankWidth(),
      fields: fieldBoxes().map(fieldState),
      widgets: Array.prototype.slice.call(document.querySelectorAll('.widget-box')).map(widgetState)
    };
  }
  function updateHistoryButtons() {
    var undoBtn = document.getElementById('undo');
    var redoBtn = document.getElementById('redo');
    if (undoBtn) undoBtn.disabled = historyIndex <= 0;
    if (redoBtn) redoBtn.disabled = historyIndex >= history.length - 1;
  }
  function record() {
    if (restoring) return;
    var json = JSON.stringify(editorState());
    if (historyIndex >= 0 && history[historyIndex] === json) return;
    history = history.slice(0, historyIndex + 1);
    history.push(json);
    if (history.length > 100) history.shift();
    historyIndex = history.length - 1;
    updateHistoryButtons();
    queueBlankPreview();
  }
  function recordSoon() {
    clearTimeout(recordTimer);
    recordTimer = setTimeout(record, 220);
  }
  function restoreState(state) {
    clearTimeout(recordTimer);
    restoring = true;
    document.querySelectorAll('.field-box').forEach(function (box) { box.remove(); });
    document.querySelectorAll('#active-fields tbody tr').forEach(function (row) { row.remove(); });
    document.querySelectorAll('.widget-box').forEach(function (box) { box.remove(); });
    document.querySelectorAll('[data-widget-row]').forEach(function (row) { row.remove(); });
    selected = null;
    selectedWidget = null;
    document.getElementById('card-width').value = state.width;
    document.getElementById('card-height').value = state.height;
    document.getElementById('card-name').value = state.name || '';
    var multiEl = document.getElementById('multi-qso-enabled');
    var countEl = document.getElementById('qso-count');
    if (multiEl) multiEl.checked = !!state.multi_qso;
    if (countEl) { countEl.value = String(state.qso_count || 2); countEl.disabled = !multiEl || !multiEl.checked; }
    var dirEl = document.getElementById('auto-direction'), gapEl = document.getElementById('auto-gap'), bwEl = document.getElementById('blank-width'), pqEl = document.getElementById('preview-qso');
    if (dirEl) { dirEl.value = state.auto_direction || 'vertical'; dirEl.disabled = !multiEl || !multiEl.checked; }
    if (gapEl) { gapEl.value = String(state.auto_gap || 12); gapEl.disabled = !multiEl || !multiEl.checked; }
    if (bwEl) { bwEl.value = String(state.blank_width || 84); bwEl.disabled = !multiEl || !multiEl.checked; }
    if (pqEl) { pqEl.value = String(state.qso_count || 2); pqEl.disabled = !multiEl || !multiEl.checked; }
    (state.fields || []).forEach(function (field) {
      addField(field.key, field.label, field.x, field.y, field.size, field.align, true);
    });
    (state.widgets || []).forEach(function (widget) {
      addWidget(widget.type, widget, true);
    });
    applyRatio();
  function applyTemplateFont() { var sel = document.getElementById('card-font'); var opt = sel && sel.options[sel.selectedIndex]; var fam = opt ? (opt.dataset.family || '') : ''; canvas.style.fontFamily = fam ? ("'" + fam + "', sans-serif") : ''; }
  applyTemplateFont();
  document.getElementById('card-font').addEventListener('change', applyTemplateFont);
    updateActiveCount();
    restoring = false;
    updateHistoryButtons();
  }
  function undo() {
    clearTimeout(recordTimer);
    if (historyIndex <= 0) return;
    historyIndex--;
    restoreState(JSON.parse(history[historyIndex]));
  }
  function redo() {
    clearTimeout(recordTimer);
    if (historyIndex >= history.length - 1) return;
    historyIndex++;
    restoreState(JSON.parse(history[historyIndex]));
  }
  function copySelection() {
    if (selectedWidget) {
      clipboard = { kind: 'widget', data: widgetState(selectedWidget) };
      return;
    }
    if (selected) {
      clipboard = { kind: 'field', data: fieldState(selected) };
    }
  }
  function pasteSelection() {
    if (!clipboard) return;
    var data = JSON.parse(JSON.stringify(clipboard.data));
    if (clipboard.kind === 'field') {
      data.x = Math.max(0, Math.min(96, Number(data.x) + 2));
      data.y = Math.max(2, Math.min(98, Number(data.y) + 2));
      addWidget('field', { field: data.key, x: data.x, y: data.y, size: data.size, width: 10, height: 10, text: '' }, false);
    } else {
      delete data.id;
      data.x = Math.max(0, Math.min(96, Number(data.x) + 2));
      data.y = Math.max(2, Math.min(98, Number(data.y) + 2));
      addWidget(data.type, data, false);
    }
  }
  document.getElementById('undo').addEventListener('click', undo);
  document.getElementById('redo').addEventListener('click', redo);
  document.querySelectorAll('.widget-box').forEach(function (box) {
    bindWidgetDrag(box);
    bindWidgetResize(box);
    bindWidgetRemove(box);
    updateQsoBadge(box);
    var row = document.querySelector('[data-widget-row="' + box.dataset.id + '"]');
    if (row) bindWidgetInputs(row, box);
  });
  document.querySelectorAll('[data-add-widget]').forEach(function (btn) {
    btn.addEventListener('click', function () { addWidget(btn.dataset.addWidget); });
  });
  updateQsoVisibility();
  updateBlankPreview();
  record();
  document.addEventListener('keydown', function (e) {
    var active = document.activeElement;
    var tag = (active && active.tagName || '').toLowerCase();
    var editing = tag === 'input' || tag === 'textarea' || tag === 'select' || (active && active.isContentEditable);
    var key = String(e.key || '').toLowerCase();
    if ((e.ctrlKey || e.metaKey) && !editing) {
      if (key === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); return; }
      if (key === 'y') { e.preventDefault(); redo(); return; }
      if (key === 'c') { e.preventDefault(); copySelection(); return; }
      if (key === 'v') { e.preventDefault(); pasteSelection(); return; }
    }
    if (e.key !== 'Delete' && e.key !== 'Backspace') return;
    if (!selectedWidget && !selected) return;
    if (editing) return;
    e.preventDefault();
    if (selectedWidget) removeWidget(selectedWidget);
    else if (selected) removeField(selected);
  });
  canvas.addEventListener('pointerdown', function (e) {
    if (e.target === canvas || (e.target.classList && (e.target.classList.contains('placeholder') || e.target.id === 'card-image'))) {
      selectedWidget = null;
      selected = null;
      document.querySelectorAll('.widget-box.active, .field-box.active').forEach(function (b) { b.classList.remove('active'); });
    }
  });
  canvas.addEventListener('dragover', function (e) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
  canvas.addEventListener('drop', function (e) {
    e.preventDefault();
    var key = e.dataTransfer.getData('text/plain');
    var chip = document.querySelector('[data-add-field="' + key + '"]');
    if (!chip) return;
    var rect = canvas.getBoundingClientRect();
    var x = Math.max(0, Math.min(96, (e.clientX - rect.left) / rect.width * 100));
    var y = Math.max(2, Math.min(98, (e.clientY - rect.top) / rect.height * 100));
    addFieldAuto(key, chip.dataset.label, x, y, chip.dataset.size, chip.dataset.align);
  });
  ['card-width', 'card-height'].forEach(function (id) { document.getElementById(id).addEventListener('input', function () { applyRatio(); recordSoon(); }); });
  document.getElementById('card-name').addEventListener('input', recordSoon);
  applyRatio();
  function applyTemplateFont() { var sel = document.getElementById('card-font'); var opt = sel && sel.options[sel.selectedIndex]; var fam = opt ? (opt.dataset.family || '') : ''; canvas.style.fontFamily = fam ? ("'" + fam + "', sans-serif") : ''; }
  applyTemplateFont();
  document.getElementById('card-font').addEventListener('change', applyTemplateFont);
  function compressImage(file) {
    if (!file || !/^image\//.test(String(file.type || '')) || file.size <= 900 * 1024) return Promise.resolve(file);
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        try {
          var scale = Math.min(1, 2400 / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
          var c = document.createElement('canvas'); c.width = Math.round((img.naturalWidth || 1) * scale); c.height = Math.round((img.naturalHeight || 1) * scale);
          c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
          c.toBlob(function (blob) {
            URL.revokeObjectURL(url);
            if (!blob) { resolve(file); return; }
            resolve(new File([blob], String(file.name || 'image').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
          }, 'image/jpeg', 0.86);
        } catch (e) { URL.revokeObjectURL(url); resolve(file); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }
  document.getElementById('image-file').addEventListener('change', function () {
    var input = this;
    var file = input.files && input.files[0];
    if (!file) return;
    document.getElementById('image-state').textContent = '处理图片…';
    compressImage(file).then(function (uploadFile) {
      var form = new FormData();
      form.append('image', uploadFile);
      document.getElementById('image-state').textContent = '上传中…';
      return fetch('qsl_image.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: form, credentials: 'same-origin' });
    }).then(function (r) {
      return r.text().then(function (text) { try { return JSON.parse(text); } catch (e) { throw new Error('上传失败（HTTP ' + r.status + '）'); } });
    }).then(function (data) {
      if (!data.ok) throw new Error((data.error && data.error.message) || '上传失败');
      image = data.data.file;
      var img = document.getElementById('card-image');
      if (!img) {
        img = document.createElement('img'); img.id = 'card-image'; canvas.insertBefore(img, canvas.firstChild);
      }
      img.src = data.data.url;
      document.getElementById('placeholder').style.display = 'none';
      document.getElementById('image-state').textContent = '已上传图片';
    }).catch(function (err) { document.getElementById('image-state').textContent = err.message; input.disabled = false; });
  });
  var multiToggle = document.getElementById('multi-qso-enabled');
  var qsoCountInput = document.getElementById('qso-count');
  function syncQsoIndices() {
    var enabled = multiQsoEnabled();
    var counters = {};
    document.querySelectorAll('.widget-box[data-type="field"]').forEach(function (box) {
      var field = box.dataset.field || '';
      var select = document.querySelector('[data-w-qso="' + box.dataset.id + '"]');
      if (!enabled) {
        box.dataset.qsoIndex = '0';
        if (select) select.value = '1';
        updateQsoBadge(box);
        return;
      }
      counters[field] = (counters[field] || 0) + 1;
      var idx = Math.min(qsoLimit(), counters[field]);
      box.dataset.qsoIndex = String(idx);
      if (select) select.value = String(idx);
      box.dataset.label = '字段副本 · ' + (fieldLabels[field] || field) + ' · QSO ' + idx;
      box.title = box.dataset.label;
      updateQsoBadge(box);
    });
  }
  if (multiToggle) {
    multiToggle.addEventListener('change', function () {
      if (qsoCountInput) qsoCountInput.disabled = !multiToggle.checked;
      if (!multiToggle.checked) {
        document.querySelectorAll('.widget-box[data-type="field"]').forEach(function (box) {
          box.dataset.qsoIndex = '0';
          updateQsoBadge(box);
          var select = document.querySelector('[data-w-qso="' + box.dataset.id + '"]');
          if (select) select.value = '1';
        });
      } else {
        syncQsoIndices();
      }
      updateQsoVisibility();
      record();
    });
  }
  if (qsoCountInput) qsoCountInput.addEventListener('change', function () { ensureQsoCount(Number(qsoCountInput.value)); syncQsoIndices(); record(); });
  var applyGap = document.getElementById('apply-qso-gap');
  if (applyGap) applyGap.addEventListener('click', applyQsoSpacing);
  ['auto-direction', 'auto-gap', 'blank-width', 'preview-qso'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) el.addEventListener('input', function () { updateBlankPreview(); recordSoon(); });
    if (el) el.addEventListener('change', function () { updateBlankPreview(); record(); });
  });

  document.getElementById('save').addEventListener('click', function () {
    var fields = {};
    fieldBoxes().forEach(function (box) {
      var key = box.dataset.field;
      var sizeEl = document.querySelector('[data-size="' + key + '"]');
      var alignEl = document.querySelector('[data-align="' + key + '"]');
      fields[key] = {
        x: parseFloat(box.style.left) || 0,
        y: parseFloat(box.style.top) || 0,
        size: sizeEl ? Number(sizeEl.value) : 10,
        align: alignEl ? alignEl.value : 'left'
      };
    });
    var widgets = Array.prototype.slice.call(document.querySelectorAll('.widget-box')).map(function (box) {
      var id = box.dataset.id;
      var row = document.querySelector('[data-widget-row="' + id + '"]');
      return {
        id: id,
        type: box.dataset.type,
        x: parseFloat(box.style.left) || 0,
        y: parseFloat(box.style.top) || 0,
        size: Number(row.querySelector('[data-w-size="' + id + '"]').value),
        width: Number(row.querySelector('[data-w-width="' + id + '"]').value),
        height: Number(row.querySelector('[data-w-height="' + id + '"]').value),
        size_mm: box.dataset.type === 'block' ? Number(row.querySelector('[data-w-width="' + id + '"]').value) : 0,
        text: row.querySelector('[data-w-text="' + id + '"]').value,
        field: box.dataset.field || '',
        qso_index: Number((row.querySelector('[data-w-qso="' + id + '"]') || {}).value || box.dataset.qsoIndex || 0)
      };
    });
    var btn = document.getElementById('save');
    btn.disabled = true;
    fetch('api.php?action=<?= h($saveAction) ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      credentials: 'same-origin',
      body: JSON.stringify({ id: templateId, name: document.getElementById('card-name').value.trim(), image: image, font: document.getElementById('card-font').value, width_mm: Number(document.getElementById('card-width').value), height_mm: Number(document.getElementById('card-height').value), multi_qso: multiQsoEnabled(), qso_count: multiQsoEnabled() ? qsoLimit() : 1, auto_direction: autoDirection(), auto_gap: autoGap(), blank_width: blankWidth(), fields: fields, widgets: widgets })
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (!data.ok) throw new Error((data.error && data.error.message) || '保存失败');
      templateId = data.data.id || templateId;
      if (window.history && window.history.replaceState) window.history.replaceState(null, '', editorKind === 'eb' ? 'qsl_template.php?kind=eb&id=' + encodeURIComponent(templateId) : 'qsl_template.php?id=' + encodeURIComponent(templateId));
      document.getElementById('msg').textContent = '已保存 ' + (editorKind === 'eb' ? 'EyeBall 卡模板' : 'QSL 卡模板');
    }).catch(function (err) {
      document.getElementById('msg').textContent = err.message;
      document.getElementById('msg').className = 'msg danger';
    }).finally(function () { btn.disabled = false; });
  });
})();
</script>
</body>
</html>
