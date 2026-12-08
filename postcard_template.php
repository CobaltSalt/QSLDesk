<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
if (!Auth::check()) { header('Location: index.php'); exit; }
if (!Auth::canWrite($pdo)) { http_response_code(403); exit('只读账户不能修改模板'); }
$user = Auth::user($pdo);
$faces = array_values(array_filter(
    (new PublicRequestService($pdo, $config))->facesForSettings($user),
    static fn (array $f): bool => (string) ($f['kind'] ?? '') === 'postcard'
));
$faceId = trim((string) ($_GET['face'] ?? ''));
$face = null;
foreach ($faces as $item) {
    if ($faceId !== '' && (string) ($item['id'] ?? '') === $faceId) { $face = $item; break; }
}
if (!$face && $faces) { $face = $faces[0]; }
$bgUrl = (string) ($face['back_image_url'] ?? '');
$template = PostcardTemplate::get($pdo);
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(419);
        $message = '页面已过期，请刷新后重试。';
    } else {
        try {
            $fields = json_decode((string) ($_POST['layout'] ?? '[]'), true);
            $template = PostcardTemplate::save($pdo, [
                'name' => $_POST['name'] ?? '',
                'orientation' => $_POST['orientation'] ?? 'landscape',
                'width_mm' => $_POST['width_mm'] ?? 150,
                'height_mm' => $_POST['height_mm'] ?? 100,
                'fields' => is_array($fields) ? $fields : [],
            ]);
            $message = '明信片模板已保存。';
        } catch (Throwable $e) {
            http_response_code(400);
            $message = $e->getMessage();
        }
    }
}
$css = PostcardTemplate::css($template);
$theme = (string) Settings::get($pdo, 'theme');
$labels = PostcardTemplate::FIELD_KEYS;
$sample = [
    'message' => "您好，这是一张明信片留言示例。\n感谢通联，73！",
    'name' => '张三',
    'addr1' => '1-2-3 示例町',
    'addr2' => '示例区',
    'addr3' => 'Tokyo',
    'addr4' => '',
    'postcode' => '100-0001',
    'country' => 'Japan',
    'station' => 'BG2EXAMPLE',
];
function pc_editor_label(array $f, array $labels): string
{
    $type = (string) ($f['type'] ?? 'field');
    if ($type === 'field') return $labels[(string) ($f['key'] ?? '')] ?? '字段';
    if ($type === 'stamp') return '邮票框';
    if ($type === 'line') return '横线';
    return '文字';
}
?><!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>明信片文字模板</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#eef2f7;color:#0f172a;font-family:"Noto Sans SC","Microsoft YaHei",system-ui,sans-serif}
body[data-theme="dark"]{background:#0b1220;color:#e5edf8}
.top{position:sticky;top:0;z-index:8;display:flex;gap:12px;align-items:center;padding:11px 18px;background:#0f172a;color:#e2e8f0;flex-wrap:wrap}.top h1{font-size:16px;margin:0 0 2px}.top p{margin:0;color:#94a3b8;font-size:12px}.top .grow{flex:1}
.btn{border:1px solid #cbd5e1;border-radius:8px;padding:8px 13px;background:#fff;color:#0f172a;font-size:13px;font-weight:600;text-decoration:none;display:inline-flex;cursor:pointer}.btn-primary{background:#14b8a6;border-color:#14b8a6;color:#04211d}.btn-ghost{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.18);color:#e2e8f0}
.wrap{max-width:1240px;margin:18px auto 50px;padding:0 16px;display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:16px;align-items:start}
.panel{background:#fff;border:1px solid #dbe3ee;border-radius:12px;padding:14px}body[data-theme="dark"] .panel{background:#111c31;border-color:#243247}
h2{font-size:13px;margin:0 0 10px}.field{display:grid;gap:4px;margin-bottom:8px}.field label{font-size:11px;font-weight:700;color:#475569}body[data-theme="dark"] .field label{color:#cbd5e1}
input,select{width:100%;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#0f172a;font-size:12px}body[data-theme="dark"] input,body[data-theme="dark"] select{background:#0f1a2e;border-color:#334155;color:#e5edf8}
.meta{display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:8px}.meta .field{margin:0}
.pc-stage{background:#e2e8f0;border:1px dashed #94a3b8;border-radius:10px;padding:12px;display:grid;place-items:center}body[data-theme="dark"] .pc-stage{background:#0f1a2e;border-color:#334155}
.pc-canvas{position:relative;width:100%;max-width:900px;aspect-ratio:var(--pc-ar);background:#fff;border:1px solid #cbd5e1;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,.16);touch-action:none}
.pc-canvas .pc-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none}
.pc-el{position:absolute;transform:translateY(-50%);cursor:move;user-select:none;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.4;z-index:2;border:1px dashed transparent;padding:1px}
.pc-el:hover{border-color:#0ea5e9}.pc-el.selected{border-color:#0ea5e9;box-shadow:0 0 0 2px rgba(14,165,233,.25)}
.pc-el.type-stamp{border:.3mm dashed #64748b;display:grid;place-items:center;color:#64748b;font-size:7pt}
.pc-el.type-line{border:0;border-top:.3mm solid #334155;padding:0;height:0!important}
.pc-el.key-postcode{font-family:"DejaVu Sans Mono",monospace;font-weight:700}
.pc-hint{color:#64748b;font-size:11px;line-height:1.5}
.palette{display:flex;flex-wrap:wrap;gap:5px;margin:8px 0}.palette button{border:1px solid #cbd5e1;border-radius:6px;background:#f8fafc;color:#0f172a;font-size:11px;padding:5px 7px;cursor:pointer}
body[data-theme="dark"] .palette button{background:#16243a;border-color:#334155;color:#e5edf8}
.props{display:grid;grid-template-columns:1fr 1fr;gap:6px}.props .field{margin:0}.props .span2{grid-column:1/-1}
.msg{padding:7px 9px;border-radius:7px;background:#ecfdf5;color:#065f46;font-size:12px;margin-bottom:8px}.msg.err{background:#fef2f2;color:#991b1b}
.face-select{max-width:280px}.widget-list{display:grid;gap:4px;margin-top:8px}.widget-list button{text-align:left;border:1px solid #dbe3ee;border-radius:6px;background:#fff;padding:5px 7px;font-size:11px;cursor:pointer}body[data-theme="dark"] .widget-list button{background:#0f1a2e;border-color:#243247;color:#e5edf8}
@media(max-width:900px){.wrap{grid-template-columns:1fr}.meta{grid-template-columns:1fr 1fr}}
</style></head>
<body data-theme="<?= h($theme) ?>">
<div class="top"><div class="grow"><h1>明信片文字模板</h1><p>以卡背图片为背景，用字段和组件定位；只改文字，不改卡背设计。</p></div><a class="btn btn-ghost" href="index.php#/settings">返回设置</a><button class="btn btn-primary" type="submit" form="pc-form">保存模板</button></div>
<div class="wrap">
  <div class="panel">
    <?php if ($message !== ''): ?><div class="msg <?= str_starts_with($message, '已') ? '' : 'err' ?>"><?= h($message) ?></div><?php endif; ?>
    <div class="meta">
      <div class="field"><label>模板名称</label><input form="pc-form" name="name" value="<?= h((string) $template['name']) ?>" maxlength="60"></div>
      <div class="field"><label>版式</label><select form="pc-form" name="orientation" id="pc-orientation"><option value="landscape" <?= (string) $template['orientation'] === 'landscape' ? 'selected' : '' ?>>横版</option><option value="portrait" <?= (string) $template['orientation'] === 'portrait' ? 'selected' : '' ?>>竖版</option></select></div>
      <div class="field"><label>宽 mm</label><input form="pc-form" name="width_mm" type="number" step="0.1" min="50" max="300" value="<?= h((string) $template['width_mm']) ?>"></div>
      <div class="field"><label>高 mm</label><input form="pc-form" name="height_mm" type="number" step="0.1" min="40" max="250" value="<?= h((string) $template['height_mm']) ?>"></div>
    </div>
    <div class="face-select" style="margin-top:8px"><label class="field-label" style="font-size:11px;font-weight:700;color:#475569">背景卡背</label><select id="pc-face"><?php foreach ($faces as $f): ?><option value="<?= h((string) $f['id']) ?>" <?= $face && (string) $f['id'] === (string) $face['id'] ? 'selected' : '' ?>><?= h((string) $f['name']) ?><?= empty($f['back_image_url']) ? '（未上传卡背）' : '' ?></option><?php endforeach; ?></select><div class="pc-hint">背景只用于排版预览；打印时使用申请所选卡面的卡背。</div></div>
    <div class="pc-stage" style="margin-top:10px"><div class="pc-canvas" id="pc-canvas" style="<?= h($css) ?>"><?php if ($bgUrl !== ''): ?><img class="pc-bg" src="<?= h($bgUrl) ?>" alt=""><?php endif; ?><?php foreach ($template['fields'] as $field): $type = (string) $field['type']; $key = (string) ($field['key'] ?? ''); $value = $type === 'field' ? (string) ($sample[$key] ?? '') : (string) ($field['text'] ?? ''); $style = 'left:' . h((string) $field['x']) . '%;top:' . h((string) $field['y']) . '%;width:' . h((string) $field['width']) . '%;height:' . h((string) $field['height']) . '%;font-size:' . h((string) $field['size']) . 'pt;text-align:' . h((string) $field['align']) . ';letter-spacing:' . h((string) $field['spacing']) . 'mm;'; ?><div class="pc-el type-<?= h($type) ?> key-<?= h($key) ?>" data-id="<?= h((string) $field['id']) ?>" data-type="<?= h($type) ?>" data-key="<?= h($key) ?>" data-size="<?= h((string) $field['size']) ?>" data-width="<?= h((string) $field['width']) ?>" data-height="<?= h((string) $field['height']) ?>" data-align="<?= h((string) $field['align']) ?>" data-spacing="<?= h((string) $field['spacing']) ?>" data-text="<?= h((string) ($field['text'] ?? '')) ?>" style="<?= $style ?>"><?= $type === 'stamp' ? h($value) : h($value) ?></div><?php endforeach; ?></div></div>
    <div class="palette" id="pc-palette"><button type="button" data-add-type="field" data-key="message">＋ 留言</button><button type="button" data-add-type="field" data-key="name">＋ 姓名</button><button type="button" data-add-type="field" data-key="addr1">＋ 地址行 1</button><button type="button" data-add-type="field" data-key="addr2">＋ 地址行 2</button><button type="button" data-add-type="field" data-key="addr3">＋ 地址行 3</button><button type="button" data-add-type="field" data-key="addr4">＋ 地址行 4</button><button type="button" data-add-type="field" data-key="postcode">＋ 邮政编码</button><button type="button" data-add-type="field" data-key="country">＋ 国家</button><button type="button" data-add-type="field" data-key="station">＋ 本台信息</button><button type="button" data-add-type="stamp">＋ 邮票框</button><button type="button" data-add-type="text">＋ 文字</button><button type="button" data-add-type="line">＋ 横线</button></div>
    <form id="pc-form" method="post"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="layout" id="pc-layout"></form>
  </div>
  <div class="panel">
    <h2>字段属性</h2>
    <div id="pc-empty" class="pc-hint">点击画布中的字段，或从下方添加组件。拖动字段调整位置。</div>
    <div id="pc-props" hidden>
      <div class="field"><label>内容</label><div id="pc-prop-name" class="pc-hint"></div></div>
      <div class="props">
        <div class="field"><label>字号 pt</label><input type="number" min="5" max="48" step="0.5" data-prop="size"></div>
        <div class="field"><label>字间距 mm</label><input type="number" min="0" max="10" step="0.1" data-prop="spacing"></div>
        <div class="field"><label>宽度 %</label><input type="number" min="2" max="100" step="0.5" data-prop="width"></div>
        <div class="field"><label>高度 %</label><input type="number" min="2" max="100" step="0.5" data-prop="height"></div>
        <div class="field"><label>对齐</label><select data-prop="align"><option value="left">左对齐</option><option value="center">居中</option><option value="right">右对齐</option></select></div>
        <div class="field"><label>类型</label><div id="pc-prop-type" class="pc-hint"></div></div>
        <div class="field span2" id="pc-text-wrap"><label>文字内容</label><input type="text" maxlength="200" data-prop="text"></div>
      </div>
      <div class="form-actions" style="margin-top:8px"><button class="btn btn-sm btn-danger" type="button" id="pc-delete">删除字段</button></div>
      <p class="pc-hint" style="margin-top:8px">邮政编码字间距用于调整数字之间距离；宽度决定换行边界。保存后应用到所有明信片。</p>
    </div>
    <h2 style="margin-top:14px">已放置字段</h2>
    <div class="widget-list" id="pc-widget-list"></div>
  </div>
</div>
<script nonce="<?= h(defined('CSP_NONCE') ? CSP_NONCE : '') ?>">
(function () {
  var canvas = document.getElementById('pc-canvas');
  var props = document.getElementById('pc-props');
  var empty = document.getElementById('pc-empty');
  var list = document.getElementById('pc-widget-list');
  var selected = null;
  var labels = <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>;
  function pct(v) { return Math.max(0, Math.min(98, Number(v) || 0)); }
  function elStyle(el, f) {
    el.style.left = pct(f.x) + '%'; el.style.top = pct(f.y) + '%';
    el.style.width = Math.max(2, Math.min(100, Number(f.width) || 20)) + '%';
    el.style.height = Math.max(2, Math.min(100, Number(f.height) || 8)) + '%';
    el.style.fontSize = Math.max(5, Math.min(48, Number(f.size) || 9)) + 'pt';
    el.style.textAlign = f.align || 'left';
    el.style.letterSpacing = Math.max(0, Math.min(10, Number(f.spacing) || 0)) + 'mm';
  }
  function select(el) {
    document.querySelectorAll('.pc-el').forEach(function (x) { x.classList.remove('selected'); });
    selected = el;
    if (!el) { props.hidden = true; empty.hidden = false; return; }
    el.classList.add('selected'); props.hidden = false; empty.hidden = true;
    var type = el.dataset.type;
    document.getElementById('pc-prop-name').textContent = type === 'field' ? (labels[el.dataset.key] || el.dataset.key) : (type === 'stamp' ? '邮票框' : type === 'line' ? '横线' : '文字');
    document.getElementById('pc-prop-type').textContent = type;
    props.querySelector('[data-prop="size"]').value = el.dataset.size || '9';
    props.querySelector('[data-prop="spacing"]').value = el.dataset.spacing || '0';
    props.querySelector('[data-prop="width"]').value = el.dataset.width || '20';
    props.querySelector('[data-prop="height"]').value = el.dataset.height || '8';
    props.querySelector('[data-prop="align"]').value = el.dataset.align || 'left';
    props.querySelector('[data-prop="text"]').value = el.dataset.text || '';
    document.getElementById('pc-text-wrap').style.display = type === 'text' || type === 'stamp' ? '' : 'none';
  }
  function refreshList() {
    list.innerHTML = '';
    document.querySelectorAll('.pc-el').forEach(function (el) {
      var b = document.createElement('button'); b.type = 'button';
      b.textContent = el.dataset.type === 'field' ? (labels[el.dataset.key] || el.dataset.key) : (el.dataset.type === 'stamp' ? '邮票框' : el.dataset.type === 'line' ? '横线' : '文字');
      b.addEventListener('click', function () { select(el); });
      list.appendChild(b);
    });
  }
  function applyProps() {
    if (!selected) return;
    var f = {};
    props.querySelectorAll('[data-prop]').forEach(function (input) { f[input.dataset.prop] = input.value; });
    selected.dataset.size = f.size; selected.dataset.spacing = f.spacing; selected.dataset.width = f.width; selected.dataset.height = f.height; selected.dataset.align = f.align; selected.dataset.text = f.text;
    selected.style.fontSize = f.size + 'pt'; selected.style.letterSpacing = f.spacing + 'mm'; selected.style.width = f.width + '%'; selected.style.height = f.height + '%'; selected.style.textAlign = f.align;
    if (selected.dataset.type === 'text' || selected.dataset.type === 'stamp') selected.textContent = f.text;
  }
  props.querySelectorAll('[data-prop]').forEach(function (input) { input.addEventListener('input', applyProps); });
  document.getElementById('pc-delete').addEventListener('click', function () { if (selected) { selected.remove(); selected = null; select(null); refreshList(); } });
  canvas.addEventListener('pointerdown', function (e) {
    var el = e.target.closest('.pc-el'); if (!el) { select(null); return; }
    select(el); e.preventDefault();
    var rect = canvas.getBoundingClientRect();
    var ox = e.clientX - rect.left - el.offsetLeft;
    var oy = e.clientY - rect.top - el.offsetTop;
    function move(ev) {
      el.style.left = pct(((ev.clientX - rect.left - ox) / rect.width) * 100) + '%';
      el.style.top = pct(((ev.clientY - rect.top - oy) / rect.height) * 100) + '%';
    }
    function up() { document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up); }
    document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
  });
  document.querySelectorAll('[data-add-type]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var type = btn.dataset.addType, key = btn.dataset.key || '';
      if (type === 'field' && key) {
        var exists = Array.prototype.find.call(document.querySelectorAll('.pc-el'), function (x) { return x.dataset.type === 'field' && x.dataset.key === key; });
        if (exists) { select(exists); return; }
      }
      var el = document.createElement('div');
      var id = 'pc' + Math.random().toString(36).slice(2, 8);
      el.className = 'pc-el type-' + type + (key ? ' key-' + key : '');
      el.dataset.id = id; el.dataset.type = type; el.dataset.key = key;
      el.dataset.size = type === 'stamp' ? '7' : '9'; el.dataset.spacing = key === 'postcode' ? '1.5' : '0'; el.dataset.width = type === 'stamp' ? '17' : (key === 'message' ? '45' : '35'); el.dataset.height = type === 'stamp' ? '26' : '8'; el.dataset.align = type === 'stamp' ? 'center' : 'left'; el.dataset.text = type === 'stamp' ? '邮票 / STAMP' : (type === 'text' ? '文字' : '');
      el.textContent = type === 'field' ? (labels[key] || key) : (type === 'stamp' ? '邮票 / STAMP' : (type === 'text' ? '文字' : ''));
      elStyle(el, { x: 10, y: 20, width: Number(el.dataset.width), height: Number(el.dataset.height), size: Number(el.dataset.size), align: el.dataset.align, spacing: Number(el.dataset.spacing) });
      canvas.appendChild(el); refreshList(); select(el);
    });
  });
  document.getElementById('pc-form').addEventListener('submit', function (e) {
    var fields = Array.prototype.map.call(document.querySelectorAll('.pc-el'), function (el) {
      return { id: el.dataset.id, type: el.dataset.type, key: el.dataset.key || '', text: el.dataset.text || '', x: parseFloat(el.style.left) || 0, y: parseFloat(el.style.top) || 0, size: Number(el.dataset.size || 9), width: Number(el.dataset.width || 20), height: Number(el.dataset.height || 8), align: el.dataset.align || 'left', spacing: Number(el.dataset.spacing || 0) };
    });
    document.getElementById('pc-layout').value = JSON.stringify(fields);
    if (!fields.length) { e.preventDefault(); alert('至少保留一个字段'); }
  });
  document.getElementById('pc-face').addEventListener('change', function () { window.location.href = 'postcard_template.php?face=' + encodeURIComponent(this.value); });
  refreshList(); select(null);
})();
</script>
</body></html>
