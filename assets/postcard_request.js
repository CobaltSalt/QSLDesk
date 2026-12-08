(function () {
  'use strict';
  var body = document.body, u = body.dataset.u || '', csrf = body.dataset.csrf || '';
  var $ = function (id) { return document.getElementById(id); };
  var faces = [], selectedFace = '', currentStep = 1, progressBlocked = false;
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function error(t) { $('error').textContent = t || ''; }
  function setStep(n) {
    currentStep = n;
    Array.prototype.forEach.call(document.querySelectorAll('[data-step-panel]'), function (p) { var hidden = Number(p.dataset.stepPanel) !== n; p.classList.toggle('hidden', hidden); p.hidden = hidden; });
    Array.prototype.forEach.call(document.querySelectorAll('[data-step-label]'), function (s) { var i = Number(s.dataset.stepLabel); s.classList.toggle('active', i === n); s.classList.toggle('done', i < n); });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  function api(action, options, params) {
    var url = 'postcard_api.php?action=' + encodeURIComponent(action) + '&u=' + encodeURIComponent(u);
    Object.keys(params || {}).forEach(function (k) { url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); });
    return fetch(url, options).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw new Error(j.error && j.error.message ? j.error.message : '请求失败'); return j.data; });
  }
  function initZoom() {
    document.addEventListener('click', function (e) {
      var target = e.target.closest ? e.target.closest('[data-zoom]') : null; if (!target) return;
      if (target.closest('[data-face]')) return;
      var overlay = document.createElement('div'); overlay.className = 'lightbox';
      overlay.innerHTML = '<button type="button" class="lightbox-close" aria-label="Close">×</button><img src="' + esc(target.getAttribute('data-zoom')) + '" alt="">';
      overlay.addEventListener('click', function () { overlay.remove(); }); document.body.appendChild(overlay);
    });
  }
  function showProgress(existing) {
    var labels = { pending: '待审核 / Pending', approved: '已通过 / Approved', rejected: '已拒绝 / Rejected' };
    $('progress-body').innerHTML = existing.map(function (item) {
      return '<div class="progress-item"><strong>#' + item.id + ' · 明信片</strong><span class="progress-status ' + esc(item.status) + '">' + esc(labels[item.status] || item.status) + '</span><p>' + esc(item.created_at || '') + (item.reason ? ('<br>拒绝原因 / Reason: ' + esc(item.reason)) : '') + '</p></div>';
    }).join('') + (progressBlocked ? '<p class="hint">已有待审核或已通过的申请。</p>' : '<p class="hint">上一次申请未通过，可以修改后重新申请。</p>');
    $('progress-continue').classList.toggle('hidden', progressBlocked);
    $('progress-overlay').classList.remove('hidden');
  }
  function checkExisting(call) {
    return api('status', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, { callsign: call }).then(function (data) {
      var existing = data.existing || [];
      progressBlocked = existing.some(function (x) { return x.status === 'pending' || x.status === 'approved'; });
      if (existing.length) showProgress(existing);
      return !progressBlocked;
    });
  }
  function renderFaces() {
    $('template-gallery').innerHTML = faces.length ? faces.map(function (f) {
      var out = Number(f.stock == null ? 5 : f.stock) <= 0;
      return '<button type="button" class="template-card face-choice' + (f.orientation === 'portrait' ? ' portrait' : '') + (selectedFace === f.id ? ' selected' : '') + '" data-face="' + esc(f.id) + '" ' + (out ? 'disabled' : '') + '>' +
        '<div class="template-sides"><div class="template-side">' + (f.image_url ? '<img src="' + esc(f.image_url) + '" alt="' + esc(f.name) + '" loading="lazy" data-zoom="' + esc(f.image_url) + '"><span class="side-tag">正面</span>' : '') + '</div>' + (f.back_image_url ? '<div class="template-side back"><img src="' + esc(f.back_image_url) + '" alt="' + esc(f.name) + ' 背面" loading="lazy" data-zoom="' + esc(f.back_image_url) + '"><span class="side-tag">背面</span></div>' : '') + '</div><span>' + esc(f.name) + '</span><small>库存 ' + Number(f.stock == null ? 5 : f.stock) + '</small></button>';
    }).join('') : '<div class="qso-empty">还没有配置明信片卡面。<br>No postcard face configured.</div>';
    Array.prototype.forEach.call(document.querySelectorAll('[data-face]'), function (b) {
      b.addEventListener('click', function () {
        selectedFace = b.dataset.face;
        Array.prototype.forEach.call(document.querySelectorAll('[data-face]'), function (x) {
          x.classList.toggle('selected', x === b);
        });
      });
    });
  }
  function toCard() {
    error('');
    var call = $('applicant').value.trim();
    if (!call) { error('请填写申请人称呼、呼号或 ID / Enter a name, callsign or ID'); return; }
    if (!$('message').value.trim()) { error('请填写明信片留言 / Enter a message'); return; }
    api('info', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (data) {
      faces = data.faces || []; if (!faces.length) { error('没有可用卡面 / No postcard available'); return; }
      if (!selectedFace) selectedFace = faces[0].id;
      return checkExisting(call).then(function (ok) { if (!ok) return; renderFaces(); setStep(2); });
    }).catch(function (err) { error(err.message); });
  }
  function toAddress() { error(''); if (!selectedFace) { error('请选择卡面 / Choose a card face'); return; } setStep(3); }
  function submit() {
    error('');
    if (!$('addr1').value.trim() && !$('country').value.trim()) { error('请至少填写地址行 1 或国家 / Enter address line 1 or country'); return; }
    $('submit').disabled = true;
    api('submit', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({
      u: u, applicant: $('applicant').value.trim(), face_id: selectedFace,
      name: $('name').value.trim(), message: $('message').value.trim(),
      addr1: $('addr1').value.trim(), addr2: $('addr2').value.trim(), addr3: $('addr3').value.trim(), addr4: $('addr4').value.trim(),
      country: $('country').value.trim(), postcode: $('postcode').value.trim(), email: $('email').value.trim(), note: $('note').value.trim(), website: $('website').value
    }) }).then(function (data) {
      $('request-id').textContent = '#' + data.id;
      Array.prototype.forEach.call(document.querySelectorAll('[data-step-panel]'), function (p) { p.classList.add('hidden'); });
      $('success').classList.remove('hidden'); window.scrollTo({ top: 0, behavior: 'smooth' });
    }).catch(function (err) { error(err.message); }).then(function () { $('submit').disabled = false; });
  }
  var hitokotoBtn = $('hitokoto-btn');
  if (hitokotoBtn) {
    api('hitokoto', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).catch(function () {});
  }
  var hitokotoFallback = [
    '感谢通联，祝一切顺利。',
    '山河远阔，电波相逢。',
    '愿每一次呼叫都有回应。',
    '纸短情长，见字如面。',
    '73，期待空中再会。'
  ];
  function hitokotoTimeout(promise, ms) {
    return Promise.race([promise, new Promise(function (_, reject) { setTimeout(function () { reject(new Error('timeout')); }, ms); })]);
  }
  function showHitokotoSource(data) {
    var state = $('hitokoto-state');
    if (!state) return;
    state.textContent = '';
    var from = [data.from, data.from_who].filter(Boolean).join(' / ');
    if (from) state.appendChild(document.createTextNode('来自 ' + from));
    if (data.url && /^https:\/\/hitokoto\.cn\?uuid=/.test(data.url)) {
      if (from) state.appendChild(document.createTextNode(' · '));
      var a = document.createElement('a');
      a.href = data.url;
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
      a.textContent = '一言';
      state.appendChild(a);
    }
  }
  if (hitokotoBtn) hitokotoBtn.addEventListener('click', function () {
    hitokotoBtn.disabled = true;
    var old = hitokotoBtn.textContent;
    hitokotoBtn.textContent = '获取中…';
    hitokotoTimeout(api('hitokoto', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }), 800).then(function (data) {
      var box = $('message');
      if (box.value.trim() !== '' && !confirm('替换当前留言？')) return;
      box.value = data.text || '';
      updateMessageCount();
      showHitokotoSource(data);
    }).catch(function () {
      var box = $('message');
      if (box.value.trim() !== '' && !confirm('替换当前留言？')) return;
      box.value = hitokotoFallback[Math.floor(Math.random() * hitokotoFallback.length)];
      updateMessageCount();
      $('hitokoto-state').textContent = '接口暂时不可用，已使用本地备用';
    }).then(function () { hitokotoBtn.disabled = false; hitokotoBtn.textContent = old; });
  });
  function updateMessageCount() {
    var box = $('message'), counter = $('message-count');
    if (box && counter) counter.textContent = box.value.length + ' / 300';
  }
  if ($('message')) $('message').addEventListener('input', updateMessageCount);
  updateMessageCount();
  $('to-card').addEventListener('click', toCard); $('to-address').addEventListener('click', toAddress); $('submit').addEventListener('click', submit);
  Array.prototype.forEach.call(document.querySelectorAll('[data-back]'), function (b) { b.addEventListener('click', function () { setStep(Number(b.dataset.back)); }); });
  $('progress-close').addEventListener('click', function () { $('progress-overlay').classList.add('hidden'); if (!progressBlocked) setStep(2); });
  $('progress-continue').addEventListener('click', function () { $('progress-overlay').classList.add('hidden'); setStep(2); });
  $('again').addEventListener('click', function () { $('success').classList.add('hidden'); $('applicant').value = ''; $('message').value = ''; $('name').value = ''; $('addr1').value = ''; $('addr2').value = ''; $('addr3').value = ''; $('addr4').value = ''; $('country').value = ''; $('postcode').value = ''; $('email').value = ''; $('note').value = ''; faces = []; selectedFace = ''; progressBlocked = false; setStep(1); });
  initZoom();
})();
