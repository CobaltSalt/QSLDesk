'use strict';
  // ------------------------------------------------------------- out list
  function outStatusParams() {
    if (state.outStatus === 'overdue') return { overdue: 1 };
    if (state.outStatus === 'pending') return { status: 'draft,printed' };
    if (state.outStatus === 'draft') return { status: 'draft' };
    if (state.outStatus === 'printed') return { status: 'printed' };
    if (state.outStatus === 'all') return {};
    return { status: state.outStatus };
  }
  function renderOutList(token) {
    spinner('读取发卡记录…');
    api('cards.out.list', { params: Object.assign({ q: state.outQuery, limit: 50, offset: (state.outPage - 1) * 50 }, outStatusParams(), outMailParams()) }).then(function (data) {
      if (token !== state.renderToken) return;
      var tabs = [
        ['all', '全部'], ['draft', '待打印'], ['printed', '待交寄'], ['sent', '在途'], ['overdue', '超期'], ['replied', '已回卡'], ['returned', '退信']
      ];
      var rows = data.items.length ? data.items.map(function (card) {
        var picked = state.selectedOut.indexOf(Number(card.id)) >= 0;
        return '<tr class="clickable' + mailRowClass(card) + '" data-action="out-detail" data-id="' + card.id + '">' +
          '<td class="nowrap">' + (!canWrite() || card.status === 'cancelled' ? '' : '<input type="checkbox" class="out-check" data-id="' + card.id + '" aria-label="选择发卡" ' + (picked ? 'checked' : '') + '>') + '</td>' +
          '<td><span class="call">' + esc(card.qso_call) + '</span><div class="sub">' + esc(qsoLabel(card)) + '</div></td>' +
          '<td class="nowrap">' + methodBadge(card.method) + '</td>' +
          '<td>' + mailTags(card) + '</td>' +
          '<td>' + statusBadge(card) + '</td>' +
          '<td class="nowrap">' + dateText(card.sent_at) + '<div class="sub">' + (card.remind_at ? '应回 ' + dateText(card.remind_at) : '') + '</div></td>' +
          '<td class="mono small">' + esc(card.tracking_no || '—') + '</td>' +
          '<td>' + (card.has_reply ? '<span class="badge badge-replied">有回卡</span>' : '<span class="muted small">—</span>') + '</td>' +
          '<td><div class="row-actions">' +
            ((canWrite() && (card.status === 'draft' || card.status === 'printed'))
              ? '<button class="btn btn-sm" type="button" data-action="out-sent" data-id="' + card.id + '">确认寄出</button>'
              : '') +
            '<button class="btn btn-sm" type="button" data-action="out-detail" data-id="' + card.id + '">详情</button>' +
          '</div></td></tr>';
      }).join('') : '<tr><td colspan="9"><div class="empty"><strong>没有匹配的发卡记录</strong>换个筛选条件，或新建一张卡。</div></td></tr>';
      view.innerHTML =
        '<div class="page-head"><div><p>共 ' + data.total + ' 条 · 超期按应回日期实时计算</p></div>' +
          '<div class="right">' + (canWrite() ? '<button class="btn" type="button" id="out-batch-print" disabled>批量打印</button>' : '') + '<a class="btn" href="#/guide">发卡/退信指南</a>' + (canWrite() ? '<a class="btn btn-primary" href="#/out/new">＋ 新建发卡</a>' : '') + '</div></div>' +
        '<div class="panel"><div class="toolbar">' +
          '<div class="search"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>' +
            '<input id="out-search" type="search" placeholder="呼号 / QSO / 物流编码 / 备注" title="部分匹配，按 Enter 搜索" value="' + esc(state.outQuery) + '"></div>' +
          '<div class="seg">' + tabs.map(function (t) {
            return '<button type="button" data-out-tab="' + t[0] + '" class="' + (state.outStatus === t[0] ? 'active' : '') + '">' + t[1] + '</button>';
          }).join('') + '</div>' +
          '<select id="out-mail-filter" style="max-width:150px" aria-label="邮件类型筛选">' +
            [['', '全部邮件'], ['international', '国际'], ['domestic', '国内'], ['air', '航空'], ['surface', '水陆路'], ['ordinary', '平信'], ['registered', '挂号'], ['receipt', '回执']].map(function (o) {
              return '<option value="' + o[0] + '" ' + (state.outMailFilter === o[0] ? 'selected' : '') + '>' + o[1] + '</option>';
            }).join('') + '</select>' +
          ((state.outQuery || state.outStatus !== 'all' || state.outMailFilter) ? '<button class="btn btn-sm" type="button" id="out-reset">清除筛选</button>' : '') +
          '<div class="spacer"></div><span class="muted small">' + data.total + ' 条</span>' +
        '</div><div class="table-wrap"><table><thead><tr><th><input type="checkbox" id="out-check-all" aria-label="全选当前页"></th><th>呼号 / QSO</th><th>方式</th><th>邮件</th><th>状态</th><th>寄出 / 应回</th><th>物流编码</th><th>回卡</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>' + pager(data.total, state.outPage, 50, 'out') + '</div>';
      var search = $('#out-search');
      search.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { state.outQuery = search.value.trim(); state.outPage = 1; state.selectedOut = []; renderOutList(++state.renderToken); }
        if (e.key === 'Escape') { state.outQuery = ''; state.outPage = 1; state.selectedOut = []; renderOutList(++state.renderToken); }
      });
      var outReset = $('#out-reset');
      if (outReset) outReset.addEventListener('click', function () {
        state.outQuery = ''; state.outStatus = 'all'; state.outMailFilter = ''; state.outPage = 1; state.selectedOut = [];
        renderOutList(++state.renderToken);
      });
      $$('[data-page-kind="out"]').forEach(function (b) { b.addEventListener('click', function () { if (b.disabled) return; state.outPage = Number(b.dataset.page); state.selectedOut = []; renderOutList(++state.renderToken); }); });
      $$('[data-out-tab]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          state.outStatus = btn.dataset.outTab; state.outPage = 1; state.selectedOut = [];
          renderOutList(++state.renderToken);
        });
      });
      var mailFilter = $('#out-mail-filter');
      if (mailFilter) mailFilter.addEventListener('change', function () {
        state.outMailFilter = mailFilter.value; state.outPage = 1;
        state.selectedOut = [];
        renderOutList(++state.renderToken);
      });
      function updateBatchButton() {
        var btn = $('#out-batch-print');
        if (!btn) return;
        btn.disabled = state.selectedOut.length === 0;
        btn.textContent = state.selectedOut.length ? '批量打印（' + state.selectedOut.length + '）' : '批量打印';
      }
      $$('.out-check').forEach(function (box) {
        box.addEventListener('click', function (e) { e.stopPropagation(); });
        box.addEventListener('change', function () {
          var id = Number(box.dataset.id);
          if (box.checked && state.selectedOut.indexOf(id) < 0) state.selectedOut.push(id);
          if (!box.checked) state.selectedOut = state.selectedOut.filter(function (v) { return v !== id; });
          updateBatchButton();
        });
      });
      var checkAll = $('#out-check-all');
      if (checkAll) checkAll.addEventListener('change', function () {
        var ids = $$('.out-check').map(function (b) { return Number(b.dataset.id); });
        ids.forEach(function (id) {
          var on = state.selectedOut.indexOf(id) >= 0;
          if (checkAll.checked && !on) state.selectedOut.push(id);
          if (!checkAll.checked && on) state.selectedOut = state.selectedOut.filter(function (v) { return v !== id; });
        });
        $$('.out-check').forEach(function (b) { b.checked = checkAll.checked; });
        updateBatchButton();
      });
      var batchPrint = $('#out-batch-print');
      if (batchPrint) batchPrint.addEventListener('click', function () {
        if (!state.selectedOut.length) return;
        batchPrintModal(state.selectedOut.slice());
      });
      updateBatchButton();
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

  function batchPrintModal(ids) {
    if (!ids.length) return;
    api('settings.get').then(function (data) {
      var mode = (data.settings && data.settings.print_mode) === 'envelope' ? 'envelope' : 'labels';
      var labels = data.labels || { profiles: {}, default: '' };
      var env = data.envelope || { profiles: {}, default: '' };
      var body = '<div class="alert alert-info">已选择 ' + ids.length + ' 张发卡。同一信封的多张卡按一套标签或一封信封处理。</div>';
      if (mode === 'envelope') {
        body += '<div class="field"><label class="field-label">信封规格</label><select id="batch-envelope-profile">' +
          Object.keys(env.profiles).map(function (key) {
            return '<option value="' + esc(key) + '" ' + (env.default === key ? 'selected' : '') + '>' + esc(env.profiles[key].name) + '</option>';
          }).join('') + '</select></div>' +
          '<label class="check" style="margin-top:12px"><input type="checkbox" id="batch-sase"> 生成回邮信封（SASE）</label>' +
          '<div class="hint">勾选后每张卡同时生成寄出信封和回邮信封；回邮信封以本台地址为收件人，寄件人栏留空。</div>' +
          '<div class="field" style="margin-top:12px"><label class="field-label">信封备注（自定义）</label><input id="batch-envelope-note" type="text" maxlength="120" placeholder="例如 平信 / 航空 / 请勿折弯"></div>' +
          '<div class="hint">备注和邮件类型会显示在条码粘贴框内。</div>';
      } else {
        var rk = printKindsValue((data.settings && data.settings.print_labels) || 'all');
        body += '<div class="field"><label class="field-label">标签规格</label><select id="batch-label-profile">' +
          Object.keys(labels.profiles).map(function (key) {
            return '<option value="' + esc(key) + '" ' + (labels.default === key ? 'selected' : '') + '>' + esc(labels.profiles[key].name) + '</option>';
          }).join('') + '</select></div>' +
          '<div class="field" style="margin-top:10px"><label class="field-label">标签内容</label>' +
            '<label class="check"><input type="checkbox" id="batch-dest" ' + (rk.indexOf('dest') >= 0 ? 'checked' : '') + '> TO 收件地址标签</label>' +
            '<label class="check" style="margin-top:6px"><input type="checkbox" id="batch-from" ' + (rk.indexOf('from') >= 0 ? 'checked' : '') + '> FROM 发信地址标签</label>' +
            '<label class="check" style="margin-top:6px"><input type="checkbox" id="batch-reply" ' + (rk.indexOf('reply') >= 0 ? 'checked' : '') + '> RETURN 标签</label></div>';
      }
      body += qslTaskOption(data);
      openModal('批量打印', body, {
        foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="batch-print-submit">生成打印任务</button>'
      });
      $('#batch-print-submit').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        var payload = { ids: ids };
        if (mode === 'envelope') {
          payload.profile = $('#batch-envelope-profile').value;
          payload.sase = $('#batch-sase').checked;
          payload.note = $('#batch-envelope-note') ? $('#batch-envelope-note').value : '';
        } else {
          payload.profile = $('#batch-label-profile').value;
          payload.kinds = [];
          if ($('#batch-dest').checked) payload.kinds.push('dest');
          if ($('#batch-from').checked) payload.kinds.push('from');
          if ($('#batch-reply').checked) payload.kinds.push('reply');
          if (!payload.kinds.length) { btn.disabled = false; toast('请选择至少一种标签内容', 'warn'); return; }
        }
        api('print.batch', { method: 'POST', body: payload }).then(function (job) {
          queueQslTask(ids);
          closeModal();
          state.selectedOut = [];
          toast('已生成批量打印任务');
          openPrint(job.id, job.mode || mode);
          renderOutList(++state.renderToken);
        }).catch(function (err) { btn.disabled = false; fail(err); });
      });
    }).catch(fail);
  }

  function openOutDetail(id) {
    api('cards.out.get', { params: { id: id } }).then(function (card) {
      var addr = card.address || {};
      var qr = qrSvg(qrUrl(card.reply_scan_code), 120);
      var canSent = card.status === 'draft' || card.status === 'printed' || card.status === 'sent';
      var incoming = card.incoming
        ? '<div class="alert alert-info" style="margin:0 0 12px">已收到回卡：' + dateText(card.incoming.recv_date) + ' · ' + esc(card.incoming.method) + '</div>'
        : '';
      var returnedNote = card.status === 'returned'
        ? '<div class="alert alert-warn">已退信：地址已自动设为无效。修正地址后到 <a href="#/out/new">新建发卡</a> 选同一个 QSO 重发；旧退信卡不占用“同一 QSO 活动卡”名额。</div>'
        : '';
      var body = returnedNote +
        '<div class="inline" style="margin-bottom:12px">' + statusBadge(card) + methodBadge(card.method) +
          (card.wavelog_synced_at ? '<span class="badge badge-replied">已同步 Wavelog</span>' : '') +
          (card.wavelog_sync_error ? '<span class="badge badge-returned">同步失败</span>' : '') + '</div>' +
        incoming +
        '<div class="detail-grid">' +
          '<div class="detail-item"><div class="k">呼号</div><div class="v call">' + esc(card.qso_call) + '</div></div>' +
          '<div class="detail-item"><div class="k">QSO</div><div class="v">' + esc(qsoLabel(card)) + ' · #' + esc(card.qso_ref) + '</div></div>' +
          '<div class="detail-item full"><div class="k">邮件类型</div><div class="v">' + mailTags(card) + '</div></div>' +
          '<div class="detail-item"><div class="k">重量</div><div class="v">' + esc(card.weight_g || 20) + ' g</div></div>' +
          '<div class="detail-item"><div class="k">邮资估算</div><div class="v">' + esc(money(card.postage_cents)) + (card.postage_group ? ' · ' + esc(card.postage_group) : '') + '</div></div>' +
          '<div class="detail-item"><div class="k">实际成本</div><div class="v">' + esc(money(card.cost_cents)) + '</div></div>' +
          '<div class="detail-item"><div class="k">寄出 / 应回</div><div class="v">' + dateText(card.sent_at) + ' / ' + dateText(card.remind_at) + '</div></div>' +
          '<div class="detail-item"><div class="k">物流编码</div><div class="v mono">' + esc(card.tracking_no || '—') + '</div></div>' +
          '<div class="detail-item full"><div class="k">地址</div><div class="v">' +
            esc([addr.name, addr.addr1, addr.addr2, addr.addr3, addr.addr4, addr.country].filter(Boolean).join(' · ') || '—') +
          '</div></div>' +
          '<div class="detail-item full"><div class="k">备注</div><div class="v">' + esc(card.notes || '—') + '</div></div>' +
          '<div class="detail-item full"><div class="qr-inline"><div class="qr">' + qr + '</div><div>' +
            '<div class="k">RETURN 二维码</div><div class="code">' + esc(card.reply_scan_code) + '</div>' +
            '<div class="sub">申请人使用 SAE 寄回时扫描此码，可定位本 QSO。</div></div></div></div>' +
        '</div>' +
        (card.wavelog_sync_error ? '<div class="alert alert-warn" style="margin-top:14px">Wavelog 回写：' + esc(card.wavelog_sync_error) + '</div>' : '') +
        '<div class="section-title">操作记录</div><div class="timeline">' +
          ((card.events || []).length ? card.events.map(function (e) {
            return '<div class="timeline-item"><span class="timeline-dot"></span><div class="t"><strong>' + esc(e.message) + '</strong><div class="sub">' + timeText(e.ts) + '</div></div></div>';
          }).join('') : '<div class="muted small">暂无</div>') +
        '</div>';
      var buttons = '';
      if (canWrite()) {
        if (card.status !== 'cancelled') buttons += '<button class="btn" type="button" data-action="out-print" data-id="' + card.id + '">打印</button>';
        if (card.status !== 'cancelled') buttons += '<button class="btn" type="button" data-action="out-qsl-reprint" data-id="' + card.id + '">QSL 重打</button>';
        buttons += '<button class="btn" type="button" data-action="out-edit" data-id="' + card.id + '">物流编码/备注</button>';
        buttons += '<button class="btn" type="button" data-action="out-recalc-postage" data-id="' + card.id + '">重新估算邮资</button>';
        buttons += '<button class="btn" type="button" data-action="out-pull-qsl" data-id="' + card.id + '">从 Wavelog 拉取 QSL 状态</button>';
        if (canSent && card.status !== 'sent') buttons += '<button class="btn btn-primary" type="button" data-action="out-sent" data-id="' + card.id + '">确认寄出</button>';
        if (card.status === 'sent') buttons += '<button class="btn" type="button" data-action="out-replied" data-id="' + card.id + '">确认回卡</button>';
        buttons += '<button class="btn" type="button" data-action="out-sync" data-id="' + card.id + '">同步 Wavelog</button>';
        if (card.status === 'sent') buttons += '<button class="btn btn-danger" type="button" data-action="out-returned" data-id="' + card.id + '">退信</button>';
        if (card.status === 'draft' || card.status === 'printed') buttons += '<button class="btn btn-danger" type="button" data-action="out-cancel" data-id="' + card.id + '">取消</button>';
      }
      openModal('发卡详情 · ' + card.qso_call, body, { wide: true, foot: buttons });
    }).catch(fail);
  }

  function qslTaskOption(data) {
    if (!data.qsl || !data.qsl.configured) return '';
    var templates = (data.qsl.templates || []).filter(function (t) { return t.configured; });
    if (!templates.length) return '';
    return '<div class="field" style="margin-top:12px"><label class="check"><input type="checkbox" id="print-qsl"> 同时打印 QSL 卡</label>' +
      '<select id="qsl-template" style="margin-top:8px;max-width:320px">' +
        templates.map(function (t) { return '<option value="' + esc(t.id) + '" ' + (data.qsl.default === t.id ? 'selected' : '') + '>' + esc(t.name) + '</option>'; }).join('') +
      '</select><label class="check" style="margin-top:8px"><input type="checkbox" id="qsl-manual"> 已手动填写 QSL 卡，跳过 QSL 打印</label>' +
      '<div class="hint">QSL 卡作为独立任务加入队列，仅打印文字，不打印模板图片。</div></div>';
  }

  function qslReprintModal(id) {
    Promise.all([api('settings.get'), api('cards.out.get', { params: { id: id } })]).then(function (values) {
      var data = values[0] || {}, card = values[1] || {};
      var qsoCount = Array.isArray(card.qsos) ? card.qsos.length : 1;
      var templates = ((data.qsl && data.qsl.templates) || []).filter(function (t) {
        return t.configured && (qsoCount <= 1 || (t.multi_qso && Number(t.qso_count) >= qsoCount));
      });
      var current = data.qsl && data.qsl.default ? data.qsl.default : (templates[0] ? templates[0].id : '');
      var options = templates.map(function (t) {
        return '<option value="' + esc(t.id) + '" ' + (t.id === current ? 'selected' : '') + '>' + esc(t.name) + (t.multi_qso ? ' · 多 QSO ×' + Number(t.qso_count) : '') + '</option>';
      }).join('');
      var body;
      if (!templates.length) {
        body = '<div class="alert alert-warn">没有可用于这张卡的 QSL 模板。' + (qsoCount > 1 ? '多 QSO 卡需要开启「多 QSO 卡」且数量不少于 ' + qsoCount + ' 的模板。' : '请先上传 QSL 卡背图片。') + '</div><p class="hint">请到「个人设置 → 卡片模板 → QSL 卡」检查模板。</p>';
      } else {
        body = '<div class="field"><label class="field-label">QSL 模板</label><select id="reprint-qsl-template">' + options + '</select><div class="hint">重打将按当前模板重新生成 QSL 卡任务；多 QSO 卡只显示数量足够的模板。</div></div>' +
          '<div class="field" style="margin-top:10px"><label class="field-label">这张卡</label><div class="kv"><span class="k">呼号</span><span class="v">' + esc(card.qso_call || card.callsign || '—') + '</span></div><div class="kv"><span class="k">QSO</span><span class="v">' + (qsoCount > 1 ? qsoCount + ' 条同卡' : '1 条') + '</span></div></div>';
      }
      openModal('QSL 卡重打', body, { foot: templates.length ? '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="qsl-reprint-save">生成 QSL 任务</button>' : '<button class="btn" type="button" data-close="1">关闭</button>' });
      var save = $('#qsl-reprint-save');
      if (save) save.addEventListener('click', function () {
        save.disabled = true;
        api('qsl.print', { method: 'POST', body: { ids: [id], template_id: $('#reprint-qsl-template').value } }).then(function (job) {
          closeModal();
          toast('QSL 卡任务已生成');
          openPrint(job.id, 'qsl_card');
        }).catch(function (err) { save.disabled = false; fail(err); });
      });
    }).catch(fail);
  }

  function queueQslTask(ids) {
    var box = $('#print-qsl');
    if (!box || !box.checked || ($('#qsl-manual') && $('#qsl-manual').checked)) return Promise.resolve(null);
    return api('qsl.print', { method: 'POST', body: { ids: ids, template_id: $('#qsl-template') ? $('#qsl-template').value : '' } }).then(function (job) {
      toast('QSL 卡任务已加入打印队列');
      return job;
    }).catch(function (err) {
      toast('QSL 卡任务创建失败：' + err.message, 'warn');
      return null;
    });
  }

  function envelopeModal(id, data) {
    if (!data) {
      api('settings.get').then(function (loaded) { envelopeModal(id, loaded); }).catch(fail);
      return;
    }
    (function () {
      var env = data.envelope || {};
      var profiles = env.profiles || {};
      var options = Object.keys(profiles).map(function (key) {
        return '<option value="' + esc(key) + '" ' + (env.default === key ? 'selected' : '') + '>' + esc(profiles[key].name) + '</option>';
      }).join('');
      openModal('打印信封',
        '<div class="field"><label class="field-label">信封规格</label><select id="envelope-profile">' + options + '</select>' +
          '<div class="hint">打印前请在浏览器与打印机驱动中选择实际信封尺寸、100% 实际大小、无页边距。支持喷墨、激光及针式打印机。' + (env.print_sender ? ' 默认打印寄件人地址' : ' 当前不打印寄件人地址') + (env.print_postcode ? '和邮政编码。' : '。') + '</div></div>' +
        '<label class="check" style="margin-top:12px"><input type="checkbox" id="envelope-sase"> 打印回邮信封（SASE）</label>' +
        '<div class="hint">勾选后同时生成寄出信封和回邮信封；回邮信封以本台地址为收件人，寄件人栏留空。</div>' +
        '<div class="field" style="margin-top:12px"><label class="field-label">信封备注（自定义）</label><input id="envelope-note" type="text" maxlength="120" placeholder="例如 平信 / 航空 / 请勿折弯"></div>' +
        '<div class="hint">备注和邮件类型会显示在条码粘贴框内。</div>' +
        qslTaskOption(data) +
        '<div class="alert alert-info" style="margin-top:12px">寄件人地址取设置里的回邮地址；如需修改请到「设置 → 信封」。</div>',
        { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="envelope-save">生成信封任务</button>' }
      );
      $('#envelope-save').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        api('print.envelope', { method: 'POST', body: {
          id: id,
          profile: $('#envelope-profile').value,
          sase: $('#envelope-sase').checked,
          note: $('#envelope-note') ? $('#envelope-note').value : ''
        } }).then(function (job) {
          queueQslTask([id]);
          closeModal();
          toast('已生成 ' + (job.envelope_name || '信封') + ' 打印任务');
          openPrint(job.id, 'envelope');
        }).catch(function (err) { btn.disabled = false; fail(err); });
      });
    })();
  }

  function printModal(id) {
    api('settings.get').then(function (data) {
      if (data.settings && data.settings.print_mode === 'envelope') {
        envelopeModal(id, data);
      } else {
        reprintModal(id, data);
      }
    }).catch(fail);
  }

  function reprintModal(id, data) {
    if (!data) {
      api('settings.get').then(function (loaded) { reprintModal(id, loaded); }).catch(fail);
      return;
    }
    var rk = printKindsValue((data.settings && data.settings.print_labels) || boot.printLabels || 'all');
    var labels = data.labels || { profiles: {}, default: '' };
    var labelOptions = Object.keys(labels.profiles).map(function (key) {
      return '<option value="' + esc(key) + '" ' + (labels.default === key ? 'selected' : '') + '>' + esc(labels.profiles[key].name) + '</option>';
    }).join('');
    openModal('打印标签',
      '<div class="field"><label class="field-label">标签规格</label><select id="label-profile">' + labelOptions + '</select></div>' +
      '<div class="field" style="margin-top:10px"><label class="field-label">选择要打印的内容</label>' +
        '<label class="check"><input type="checkbox" id="r-dest" ' + (rk.indexOf('dest') >= 0 ? 'checked' : '') + '> TO 收件地址标签</label>' +
        '<label class="check" style="margin-top:8px"><input type="checkbox" id="r-from" ' + (rk.indexOf('from') >= 0 ? 'checked' : '') + '> FROM 发信地址标签</label>' +
        '<label class="check" style="margin-top:8px"><input type="checkbox" id="r-reply" ' + (rk.indexOf('reply') >= 0 ? 'checked' : '') + '> RETURN 标签（本台地址 + 回卡二维码）</label>' +
        '<div class="hint">补打不改变发卡状态；不选择任何项则取消操作。</div>' +
      '</div>' + qslTaskOption(data),
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="reprint-save">生成打印任务</button>' }
    );
    $('#reprint-save').addEventListener('click', function () {
      var kinds = [];
      if ($('#r-dest').checked) kinds.push('dest');
      if ($('#r-from').checked) kinds.push('from');
      if ($('#r-reply').checked) kinds.push('reply');
      if (!kinds.length) { toast('至少选择一项', 'warn'); return; }
      api('cards.out.reprint', { method: 'POST', body: { id: id, print_kinds: kinds, profile: $('#label-profile').value } }).then(function (r) {
        queueQslTask([id]);
        closeModal();
        if (r.print_job) {
          // 异步请求后再 window.open 可能被浏览器拦截，直接导航到打印页
          window.location.href = 'print.php?job=' + encodeURIComponent(r.print_job.id) + '&auto=1';
        } else {
          toast('没有生成标签', 'warn');
        }
      }).catch(fail);
    });
  }

  function outEditModal(id) {
    api('cards.out.get', { params: { id: id } }).then(function (card) {
      var methods = [['direct', 'Direct 直邮'], ['bureau', 'BURO 卡片局'], ['manager', 'Manager'], ['electronic', 'Electronic'], ['other', 'Other']];
      openModal('物流编码 / 备注',
        '<form id="out-edit-form" class="form-grid">' +
          '<div class="field span-2"><label class="field-label">物流编码</label>' +
            '<input type="text" name="tracking_no" value="' + esc(card.tracking_no || '') + '" placeholder="邮局回来后的物流编码；可留空" autofocus></div>' +
          '<div class="field"><label class="field-label">寄送方式</label><select name="method">' +
            methods.map(function (m) { return '<option value="' + m[0] + '" ' + (card.method === m[0] ? 'selected' : '') + '>' + m[1] + '</option>'; }).join('') +
          '</select></div>' +
          '<div class="field"><label class="field-label">成本（分，可空）</label><input type="number" name="cost_cents" min="0" step="1" value="' + esc(card.cost_cents || 0) + '"></div>' +
          '<div class="field"><label class="field-label">国内 / 国际</label><select name="mail_scope" id="edit-scope">' +
            [['', '请选择'], ['international', '国际'], ['domestic', '国内']].map(function (o) { return '<option value="' + o[0] + '" ' + (card.mail_scope === o[0] ? 'selected' : '') + '>' + o[1] + '</option>'; }).join('') +
          '</select><div class="hint">国内只区分平信/挂号；航空/水陆路仅国际适用。</div></div>' +
          '<div class="field" id="edit-transport-field"><label class="field-label">航空 / 水陆路</label><select name="transport" id="edit-transport">' +
            [['air', '航空'], ['surface', '水陆路']].map(function (o) { return '<option value="' + o[0] + '" ' + ((card.transport || 'air') === o[0] ? 'selected' : '') + '>' + o[1] + '</option>'; }).join('') +
          '</select></div>' +
          '<div class="field"><label class="field-label">平信 / 挂号</label><select name="mail_type" id="edit-mailtype">' +
            [['ordinary', '平信'], ['registered', '挂号']].map(function (o) { return '<option value="' + o[0] + '" ' + ((card.mail_type || 'ordinary') === o[0] ? 'selected' : '') + '>' + o[1] + '</option>'; }).join('') +
          '</select></div>' +
          '<div class="field"><label class="field-label">重量（克）</label><input name="weight_g" type="number" min="1" max="2000" value="' + esc(card.weight_g || 20) + '"></div>' +
          '<div class="field"><label class="check" style="margin-top:26px"><input name="receipt" type="checkbox" id="edit-receipt" ' + (card.receipt ? 'checked' : '') + '> 附回执（仅挂号）</label></div>' +
          '<div class="field span-2"><label class="field-label">备注</label><textarea name="notes">' + esc(card.notes || '') + '</textarea></div>' +
          '<div class="hint span-2">修改国内/国际、运输、平信/挂号、回执或重量后，保存会自动重算邮资。</div>' +
        '</form>',
        { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="out-edit-save">保存</button>' }
      );
      bindMailScope($('#edit-scope'), $('#edit-transport'), $('#edit-transport-field'));
      bindReceipt($('#edit-mailtype'), $('#edit-receipt'));
      $('#out-edit-save').addEventListener('click', function () {
        var form = $('#out-edit-form');
        api('cards.out.update', { method: 'POST', body: {
          id: id,
          tracking_no: form.elements.tracking_no.value.trim(),
          method: form.elements.method.value,
          mail_scope: form.elements.mail_scope.value,
          mail_type: form.elements.mail_type.value,
          transport: form.elements.transport.value,
          receipt: form.elements.receipt.checked,
          weight_g: form.elements.weight_g.value,
          cost_cents: form.elements.cost_cents.value,
          notes: form.elements.notes.value.trim()
        } }).then(function (card) {
          closeModal();
          toast('已保存，邮资 ' + money(card.postage_cents));
          renderOutList(++state.renderToken);
        }).catch(fail);
      });
    }).catch(fail);
  }

  function sentModal(id) {
    openModal('确认已寄出', 
      '<div class="alert alert-warn">如需将卡片加入交寄批次，请勿在此处提前确认寄出；批次仅接收「已打印」卡片。</div>' +
      '<form id="sent-form" class="form-grid">' +
        '<div class="field"><label class="field-label">寄出日期</label><input type="date" name="sent_at" value="' + boot.today + '" required></div>' +
        '<div class="field"><label class="field-label">寄送方式</label><select name="method"><option value="direct">Direct 直邮</option><option value="bureau">BURO 卡片局</option><option value="manager">Manager</option><option value="electronic">Electronic</option></select></div>' +
        '<div class="field span-2"><div class="hint">确认寄出后会自动把 Wavelog 的 QSL sent 改为 Y。物流编码在邮局交寄后，到「交寄批次 → 交寄登记」登记。</div></div>' +
        '<div class="field span-2"><label class="field-label">成本（分，可空）</label><input type="number" name="cost_cents" min="0" step="1" placeholder="例如 1200 = 12 元"></div>' +
      '</form>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" data-submit="sent-form">确认寄出</button>' }
    );
    var modal = document.querySelector('.modal-card');
    if (modal) modal.dataset.cardId = String(id);
  }

  function repliedModal(id) {
    openModal('确认回卡',
      '<form id="replied-form" class="form-grid">' +
        '<div class="field span-2"><label class="field-label">回卡日期</label><input type="date" name="reply_at" value="' + boot.today + '"></div>' +
        '<div class="field span-2"><label class="check"><input type="checkbox" name="sync" checked> 回写 Wavelog 的 QSL received 状态</label></div>' +
      '</form>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" data-submit="replied-form">确认回卡</button>' }
    );
    var modal = document.querySelector('.modal-card');
    if (modal) modal.dataset.cardId = String(id);
  }

  function returnedModal(id) {
    openModal('登记退信',
      '<form id="returned-form"><div class="field"><label class="field-label">退信原因</label>' +
        '<textarea name="reason" placeholder="地址不详 / 拒收 / 搬迁…"></textarea>' +
        '<div class="hint">确认后该地址会标为无效，避免下次寄错。</div></div></form>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-danger" type="button" data-submit="returned-form">确认退信</button>' }
    );
    var modal = document.querySelector('.modal-card');
    if (modal) modal.dataset.cardId = String(id);
  }


  // ------------------------------------------------------------ new out
  function renderNewOut(token) {
    state.newQso = null;
    view.innerHTML =
      '<div class="page-head"><div><p>从 Wavelog 查询 QSO，选择地址，生成标签与 RETURN 二维码</p></div>' +
        '<div class="right"><a class="btn" href="#/guide">发卡指南</a><a class="btn" href="#/out">返回列表</a></div></div>' +
      '<div class="steps"><span class="step active"><span class="n">1</span>选 QSO</span><span class="step-sep"></span>' +
        '<span class="step" id="step-2"><span class="n">2</span>地址与标签</span></div>' +
      '<div class="panel"><div class="panel-head"><h2>查询 Wavelog QSO</h2><span class="muted">呼号支持部分匹配；留空显示最近 QSO</span></div>' +
        '<div class="panel-body">' +
          '<form id="qso-search" class="form-grid">' +
            '<div class="field"><label class="field-label">呼号</label><input id="q-call" type="text" placeholder="例如 BD3RER" autocomplete="off" autofocus></div>' +
            '<div class="field"><label class="field-label">波段</label><input id="q-band" type="text" placeholder="20m"></div>' +
            '<div class="field"><label class="field-label">模式</label><input id="q-mode" type="text" placeholder="FT8 / SSB / CW"></div>' +
            '<div class="field" style="display:flex;align-items:flex-end"><button class="btn btn-primary" type="submit">查询</button></div>' +
          '</form>' +
          '<div id="qso-results" style="margin-top:16px"><div class="muted small">选择 QSO 后进入地址步骤。</div></div>' +
        '</div></div>';
    var form = $('#qso-search');
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      searchQsos();
    });
    searchQsos();
  }

  function searchQsos() {
    var box = $('#qso-results');
    if (!box) return;
    box.innerHTML = '<div class="muted small">查询中…</div>';
    api('qsos.list', { params: { callsign: ($('#q-call') || {}).value || '', band: ($('#q-band') || {}).value || '', mode: ($('#q-mode') || {}).value || '', limit: 30 } })
      .then(function (data) {
        state.qsoResults = data.data;
        if (!data.data.length) {
          box.innerHTML = '<div class="empty" style="padding:26px"><strong>没有找到 QSO</strong>没有精确呼号记录；已尝试最近 QSO 的部分匹配，可留空查看最近记录。</div>';
          return;
        }
        var fuzzyNote = data.meta && data.meta.fuzzy
          ? '<div class="alert alert-info" style="margin-bottom:10px">没有精确结果，下面是最近 QSO 中包含 <strong>' + esc(data.meta.fuzzy_query || '') + '</strong> 的结果。</div>'
          : '';
        box.innerHTML = fuzzyNote + '<div class="qso-list">' + data.data.map(function (qso) {
          return '<label class="qso-option" data-qso-id="' + esc(qso.id) + '">' +
            '<input type="checkbox" name="qso" value="' + esc(qso.id) + '">' +
            '<div class="grow"><span class="call">' + esc(qso.call) + '</span> ' +
              '<span class="meta">' + esc(qsoLabel(qso)) + (qso.gridsquare ? ' · ' + esc(qso.gridsquare) : '') + '</span>' +
              (qso.name ? '<div class="sub">' + esc(qso.name) + '</div>' : '') +
            '</div><span class="chip">#' + esc(qso.id) + '</span></label>';
        }).join('') + '</div><div class="form-actions"><button class="btn btn-primary" type="button" id="qso-next" disabled>下一步：地址</button></div>';
        state.newQsos = [];
        state.newQso = null;
        $$('.qso-option input', box).forEach(function (input) {
          input.addEventListener('change', function () {
            var option = input.closest('.qso-option');
            if (option) option.classList.toggle('selected', input.checked);
            var selected = $$('.qso-option input:checked', box).map(function (i) {
              var opt = i.closest('.qso-option');
              var id = opt ? opt.dataset.qsoId : '';
              return state.qsoResults.filter(function (q) { return String(q.id) === String(id); })[0];
            }).filter(Boolean);
            var calls = selected.map(function (q) { return q.call; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
            if (calls.length > 1) {
              input.checked = false;
              if (option) option.classList.remove('selected');
              toast('同一信封仅可选择同一呼号的 QSO；不同呼号请分别建卡并填写相同信封号', 'warn');
              return;
            }
            state.newQsos = selected;
            state.newQso = selected[0] || null;
            var next = $('#qso-next');
            if (next) {
              next.disabled = !selected.length;
              next.textContent = selected.length > 1 ? ('下一步：地址（' + selected.length + ' 张同信封）') : '下一步：地址';
            }
          });
        });
        $('#qso-next').addEventListener('click', function () {
          if (!state.newQsos.length) { toast('请先选择 QSO', 'warn'); return; }
          renderAddressStep(state.newQsos);
        });
      }).catch(function (err) {
        box.innerHTML = '<div class="alert alert-error">' + esc(err.message) + '</div>';
      });
  }

  function renderAddressStep(qsos) {
    qsos = Array.isArray(qsos) ? qsos : [qsos];
    var qso = qsos[0];
    state.newQsos = qsos;
    state.newQso = qso;
    var step2 = $('#step-2');
    if (step2) step2.classList.add('active');
    api('lookup', { params: { callsign: qso.call } }).then(function (data) {
      state.newAddresses = data.addresses || [];
      var printMode = boot.printMode === 'envelope' ? 'envelope' : 'labels';
      var qslTemplates = [];
      try { qslTemplates = JSON.parse(boot.qslTemplates || '[]') || []; } catch (e) { qslTemplates = []; }
      var qslDefault = boot.qslDefault || (qslTemplates[0] ? qslTemplates[0].id : '');
      var qslOption = qslTemplates.length
        ? '<div class="field span-2"><label class="field-label">QSL 卡</label>' +
          '<label class="check"><input type="checkbox" id="p-qsl"> 同时打印 QSL 卡</label>' +
          '<select id="p-qsl-template" style="margin-top:8px;max-width:320px">' + qslTemplates.map(function (t) { return '<option value="' + esc(t.id) + '" ' + (t.id === qslDefault ? 'selected' : '') + '>' + esc(t.name) + '</option>'; }).join('') + '</select>' +
          '<label class="check" style="margin-top:8px"><input type="checkbox" id="p-qsl-manual"> 已手动填写 QSL 卡，跳过 QSL 打印</label><div class="hint" id="qsl-match-note"></div></div>'
        : '';
      var envelopeProfiles = {};
      try { envelopeProfiles = JSON.parse(boot.envelopeProfiles || '{}') || {}; } catch (e) { envelopeProfiles = {}; }
      var envelopeDefault = boot.envelopeDefault || (Object.keys(envelopeProfiles)[0] || 'DL');
      var envelopeProfileOptions = Object.keys(envelopeProfiles).map(function (key) {
        var profile = envelopeProfiles[key] || {};
        return '<option value="' + esc(key) + '" ' + (key === envelopeDefault ? 'selected' : '') + '>' + esc(profile.name || key) + ' · ' + esc(String(profile.width_mm || '')) + ' × ' + esc(String(profile.height_mm || '')) + ' mm</option>';
      }).join('');
      var multiOption = qsos.length > 1 ? '<div class="field span-2"><label class="field-label">多 QSO 处理方式</label><div class="card-mode"><label class="card-mode-item"><input type="radio" name="card-mode" value="same_envelope" checked><span><strong>多卡同信封</strong><small>' + qsos.length + ' 张卡，共用标签和信封</small></span></label><label class="card-mode-item"><input type="radio" name="card-mode" value="multi_qso"><span><strong>多 QSO 同卡</strong><small>1 张卡，卡上 ' + qsos.length + ' 条 QSO</small></span></label></div><div class="hint" id="card-mode-note">每张 QSO 一张卡，只生成一套信封/标签。</div></div>' : '';
      var printDefault = boot.printLabels || 'both';
      var defaultKinds = printMode === 'labels' ? printKindsValue(printDefault) : [];
      var wantDest = defaultKinds.indexOf('dest') >= 0;
      var wantFrom = defaultKinds.indexOf('from') >= 0;
      var wantReply = defaultKinds.indexOf('reply') >= 0;
      var qsoRaw = qso.raw || {};
      var wl = data.wavelog_lookup || {};
      function firstText(values) {
        for (var i = 0; i < values.length; i++) {
          var value = String(values[i] == null ? '' : values[i]).trim();
          if (value) return value;
        }
        return '';
      }
      var suggestion = data.suggestion || {};
      suggestion = {
        name: firstText([suggestion.name, qso.name, wl.name]),
        addr1: firstText([suggestion.addr1, qso.qth, wl.location]),
        addr2: suggestion.addr2 || '',
        addr3: firstText([suggestion.addr3, qso.state, wl.state, qsoRaw.state, qsoRaw.us_state]),
        addr4: suggestion.addr4 || '',
        country: firstText([suggestion.country, wl.dxcc, qso.country, qso.dxcc_name, qsoRaw.country, qsoRaw.dxcc_name, qsoRaw.dxccname]),
        qsl_via: firstText([suggestion.qsl_via, qso.qsl_via, wl.qsl_manager])
      };
      var countryHint = suggestion.country
        ? '自动预填，可修改；选择已有地址时以地址簿为准。'
        : (data.wavelog_lookup_error ? '未能从 Wavelog 读取国家；token 需要 lookup:read 权限。' : '可填写国家 / 地区');
      var options = '<option value="0">使用新地址</option>' + state.newAddresses.map(function (a, i) {
        var detail = [a.name, a.addr1, a.qsl_via].filter(Boolean).join(' · ');
        return '<option value="' + a.id + '">' + esc(a.callsign + (detail ? ' · ' + detail : '') + (a.country ? ' · ' + a.country : '')) + '</option>';
      }).join('');
      var first = state.newAddresses[0] || suggestion || {};
      var body =
        (function () {
          var raw = qso.raw || {};
          var dxcc = qso.dxcc_name || qso.dxcc || raw.dxcc_name || raw.dxcc || raw.dxcc_id || '';
          return '<div class="page-head"><div><h2>地址与标签</h2><p>QSO：<span class="call">' + esc(qso.call) + '</span> ' + esc(qsoLabel(qso)) + (dxcc ? ' · DXCC <span class="mono">' + esc(dxcc) + '</span>' : '') + (qsos.length > 1 ? ' · <strong>' + qsos.length + ' 张卡同信封</strong>' : '') + '</p></div>' +
            '<div class="right"><button class="btn" type="button" id="back-qso">重新选 QSO</button></div></div>';
        })() +
        '<div class="grid-2"><div class="panel"><div class="panel-head"><h2>收件地址</h2></div><div class="panel-body">' +
          '<div class="field" style="margin-bottom:12px"><label class="field-label">地址簿</label><select id="addr-select">' + options + '</select>' +
            '<div class="hint">选择已有地址后会锁定字段；修改请到地址簿。</div></div>' +
          '<form id="card-form" class="form-grid">' +
            '<div class="field"><label class="field-label">姓名</label><input name="name" type="text" value="' + esc(first.name || '') + '"></div>' +
            '<div class="field"><label class="field-label">国家 / 地区</label><input name="country" type="text" value="' + esc(first.country || '') + '"><div class="hint">' + esc(countryHint) + '</div></div>' +
            '<div class="field"><label class="field-label">手机号（国内挂号必填）</label><input name="phone" type="text" value="' + esc(first.phone || '') + '" placeholder="138..."></div>' +
            '<div class="field span-2"><label class="field-label">地址行 1</label><input name="addr1" type="text" value="' + esc(first.addr1 || '') + '"></div>' +
            '<div class="field span-2"><label class="field-label">地址行 2</label><input name="addr2" type="text" value="' + esc(first.addr2 || '') + '"></div>' +
            '<details class="optional-fields span-2"><summary>补充地址与路由（州/省、地址行 4、QSL via）</summary><div class="form-grid" style="margin-top:8px">' +
            '<div class="field"><label class="field-label">地址行 3（州/省/地区）</label><input name="addr3" type="text" value="' + esc(first.addr3 || '') + '"></div>' +
            '<div class="field"><label class="field-label">地址行 4（邮编/其他）</label><input name="addr4" type="text" value="' + esc(first.addr4 || '') + '"></div>' +
            '<div class="field span-2"><label class="field-label">QSL via / 路由备注</label><input name="qsl_via" type="text" value="' + esc(first.qsl_via || '') + '" placeholder="BURO / manager 呼号 / Direct"></div>' +
            '</div></details>' +
            '<div class="field span-2"><label class="check"><input type="checkbox" name="verified" checked> 地址已核实</label></div>' +
          '</form></div></div>' +
            '<div class="panel"><div class="panel-head"><h2>标签与寄送</h2></div><div class="panel-body">' +
              '<div class="form-grid">' +
                '<div class="field"><label class="field-label">寄送方式</label><select id="c-method"><option value="direct">Direct 直邮</option><option value="bureau">BURO 卡片局</option><option value="manager">Manager</option><option value="electronic">Electronic</option></select></div>' +
                '<div class="field"><div class="hint">发卡阶段无需填写物流编码。邮局交寄后，到「交寄批次 → 交寄登记」登记；同信封多张卡填同一个。</div></div>' +
                '<div class="field"><label class="field-label">国内 / 国际</label><select id="c-scope"><option value="" selected disabled>请选择</option><option value="international">国际</option><option value="domestic">国内</option></select><div class="hint">国内只区分平信/挂号；航空/水陆路仅国际适用。</div></div>' +
                '<div class="field" id="c-transport-field"><label class="field-label">航空 / 水陆路</label><select id="c-transport"><option value="air" selected>航空</option><option value="surface">水陆路</option></select></div>' +
                '<div class="field"><label class="field-label">平信 / 挂号</label><select id="c-mailtype"><option value="ordinary" selected>平信</option><option value="registered">挂号</option></select></div>' +
                '<div class="field"><label class="field-label">重量（克）</label><input id="c-weight" type="number" min="1" max="2000" step="1" value="20"></div>' +
                '<div class="field"><label class="check" style="margin-top:26px"><input type="checkbox" id="c-receipt"> 附回执（默认否，仅挂号）</label></div>' +
                '<div class="field"><label class="field-label">实际成本（分，可改）</label><input id="c-cost" type="number" min="0" step="1" placeholder="可留空，按估算填"></div>' +
                '<div class="field span-2"><div id="postage-quote" class="postage-quote">选择国内/国际、重量和邮件类型后估算邮资。</div></div>' +
                '<div class="field span-2"><label class="field-label">备注</label><textarea id="c-notes" placeholder="可选"></textarea></div>' +
                '<div class="field span-2"><label class="field-label">打印方式</label>' +
                  (printMode === 'envelope'
                    ? '<label class="check" style="margin-top:4px"><input type="checkbox" id="create-envelope-enabled" checked> 生成信封打印任务</label>' +
                      '<div class="form-grid" style="margin-top:8px"><div class="field"><label class="field-label">信封规格</label><select id="create-envelope-profile">' + envelopeProfileOptions + '</select></div><div class="field"><label class="check" style="margin-top:26px"><input type="checkbox" id="create-envelope-sase"> 同时生成回邮信封（SASE）</label></div><div class="field span-2"><label class="field-label">信封备注（可选）</label><input id="create-envelope-note" type="text" maxlength="120" placeholder="例如 平信 / 请勿折弯"></div></div>' + qslOption
                    : '<label class="check"><input type="checkbox" id="p-dest" ' + (wantDest ? 'checked' : '') + '> TO 收件地址标签</label>' +
                      '<label class="check" style="margin-top:6px"><input type="checkbox" id="p-from" ' + (wantFrom ? 'checked' : '') + '> FROM 发信地址标签</label>' +
                      '<label class="check" style="margin-top:6px"><input type="checkbox" id="p-reply" ' + (wantReply ? 'checked' : '') + '> RETURN 标签（本台地址 + 回卡二维码）</label>' +
                      '<div class="hint">附回邮信封（SAE）时才需要 RETURN 标签；BURO 通常只打 TO + FROM。国际标签会自动用英文邮件标记和 TEL。均不勾选则仅创建发卡记录，可稍后补打。</div>' + qslOption) + '</div>' + multiOption +
              '</div>' +
              '<div class="note" style="margin-top:14px">' + (printMode === 'envelope' ? '信封/标签与 QSL 卡是不同输出，可以同时生成；多 QSO 同卡仍只生成 1 张卡、1 封信封或 1 套标签。' : '创建后将生成打印任务。打开打印页即可通过浏览器打印至标签纸或信封。') + '</div>' +
              '<div class="form-actions"><button class="btn btn-primary" type="button" id="create-card">确认发卡并生成打印任务</button><span class="muted small">' + (printMode === 'envelope' ? '信封与 QSL 卡可同时生成' : '勾选标签或 QSL 卡会立即生成任务') + '</span></div>' +
              '<div id="create-result" style="margin-top:14px"></div>' +
            '</div></div></div>';
      view.innerHTML = body;
      bindMailScope($('#c-scope'), $('#c-transport'), $('#c-transport-field'));
      bindReceipt($('#c-mailtype'), $('#c-receipt'));
      var qslManual = $('#p-qsl-manual');
      var qslCheck = $('#p-qsl');
      if (qslManual && qslCheck) {
        qslManual.addEventListener('change', function () {
          qslCheck.disabled = qslManual.checked;
          if (qslManual.checked) qslCheck.checked = false;
        });
      }
      var cardModeRadios = $$('input[name="card-mode"]');
      function selectedCardMode() {
        var selected = cardModeRadios.filter(function (r) { return r.checked; })[0];
        return selected ? selected.value : (qsos.length > 1 ? 'same_envelope' : 'single');
      }
      function refreshQslMatch() {
        var mode = selectedCardMode();
        var select = $('#p-qsl-template');
        var note = $('#qsl-match-note');
        var modeNote = $('#card-mode-note');
        var current = select ? select.value : '';
        if (modeNote) modeNote.textContent = mode === 'multi_qso' ? '一张实体卡包含 ' + qsos.length + ' 条 QSO；库存和邮资按一张卡计算。' : '每张 QSO 一张卡，共用信封和标签。';
        if (!select) return;
        var matching = qslTemplates.filter(function (t) { return !t.multi_qso || Number(t.qso_count) >= qsos.length; });
        if (mode === 'multi_qso') matching = qslTemplates.filter(function (t) { return t.multi_qso && Number(t.qso_count) >= qsos.length; });
        select.innerHTML = matching.map(function (t) {
          return '<option value="' + esc(t.id) + '" ' + (t.id === current ? 'selected' : '') + '>' + esc(t.name) + (t.multi_qso ? ' · 多 QSO ×' + Number(t.qso_count) : '') + '</option>';
        }).join('');
        var chosen = matching.filter(function (t) { return t.id === current; })[0] || matching[0];
        if (chosen) select.value = chosen.id;
        if (mode === 'multi_qso' && !matching.length && note) {
          note.textContent = '没有支持 ' + qsos.length + ' 条 QSO 的模板；请先在卡片模板中开启多 QSO 卡并设置数量。';
        } else if (note) {
          note.textContent = chosen ? '已自动匹配：' + chosen.name + (chosen.multi_qso ? '（多 QSO ×' + Number(chosen.qso_count) + '）' : '') : '没有可用 QSL 模板。';
        }
      }
      cardModeRadios.forEach(function (r) { r.addEventListener('change', refreshQslMatch); });
      refreshQslMatch();
      $('#back-qso').addEventListener('click', function () { renderNewOut(++state.renderToken); });
      var select = $('#addr-select');
      var form = $('#card-form');
      function fillFromAddress(a) {
        ['name', 'addr1', 'addr2', 'addr3', 'addr4', 'country', 'phone', 'qsl_via'].forEach(function (key) {
          var input = form.elements[key];
          if (input) input.value = a[key] || '';
        });
        $$('input', form).forEach(function (input) { if (input.name !== 'verified') input.disabled = false; });
        form.elements.verified.checked = true;
      }
      function autoScopeFromCountry() {
        var country = form.elements.country.value.trim();
        if (!country) return;
        var key = country.toLowerCase().replace(/[.,]/g, '').replace(/\s+/g, ' ');
        var domestic = ['china', '中国', 'cn', 'prc', "people's republic of china", 'mainland china'].indexOf(key) >= 0;
        var scope = domestic ? 'domestic' : 'international';
        var scopeEl = $('#c-scope');
        if (scopeEl && scopeEl.value !== scope) {
          scopeEl.value = scope;
          scopeEl.dispatchEvent(new Event('change'));
        }
      }
      select.addEventListener('change', function () {
        var id = Number(select.value);
        if (id > 0) {
          var a = state.newAddresses.filter(function (x) { return Number(x.id) === id; })[0];
          if (a) {
            fillFromAddress(a);
            $$('input', form).forEach(function (input) { if (input.name !== 'verified') input.disabled = true; });
            form.elements.verified.checked = true;
          }
        } else {
          fillFromAddress(suggestion);
        }
        autoScopeFromCountry();
      });
      if (state.newAddresses.length) {
        select.value = String(state.newAddresses[0].id);
        select.dispatchEvent(new Event('change'));
      }
      var quoteTimer = null;
      function estimatePostage() {
        var scopeEl = $('#c-scope');
        var box = $('#postage-quote');
        if (!scopeEl || !box) return;
        var scope = scopeEl.value;
        var previousQuote = state.postageQuote;
        state.postageQuote = null;
        if (!scope) {
          box.className = 'postage-quote';
          box.textContent = '选择国内/国际后估算邮资。';
          return;
        }
        var raw = (state.newQso && state.newQso.raw) || {};
        var country = form.elements.country.value.trim()
          || (state.newQso && (state.newQso.country || state.newQso.dxcc_name)) || '';
        var dxcc = (state.newQso && (state.newQso.dxcc || state.newQso.dxcc_name))
          || raw.dxcc || raw.dxcc_id || raw.dxccid || raw.dxcc_name || raw.country || '';
        var transport = $('#c-transport').value;
        if (scope === 'international' && !transport) {
          transport = 'air';
          $('#c-transport').value = 'air';
        }
        api('postage.quote', { method: 'POST', body: {
          scope: scope,
          transport: transport,
          mail_type: $('#c-mailtype').value,
          receipt: $('#c-receipt').checked,
          weight_g: Number($('#c-weight').value) || 20,
          country: country,
          dxcc: dxcc
        } }).then(function (q) {
          state.postageQuote = q;
          var html = '<div class="postage-amount">' + esc(money(q.amount_cents)) + ' <span class="muted small">' + esc(q.provider_name) + ' · ' + esc(q.group_name || '') + '</span></div>';
          html += '<div class="postage-lines">' + (q.breakdown || []).map(function (b) {
            return '<span>' + esc(b.label) + ' ' + esc(money(b.cents)) + '</span>';
          }).join('') + '</div>';
          if (q.matched_by === 'default') html += '<div class="hint">未在名单中匹配到具体分组，按默认组（' + esc(q.group_name || '') + '）计算；可在设置里补充国家名单或 dxcc_countries。</div>';
          html += '<div class="hint">' + esc(q.note || '') + '</div>';
          box.innerHTML = html;
          box.className = 'postage-quote has-result';
          var cost = $('#c-cost');
          if (!cost.value || Number(cost.value) === 0 || (previousQuote && Number(cost.value) === previousQuote.amount_cents)) {
            cost.value = String(q.amount_cents);
          }
        }).catch(function (err) {
          box.className = 'postage-quote has-error';
          box.textContent = '邮资估算失败：' + err.message;
        });
      }
      function scheduleQuote() {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(estimatePostage, 260);
      }
      ['#c-scope', '#c-transport', '#c-mailtype', '#c-receipt', '#c-weight'].forEach(function (sel) {
        var el = $(sel); if (el) el.addEventListener('change', scheduleQuote);
      });
      var weightInput = $('#c-weight');
      if (weightInput) weightInput.addEventListener('input', scheduleQuote);
      if (form.elements.country) form.elements.country.addEventListener('change', function () { autoScopeFromCountry(); scheduleQuote(); });
      select.addEventListener('change', scheduleQuote);
      autoScopeFromCountry();
      scheduleQuote();
      $('#create-card').addEventListener('click', function () {
        var btn = this;
        if (!$('#c-scope').value) {
          toast('请选择国内 / 国际', 'warn');
          return;
        }
        btn.disabled = true;
        var body = {
          qsos: state.newQsos.length ? state.newQsos : [state.newQso],
          multi_qso: selectedCardMode() === 'multi_qso',
          same_envelope: selectedCardMode() === 'same_envelope' && state.newQsos.length > 1,
          method: $('#c-method').value,
          mail_scope: $('#c-scope').value,
          mail_type: $('#c-mailtype').value,
          transport: $('#c-transport').value,
          receipt: $('#c-receipt').checked,
          weight_g: Number($('#c-weight').value) || 20,
          postage_cents: state.postageQuote ? state.postageQuote.amount_cents : 0,
          postage_group: state.postageQuote ? (state.postageQuote.group_name || state.postageQuote.group || '') : '',
          postage_provider: state.postageQuote ? state.postageQuote.provider : '',
          cost_cents: Number($('#c-cost').value) || (state.postageQuote ? state.postageQuote.amount_cents : 0),
          notes: $('#c-notes').value.trim(),
          print_kinds: [],
          create_print: false
        };
        if ($('#p-dest') && $('#p-dest').checked) body.print_kinds.push('dest');
        if ($('#p-from') && $('#p-from').checked) body.print_kinds.push('from');
        if ($('#p-reply') && $('#p-reply').checked) body.print_kinds.push('reply');
        body.create_print = body.print_kinds.length > 0;
        var envMode = printMode === 'envelope' && $('#create-envelope-enabled') && $('#create-envelope-enabled').checked;
        var qslMode = $('#p-qsl') && $('#p-qsl').checked;
        if (envMode) {
          body.create_envelope = true;
          body.envelope_profile = $('#create-envelope-profile') ? $('#create-envelope-profile').value : '';
          body.envelope_sase = !!($('#create-envelope-sase') && $('#create-envelope-sase').checked);
          body.envelope_note = $('#create-envelope-note') ? $('#create-envelope-note').value : '';
        }
        if (qslMode) {
          body.print_qsl = true;
          body.qsl_template = $('#p-qsl-template') ? $('#p-qsl-template').value : '';
        }
        if (qslMode && $('#p-qsl-manual') && $('#p-qsl-manual').checked) body.qsl_manual = true;
        var addrId = Number(select.value);
        if (addrId > 0) {
          body.address_id = addrId;
        } else {
          if (!form.elements.addr1.value.trim() && !form.elements.country.value.trim()) {
            toast('请至少填写地址行 1 或国家', 'warn');
            btn.disabled = false;
            return;
          }
          body.address = {
            callsign: qso.call,
            name: form.elements.name.value.trim(),
            addr1: form.elements.addr1.value.trim(),
            addr2: form.elements.addr2.value.trim(),
            addr3: form.elements.addr3.value.trim(),
            addr4: form.elements.addr4.value.trim(),
            country: form.elements.country.value.trim(),
            phone: form.elements.phone.value.trim(),
            qsl_via: form.elements.qsl_via.value.trim(),
            verified: form.elements.verified.checked
          };
        }
        if (body.mail_scope === 'domestic' && body.mail_type === 'registered' && form.elements.phone && !form.elements.phone.value.trim()) {
          toast('国内挂号需要填写收件人手机号', 'warn');
          btn.disabled = false;
          return;
        }
        api('cards.out.create', { method: 'POST', body: body }).then(function (result) {
          var card = result.cards[0];
          var job = result.print_job;
          $('#create-result').innerHTML =
            '<div class="alert alert-info"><strong>已创建 ' + result.cards.length + ' 张发卡</strong>（' + (result.same_envelope ? '同信封 · ' : '') + '批次 ' + esc(result.batch_id) + '）</div>' +
            '<div class="form-actions">' +
              (job ? '<button class="btn btn-primary" type="button" id="open-print">打开打印页</button>' : '<span class="muted small">未生成打印任务，可在发卡详情选择「打印」</span>') +
              (result.qsl_job ? '<button class="btn" type="button" id="open-qsl-print">打开 QSL 卡打印页</button>' : '') +
              (result.envelope_job ? '<button class="btn" type="button" id="open-envelope-print">打开信封打印页</button>' : '') +
              '<button class="btn" type="button" id="mark-sent-now">确认已寄出</button>' +
              '<a class="btn" href="#/out">返回发卡列表</a>' +
            '</div>' + (result.qsl_warning ? '<div class="alert alert-warn">QSL 卡任务未生成：' + esc(result.qsl_warning) + '</div>' : '') +
              (result.envelope_warning ? '<div class="alert alert-warn">信封任务未生成：' + esc(result.envelope_warning) + '</div>' : '');
          if (job) $('#open-print').addEventListener('click', function () { openPrint(job.id); });
          if (result.qsl_job) $('#open-qsl-print').addEventListener('click', function () { openPrint(result.qsl_job.id, 'qsl_card'); });
          if (result.envelope_job) $('#open-envelope-print').addEventListener('click', function () { openPrint(result.envelope_job.id, 'envelope'); });
          $('#mark-sent-now').addEventListener('click', function () { sentModal(card.id); });
          toast('发卡已创建');
        }).catch(function (err) {
          $('#create-result').innerHTML = '<div class="alert alert-error">' + esc(err.message) +
            (err.code === 'address_required' ? '（请填写地址）' : '') + '</div>';
        }).finally(function () { btn.disabled = false; });
      });
    }).catch(function (err) {
      view.innerHTML = '<div class="alert alert-error">' + esc(err.message) + '</div>';
    });
  }


