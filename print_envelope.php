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
$env = is_array($job['payload']['envelope'] ?? null) ? $job['payload']['envelope'] : null;
if (!$env) {
    header('Location: print.php?job=' . $jobId);
    exit;
}
$envelopes = is_array($job['payload']['envelopes'] ?? null) ? $job['payload']['envelopes'] : [];
if (!$envelopes) {
    $envelopes = [$env];
}
$env = $envelopes[0];
$saseJob = !empty($job['payload']['sase']);
$batchJob = !empty($job['payload']['batch']);
$profileKey = (string) ($env['profile']['key'] ?? Envelope::defaultKey($pdo));
$envelopeProfiles = Envelope::profiles($pdo);
if (!isset($envelopeProfiles[$profileKey])) {
    $profileKey = Envelope::defaultKey($pdo);
}
$profile = $envelopeProfiles[$profileKey];
$printSender = PrintSettings::get($pdo, 'envelope_print_sender') === '1';
$printPostcode = PrintSettings::get($pdo, 'envelope_print_postcode') === '1';
$w = (float) $profile['width_mm'];
$h = (float) $profile['height_mm'];
$mt = (float) $profile['margin_top_mm'];
$ml = (float) $profile['margin_left_mm'];
$mr = (float) $profile['margin_right_mm'];
$mb = (float) $profile['margin_bottom_mm'];
$senderPt = (float) $profile['sender_font_pt'];
$recipientPt = (float) $profile['recipient_font_pt'];
$offsetX = max(-20, min(20, (float) PrintSettings::get($pdo, 'envelope_offset_x_mm')));
$offsetY = max(-20, min(20, (float) PrintSettings::get($pdo, 'envelope_offset_y_mm')));
$rotation = (int) PrintSettings::get($pdo, 'envelope_rotation');
if (!in_array($rotation, [0, 90, 180, 270], true)) {
    $rotation = 0;
}
$rotatedPage = $rotation === 90 || $rotation === 270;
$pageW = $rotatedPage ? $h : $w;
$pageH = $rotatedPage ? $w : $h;
$ox = (float) $profile['offset_x_mm'];
$oy = (float) $profile['offset_y_mm'];
$auto = isset($_GET['auto']) && $_GET['auto'] === '1';
$csrf = csrf_token();
$note = trim((string) ($job['payload']['note'] ?? ''));
$live = Settings::all($pdo);
$livePostcode = trim((string) ($live['my_postcode'] ?? ''));
$liveFromLines = array_values(array_filter([
    $live['return_addr1'] ?? '',
    $live['return_addr2'] ?? '',
    $live['return_addr3'] ?? '',
    $live['return_addr4'] ?? '',
], static fn ($v) => trim((string) $v) !== ''));
if ($livePostcode !== '') {
    $liveFromLines = array_values(array_filter($liveFromLines, static function ($line): bool {
        $line = trim((string) $line);
        if (preg_match('/^\d{6}$/', $line)) {
            return false;
        }
        return !preg_match('/^(?:邮编|邮政编码|postcode|zip)\s*[:：]?\s*[A-Za-z0-9][A-Za-z0-9 -]{2,12}$/iu', $line);
    }));
}
$liveName = trim((string) ($live['my_name'] ?? ''));
$liveCall = (string) ($live['my_callsign'] ?? '');
$postcodeDigits = static function (string $code): string {
    $digits = preg_replace('/\D+/', '', $code) ?? '';
    if ($digits === '') {
        return '';
    }
    if (strlen($digits) !== 6) {
        return '<span class="pc-plain">' . h($code) . '</span>';
    }
    $out = '<span class="pc-digits">';
    foreach (str_split($digits) as $digit) {
        $out .= '<span class="pc-digit">' . h($digit) . '</span>';
    }
    return $out . '</span>';
};
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $batchJob ? ($saseJob ? '批量打印信封（含 SASE）' : '批量打印信封') : ($saseJob ? '打印信封（含 SASE）' : '打印信封') ?> · <?= h((string) $job['id']) ?></title>
<style>
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body { background: #e8edf4; color: #000; font-family: "Noto Sans SC", "Noto Serif CJK SC", "Microsoft YaHei", monospace, sans-serif; }
  .controls { position: sticky; top: 0; z-index: 10; display: flex; gap: 10px; align-items: center; padding: 12px 18px; background: #0f172a; color: #e2e8f0; }
  .controls .grow { flex: 1; }
  .controls h1 { font-size: 15px; margin: 0 0 2px; }
  .controls p { font-size: 12px; margin: 0; color: #94a3b8; }
  .btn { border: 1px solid transparent; border-radius: 8px; padding: 9px 14px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
  .btn-ghost { background: rgba(255,255,255,.08); color: #e2e8f0; border-color: rgba(255,255,255,.16); }
  .btn-light { background: #fff; color: #0f172a; border-color: #cbd5e1; }
  .btn-primary { background: #14b8a6; color: #04211d; }
  .sheet { width: <?= $pageW ?>mm; height: <?= $pageH ?>mm; margin: 18px auto; padding: 0; overflow: hidden; position: relative; }
  .envelope-rotator { width: <?= $w ?>mm; height: <?= $h ?>mm; position: relative; transform-origin: top left; }
  .envelope-rotator.rot90 { transform: translateX(<?= $h ?>mm) rotate(90deg); }
  .envelope-rotator.rot270 { transform: translateY(<?= $w ?>mm) rotate(-90deg); }
  .envelope-rotator.rot180 { transform: translate(<?= $w ?>mm, <?= $h ?>mm) rotate(180deg); }
  .envelope {
    width: <?= $w ?>mm; height: <?= $h ?>mm;
    padding: <?= $mt ?>mm <?= $mr ?>mm <?= $mb ?>mm <?= $ml ?>mm;
    background: #fff; color: #000; position: relative; overflow: hidden;
    box-shadow: 0 8px 22px rgba(15,23,42,.18);
  }
  .from { position: absolute; top: <?= $mt ?>mm; left: <?= $ml ?>mm; width: 44%; font-size: <?= $senderPt ?>pt; line-height: 1.25; }
  .from .label { font-size: <?= max(6, $senderPt - 1) ?>pt; font-weight: 700; letter-spacing: .08em; margin-bottom: .8mm; }
  .from .call { font-weight: 800; font-size: <?= $senderPt + 1 ?>pt; }
  .from .postcode { margin-top: .8mm; font-weight: 700; font-size: <?= $senderPt + 1 ?>pt; letter-spacing: .04em; }
  .to {
    position: absolute; left: calc(20% + 3mm); top: 34%; width: 72%;
    font-size: <?= $recipientPt ?>pt; line-height: 1.28;
    transform: translate(<?= $ox ?>mm, <?= $oy ?>mm);
  }
  .to .label { font-size: <?= max(7, $recipientPt - 4) ?>pt; font-weight: 700; letter-spacing: .16em; margin-bottom: 1.2mm; }
  .to .call { font-size: <?= $recipientPt + 3 ?>pt; font-weight: 900; line-height: 1.05; }
  .to .name { font-weight: 700; margin-top: .8mm; }
  .to .address { margin-top: .8mm; }
  .to .country { font-weight: 900; margin-top: 1mm; text-transform: uppercase; }
  .to .mail { display: flex; flex-wrap: wrap; gap: 1mm; margin-top: 1.2mm; }
  .to .mail span { border: .25mm solid #000; padding: .2mm 1mm; font-size: <?= max(7, $recipientPt - 3) ?>pt; font-weight: 700; }
  .mail-class { position: absolute; top: <?= $mt ?>mm; right: <?= $mr ?>mm; left: auto; font-size: <?= max(7, $senderPt) ?>pt; font-weight: 800; letter-spacing: .08em; text-align: right; }
  .domestic-postcode { position: absolute; top: <?= $mt ?>mm; left: <?= $ml ?>mm; }
  .domestic-to { top: 30%; left: calc(21% + 3mm); right: auto; width: 58%; transform: translate(<?= $ox ?>mm, <?= $oy ?>mm); }
  .domestic-from { top: auto; bottom: <?= $mb ?>mm; right: <?= $mr ?>mm; left: auto; width: 42%; text-align: right; }
  .domestic-to .address { margin-top: 0; }
  .domestic-to .name { text-align: left; font-weight: 800; font-size: <?= $recipientPt + 1 ?>pt; margin-top: 1.2mm; }
  .domestic-from .address, .domestic-from .name { margin-top: .8mm; }
  .domestic-from .name { font-weight: 800; font-size: <?= $senderPt + 1 ?>pt; }
  .domestic-to .phone { margin-top: 1mm; font-weight: 700; font-size: <?= max(8, $recipientPt - 1) ?>pt; }
  .to .phone { margin-top: 1mm; font-weight: 700; }
  .barcode-box { position: absolute; bottom: <?= $mb ?>mm; left: calc(<?= $ml ?>mm + 3mm); width: 45mm; height: 18mm; border: .35mm dashed #000; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .3mm; padding: 1mm; text-align: center; overflow: hidden; }
  .barcode-box .bar-title { font-size: 8pt; font-weight: 700; letter-spacing: .12em; white-space: nowrap; }
  .barcode-box .bar-meta, .barcode-box .bar-note { font-size: 7pt; font-weight: 700; line-height: 1.15; max-width: 42mm; overflow: hidden; text-overflow: ellipsis; }
  .barcode-box .bar-note { color: #334155; }
  .postcode-line { display: flex; align-items: baseline; margin: 0; }
  .domestic-from .postcode-line { justify-content: flex-end; margin-top: 1mm; }
  .pc-digits { display: inline-flex; gap: 1mm; letter-spacing: .04em; }
  .domestic-postcode .pc-digits { gap: 3mm; }
  .pc-digit { display: inline-block; font-weight: 900; line-height: 1; }
  .pc-plain { font-weight: 900; letter-spacing: .04em; }
  .domestic-postcode .pc-digit, .domestic-postcode .pc-plain { font-size: <?= $recipientPt + 9 ?>pt; }
  .domestic-from .pc-digit, .domestic-from .pc-plain { font-size: <?= $senderPt + 2 ?>pt; }
  .intl-to { left: calc(22% + 3mm); top: 36%; width: 63%; }
  .intl-mail { right: <?= $mr ?>mm; }
  .print-note { max-width: 720px; margin: 0 auto 24px; text-align: center; color: #475569; font-size: 12px; line-height: 1.6; }
  @page { size: <?= $pageW ?>mm <?= $pageH ?>mm; margin: 0; }
  @media print {
    body { background: #fff; }
    .no-print { display: none !important; }
    .sheet { margin: 0; page-break-after: always; break-after: page; }
    .sheet:last-child { page-break-after: auto; break-after: auto; }
    .envelope-rotator { position: absolute; top: 0; left: 0; }
    .envelope { box-shadow: none; margin: 0; transform: translate(<?= $offsetX ?>mm, <?= $offsetY ?>mm); }
  }
</style>
</head>
<body data-job="<?= (int) $job['id'] ?>" data-csrf="<?= h($csrf) ?>" data-auto="<?= $auto ? '1' : '0' ?>">
  <div class="controls no-print">
    <div class="grow">
      <h1><?= $batchJob ? ($saseJob ? '批量打印信封（含 SASE）' : '批量打印信封') : ($saseJob ? '打印信封（含 SASE）' : '打印信封') ?> · 任务 #<?= (int) $job['id'] ?></h1>
      <p><?= h((string) $profile['name']) ?> · <?= $w ?> × <?= $h ?> mm<?= count($envelopes) > 1 ? ' · ' . count($envelopes) . ' 封' : '' ?><?= (int) ($envelopes[0]['card_count'] ?? 1) > 1 ? ' · 内含 ' . (int) $envelopes[0]['card_count'] . ' 张卡' : '' ?><?= $profile['printer'] !== '' ? ' · ' . h((string) $profile['printer']) : '' ?> · 偏移 X <?= ($offsetX >= 0 ? '+' : '') . h((string) $offsetX) ?> mm / Y <?= ($offsetY >= 0 ? '+' : '') . h((string) $offsetY) ?> mm · 旋转 <?= (int) $rotation ?>°</p>
    </div>
    <a class="btn btn-ghost" href="index.php#/print">返回队列</a>
    <button class="btn btn-light" id="btn-mark" type="button">确认已打印</button>
    <button class="btn btn-primary" id="btn-print" type="button">打印 / Ctrl+P</button>
  </div>
  <?php foreach ($envelopes as $env): ?>
  <?php
  $to = $env['to'];
  $from = $env['from'];
  $international = !empty($env['international']);
  $sase = !empty($env['sase']);
  if ($sase) {
      $to['call'] = $liveCall;
      $to['name'] = $liveName;
      $to['recipient'] = $liveName !== '' ? $liveName : $liveCall;
      $to['address_lines'] = $liveFromLines;
      $to['postcode'] = $livePostcode;
  } else {
      $from['call'] = $liveCall;
      $from['name'] = $liveName;
      $from['address_lines'] = $liveFromLines;
      $from['postcode'] = $livePostcode;
  }
  $domestic = array_key_exists('domestic', $env) ? !empty($env['domestic']) : empty($env['international']);
  $domesticMail = array_values(array_diff($to['mail_lines'] ?? [], ['国内']));
  $cardCount = max(1, (int) ($env['card_count'] ?? 1));
  $envPrintSender = array_key_exists('print_sender', $env) ? !empty($env['print_sender']) : $printSender;
  $envPrintPostcode = array_key_exists('print_postcode', $env) ? !empty($env['print_postcode']) : $printPostcode;
  ?>
  <div class="sheet">
    <div class="envelope-rotator rot<?= (int) $rotation ?>">
    <div class="envelope<?= $domestic ? ' domestic' : '' ?>">
      <?php if ($domestic): ?>
        <div class="domestic-postcode"><?= $postcodeDigits((string) ($to['postcode'] ?? '')) ?></div>
        <div class="to domestic-to">
          <div class="address"><?php foreach (($to['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?></div>
          <div class="name"><?= h((string) ($to['recipient'] ?? ($to['name'] !== '' ? $to['name'] : $to['call']))) ?>（收）</div>
          <?php if (($to['phone'] ?? '') !== ''): ?><div class="phone">电话 <?= h((string) $to['phone']) ?></div><?php endif; ?>
        </div>
        <?php if ($envPrintSender): ?>
        <div class="from domestic-from">
          <div class="address"><?php foreach (($from['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?></div>
          <?php if ($from['name'] !== ''): ?><div class="name"><?= h((string) $from['name']) ?></div><?php endif; ?>
          <?php if ($envPrintPostcode && (string) $from['postcode'] !== ''): ?><div class="postcode-line"><?= $postcodeDigits((string) $from['postcode']) ?></div><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="barcode-box" aria-label="条码粘贴处">
          <span class="bar-title">条码粘贴处</span>
          <?php if (!empty($domesticMail)): ?><span class="bar-meta"><?= h(implode(' · ', $domesticMail)) ?></span><?php endif; ?>
          <?php if ($cardCount > 1): ?><span class="bar-meta">内含 <?= $cardCount ?> 张卡</span><?php endif; ?>
          <?php if ($note !== ''): ?><span class="bar-note"><?= h($note) ?></span><?php endif; ?>
        </div>
      <?php else: ?>
        <?php if ($envPrintSender): ?>
        <div class="from">
          <?php if ($from['name'] !== ''): ?><div class="name"><?= h((string) $from['name']) ?></div><?php endif; ?>
          <div class="address"><?php foreach (($from['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?></div>
          <div class="country"><?= h((string) $from['country']) ?></div>
          <?php if ($envPrintPostcode && $from['postcode'] !== ''): ?><div class="postcode">POSTCODE <?= h((string) $from['postcode']) ?></div><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="to intl-to">
          <div class="name"><?= h((string) ($to['recipient'] ?? ($to['name'] !== '' ? $to['name'] : $to['call']))) ?>（收）</div>
          <div class="address"><?php foreach (($to['address_lines'] ?? []) as $line): ?><?= h((string) $line) ?><br><?php endforeach; ?></div>
          <div class="country"><?= h((string) $to['country']) ?></div>
          <?php if (($to['phone'] ?? '') !== ''): ?><div class="phone">TEL <?= h((string) $to['phone']) ?></div><?php endif; ?>
          <?php if (!empty($to['mail_lines'])): ?><div class="mail"><?php foreach ($to['mail_lines'] as $line): ?><span><?= h((string) $line) ?></span><?php endforeach; ?></div><?php endif; ?>
        </div>
        <div class="barcode-box intl" aria-label="条码粘贴处">
          <span class="bar-title">条码粘贴处</span>
          <?php if (!empty($to['mail_lines'])): ?><span class="bar-meta"><?= h(implode(' · ', $to['mail_lines'])) ?></span><?php endif; ?>
          <?php if ($cardCount > 1): ?><span class="bar-meta">内含 <?= $cardCount ?> 张卡</span><?php endif; ?>
          <?php if ($note !== ''): ?><span class="bar-note"><?= h($note) ?></span><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    </div>
  </div>
  <?php endforeach; ?>
  <p class="print-note no-print">打印机请选择实际信封尺寸 <?= $w ?> × <?= $h ?> mm、100%、无缩放、无页边距；如需微调，请在打印机驱动中调整进纸位置。服务器不直接连接打印机。</p>
  <script src="assets/print.js"></script>
</body>
</html>
