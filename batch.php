<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';

if (!Auth::check()) {
    header('Location: index.php');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$service = new QslService($pdo, $config);
try {
    $batch = $service->batchGet($id);
} catch (ApiException $e) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:system-ui;padding:40px">交寄批次不存在。 <a href="index.php#/batches">返回</a></p>';
    exit;
}
$cards = $batch['cards'];
$summary = $batch['summary'];
$csrf = csrf_token();
$money = static fn (int $cents): string => '¥' . number_format($cents / 100, 2);
$method = static fn (string $m): string => $m === 'bureau' ? 'BURO' : strtoupper($m);
?><!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>交寄汇总单 · <?= h((string) $batch['code']) ?></title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #eef2f7; color: #0f172a; font-family: "Noto Sans SC", "Noto Sans CJK SC", "Microsoft YaHei", system-ui, sans-serif; font-size: 12px; }
    .toolbar { max-width: 980px; margin: 18px auto 0; display: flex; gap: 8px; align-items: center; padding: 0 10px; }
    .toolbar .grow { flex: 1; }
    .toolbar h1 { margin: 0; font-size: 16px; }
    .toolbar p { margin: 2px 0 0; color: #64748b; font-size: 12px; }
    .btn { border: 1px solid #cbd5e1; background: #fff; color: #0f172a; border-radius: 8px; padding: 8px 12px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
    .btn-primary { background: #0f9d8f; border-color: #0f9d8f; color: #fff; }
    .btn:disabled { opacity: .5; cursor: not-allowed; }
    .sheet { max-width: 980px; margin: 18px auto 50px; background: #fff; padding: 30px 34px; box-shadow: 0 8px 30px rgba(15,23,42,.12); }
    .head { display: flex; justify-content: space-between; gap: 20px; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 18px; }
    .head h2 { margin: 0 0 4px; font-size: 24px; letter-spacing: -.03em; }
    .head p { margin: 2px 0; color: #475569; }
    .code { font-family: "DejaVu Sans Mono", monospace; font-size: 12px; }
    .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 24px; margin-bottom: 16px; }
    .meta div { border-bottom: 1px dashed #cbd5e1; padding: 5px 0; }
    .meta span { color: #64748b; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    th { background: #f1f5f9; font-size: 10.5px; text-transform: uppercase; letter-spacing: .03em; color: #475569; }
    td { font-size: 11px; }
    .right { text-align: right; white-space: nowrap; }
    .call { font-family: "DejaVu Sans Mono", monospace; font-weight: 700; }
    .sub { color: #64748b; font-size: 10px; margin-top: 2px; }
    .totals { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 16px; }
    .total { border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 10px; }
    .total .k { color: #64748b; font-size: 10px; }
    .total .v { font-family: "DejaVu Sans Mono", monospace; font-weight: 800; font-size: 17px; margin-top: 2px; }
    .note { margin-top: 16px; color: #475569; line-height: 1.7; }
    .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-top: 34px; padding-top: 14px; border-top: 1px dashed #94a3b8; color: #64748b; }
    .sign div { border-bottom: 1px solid #94a3b8; padding-bottom: 20px; }
    .tag { display: inline-block; border: 1px solid #cbd5e1; border-radius: 4px; padding: 0 4px; font-size: 9px; color: #475569; }
    @media print {
      body { background: #fff; }
      .toolbar { display: none; }
      .sheet { margin: 0; max-width: none; box-shadow: none; padding: 0; }
      @page { size: A4; margin: 12mm; }
    }
  </style>
</head>
<body data-csrf="<?= h($csrf) ?>" data-batch="<?= (int) $batch['id'] ?>">
  <div class="toolbar">
    <div class="grow">
      <h1>交寄汇总单 · <?= h((string) $batch['code']) ?></h1>
      <p><?= (int) $summary['envelope_count'] ?> 件 · <?= (int) $summary['card_count'] ?> 张卡 · <?= h($money((int) $summary['postage_cents'])) ?> 邮资 · <?= h($money((int) $summary['cost_cents'])) ?> 实际成本</p>
    </div>
    <a class="btn" href="index.php#/batches">返回批次</a>
    <button class="btn btn-primary" id="btn-print" type="button">打印 / Ctrl+P</button>
  </div>

  <main class="sheet">
    <div class="head">
      <div>
        <h2>QSL 交寄汇总单</h2>
        <p><?= h((string) $batch['title']) ?></p>
        <p class="code"><?= h((string) $batch['code']) ?></p>
      </div>
      <div class="right">
        <p>批次日期</p>
        <p><?= h(substr((string) $batch['created_at'], 0, 10)) ?></p>
        <p><?= $batch['status'] === 'submitted' ? '已交寄' : '待交寄' ?></p>
      </div>
    </div>

    <div class="meta">
      <div><span>交寄件数：</span><?= (int) $summary['envelope_count'] ?> 件（<?= (int) $summary['card_count'] ?> 张卡）</div>
      <div><span>挂号：</span><?= (int) $summary['registered_count'] ?> 件</div>
      <div><span>回执：</span><?= (int) $summary['receipt_count'] ?> 件</div>
      <div><span>邮资合计：</span><strong><?= h($money((int) $summary['postage_cents'])) ?></strong></div>
      <div><span>实际成本：</span><?= h($money((int) $summary['cost_cents'])) ?></div>
      <div><span>涉及国家/地区：</span><?= h(implode('、', array_keys($summary['countries']))) ?: '—' ?></div>
      <div style="grid-column:1/-1"><span>物流编码：</span><?= h(implode('、', $summary['tracking_numbers'])) ?: '—' ?></div>
      <?php if (!empty($batch['note'])): ?><div style="grid-column:1/-1"><span>备注：</span><?= h((string) $batch['note']) ?></div><?php endif; ?>
    </div>

    <table>
      <thead><tr><th>#</th><th>呼号 / QSO</th><th>寄往</th><th>方式</th><th>邮件</th><th>物流编码</th><th class="right">邮资</th><th class="right">成本</th></tr></thead>
      <tbody>
      <?php foreach ($cards as $i => $card): $a = is_array($card['address'] ?? null) ? $card['address'] : []; ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><span class="call"><?= h((string) $card['qso_call']) ?></span><div class="sub">#<?= h((string) $card['qso_ref']) ?> · <?= h((string) $card['qso_date']) ?></div></td>
          <td><?= h((string) ($a['country'] ?? '')) ?><div class="sub"><?= h((string) ($a['addr1'] ?? '')) ?></div><?php if (!empty($a['phone'])): ?><div class="sub"><?= ($card['mail_scope'] ?? '') === 'international' ? 'TEL' : '电话' ?> <?= h((string) $a['phone']) ?></div><?php endif; ?></td>
          <td><?= h($method((string) $card['method'])) ?><?= (int) $card['same_envelope'] === 1 ? '<div><span class="tag">同信封</span></div>' : '' ?></td>
          <td><?= h(implode(' ', array_filter([$card['mail_scope_text'], $card['transport_text'], $card['mail_type_text'], $card['receipt'] ? '回执' : '']))) ?><div class="sub"><?= (int) $card['weight_g'] ?>g</div></td>
          <td class="code"><?= h((string) $card['tracking_no']) ?></td>
          <td class="right"><?= h($money((int) $card['postage_cents'])) ?></td>
          <td class="right"><?= h($money((int) $card['cost_cents'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <div class="totals">
      <div class="total"><div class="k">件数 / 卡片</div><div class="v"><?= (int) $summary['envelope_count'] ?> / <?= (int) $summary['card_count'] ?></div></div>
      <div class="total"><div class="k">挂号</div><div class="v"><?= (int) $summary['registered_count'] ?></div></div>
      <div class="total"><div class="k">回执</div><div class="v"><?= (int) $summary['receipt_count'] ?></div></div>
      <div class="total"><div class="k">邮资合计</div><div class="v"><?= h($money((int) $summary['postage_cents'])) ?></div></div>
    </div>
    <div class="note">同信封的多张卡只计一次邮资/成本；实际资费以邮局称重和当日公布为准。</div>
    <div class="sign"><div>交寄人签字 / 日期</div><div>邮局收寄盖章</div></div>
  </main>

  <script src="assets/batch.js"></script>
</body>
</html>
