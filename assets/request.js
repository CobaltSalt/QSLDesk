(function () {
  'use strict';
  var body = document.body;
  var u = body.dataset.u || '';
  var csrf = body.dataset.csrf || '';
  var $ = function (id) { return document.getElementById(id); };
  var currentStep = 1;
  var qsos = [];
  var faces = [];
  var selectedIds = [];
  var qsoPage = 1;
  var qsoPageSize = 8;
  var progressBlocked = false;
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

  function lookup() {
    var callsign = $('callsign').value.trim().toUpperCase();
    error('');
    if (!/^[A-Z0-9][A-Z0-9\/-]{2,19}$/.test(callsign)) { error('请输入有效呼号 / Enter a valid callsign'); return; }
    $('lookup').disabled = true;
    fetch('request_api.php?action=lookup&u=' + encodeURIComponent(u) + '&callsign=' + encodeURIComponent(callsign), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error && j.error.message ? j.error.message : 'Lookup failed');
        qsos = j.data.qsos || [];
        faces = j.data.faces || [];
        selectedIds = [];
        qsoPage = 1;
        $('qso-hint').textContent = qsos.length
          ? ('可申请 QSO 共 ' + qsos.length + ' 个 / ' + qsos.length + ' QSO(s) available')
          : '未找到可申请的 QSO / No available QSO';
        $('to-card').disabled = qsos.length === 0;
        var existing = j.data.existing || [];
        progressBlocked = false;
        progressBlocked = existing.some(function (item) { return item.status === 'pending' || item.status === 'approved'; });
        if (existing.length) {
          showProgress(existing);
        }
        if (!progressBlocked) {
          renderQsoPage();
          setStep(2);
        } else {
          $('to-card').disabled = true;
        }
      })
      .catch(function (err) { error(err.message); })
      .then(function () { $('lookup').disabled = false; });
  }
  function selected() { return selectedIds.slice(); }
  function renderQsoPage() {
    var totalPages = Math.max(1, Math.ceil(qsos.length / qsoPageSize));
    if (qsoPage > totalPages) qsoPage = totalPages;
    var start = (qsoPage - 1) * qsoPageSize;
    var pageItems = qsos.slice(start, start + qsoPageSize);
    $('qso-list').innerHTML = pageItems.length ? pageItems.map(function (q) {
      return '<label class="qso-item"><input type="checkbox" value="' + esc(q.id) + '" ' + (selectedIds.indexOf(q.id) >= 0 ? 'checked' : '') + '>' +
        '<span class="qso-main"><strong>' + esc(q.qso_date || '') + ' · ' + esc(q.band || '—') + ' · ' + esc(q.mode || '—') + '</strong>' +
        '<span class="qso-meta">' + (q.sat_name ? 'SAT ' + esc(q.sat_name) + ' · ' : '') + 'QSO #' + esc(q.id) + '</span></span></label>';
    }).join('') : '<div class="qso-empty">没有找到可申请的 QSO。可能已经发过卡、已有待审核申请，或日志里没有这个呼号。<br>No available QSO. It may already have a card or a pending request.</div>';
    var pager = $('qso-pager');
    if (qsos.length > qsoPageSize) {
      var html = '<button type="button" data-qso-page="' + (qsoPage - 1) + '" ' + (qsoPage <= 1 ? 'disabled' : '') + '>←</button>';
      for (var i = 1; i <= totalPages; i++) html += '<button type="button" data-qso-page="' + i + '" class="' + (i === qsoPage ? 'active' : '') + '">' + i + '</button>';
      html += '<button type="button" data-qso-page="' + (qsoPage + 1) + '" ' + (qsoPage >= totalPages ? 'disabled' : '') + '>→</button><span>' + qsoPage + ' / ' + totalPages + '</span>';
      pager.innerHTML = html;
      Array.prototype.forEach.call(pager.querySelectorAll('[data-qso-page]'), function (b) {
        b.addEventListener('click', function () { if (b.disabled) return; qsoPage = Number(b.dataset.qsoPage); renderQsoPage(); });
      });
    } else {
      pager.innerHTML = '';
    }
  }
  function syncSelected() {
    selectedIds = Array.prototype.slice.call(document.querySelectorAll('#qso-list input[type=checkbox]:checked')).map(function (input) { return input.value; });
    Array.prototype.forEach.call(document.querySelectorAll('#qso-list input[type=checkbox]'), function (input) {
      if (selectedIds.indexOf(input.value) < 0 && input.checked) selectedIds.push(input.value);
    });
  }
  function showProgress(existing) {
    var labels = { pending: '待审核 / Pending', approved: '已通过 / Approved', rejected: '已拒绝 / Rejected' };
    var html = existing.map(function (item) {
      var details = item.kind === 'eyeball' ? ('EyeBall · ' + esc(item.location || '—')) : (item.qso_count + ' QSO');
      return '<div class="progress-item"><strong>#' + item.id + ' · ' + esc(item.kind === 'eyeball' ? 'EyeBall' : 'QSL') + '</strong><span class="progress-status ' + esc(item.status) + '">' + esc(labels[item.status] || item.status) + '</span>' +
        '<p>' + details + ' · ' + esc(item.created_at || '') + (item.reason ? ('<br>拒绝原因 / Reason: ' + esc(item.reason)) : '') + '</p></div>';
    }).join('');
    $('progress-body').innerHTML = html + (progressBlocked ? '<p class="hint">已有待审核或已通过的申请。审核完成后可再次查看。</p>' : '<p class="hint">上一次申请未通过，可以修改后重新申请。</p>');
    $('progress-continue').classList.toggle('hidden', progressBlocked);
    $('progress-overlay').classList.remove('hidden');
  }
  function renderTemplates() {
    $('template-gallery').innerHTML = faces.length ? faces.map(function (t) {
      return '<div class="template-card' + (Number(t.height_mm) > Number(t.width_mm) ? ' portrait' : '') + '">' + (t.image_url ? '<img src="' + esc(t.image_url) + '" alt="' + esc(t.name) + '" loading="lazy" data-zoom="' + esc(t.image_url) + '">' : '<div class="template-placeholder">未上传卡面</div>') + '<span title="' + esc(t.name) + '">' + esc(t.name) + '</span><small>库存 ' + Number(t.stock == null ? 5 : t.stock) + '</small></div>';
    }).join('') : '<div class="qso-empty">这个账号还没有配置公开 QSL 卡面。<br>No public QSL card face configured.</div>';
  }
  function renderQsoCards() {
    var selectedQsos = qsos.filter(function (q) { return selectedIds.indexOf(q.id) >= 0; });
    $('qso-card-list').innerHTML = selectedQsos.map(function (q) {
      var allowed = faces.filter(function (t) { return (!t.satellite_only || !!q.sat_name) && Number(t.stock == null ? 5 : t.stock) > 0; });
      var options = allowed.map(function (t) { return '<option value="' + esc(t.id) + '">' + esc(t.name) + '（库存 ' + Number(t.stock == null ? 5 : t.stock) + '）</option>'; }).join('') || '<option value="">无可用卡面</option>';
      return '<div class="qso-card-row"><div class="qso-card-main"><strong>' + esc(q.qso_date || '') + ' · ' + esc(q.band || '—') + ' · ' + esc(q.mode || '—') + '</strong>' +
        '<span>QSO #' + esc(q.id) + (q.sat_name ? ' · SAT ' + esc(q.sat_name) : '') + '</span></div><select data-qso-card="' + esc(q.id) + '">' + options + '</select></div>';
    }).join('');
  }
  function toCardStep() {
    error('');
    selectedIds = selected();
    if (!selectedIds.length) { error('请至少选择一个 QSO / Choose at least one QSO'); return; }
    if (!faces.length) { error('没有可用卡面 / No card face available'); return; }
    renderTemplates();
    renderQsoCards();
    setStep(3);
  }
  function toAddressStep() {
    error('');
    var ok = currentStep === 3 && Array.prototype.every.call(document.querySelectorAll('[data-qso-card]'), function (select) { return !!select.value; });
    if (!ok) { error('请为每张 QSO 选择卡面 / Choose a card face for every QSO'); return; }
    setStep(4);
  }
  function submit() {
    error('');
    var ids = selectedIds;
    var choices = Array.prototype.map.call(document.querySelectorAll('[data-qso-card]'), function (select) {
      return { qso_id: select.dataset.qsoCard, face_id: select.value };
    });
    if (!ids.length) { error('请至少选择一个 QSO / Choose at least one QSO'); return; }
    if (!$('addr1').value.trim() && !$('country').value.trim()) { error('请至少填写地址行 1 或国家 / Enter address line 1 or country'); return; }
    $('submit').disabled = true;
    var payload = {
      u: u,
      callsign: $('callsign').value.trim().toUpperCase(),
      qso_ids: ids,
      selections: choices,
      face_id: choices[0] ? choices[0].face_id : '',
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
    fetch('request_api.php?action=submit&u=' + encodeURIComponent(u), {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(payload)
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) throw new Error(j.error && j.error.message ? j.error.message : 'Submit failed');
      $('request-id').textContent = '#' + j.data.id;
      Array.prototype.forEach.call(document.querySelectorAll('[data-step-panel]'), function (panel) { panel.classList.add('hidden'); });
      $('success').classList.remove('hidden');
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }).catch(function (err) { error(err.message); }).then(function () { $('submit').disabled = false; });
  }
  $('qso-list').addEventListener('change', function (e) {
    if (!e.target.matches('input[type=checkbox]')) return;
    var id = e.target.value;
    if (e.target.checked) { if (selectedIds.indexOf(id) < 0) selectedIds.push(id); }
    else selectedIds = selectedIds.filter(function (x) { return x !== id; });
  });
  $('progress-close').addEventListener('click', function () { $('progress-overlay').classList.add('hidden'); if (!progressBlocked) { renderQsoPage(); $('to-card').disabled = qsos.length === 0; setStep(2); } });
  $('progress-continue').addEventListener('click', function () { $('progress-overlay').classList.add('hidden'); renderQsoPage(); $('to-card').disabled = qsos.length === 0; setStep(2); });
  $('lookup').addEventListener('click', lookup);
  $('callsign').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); lookup(); } });
  $('to-card').addEventListener('click', toCardStep);
  $('to-address').addEventListener('click', toAddressStep);
  $('submit').addEventListener('click', submit);
  Array.prototype.forEach.call(document.querySelectorAll('[data-back]'), function (button) {
    button.addEventListener('click', function () { error(''); setStep(Number(button.dataset.back)); });
  });
  initZoom();
  $('again').addEventListener('click', function () {
    $('success').classList.add('hidden');
    $('callsign').value = '';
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
    qsos = [];
    faces = [];
    selectedIds = [];
    qsoPage = 1;
    progressBlocked = false;
    $('to-card').disabled = true;
    setStep(1);
  });
})();
