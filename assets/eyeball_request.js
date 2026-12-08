(function () {
  'use strict';
  var body = document.body;
  var u = body.dataset.u || '';
  var csrf = body.dataset.csrf || '';
  var faces = [];
  var currentStep = 1;
  var progressBlocked = false;
  var $ = function (id) { return document.getElementById(id); };
  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function error(text) { $('error').textContent = text || ''; }
  function setStep(n) {
    currentStep = n;
    Array.prototype.forEach.call(document.querySelectorAll('[data-step-panel]'), function (panel) {
      var hidden = Number(panel.dataset.stepPanel) !== n; panel.classList.toggle('hidden', hidden); panel.hidden = hidden;
    });
    Array.prototype.forEach.call(document.querySelectorAll('[data-step-label]'), function (step) {
      var i = Number(step.dataset.stepLabel);
      step.classList.toggle('active', i === n);
      step.classList.toggle('done', i < n);
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  function api(action, options, params) {
    var url = 'eyeball_api.php?action=' + encodeURIComponent(action) + '&u=' + encodeURIComponent(u);
    Object.keys(params || {}).forEach(function (key) { url += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(params[key]); });
    return fetch(url, options)
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error && j.error.message ? j.error.message : 'Request failed');
        return j.data;
      });
  }
  function renderTemplates() {
    $('template-gallery').innerHTML = faces.length ? faces.map(function (t) {
      return '<div class="template-card' + (Number(t.height_mm) > Number(t.width_mm) ? ' portrait' : '') + '">' + (t.image_url ? '<img src="' + esc(t.image_url) + '" alt="' + esc(t.name) + '" loading="lazy" data-zoom="' + esc(t.image_url) + '">' : '') + '<span title="' + esc(t.name) + '">' + esc(t.name) + '</span><small>库存 ' + Number(t.stock == null ? 5 : t.stock) + '</small></div>';
    }).join('') : '<div class="qso-empty">还没有配置 EyeBall 卡面。<br>No EyeBall card face configured.</div>';
    $('template').innerHTML = faces.filter(function (t) { return Number(t.stock == null ? 5 : t.stock) > 0; }).map(function (t) { return '<option value="' + esc(t.id) + '">' + esc(t.name) + '（库存 ' + Number(t.stock == null ? 5 : t.stock) + '）</option>'; }).join('');
  }

  function initZoom() {
    document.addEventListener('click', function (e) {
      var target = e.target.closest ? e.target.closest('[data-zoom]') : null;
      if (!target) return;
      var overlay = document.createElement('div');
      overlay.className = 'lightbox';
      overlay.innerHTML = '<button type="button" class="lightbox-close" aria-label="Close">×</button><img src="' + esc(target.getAttribute('data-zoom')) + '" alt="">';
      overlay.addEventListener('click', function () { overlay.remove(); });
      document.body.appendChild(overlay);
    });
  }

  function loadTemplates() {
    api('info', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (data) {
      faces = data.faces || [];
      renderTemplates();
      if (!faces.length) error('没有可用 EyeBall 卡面 / No EyeBall card face available');
    }).catch(function (err) { error(err.message); });
  }
  function showProgress(existing) {
    var labels = { pending: '待审核 / Pending', approved: '已通过 / Approved', rejected: '已拒绝 / Rejected' };
    $('progress-body').innerHTML = existing.map(function (item) {
      return '<div class="progress-item"><strong>#' + item.id + ' · EyeBall</strong><span class="progress-status ' + esc(item.status) + '">' + esc(labels[item.status] || item.status) + '</span>' +
        '<p>' + esc(item.location || '—') + ' · ' + esc(item.created_at || '') + (item.reason ? ('<br>拒绝原因 / Reason: ' + esc(item.reason)) : '') + '</p></div>';
    }).join('') + (progressBlocked ? '<p class="hint">已有待审核或已通过的申请。</p>' : '<p class="hint">上一次申请未通过，可以修改后重新申请。</p>');
    $('progress-continue').classList.toggle('hidden', progressBlocked);
    $('progress-overlay').classList.remove('hidden');
  }
  function checkExisting(call) {
    return api('status', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, { callsign: call }).then(function (data) {
      var existing = data.existing || [];
      progressBlocked = existing.some(function (item) { return item.status === 'pending' || item.status === 'approved'; });
      if (existing.length) showProgress(existing);
      return !progressBlocked;
    });
  }
  function toCard() {
    var call = $('callsign').value.trim().toUpperCase();
    error('');
    if (!/^[A-Z0-9][A-Z0-9\/-]{2,19}$/.test(call)) { error('请输入有效呼号 / Enter a valid callsign'); return; }
    if (!$('location').value.trim()) { error('请填写见面地点 / Enter the meeting location'); return; }
    if (!faces.length) { error('没有可用 EyeBall 卡面 / No EyeBall card face available'); return; }
    checkExisting(call).then(function (ok) { if (ok) setStep(2); }).catch(function (err) { error(err.message); });
  }
  function toAddress() {
    error('');
    if (!$('template').value) { error('请选择卡面 / Choose a card face'); return; }
    setStep(3);
  }
  function submit() {
    error('');
    if (!$('addr1').value.trim() && !$('country').value.trim()) { error('请至少填写地址行 1 或国家 / Enter address line 1 or country'); return; }
    $('submit').disabled = true;
    var payload = {
      u: u,
      callsign: $('callsign').value.trim().toUpperCase(),
      location: $('location').value.trim(),
      qso_date: $('qso_date').value,
      time_on: $('time_on').value,
      face_id: $('template').value,
      name: $('name').value.trim(),
      addr1: $('addr1').value.trim(),
      addr2: $('addr2').value.trim(),
      addr3: $('addr3').value.trim(),
      addr4: $('addr4').value.trim(),
      country: $('country').value.trim(),
      postcode: $('postcode').value.trim(),
      phone: $('phone').value.trim(),
      email: $('email').value.trim(),
      note: $('note').value.trim(),
      website: $('website').value
    };
    api('submit', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(payload)
    }).then(function (data) {
      $('request-id').textContent = '#' + data.id;
      Array.prototype.forEach.call(document.querySelectorAll('[data-step-panel]'), function (panel) { panel.classList.add('hidden'); });
      $('success').classList.remove('hidden');
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }).catch(function (err) { error(err.message); }).then(function () { $('submit').disabled = false; });
  }
  $('progress-close').addEventListener('click', function () { $('progress-overlay').classList.add('hidden'); if (!progressBlocked) setStep(2); });
  $('progress-continue').addEventListener('click', function () { $('progress-overlay').classList.add('hidden'); setStep(2); });
  $('to-card').addEventListener('click', toCard);
  $('to-address').addEventListener('click', toAddress);
  $('submit').addEventListener('click', submit);
  Array.prototype.forEach.call(document.querySelectorAll('[data-back]'), function (button) {
    button.addEventListener('click', function () { error(''); setStep(Number(button.dataset.back)); });
  });
  $('again').addEventListener('click', function () {
    $('success').classList.add('hidden');
    $('callsign').value = '';
    $('location').value = '';
    $('name').value = '';
    $('addr1').value = '';
    $('addr2').value = '';
    $('addr3').value = '';
    $('addr4').value = '';
    $('country').value = '';
    $('postcode').value = '';
    $('phone').value = '';
    $('email').value = '';
    $('note').value = '';
    progressBlocked = false;
    setStep(1);
  });
  var now = new Date();
  $('qso_date').value = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
  $('time_on').value = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
  loadTemplates();
  initZoom();
})();
