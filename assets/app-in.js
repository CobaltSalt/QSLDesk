'use strict';
  // --------------------------------------------------------------- inbox
  function renderEbCards(token) {
    spinner('读取 EyeBall 卡…');
    api('eb.list', { params: { limit: 200 } }).then(function (data) {
      if (token !== state.renderToken) return;
      var items = data.items || [];
      var rows = items.length ? items.map(function (eb) {
        return '<tr class="clickable" data-action="eb-edit" data-id="' + eb.id + '"><td class="mono">' + esc(eb.serial) + '</td><td><span class="call">' + esc(eb.callsign) + '</span></td>' +
          '<td>' + esc(eb.location || '—') + '</td>' +
          '<td class="nowrap">' + esc(eb.qso_date || '—') + '<div class="sub">' + esc(eb.time_utc || eb.time_on || '') + '</div></td>' +
          '<td><div class="sub">' + esc(eb.template_name || '') + '</div></td>' +
          '<td>' + (canWrite() ? '<div class="row-actions"><button class="btn btn-sm btn-primary" type="button" data-action="eb-print" data-id="' + eb.id + '">打印</button>' +
          '<button class="btn btn-sm" type="button" data-action="eb-edit" data-id="' + eb.id + '">编辑</button>' +
          '<button class="btn btn-sm" type="button" data-action="eb-reprint" data-id="' + eb.id + '">重打</button>' +
          '<button class="btn btn-sm btn-danger" type="button" data-action="eb-delete" data-id="' + eb.id + '">删除</button></div>' : '') + '</td></tr>';
      }).join('') : '<tr><td colspan="6"><div class="empty"><strong>还没有 EyeBall 卡</strong>创建 EyeBall 卡后可生成编号并加入打印队列。</div></td></tr>';
      view.innerHTML = '<div class="page-head"><div><p>共 ' + (data.total || items.length) + ' 张 · EyeBall 卡独立编号，不写入 Wavelog</p></div>' +
        '<div class="right">' + (canWrite() ? '<button class="btn btn-primary" type="button" id="eb-new">＋ 新建 EyeBall 卡</button>' : '') + '</div></div>' +
        '<div class="panel"><div class="table-wrap"><table><thead><tr><th>编号</th><th>呼号</th><th>地点</th><th>日期 / 时间（UTC）</th><th>模板</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div></div>';
      if ($('#eb-new')) $('#eb-new').addEventListener('click', ebNewModal);
    }).catch(function (err) { if (token === state.renderToken) errorView(err); });
  }

  function ebNewModal() {
    var ebTemplates = [];
    try { ebTemplates = JSON.parse(boot.ebTemplates || '[]') || []; } catch (e) { ebTemplates = []; }
    var templateField = ebTemplates.length
      ? '<div class="field"><label class="field-label">EyeBall 卡模板 *</label><select name="template_id">' +
        ebTemplates.map(function (t) { return '<option value="' + esc(t.id) + '" ' + (t.id === boot.ebDefault ? 'selected' : '') + '>' + esc(t.name) + '</option>'; }).join('') + '</select></div>'
      : '<div class="field span-2"><div class="alert alert-warn">还没有可用的 EyeBall 卡模板，请先在设置 → EyeBall 中上传模板。</div></div>';
    openModal('批量新建 EyeBall 卡', '<form id="eb-form" class="form-grid">' +
      '<div class="field span-2"><label class="field-label">呼号 *</label><div class="chip-box" id="eb-chip-box"><div class="chips" id="eb-chips"></div><input id="eb-call-input" type="text" placeholder="输入呼号后按 Enter，例如 BD3RER" autocomplete="off" autocapitalize="characters"></div><div class="hint">可连续输入多个呼号，按 Enter 或逗号生成一个块；一次最多 100 个。</div></div>' +
      '<div class="field"><label class="field-label">地点 *</label><input name="location" type="text" placeholder="例如 Beijing"></div>' +
      '<div class="field"><label class="field-label">日期</label><input name="qso_date" type="date" value="' + esc(boot.todayUtc || boot.today || '') + '"></div>' +
      '<div class="field"><label class="field-label">时间（UTC）</label><input name="time_on" type="text" value="' + esc(boot.nowTime || '') + '" placeholder="HH:MM"></div>' +
      templateField +
      '<div class="field span-2"><label class="field-label">备注</label><textarea name="notes" placeholder="留空默认 Eyeball QSO"></textarea></div>' +
    '</form>', { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="eb-save"' + (ebTemplates.length ? '' : ' disabled') + '>保存</button>' });
    var callsigns = [];
    var callInput = $('#eb-call-input');
    function renderCallsigns() {
      $('#eb-chips').innerHTML = callsigns.map(function (call, index) {
        return '<span class="chip">' + esc(call) + '<button type="button" data-chip-remove="' + index + '" title="移除">×</button></span>';
      }).join('');
      $$('#eb-chips [data-chip-remove]').forEach(function (button) {
        button.addEventListener('click', function () {
          callsigns.splice(Number(button.dataset.chipRemove), 1);
          renderCallsigns();
        });
      });
      var btn = $('#eb-save');
      if (btn) btn.textContent = callsigns.length > 1 ? ('创建 ' + callsigns.length + ' 张') : '保存';
    }
    function addCallsigns(raw) {
      String(raw || '').split(/[\s,，;；]+/).forEach(function (part) {
        var call = part.trim().toUpperCase().replace(/[^A-Z0-9\/-]/g, '');
        if (!call) return;
        if (!/^[A-Z0-9][A-Z0-9\/-]{2,19}$/.test(call)) {
          toast('呼号格式不正确：' + part.trim(), 'warn');
          return;
        }
        if (callsigns.indexOf(call) < 0) {
          if (callsigns.length >= 100) { toast('一次最多批量创建 100 张', 'warn'); return; }
          callsigns.push(call);
        }
      });
      renderCallsigns();
    }
    callInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ',' || e.key === '，') {
        e.preventDefault();
        addCallsigns(callInput.value);
        callInput.value = '';
      } else if (e.key === 'Backspace' && callInput.value === '' && callsigns.length) {
        callsigns.pop();
        renderCallsigns();
      }
    });
    callInput.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text');
      if (text && /[\s,，;；]/.test(text)) {
        e.preventDefault();
        addCallsigns(text);
        callInput.value = '';
      }
    });
    $('#eb-chip-box').addEventListener('click', function (e) {
      if (e.target === this || e.target.id === 'eb-chips') callInput.focus();
    });
    callInput.focus();
    $('#eb-save').addEventListener('click', function () {
      var form = $('#eb-form');
      var btn = this;
      addCallsigns(callInput.value);
      callInput.value = '';
      if (!callsigns.length) { toast('请至少输入一个呼号', 'warn'); return; }
      btn.disabled = true;
      api('eb.createBatch', { method: 'POST', body: {
        callsigns: callsigns, location: form.elements.location.value.trim(),
        qso_date: form.elements.qso_date.value, time_on: form.elements.time_on.value.trim(),
        notes: form.elements.notes.value.trim(),
        template_id: form.elements.template_id ? form.elements.template_id.value : ''
      } }).then(function (res) {
        closeModal();
        toast('已创建 ' + res.count + ' 张 EyeBall 卡');
        renderEbCards(++state.renderToken);
      }).catch(function (err) { btn.disabled = false; fail(err); });
    });
  }

  function ebEditModal(id) {
    api('eb.get', { params: { id: id } }).then(function (eb) {
      var ebTemplates = [];
      try { ebTemplates = JSON.parse(boot.ebTemplates || '[]') || []; } catch (e) { ebTemplates = []; }
      var templateField = ebTemplates.length
        ? '<div class="field"><label class="field-label">EyeBall 卡模板</label><select name="template_id">' +
          ebTemplates.map(function (t) { return '<option value="' + esc(t.id) + '" ' + (String(t.id) === String(eb.template_id) ? 'selected' : '') + '>' + esc(t.name) + '</option>'; }).join('') + '</select></div>'
        : '';
      openModal('编辑 EyeBall 卡 · ' + eb.serial, '<form id="eb-edit-form" class="form-grid">' +
        '<div class="field"><label class="field-label">呼号 *</label><input name="callsign" type="text" value="' + esc(eb.callsign) + '" autocomplete="off"></div>' +
        '<div class="field"><label class="field-label">地点 *</label><input name="location" type="text" value="' + esc(eb.location || '') + '"></div>' +
        '<div class="field"><label class="field-label">日期</label><input name="qso_date" type="date" value="' + esc(eb.qso_date || '') + '"></div>' +
        '<div class="field"><label class="field-label">时间（UTC）</label><input name="time_on" type="text" value="' + esc(eb.time_on || eb.time_utc || '') + '" placeholder="HH:MM"></div>' +
        templateField +
        '<div class="field span-2"><label class="field-label">备注</label><textarea name="notes">' + esc(eb.notes || '') + '</textarea></div>' +
        '</form>', { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="eb-edit-save">保存</button>' });
      $('#eb-edit-save').addEventListener('click', function () {
        var form = $('#eb-edit-form');
        var btn = this;
        btn.disabled = true;
        api('eb.update', { method: 'POST', body: {
          id: id, callsign: form.elements.callsign.value.trim(), location: form.elements.location.value.trim(),
          qso_date: form.elements.qso_date.value, time_on: form.elements.time_on.value.trim(),
          notes: form.elements.notes.value.trim(),
          template_id: form.elements.template_id ? form.elements.template_id.value : eb.template_id
        } }).then(function () {
          closeModal();
          toast('EyeBall 卡已更新');
          renderEbCards(++state.renderToken);
        }).catch(function (err) { btn.disabled = false; fail(err); });
      });
    }).catch(fail);
  }

  function renderInbox(token) {
    var manualBound = false;
    var inMode = state.pendingScan ? 'scan' : (state.inMode === 'manual' ? 'manual' : 'scan');
    view.innerHTML =
      '<div class="page-head"><div><p>扫码或手动登记；一个信封里的多张卡可多选</p></div>' +
        '<div class="right"><a class="btn" href="#/guide">收卡/退信指南</a></div></div>' +
      '<div class="seg" id="in-mode" style="margin-bottom:12px">' +
        '<button type="button" data-in-mode="scan" class="' + (inMode === 'scan' ? 'active' : '') + '">扫码收卡</button>' +
        '<button type="button" data-in-mode="manual" class="' + (inMode === 'manual' ? 'active' : '') + '">手动收卡</button>' +
      '</div>' +
      '<div class="scan-panel" id="scan-panel" style="display:' + (inMode === 'scan' ? 'block' : 'none') + '">' +
        '<h2><svg viewBox="0 0 24 24"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M7 12h10"/></svg> 扫 RETURN 标签</h2>' +
        '<p>可使用 USB 扫码枪扫描，或使用手机相机扫描二维码打开本页，也可手动粘贴二维码 URL 或短码。</p>' +
        '<form class="scan-form" id="scan-form"><input id="scan-code" type="text" placeholder="等待扫码…  例如 QSL1-ABCD-EFGH" autocomplete="off" autofocus>' +
          '<button class="btn btn-primary" type="submit">识别</button></form>' +
        '<div class="scan-hint"><span>扫码后自动定位 QSO</span><span>无码：切到“手动收卡”</span><span>来信物流编码在登记时录入</span></div>' +
        '<div id="scan-result"></div>' +
      '</div>' +
      '<div class="scan-panel" id="manual-panel" style="display:' + (inMode === 'manual' ? 'block' : 'none') + '">' +
        '<h2><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4zM8 9h8M8 13h5"/></svg> 手动收卡</h2>' +
        '<p>输入呼号后查找地址簿、已发卡和 Wavelog QSO；可勾选多张卡一起登记为一封信的收卡。</p>' +
        '<div class="scan-form"><input id="manual-call" type="text" placeholder="输入呼号，例如 BD3RER" style="max-width:280px" list="manual-call-list" autocomplete="off">' +
          '<datalist id="manual-call-list"></datalist>' +
          '<button class="btn btn-primary" type="button" id="manual-search">查找</button></div>' +
        '<div class="scan-hint"><span>输入 2 个字符可按呼号模糊查找</span><span>可多选已发卡</span></div>' +
        '<div id="manual-result"></div>' +
      '</div>' +
      '<div class="panel" style="margin-top:16px"><div class="panel-head"><h2>收卡记录</h2><span class="muted" id="in-count">按收卡日期倒序</span>' +
        '<div class="right"><button class="btn btn-sm" type="button" id="refresh-in">刷新</button></div></div>' +
        '<div class="toolbar" style="padding:0 16px 10px"><div class="search"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>' +
          '<input id="in-search" type="search" placeholder="呼号 / 物流编码 / 来信备注" title="部分匹配，按 Enter 搜索" value="' + esc(state.inQuery) + '"></div>' +
          '<button class="btn btn-sm" type="button" id="in-reset" style="display:' + (state.inQuery ? 'inline-flex' : 'none') + '">清除</button></div>' +
        '<div id="in-list"><div class="loading">加载中…</div></div></div>';
    function applyInMode(mode) {
      state.inMode = mode;
      var scan = $('#scan-panel');
      var manual = $('#manual-panel');
      if (scan) scan.style.display = mode === 'scan' ? 'block' : 'none';
      if (manual) manual.style.display = mode === 'manual' ? 'block' : 'none';
      $$('#in-mode [data-in-mode]').forEach(function (b) { b.classList.toggle('active', b.dataset.inMode === mode); });
      if (mode === 'manual') {
        if (!manualBound) { bindManualMatch(); manualBound = true; }
        var input = $('#manual-call');
        if (input) input.focus();
      } else {
        var scanInput = $('#scan-code');
        if (scanInput) scanInput.focus();
      }
    }
    $$('#in-mode [data-in-mode]').forEach(function (button) {
      button.addEventListener('click', function () { applyInMode(button.dataset.inMode); });
    });
    var scanForm = $('#scan-form');
    var scanInput = $('#scan-code');
    applyInMode(inMode);
    scanForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var code = scanInput.value.trim();
      if (!code) return;
      resolveScan(code, true);
    });
    $('#refresh-in').addEventListener('click', function () { loadInList(); });
    var inSearch = $('#in-search');
    if (inSearch) inSearch.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { state.inQuery = ''; state.inPage = 1; loadInList(); return; }
      if (e.key === 'Enter') { state.inQuery = this.value.trim(); state.inPage = 1; loadInList(); }
    });
    var inReset = $('#in-reset');
    if (inReset) inReset.addEventListener('click', function () { state.inQuery = ''; state.inPage = 1; loadInList(); });
    loadInList();
    if (state.pendingScan) {
      var pending = state.pendingScan;
      state.pendingScan = '';
      scanInput.value = pending;
      resolveScan(pending, true);
    }
  }

  function loadInList() {
    if (!$('#in-list')) return;
    api('cards.in.list', { params: { q: state.inQuery, limit: 25, offset: (state.inPage - 1) * 25 } }).then(function (data) {
      var rows = data.items.length ? data.items.map(function (item) {
        return '<tr class="clickable" data-action="in-detail" data-id="' + item.id + '">' +
          '<td><span class="call">' + esc(item.callsign) + '</span>' + (item.card_out_id ? '<div class="sub">已匹配发卡 #' + item.card_out_id + '</div>' : '<div class="sub">手动登记</div>') + '</td>' +
          '<td class="nowrap">' + dateText(item.recv_date) + '</td>' +
          '<td>' + methodBadge(item.method) + '</td>' +
          '<td>' + item.item_count + ' 张<div class="sub">' + (item.card_count > 1 ? '关联 ' + item.card_count + ' 张发卡' : '') + '</div></td>' +
          '<td>' + (item.wavelog_synced ? '<span class="badge badge-replied">已同步</span>' : '<span class="badge badge-plain">未同步</span>') + '</td>' +
          '<td><div class="row-actions"><button class="btn btn-sm" type="button" data-action="in-detail" data-id="' + item.id + '">详情</button></div></td></tr>';
      }).join('') : '<tr><td colspan="6"><div class="empty"><strong>还没有收卡</strong>请扫描 RETURN 标签。</div></td></tr>';
      var count = $('#in-count');
      if (count) count.textContent = '共 ' + data.total + ' 条 · 按收卡日期倒序';
      var inResetButton = $('#in-reset');
      if (inResetButton) inResetButton.style.display = state.inQuery ? 'inline-flex' : 'none';
      $('#in-list').innerHTML = '<div class="table-wrap"><table><thead><tr><th>呼号 / 匹配</th><th>收卡日期</th><th>方式</th><th>卡片</th><th>Wavelog</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>' + pager(data.total, state.inPage, 25, 'in');
      $$('[data-page-kind="in"]').forEach(function (b) { b.addEventListener('click', function () { if (b.disabled) return; state.inPage = Number(b.dataset.page); loadInList(); }); });
    }).catch(function (err) {
      $('#in-list').innerHTML = '<div class="alert alert-error" style="margin:16px">' + esc(err.message) + '</div>';
    });
  }

  function resolveScan(code, auto) {
    var box = $('#scan-result');
    if (!box) return;
    box.innerHTML = '<div class="muted small" style="margin-top:12px">识别中…</div>';
    api('scan.resolve', { method: 'POST', body: { code: code } }).then(function (data) {
      if (!data.matched) {
        box.innerHTML =
          '<div class="scan-result"><div class="alert alert-warn" style="margin-bottom:0">没有找到自印码 <span class="code">' + esc(data.code) + '</span>。' +
            '可能为申请人主动寄来的卡片，或二维码来自历史记录。</div>' +
          '<div class="form-actions"><button class="btn btn-primary" type="button" id="scan-to-manual">切换到手动收卡</button></div></div>';
        var toManual = $('#scan-to-manual');
        if (toManual) toManual.addEventListener('click', function () {
          state.inMode = 'manual';
          renderInbox(++state.renderToken);
        });
        return;
      }
      var card = data.card;
      var already = data.already_received;
      var incoming = data.incoming;
      var related = data.related_cards || [];
      var otherCards = related.filter(function (r) { return String(r.id) !== String(card.id); });
      var relatedHtml = !already && otherCards.length
        ? '<div class="alert alert-info" style="margin:14px 0 0"><strong>同一信封/物流编码还有 ' + otherCards.length + ' 张卡，可多选</strong>' +
            '<div class="qso-list" style="margin-top:8px">' +
            otherCards.map(function (r) {
              return '<label class="qso-option"><input type="checkbox" data-scan-related checked value="' + r.id + '">' +
                '<div class="grow"><span class="call">' + esc(r.qso_call) + '</span> <span class="meta">' + esc(r.qso_band + ' ' + r.qso_mode + ' ' + r.qso_date) + '</span></div></label>';
            }).join('') + '</div>' +
            '<div class="hint">默认全选；取消不想登记为回卡的卡片。</div></div>'
        : '';
      box.innerHTML =
        '<div class="scan-result"><div class="head"><span class="call">' + esc(card.qso_call) + '</span>' +
          '<span class="muted">' + esc(qsoLabel(card)) + '</span>' + statusBadge(card) +
          '<span class="right">' + (already ? '<span class="badge badge-replied">已登记过</span>' : '<span class="badge badge-sent">匹配成功</span>') + '</span></div>' +
          '<div class="meta">' +
            '<div><div class="k">QSO</div><div class="v">#' + esc(card.qso_ref) + '</div></div>' +
            '<div><div class="k">寄出</div><div class="v">' + dateText(card.sent_at) + '</div></div>' +
            '<div><div class="k">地址</div><div class="v">' + esc(addressLines(card.address) || '—') + '</div></div>' +
            '<div><div class="k">二维码</div><div class="v mono">' + esc(card.reply_scan_code) + '</div></div>' +
          '</div>' + relatedHtml +
          (already
            ? '<div class="alert alert-info" style="margin:14px 0 0">已于 ' + dateText(incoming.recv_date) + ' 登记过（收卡 #' + incoming.id + '）。</div>' +
              '<div class="form-actions"><button class="btn" type="button" data-action="in-detail" data-id="' + incoming.id + '">查看收卡详情</button></div>'
            : '<div class="manual-panel"><div class="form-grid">' +
                '<div class="field"><label class="field-label">收卡日期</label><input id="in-date" type="date" value="' + boot.today + '"></div>' +
                '<div class="field"><label class="field-label">收卡方式</label><select id="in-method"><option value="direct">Direct</option><option value="bureau">BURO</option><option value="hand">Hand</option><option value="manager">Manager</option><option value="other">Other</option></select></div>' +
                '<div class="field span-2"><label class="field-label">来信物流编码（可空）</label><input id="in-tracking" type="text" placeholder="来信物流编码"></div>' +
                '<div class="field span-2"><label class="field-label">备注</label><input id="in-notes" type="text" placeholder="可选"></div>' +
              '</div><div class="form-actions"><button class="btn btn-primary" type="button" id="confirm-in">确认收卡</button></div></div>') +
        '</div>';
      if (!already) {
        $('#confirm-in').addEventListener('click', function () {
          var btn = this;
          btn.disabled = true;
          api('cards.in.create', {
            method: 'POST',
            body: {
              card_out_id: card.id,
              recv_date: $('#in-date').value,
              method: $('#in-method').value,
              tracking_no: $('#in-tracking').value.trim(),
              notes: $('#in-notes').value.trim(),
              matched_by: 'qr',
              raw_scan: code,
              card_out_ids: [card.id].concat($$('[data-scan-related]:checked').map(function (input) { return Number(input.value); })),
              group_batch: false,
              group_tracking: false
            }
          }).then(function (created) {
            toast('收卡已登记');
            box.innerHTML = '<div class="scan-result"><div class="alert alert-info">已登记收卡 #' + created.id + ' · ' + esc(created.callsign) + '。发卡状态已更新为已回卡。</div>' +
              (created.sync_warning ? '<div class="alert alert-warn">Wavelog 同步失败：' + esc(created.sync_warning) + '</div>' : '') +
              '<div class="form-actions"><button class="btn" type="button" data-action="in-detail" data-id="' + created.id + '">查看收卡</button>' +
              '<button class="btn btn-primary" type="button" id="scan-again">继续扫码</button></div></div>';
            $('#scan-again').addEventListener('click', function () {
              box.innerHTML = ''; $('#scan-code').value = ''; $('#scan-code').focus();
            });
            loadInList();
          }).catch(fail).finally(function () { btn.disabled = false; });
        });
      }
    }).catch(function (err) {
      box.innerHTML = '<div class="scan-result"><div class="alert alert-error" style="margin:0">' + esc(err.message) + '</div></div>';
    });
  }

  function bindManualMatch() {
    var input = $('#manual-call');
    if (!input || input.dataset.bound === '1') return;
    input.dataset.bound = '1';
    input.focus();
    function search() {
      var call = input.value.trim().toUpperCase();
      if (!call) return;
      var result = $('#manual-result');
      result.innerHTML = '<div class="muted small" style="margin-top:10px">查询中…</div>';
      api('lookup', { params: { callsign: call } }).then(function (data) {
        var cards = data.cards_out || [];
        var qsos = data.qsos || [];
        var html = '';
        if (data.matches && data.matches.length > 0) {
          html += '<div class="alert alert-info" style="margin-top:12px"><strong>模糊匹配到 ' + data.matches.length + ' 个呼号</strong>，选一个继续：<div class="form-actions" style="margin-top:8px">' +
            data.matches.slice(0, 12).map(function (c) {
              return '<button class="btn btn-sm manual-pick" type="button" data-call="' + esc(c) + '">' + esc(c) + '</button>';
            }).join('') + '</div></div>';
        }
        html += '<div class="alert alert-info" style="margin-top:12px">呼号 <strong>' + esc(call) + '</strong>：' +
          (data.addresses.length ? data.addresses.length + ' 个地址' : '地址簿无记录') + '，' + cards.length + ' 条发卡，' + qsos.length + ' 个 QSO。' +
          (data.partial ? ' 当前是部分匹配。' : '') + '</div>';
        if (cards.length) {
          html += '<div class="section-title">选择已发卡记录（可多选）</div><div class="qso-list">' + cards.map(function (card) {
            return '<label class="qso-option"><input type="checkbox" name="manual-card" value="' + card.id + '">' +
              '<div class="grow"><span class="call">' + esc(card.qso_call) + '</span> ' + statusBadge(card) +
              '<div class="meta">' + esc(qsoLabel(card)) + ' · 寄出 ' + dateText(card.sent_at) + '</div></div></label>';
          }).join('') + '</div>';
        }
        html += '<div class="section-title">或按 QSO 登记（可多选）</div>';
        if (qsos.length) {
          html += '<div class="qso-list">' + qsos.map(function (qso) {
            return '<label class="qso-option"><input type="checkbox" name="manual-qso" value="' + esc(qso.id) + '">' +
              '<div class="grow"><span class="call">' + esc(qso.call) + '</span> <span class="meta">' + esc(qsoLabel(qso)) + '</span></div></label>';
          }).join('') + '</div>';
        } else {
          html += '<div class="muted small">Wavelog 未返回 QSO 时，仍可按呼号登记收卡。</div>';
        }
        html += '<div class="form-actions"><input id="manual-date" type="date" value="' + boot.today + '" style="max-width:180px">' +
          '<input id="manual-tracking" type="text" placeholder="来信物流编码（可空）" style="max-width:240px">' +
          (call.length >= 3 ? '<button class="btn btn-primary" type="button" id="manual-create">登记收卡</button>' : '<span class="muted small">输入至少 3 位完整呼号，或选择上面的匹配项</span>') +
          '</div>';
        result.innerHTML = html;
        $$('.manual-pick', result).forEach(function (b) {
          b.addEventListener('click', function () {
            input.value = b.dataset.call;
            search();
          });
        });
        var manualCreate = $('#manual-create');
        if (manualCreate) manualCreate.addEventListener('click', function () {
          var cardIds = $$('input[name="manual-card"]:checked').map(function (input) { return Number(input.value); });
          var qsoIds = $$('input[name="manual-qso"]:checked').map(function (input) { return String(input.value); });
          var selectedQsos = qsos.filter(function (q) { return qsoIds.indexOf(String(q.id)) >= 0; });
          var body = { recv_date: $('#manual-date').value, tracking_no: $('#manual-tracking').value.trim(), matched_by: 'manual', group_batch: false, group_tracking: false, card_out_ids: cardIds, items: selectedQsos.map(function (q) { return { qso_ref: q.id, call: q.call, band: q.band, mode: q.mode, qso_date: q.qso_date }; }) };
          if (!cardIds.length) body.callsign = selectedQsos.length && selectedQsos[0].call ? selectedQsos[0].call : call;
          if (!cardIds.length && call.length < 3) { toast('请输入至少 3 位呼号', 'warn'); return; }
          api('cards.in.create', { method: 'POST', body: body }).then(function (created) {
            toast(created.sync_warning ? ('收卡已登记，但 Wavelog 同步失败') : '收卡已登记', created.sync_warning ? 'warn' : '');
            result.innerHTML = '<div class="alert alert-info">已登记收卡 #' + created.id + '。</div>' +
              (created.sync_warning ? '<div class="alert alert-warn">' + esc(created.sync_warning) + '</div>' : '');
            loadInList();
          }).catch(fail);
        });
      }).catch(function (err) {
        result.innerHTML = '<div class="alert alert-error" style="margin-top:10px">' + esc(err.message) + '</div>';
      });
    }
    $('#manual-search').addEventListener('click', search);
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    var suggestTimer = null;
    input.addEventListener('input', function () {
      clearTimeout(suggestTimer);
      var q = input.value.trim();
      var list = $('#manual-call-list');
      if (!list) return;
      if (q.length < 2) { list.innerHTML = ''; return; }
      suggestTimer = setTimeout(function () {
        Promise.all([
          api('addresses.list', { params: { q: q } }),
          api('cards.out.list', { params: { q: q, limit: 20 } })
        ]).then(function (results) {
          var seen = {};
          var options = [];
          (results[0].items || []).forEach(function (a) {
            if (!seen[a.callsign]) { seen[a.callsign] = true; options.push({ call: a.callsign, label: a.name || a.country || '' }); }
          });
          (results[1].items || []).forEach(function (c) {
            if (!seen[c.qso_call]) { seen[c.qso_call] = true; options.push({ call: c.qso_call, label: '已发卡 ' + (c.qso_date || '') }); }
          });
          list.innerHTML = options.slice(0, 20).map(function (o) {
            return '<option value="' + esc(o.call) + '">' + esc(o.call + (o.label ? ' · ' + o.label : '')) + '</option>';
          }).join('');
        }).catch(function () { /* 前缀提示失败不阻塞手动查询 */ });
      }, 220);
    });
  }

  function inAddItemsModal(id) {
    api('cards.in.get', { params: { id: id } }).then(function (item) {
      var existing = (item.items || []).map(function (x) { return String(x.qso_ref || ''); });
      api('lookup', { params: { callsign: item.callsign } }).then(function (data) {
        var qsos = (data.qsos || []).filter(function (q) { return existing.indexOf(String(q.id)) === -1; });
        var body;
        if (!qsos.length) {
          body = '<div class="alert alert-info">Wavelog 没有返回可追加的 QSO；可能都已经在这封信里，或 Wavelog 暂时不可达。</div>' +
            (data.wavelog_error ? '<div class="alert alert-warn">' + esc(data.wavelog_error) + '</div>' : '');
        } else {
          body = '<div class="muted small" style="margin-bottom:10px">此信封中的其他卡片可一并登记，之后统一同步 Wavelog。</div>' +
            '<div class="qso-list">' + qsos.map(function (q) {
              return '<label class="qso-option"><input type="checkbox" value="' + esc(q.id) + '" data-add-qso>' +
                '<div class="grow"><span class="call">' + esc(q.call) + '</span> <span class="meta">' + esc(qsoLabel(q)) + '</span>' +
                (q.name ? '<div class="sub">' + esc(q.name) + '</div>' : '') + '</div></label>';
            }).join('') + '</div>';
        }
        openModal('追加 QSO · ' + item.callsign, body, {
          foot: qsos.length
            ? '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="add-items-save">追加</button>'
            : '<button class="btn" type="button" data-close="1">关闭</button>'
        });
        if (qsos.length) {
          $('#add-items-save').addEventListener('click', function () {
            var picked = $$('[data-add-qso]:checked').map(function (input) {
              var q = qsos.filter(function (x) { return String(x.id) === String(input.value); })[0];
              return q ? {
                qso_ref: q.id, call: q.call, band: q.band, mode: q.mode, qso_date: q.qso_date
              } : null;
            }).filter(Boolean);
            if (!picked.length) { toast('至少选一个 QSO', 'warn'); return; }
            api('cards.in.addItems', { method: 'POST', body: { id: id, items: picked } }).then(function () {
              closeModal(); toast('已追加 ' + picked.length + ' 个 QSO');
              openInDetail(id); loadInList();
            }).catch(fail);
          });
        }
      }).catch(fail);
    }).catch(fail);
  }

  function openInDetail(id) {
    api('cards.in.get', { params: { id: id } }).then(function (item) {
      var items = item.items || [];
      var cards = item.cards_out || [];
      var card = item.card_out || (cards.length ? cards[0] : null);
      var body =
        '<div class="detail-grid">' +
          '<div class="detail-item"><div class="k">呼号</div><div class="v call">' + esc(item.callsign) + '</div></div>' +
          '<div class="detail-item"><div class="k">收卡日期</div><div class="v">' + dateText(item.recv_date) + '</div></div>' +
          '<div class="detail-item"><div class="k">方式</div><div class="v">' + esc(item.method) + '</div></div>' +
          '<div class="detail-item"><div class="k">来信物流编码</div><div class="v mono">' + esc(item.tracking_no || '—') + '</div></div>' +
          '<div class="detail-item"><div class="k">匹配</div><div class="v">' + esc(item.matched_by) + (item.card_out_id ? ' · 发卡 #' + item.card_out_id : '') + '</div></div>' +
          '<div class="detail-item full"><div class="k">备注</div><div class="v">' + esc(item.notes || '—') + '</div></div>' +
          '<div class="detail-item full"><div class="k">Wavelog 同步</div><div class="v">' +
            (item.wavelog_synced ? '已同步' : '未同步') + (item.wavelog_sync_error ? ' · ' + esc(item.wavelog_sync_error) : '') + '</div></div>' +
        '</div>' +
        '<div class="section-title">信内卡片（' + items.length + '）</div>' +
        '<div class="table-wrap"><table><thead><tr><th>呼号</th><th>波段/模式</th><th>日期</th><th>QSO</th></tr></thead><tbody>' +
          (items.length ? items.map(function (it) {
            return '<tr><td class="call">' + esc(it.callsign) + '</td><td>' + esc((it.band || '') + ' ' + (it.mode || '')) + '</td><td>' + dateText(it.qso_date) + '</td><td class="mono small">' + esc(it.qso_ref || '—') + '</td></tr>';
          }).join('') : '<tr><td colspan="4" class="muted">未登记卡片明细</td></tr>') +
        '</tbody></table></div>' +
        (cards.length ? '<div class="section-title">关联发卡（' + cards.length + '）</div>' + cards.map(function (c) {
          return '<div class="kv"><span class="k">#' + c.id + ' · ' + esc(c.qso_call) + '</span><span class="v">' + esc(qsoLabel(c)) + ' · ' + statusBadge(c) + '</span></div>';
        }).join('') : '');
      openModal('收卡详情 · ' + item.callsign, body, {
        foot: canWrite()
          ? '<button class="btn" type="button" data-action="in-add-items" data-id="' + item.id + '">＋ 追加 QSO</button>' +
            '<button class="btn" type="button" data-action="in-sync" data-id="' + item.id + '">同步 Wavelog</button>' +
            '<button class="btn btn-danger" type="button" data-action="in-delete" data-id="' + item.id + '">删除收卡记录</button>'
          : '<button class="btn" type="button" data-close="1">关闭</button>'
      });
    }).catch(fail);
  }


  // ----------------------------------------------------------- addresses
  function renderAddresses(token) {
    spinner('读取地址簿…');
    api('addresses.list', { params: { q: state.addrQuery, include_invalid: 1, limit: 50, offset: (state.addrPage - 1) * 50 } }).then(function (data) {
      if (token !== state.renderToken) return;
      var rows = data.items.length ? data.items.map(function (a) {
        var enteredBy = a.owner_callsign || (a.source === 'demo' ? 'DEMO1' : (a.source || '—'));
        return '<tr>' +
          '<td><span class="call">' + esc(a.callsign) + '</span><div class="sub" title="录入账号">' + esc(enteredBy) + (a.used_count ? ' · 已用 ' + a.used_count + ' 次' : '') + '</div></td>' +
          '<td>' + esc(a.name || '—') + '</td>' +
          '<td><div>' + esc(addressLines(a) || '—') + '</div><div class="sub">' + esc(a.country || '') + (a.phone ? ' · 电话 ' + esc(a.phone) : '') + '</div></td>' +
          '<td>' + esc(a.qsl_via || '—') + '</td>' +
          '<td>' + (Number(a.invalid) ? '<span class="badge badge-returned">无效</span>' : (a.verified_at ? '<span class="badge badge-replied">已核实</span>' : '<span class="badge badge-plain">未核实</span>')) + '</td>' +
          '<td>' + (canWrite() ? '<div class="row-actions"><button class="btn btn-sm" type="button" data-action="address-edit" data-id="' + a.id + '">编辑</button>' +
            '<button class="btn btn-sm" type="button" data-action="address-copy" data-id="' + a.id + '">复制</button>' +
            '<button class="btn btn-sm btn-danger" type="button" data-action="address-delete" data-id="' + a.id + '">删除</button></div>' : '') + '</td></tr>';
      }).join('') : '<tr><td colspan="6"><div class="empty"><strong>地址簿是空的</strong>新增一个，或从 CSV 导入。</div></td></tr>';
      view.innerHTML =
        '<div class="page-head"><div><p>发卡时按呼号取当前有效地址；退信会自动设为无效</p></div>' +
          '<div class="right">' + (canWrite() ? '<button class="btn" type="button" id="addr-import">CSV 导入</button>' +
          '<button class="btn btn-primary" type="button" id="addr-add">＋ 新增地址</button>' : '') + '</div></div>' +
        '<div class="panel"><div class="toolbar"><div class="search"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>' +
          '<input id="addr-search" type="search" placeholder="呼号 / 姓名 / 地址 / 电话 / 国家" title="部分匹配，按 Enter 搜索" value="' + esc(state.addrQuery) + '"></div>' +
          (state.addrQuery ? '<button class="btn btn-sm" type="button" id="addr-reset">清除</button>' : '') + '<div class="spacer"></div><span class="muted small">' + data.items.length + ' 条（含无效）</span></div>' +
        '<div class="table-wrap"><table><thead><tr><th>呼号</th><th>姓名</th><th>地址</th><th>QSL via</th><th>状态</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>' + pager(data.total, state.addrPage, 50, 'addr') + '</div>';
      $$('[data-page-kind="addr"]').forEach(function (b) { b.addEventListener('click', function () { if (b.disabled) return; state.addrPage = Number(b.dataset.page); renderAddresses(++state.renderToken); }); });
      if ($('#addr-add')) $('#addr-add').addEventListener('click', function () { addressModal(null); });
      if ($('#addr-import')) $('#addr-import').addEventListener('click', importModal);
      $('#addr-search').addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { state.addrQuery = ''; state.addrPage = 1; renderAddresses(++state.renderToken); return; }
        if (e.key !== 'Enter') return;
        state.addrQuery = this.value.trim(); state.addrPage = 1;
        renderAddresses(++state.renderToken);
      });
      var addrReset = $('#addr-reset');
      if (addrReset) addrReset.addEventListener('click', function () { state.addrQuery = ''; state.addrPage = 1; renderAddresses(++state.renderToken); });
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

  function addressModal(address) {
    var a = address || {};
    openModal(address && address.id ? '编辑地址' : (address ? '复制地址到另一呼号' : '新增地址'),
      '<form id="address-form" class="form-grid">' +
        '<div class="field"><label class="field-label">呼号 *</label><input name="callsign" type="text" value="' + esc(a.callsign || '') + '" required></div>' +
        '<div class="field"><label class="field-label">姓名</label><input name="name" type="text" value="' + esc(a.name || '') + '"></div>' +
        '<div class="field span-2"><label class="field-label">地址行 1</label><input name="addr1" type="text" value="' + esc(a.addr1 || '') + '"></div>' +
        '<div class="field span-2"><label class="field-label">地址行 2</label><input name="addr2" type="text" value="' + esc(a.addr2 || '') + '"></div>' +
        '<div class="field"><label class="field-label">地址行 3（州/省/地区）</label><input name="addr3" type="text" value="' + esc(a.addr3 || '') + '"></div>' +
        '<div class="field"><label class="field-label">地址行 4（邮编/其他）</label><input name="addr4" type="text" value="' + esc(a.addr4 || '') + '"></div>' +
        '<div class="field"><label class="field-label">国家 / 地区</label><input name="country" type="text" value="' + esc(a.country || '') + '"></div>' +
        '<div class="field"><label class="field-label">手机号（国内挂号必填）</label><input name="phone" type="text" value="' + esc(a.phone || '') + '" placeholder="138..."></div>' +
        '<div class="field"><label class="field-label">QSL via / 路由</label><input name="qsl_via" type="text" value="' + esc(a.qsl_via || '') + '"></div>' +
        '<div class="field span-2"><label class="field-label">备注</label><textarea name="notes">' + esc(a.notes || '') + '</textarea></div>' +
        '<div class="field"><label class="check"><input type="checkbox" name="verified" ' + (a.verified_at ? 'checked' : '') + '> 已核实</label></div>' +
        '<div class="field"><label class="check"><input type="checkbox" name="invalid" ' + (Number(a.invalid) ? 'checked' : '') + '> 地址无效</label></div>' +
      '</form>',
      { wide: true, foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="address-save">保存</button>' }
    );
    $('#address-save').addEventListener('click', function () {
      var form = $('#address-form');
      var body = formObject(form);
      if (!body.callsign || !body.callsign.trim()) { toast('呼号必填', 'warn'); return; }
      body.callsign = body.callsign.trim().toUpperCase();
      body.verified = form.elements.verified.checked;
      body.invalid = form.elements.invalid.checked;
      if (a.id) body.id = a.id;
      api('addresses.save', { method: 'POST', body: body }).then(function () {
        closeModal(); toast('地址已保存'); renderAddresses(++state.renderToken);
      }).catch(fail);
    });
  }

  function importModal() {
    openModal('CSV 导入地址',
      '<p class="muted small" style="margin-bottom:10px">第一行是表头。必需列：<code>callsign</code>；可用列：<code>name, addr1..addr4, country, phone, qsl_via, notes</code>。同呼号已有有效地址会更新，否则新增。</p>' +
      '<textarea id="csv-text" style="min-height:220px;font-family:var(--mono);font-size:12px" placeholder="callsign,name,addr1,addr2,addr3,country,qsl_via&#10;BD3RER,Taro Yamada,2-1-1 Nishishinjuku,Shinjuku-ku,Tokyo 160-0023,Japan,JARL bureau"></textarea>',
      { wide: true, foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="csv-import">导入</button>' }
    );
    $('#csv-import').addEventListener('click', function () {
      var csv = $('#csv-text').value;
      api('addresses.import', { method: 'POST', body: { csv: csv } }).then(function (r) {
        closeModal(); toast('导入完成：新增 ' + r.created + '，更新 ' + r.updated + '，跳过 ' + r.skipped);
        renderAddresses(++state.renderToken);
      }).catch(fail);
    });
  }


  // ------------------------------------------------------------- requests
  function requestDetailHtml(r) {
    var address = r.address || {};
    var qsos = r.qsos || [];
    var eb = r.eyeball || {};
    var isEb = r.kind === 'eyeball';
    var isPc = r.kind === 'postcard';
    var pc = r.postcard || {};
    var qsoHtml = isEb
      ? '<span class="chip">EyeBall · ' + esc(eb.location || '—') + ' · ' + esc(eb.qso_date || '') + ' ' + esc(eb.time_on || '') + '</span>'
      : (isPc ? '<span class="chip">明信片 · ' + esc(pc.message || '—') + '</span>' : qsos.map(function (q) {
          var label = esc(q.qso_date || '') + ' · ' + esc(q.band || '—') + ' · ' + esc(q.mode || '—') + (q.sat_name ? ' · ' + esc(q.sat_name) : '') + (q.template_name ? ' · ' + esc(q.template_name) : '');
          return q.id ? '<button type="button" class="chip chip-btn" data-action="request-qso-detail" data-id="' + r.id + '" data-qso="' + esc(q.id) + '" title="查询 QSO 详细信息">' + label + '</button>' : '<span class="chip">' + label + '</span>';
        }).join(' '));
    var addressText = [address.name, address.addr1, address.addr2, address.addr3, address.addr4, address.country, address.postcode].filter(Boolean).join(' / ') || '—';
    var actions = r.status === 'pending'
      ? '<button class="btn btn-sm btn-primary" type="button" data-action="request-approve" data-id="' + r.id + '">' + (isEb ? '通过并创建 EyeBall 卡' : (isPc ? '通过并创建明信片' : '通过并加入队列')) + '</button>' +
        '<button class="btn btn-sm btn-danger" type="button" data-action="request-reject" data-id="' + r.id + '">拒绝</button>'
      : '';
    return '<div class="request-detail">' +
      '<div class="request-detail-meta"><span class="badge ' + (r.status === 'approved' ? 'badge-replied' : (r.status === 'rejected' ? 'badge-returned' : 'badge-printed')) + '">' + (r.status === 'approved' ? '已通过' : (r.status === 'rejected' ? '已拒绝' : '待审核')) + '</span>' +
        '<span class="badge">' + (isEb ? 'EyeBall' : (isPc ? '明信片' : 'QSL')) + '</span><span class="muted">' + timeText(r.created_at) + '</span></div>' +
      '<div class="request-detail-body">' +
        '<div class="kv"><span class="k">呼号</span><span class="v"><strong class="call">' + esc(r.callsign) + '</strong></span></div>' +
        '<div class="kv"><span class="k">' + (isEb ? '见面' : 'QSO') + '</span><span class="v">' + qsoHtml + (isEb || isPc ? '' : '<div class="hint">点击 QSO 可查询详细信息</div>') + '</span></div>' +
        '<div class="kv"><span class="k">卡面</span><span class="v">' + esc(r.template_name || r.template_id) + '</span></div>' +
        '<div class="kv"><span class="k">收件人</span><span class="v">' + esc(address.name || '—') + '</span></div>' +
        '<div class="kv"><span class="k">地址</span><span class="v">' + esc(addressText) + '</span></div>' +
        (address.phone ? '<div class="kv"><span class="k">电话</span><span class="v">' + esc(address.phone) + '</span></div>' : '') +
        (address.email ? '<div class="kv"><span class="k">邮箱</span><span class="v">' + esc(address.email) + '</span></div>' : '') +
        (r.note ? '<div class="kv"><span class="k">备注</span><span class="v">' + esc(r.note) + '</span></div>' : '') +
        (r.admin_note ? '<div class="alert alert-warn" style="margin-top:10px">' + esc(r.admin_note) + '</div>' : '') +
        (isPc ? '<div class="form-actions" style="margin-top:12px"><a class="btn" href="postcard_preview.php?request=' + r.id + '" target="_blank" rel="noopener">预览明信片正反面</a></div>' : '') +
        (!isEb && !isPc ? '<div class="form-actions" style="margin-top:12px"><button class="btn" type="button" data-action="request-preview" data-id="' + r.id + '">打开 QSL 卡预览</button></div>' : '') +
        (actions ? '<div class="form-actions" style="margin-top:12px">' + actions + '</div>' : '') +
        (r.status !== 'approved' ? '<div class="form-actions" style="margin-top:8px"><button class="btn btn-sm btn-danger" type="button" data-action="request-delete" data-id="' + r.id + '">删除申请</button></div>' : '') +
      '</div></div>';
  }
  function qsoDetailHtml(r, requestId) {
    var q = r.qso || {};
    var fields = [
      ['呼号', q.call], ['日期', q.qso_date], ['时间', q.time_on], ['波段', q.band], ['模式', [q.mode, q.submode].filter(Boolean).join(' / ')],
      ['频率', q.freq], ['RST 发送', q.rst_sent], ['RST 接收', q.rst_rcvd], ['网格', q.gridsquare], ['本台网格', q.my_gridsquare || q.station_grid],
      ['卫星', q.sat_name], ['卫星模式', q.sat_mode], ['传播', q.prop_mode], ['国家/地区', q.country], ['DXCC', q.dxcc_name || q.dxcc],
      ['州/省', q.state], ['QSL 发送', q.qsl_sent], ['QSL 接收', q.qsl_rcvd], ['LoTW 发送', q.lotw_qsl_sent], ['LoTW 接收', q.lotw_qsl_rcvd]
    ].filter(function (x) { return x[1] !== undefined && x[1] !== null && String(x[1]) !== ''; });
    return '<div class="request-detail"><div class="request-detail-meta"><span class="badge">QSO 详情</span><span class="muted">' + (r.live ? 'Wavelog 实时数据' : '申请快照') + '</span></div>' +
      (r.warning ? '<div class="alert alert-warn" style="margin:10px 0">' + esc(r.warning) + '</div>' : '') +
      '<div class="qso-detail-grid">' + fields.map(function (x) { return '<div class="kv"><span class="k">' + esc(x[0]) + '</span><span class="v">' + esc(String(x[1])) + '</span></div>'; }).join('') + '</div>' +
      '<div class="form-actions" style="margin-top:12px"><button class="btn" type="button" data-action="request-detail" data-id="' + requestId + '">返回申请详情</button></div></div>';
  }
  function openQsoDetail(requestId, qsoId) {
    openModal('QSO 详细信息', '<div class="muted">读取中…</div>');
    api('requests.qso', { params: { id: requestId, qso: qsoId } }).then(function (r) {
      openModal('QSO · ' + ((r.qso && r.qso.call) || ''), qsoDetailHtml(r, requestId));
    }).catch(function (err) { fail(err); });
  }

  function openRequestDetail(id) {
    var item = (state.requests || []).filter(function (r) { return Number(r.id) === Number(id); })[0];
    if (!item) return;
    openModal('#' + item.id + ' · ' + item.callsign, requestDetailHtml(item));
  }
  function renderRequests(token) {
    spinner('读取申请…');
    var status = state.requestsFilter || 'pending';
    var q = state.requestQuery || '';
    var per = 20;
    var page = Math.max(1, Number(state.requestsPage || 1));
    api('requests.list', { params: { status: status === 'all' ? '' : status, limit: per, offset: (page - 1) * per, q: q } }).then(function (data) {
      if (token !== state.renderToken) return;
      var pages = Math.max(1, Math.ceil(Number(data.total || 0) / per));
      if (page > pages) { state.requestsPage = pages; renderRequests(++state.renderToken); return; }
      state.requests = data.items || [];
      var counts = data.counts || {};
      var link = 'apply.php?u=' + encodeURIComponent(boot.accountCallsign || boot.callsign || '');
      var tabs = [['pending', '待审核'], ['approved', '已通过'], ['rejected', '已拒绝'], ['all', '全部']].map(function (tab) {
        return '<button type="button" class="request-tab ' + (status === tab[0] ? 'active' : '') + '" data-request-filter="' + tab[0] + '">' + tab[1] + ' <b>' + (counts[tab[0]] || 0) + '</b></button>';
      }).join('');
      var rows = state.requests.map(function (r) {
        var isEb = r.kind === 'eyeball';
        var isPc = r.kind === 'postcard';
        var statusLabel = r.status === 'approved' ? '已通过' : (r.status === 'rejected' ? '已拒绝' : '待审核');
        var statusClass = r.status === 'approved' ? 'badge-replied' : (r.status === 'rejected' ? 'badge-returned' : 'badge-printed');
        var sub = isEb ? ('EyeBall · ' + (r.eyeball && r.eyeball.location ? r.eyeball.location : '—')) : (isPc ? ('明信片 · ' + (r.postcard && r.postcard.message ? r.postcard.message : '—')) : ((r.qsos || []).length + ' QSO · ' + (r.template_name || '')));
        return '<div class="request-row" role="button" tabindex="0" data-action="request-detail" data-id="' + r.id + '">' +
          '<div class="request-main"><strong class="call">' + esc(r.callsign) + '</strong><span class="badge">' + (isEb ? 'EyeBall' : (isPc ? '明信片' : 'QSL')) + '</span><span class="request-sub">' + esc(sub) + '</span></div>' +
          '<span class="request-date muted">' + timeText(r.created_at) + '</span><span class="badge ' + statusClass + '">' + statusLabel + '</span></div>';
      }).join('') || '<div class="empty"><strong>没有匹配的申请</strong>请调整筛选条件或清空搜索关键词后重试。</div>';
      var publicUrl = location.origin + location.pathname.replace(/[^/]*$/, '') + link;
      view.innerHTML = '<div class="page-head"><div><p>审核自助 QSL、EyeBall 与明信片申请。点击条目查看申请人、地址、QSO 与审核操作；QSO 条目可进一步查询 Wavelog 实时详情。</p></div>' +
        '<div class="right"><a class="btn btn-primary" href="' + esc(link) + '" target="_blank" rel="noopener" id="request-open-public">打开公开申请页</a><button class="btn" type="button" id="request-copy">复制链接</button><a class="btn" href="#/settings">自助表单设置</a></div></div>' +
        '<div class="panel" style="margin-bottom:12px"><div class="panel-body"><div class="kv"><span class="k">公开申请入口</span><span class="v mono">' + esc(publicUrl) + '</span></div><div class="hint">申请人从此入口选择申请类别；可直接打开，也可复制链接发送给申请人。</div></div></div>' +
        '<div class="request-toolbar"><div class="request-tabs">' + tabs + '</div><div class="request-search"><input id="request-search" type="search" placeholder="搜索呼号或编号" value="' + esc(q) + '"><button class="btn btn-sm" type="button" id="request-search-btn">搜索</button></div></div>' +
        '<div class="request-list">' + rows + '</div>' + pager(data.total, page, per, 'requests');
      $$('[data-page-kind="requests"]').forEach(function (b) { b.addEventListener('click', function () { if (b.disabled) return; state.requestsPage = Number(b.dataset.page); renderRequests(++state.renderToken); }); });
      $$('[data-request-filter]').forEach(function (b) { b.addEventListener('click', function () { state.requestsFilter = b.dataset.requestFilter; state.requestsPage = 1; renderRequests(++state.renderToken); }); });
      $$('.request-row').forEach(function (row) { row.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openRequestDetail(Number(row.dataset.id)); } }); });
      var search = $('#request-search');
      function doSearch() { state.requestQuery = search.value.trim(); state.requestsPage = 1; renderRequests(++state.renderToken); }
      $('#request-search-btn').addEventListener('click', doSearch);
      search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); doSearch(); } });
      var copy = $('#request-copy');
      if (copy) copy.addEventListener('click', function () {
        var full = location.origin + location.pathname.replace(/[^/]*$/, '') + link;
        if (navigator.clipboard) navigator.clipboard.writeText(full).then(function () { toast('申请链接已复制'); }).catch(function () { prompt('复制申请链接', full); });
        else prompt('复制申请链接', full);
      });
    }).catch(function (err) { if (token === state.renderToken) errorView(err); });
  }

