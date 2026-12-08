<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/bootstrap.php';
$enabled = (string) Settings::get($pdo, 'registration_enabled') === '1';
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>注册 · <?= h((string) $config['app_name']) ?></title><link rel="stylesheet" href="assets/app.css?v=<?= h((int) filemtime(__DIR__ . '/assets/app.css')) ?>"></head>
<body class="login-page"><main class="login-card">
  <div class="login-brand"><span class="brand-mark">QSL</span><div><h1>注册账户</h1><p><?= h((string) $config['app_name']) ?></p></div></div>
  <?php if (!$enabled): ?><div class="alert alert-warn">自助注册暂未开放，请联系管理员获取授权码或开启注册。</div><?php else: ?>
  <div id="register-error" class="alert alert-error" style="display:none"></div>
  <form id="register-form" class="login-form">
    <label>呼号 / Callsign</label><input id="reg-callsign" type="text" autocomplete="username" autocapitalize="characters" required>
    <label>姓名 / Name</label><input id="reg-name" type="text" maxlength="100">
    <label>邮箱 / Email</label><input id="reg-email" type="email" autocomplete="email" required>
    <div class="form-actions" style="margin:4px 0 8px"><button class="btn btn-sm" type="button" id="send-code">发送邮箱验证码</button><span id="code-status" class="muted small"></span></div>
    <label>密码 / Password（至少 8 位）</label><input id="reg-password" type="password" minlength="8" autocomplete="new-password" required>
    <label>邮箱验证码或授权码 / Code</label><input id="reg-code" type="text" autocomplete="one-time-code" required>
    <button class="btn btn-primary btn-block" type="submit">注册 / Register</button>
  </form>
  <?php endif; ?>
  <p class="login-foot"><a href="index.php">返回登录</a></p>
</main>
<script nonce="<?= h(CSP_NONCE) ?>">
(function(){
  var csrf = <?= json_encode(csrf_token()) ?>;
  function err(m){var e=document.getElementById('register-error');e.textContent=m;e.style.display='';}
  function post(action, body){return fetch('register_api.php?action='+action,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(body)}).then(function(r){return r.json()}).then(function(j){if(!j.ok)throw new Error(j.error&&j.error.message?j.error.message:'失败');return j.data;});}
  var send=document.getElementById('send-code'); if(send) send.addEventListener('click',function(){send.disabled=true;post('send_code',{email:document.getElementById('reg-email').value.trim()}).then(function(){document.getElementById('code-status').textContent='验证码已发送，10 分钟内有效。';}).catch(function(e){err(e.message);}).then(function(){send.disabled=false;});});
  var form=document.getElementById('register-form'); if(form) form.addEventListener('submit',function(ev){ev.preventDefault();post('register',{callsign:document.getElementById('reg-callsign').value.trim(),name:document.getElementById('reg-name').value.trim(),email:document.getElementById('reg-email').value.trim(),password:document.getElementById('reg-password').value,code:document.getElementById('reg-code').value.trim()}).then(function(d){window.location.href=d.redirect||'index.php';}).catch(function(e){err(e.message);});});
})();
</script></body></html>
