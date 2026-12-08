<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

if (!Auth::check()) {
    header('Location: index.php');
    exit;
}
$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? ''))), static fn (int $id): bool => $id > 0)));
$ids = array_slice($ids, 0, 20);
$service = new QslService($pdo, $config);
$jobs = [];
foreach ($ids as $id) {
    try {
        $job = $service->printJobGet($id, true);
    } catch (ApiException $e) {
        continue;
    }
    if ((string) $job['status'] === 'cancelled') continue;
    $mode = (string) ($job['payload']['mode'] ?? $job['mode'] ?? '');
    $pages = ['envelope' => 'print_envelope.php', 'qsl_card' => 'print_qsl.php', 'eb_card' => 'print_eb.php'];
    $jobs[] = ['id' => $id, 'mode' => $mode, 'page' => $pages[$mode] ?? 'print.php', 'call' => (string) ($job['first_call'] ?? '')];
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>批量打印 · <?= h((string) ($config['app_name'] ?? 'QSL Desk')) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#e8edf4;color:#0f172a;font-family:system-ui,-apple-system,"Segoe UI",sans-serif}
.bar{position:sticky;top:0;z-index:10;display:flex;align-items:center;gap:10px;padding:10px 16px;background:#0f172a;color:#fff;box-shadow:0 2px 10px rgba(0,0,0,.2)}
.bar h1{font-size:14px;margin:0;flex:1}.bar span{font-size:12px;color:#94a3b8}
.btn{border:1px solid #334155;background:#1e293b;color:#fff;border-radius:8px;padding:8px 12px;font-size:12px;cursor:pointer}.btn-primary{background:#0d9488;border-color:#0d9488}
.list{padding:16px;display:grid;gap:16px}.item{background:#fff;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;box-shadow:0 6px 18px rgba(15,23,42,.12)}
.item-head{display:flex;justify-content:space-between;align-items:center;padding:8px 12px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:12px;color:#475569}
.item iframe{display:block;width:100%;height:760px;border:0;background:#fff}
.empty{padding:40px;text-align:center;color:#64748b}
@media print{body{background:#fff}.bar{display:none}.list{padding:0;gap:0}.item{border:0;box-shadow:none;break-after:page}.item-head{display:none}.item iframe{height:100vh}}
</style>
</head>
<body>
<div class="bar">
  <h1>批量打印 · <?= count($jobs) ?> 个独立任务</h1>
  <span>任务在队列中保持独立，不合并</span>
  <button class="btn" type="button" onclick="history.back()">返回</button>
  <button class="btn btn-primary" type="button" onclick="printAll()">逐个打印</button>
</div>
<div class="list">
<?php if (!$jobs): ?>
  <div class="empty">没有可打印的任务。</div>
<?php else: foreach ($jobs as $job): ?>
  <section class="item">
    <div class="item-head"><span>任务 #<?= (int) $job['id'] ?> · <?= h($job['call'] ?: $job['mode']) ?></span><a class="btn" href="<?= h($job['page']) ?>?job=<?= (int) $job['id'] ?>" target="_blank" rel="noopener">单独打开</a></div>
    <iframe src="<?= h($job['page']) ?>?job=<?= (int) $job['id'] ?>&auto=0" title="任务 #<?= (int) $job['id'] ?>"></iframe>
  </section>
<?php endforeach; endif; ?>
</div>
<script>
function printAll() {
  var frames = Array.prototype.slice.call(document.querySelectorAll('.item iframe'));
  var i = 0;
  function next() {
    if (i >= frames.length) return;
    var frame = frames[i++];
    try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (e) {}
    setTimeout(next, 800);
  }
  next();
}
</script>
</body>
</html>
