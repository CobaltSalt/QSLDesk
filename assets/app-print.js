'use strict';
  // --------------------------------------------------------------- print
  function renderPrint(token) {
    spinner('读取打印队列…');
    api('print.jobs', { params: { limit: 25, offset: (state.printPage - 1) * 25, include_printed: state.printShowPrinted ? 1 : '', q: state.printQuery || '', sort: state.printSort || 'qsl_first' } }).then(function (data) {
      if (token !== state.renderToken) return;
      var selected = {};
      var lastGroup = '';
      var groupNames = { qsl_card: 'QSL 类', eb_card: 'QSL 类', postcard: 'QSL 类', envelope: '信封', labels: '标签' };
      var rows = data.items.length ? data.items.map(function (job) {
        var group = groupNames[job.mode] || '其他';
        var groupHead = group !== lastGroup ? '<tr class="print-group-row"><td colspan="7">' + esc(group) + '</td></tr>' : '';
        lastGroup = group;
        return groupHead + '<tr>' +
          '<td><input type="checkbox" data-print-select value="' + job.id + '" aria-label="选择任务 #' + job.id + '"></td>' +
          '<td class="mono">#' + (job.queue_no || (job.id)) + '</td>' +
          '<td><span class="call">' + esc(job.first_call || '—') + '</span><div class="sub">' + (job.mode === 'envelope' ? '信封 · ' + esc(job.envelope_name || '') + (Number(job.envelope_count) > 1 ? ' · ' + job.envelope_count + ' 封' : '') + (job.sase ? ' · SASE' : '') : (job.mode === 'qsl_card' ? 'QSL 卡 · ' + job.qsl_count + ' 张' : (job.mode === 'eb_card' ? 'EyeBall 卡 · ' + job.eb_count + ' 张' : (job.mode === 'postcard' ? '明信片' : ('标签 · ' + esc(job.label_profile_name || '默认') + ' · ' + job.label_count + ' 张'))))) + '</div>' + (job.missing_return_address ? '<div class="sub" style="color:var(--amber)">回邮地址为空，请重新打印</div>' : '') + '</td>' +
          '<td>' + (job.status === 'printed' ? '<span class="badge badge-replied">已打印</span>' : '<span class="badge badge-draft">待打印</span>') + '</td>' +
          '<td class="nowrap">' + timeText(job.created_at) + '</td>' +
          '<td class="nowrap">' + dateText(job.printed_at) + '</td>' +
          '<td><div class="row-actions">' +
            '<button class="btn btn-sm btn-primary" type="button" data-action="job-open" data-id="' + job.id + '" data-mode="' + esc(job.mode || 'labels') + '">打开打印页</button>' +
            (canWrite() ? '<button class="btn btn-sm" type="button" data-action="job-reprint" data-id="' + job.id + '">重打</button>' : '') +
            (canWrite() && job.status !== 'printed' ? '<button class="btn btn-sm" type="button" data-action="job-mark" data-id="' + job.id + '">确认已打印</button>' +
              '<button class="btn btn-sm btn-danger" type="button" data-action="job-cancel" data-id="' + job.id + '">删除</button>' : '') +
          '</div></td></tr>';
      }).join('') : '<tr><td colspan="7"><div class="empty"><strong>打印队列为空</strong>新建发卡时勾选标签可生成打印任务。</div></td></tr>';
      view.innerHTML =
        '<div class="page-head"><div><p>任务只保存标签数据；实际打印由浏览器完成。默认只显示待打印任务。</p></div>' +
        '<div class="right">' +
          '<select id="print-sort" class="select-inline" aria-label="打印队列排序">' +
            [['qsl_first', 'QSL 优先'], ['envelope_first', '信封优先'], ['time_asc', '最早创建'], ['time_desc', '最新创建']].map(function (o) {
              return '<option value="' + o[0] + '" ' + ((state.printSort || 'qsl_first') === o[0] ? 'selected' : '') + '>' + o[1] + '</option>';
            }).join('') + '</select>' +
          '<button class="print-state-toggle ' + (state.printShowPrinted ? 'active' : '') + '" type="button" id="print-show-printed" aria-pressed="' + (state.printShowPrinted ? 'true' : 'false') + '"><span class="dot"></span><span>显示已打印</span><b>' + (state.printShowPrinted ? '开' : '关') + '</b></button>' +
          '<button class="btn" type="button" id="print-batch-open" disabled>打印选中</button>' +
          (canWrite() ? '<button class="btn" type="button" id="print-batch-delete" disabled>删除选中</button>' : '') +
          '<a class="btn" href="#/guide">打印指南</a>' +
        '</div></div>' +
        '<div class="note" style="margin-bottom:14px">打开打印页后，页面按任务实际尺寸排版：标签任务使用所选标签规格，信封任务使用信封规格。请在浏览器选择 <strong>100%（实际大小）</strong>、<strong>无页边距</strong>，并在打印机驱动中选择与任务一致的纸张尺寸。' +
          '标签打印偏移：<strong>X ' + (Number(data.print_offset_x_mm) >= 0 ? '+' : '') + Number(data.print_offset_x_mm || 0) + ' mm / Y ' + (Number(data.print_offset_y_mm) >= 0 ? '+' : '') + Number(data.print_offset_y_mm || 0) + ' mm</strong>。' +
          '打印机由浏览器调用；服务器不连接打印机，也不需要 CUPS 或 USB 权限。</div>' +
        (state.printQuery ? '<div class="print-search-note">搜索结果包含已打印任务。</div>' : '') +
        '<div class="request-toolbar"><div class="request-search"><input id="print-search" type="search" placeholder="搜索呼号、QSO 呼号或任务编号" value="' + esc(state.printQuery || '') + '"><button class="btn btn-sm" type="button" id="print-search-btn">搜索</button><button class="btn btn-sm" type="button" id="print-search-clear">清空</button></div></div>' +
        '<div class="panel"><div class="table-wrap"><table><thead><tr><th style="width:34px"><input type="checkbox" id="print-select-all" aria-label="全选"></th><th>任务</th><th>内容</th><th>状态</th><th>创建</th><th>打印完成</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>' + pager(data.total, state.printPage, 25, 'print') + '</div>';
      $$('[data-page-kind="print"]').forEach(function (b) { b.addEventListener('click', function () { if (b.disabled) return; state.printPage = Number(b.dataset.page); renderPrint(++state.renderToken); }); });
      var showPrinted = $('#print-show-printed');
      if (showPrinted) showPrinted.addEventListener('click', function () { state.printShowPrinted = !state.printShowPrinted; state.printPage = 1; renderPrint(++state.renderToken); });
      var printSort = $('#print-sort');
      if (printSort) printSort.addEventListener('change', function () { state.printSort = printSort.value; state.printPage = 1; renderPrint(++state.renderToken); });
      var printSearch = $('#print-search');
      function printDoSearch() { state.printQuery = printSearch.value.trim(); state.printPage = 1; renderPrint(++state.renderToken); }
      if (printSearch) {
        printSearch.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); printDoSearch(); } });
      }
      var printSearchBtn = $('#print-search-btn');
      if (printSearchBtn) printSearchBtn.addEventListener('click', printDoSearch);
      var printSearchClear = $('#print-search-clear');
      if (printSearchClear) printSearchClear.addEventListener('click', function () { state.printQuery = ''; state.printPage = 1; renderPrint(++state.renderToken); });
      function selectedIds() {
        return Object.keys(selected).filter(function (id) { return selected[id]; });
      }
      function refreshSelection() {
        var count = selectedIds().length;
        var button = $('#print-batch-delete');
        if (button) {
          button.disabled = count === 0;
          button.textContent = count ? ('删除选中（' + count + '）') : '删除选中';
        }
        var openButton = $('#print-batch-open');
        if (openButton) {
          openButton.disabled = count === 0;
          openButton.textContent = count ? ('打印选中（' + count + '）') : '打印选中';
        }
        var all = $('#print-select-all');
        if (all) all.checked = count > 0 && count === data.items.length;
      }
      $$('[data-print-select]').forEach(function (box) {
        box.addEventListener('change', function () {
          selected[box.value] = box.checked;
          refreshSelection();
        });
      });
      var selectAll = $('#print-select-all');
      if (selectAll) selectAll.addEventListener('change', function () {
        $$('[data-print-select]').forEach(function (box) {
          box.checked = selectAll.checked;
          selected[box.value] = selectAll.checked;
        });
        refreshSelection();
      });
      var openButton = $('#print-batch-open');
      if (openButton) openButton.addEventListener('click', function () {
        var ids = selectedIds();
        if (!ids.length) return;
        window.open('print_batch.php?ids=' + encodeURIComponent(ids.join(',')), '_blank');
      });
      var deleteButton = $('#print-batch-delete');
      if (deleteButton) deleteButton.addEventListener('click', function () {
        var ids = selectedIds();
        if (!ids.length || !confirm('删除选中的 ' + ids.length + ' 个打印任务？')) return;
        api('print.jobs.delete', { method: 'POST', body: { ids: ids } }).then(function (r) {
          toast('已删除 ' + r.deleted + ' 个打印任务');
          renderPrint(++state.renderToken);
        }).catch(fail);
      });
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

  // ------------------------------------------------------------- batches
  function batchStatusBadge(batch) {
    return batch.status === 'submitted'
      ? '<span class="badge badge-replied">已交寄</span>'
      : '<span class="badge badge-printed">待交寄</span>';
  }

  function renderBatches(token) {
    spinner('读取交寄批次…');
    api('batches.list', { params: { limit: 25, offset: (state.batchPage - 1) * 25 } }).then(function (data) {
      if (token !== state.renderToken) return;
      var rows = data.items.length ? data.items.map(function (b) {
        return '<tr>' +
          '<td><span class="mono">' + esc(b.code) + '</span><div class="sub">' + esc(b.title || '—') + '</div></td>' +
          '<td>' + esc(b.card_count) + ' 张</td>' +
          '<td>' + batchStatusBadge(b) + '</td>' +
          '<td class="nowrap">' + timeText(b.created_at) + '</td>' +
          '<td><div class="row-actions">' +
            '<a class="btn btn-sm btn-primary" href="batch.php?id=' + b.id + '" target="_blank">汇总单</a>' +
            (canWrite() && b.status === 'open' ? '<button class="btn btn-sm" type="button" data-action="batch-record" data-id="' + b.id + '">交寄登记</button>' : '') +
            (canWrite() && b.status === 'open' ? '<button class="btn btn-sm btn-danger" type="button" data-action="batch-delete" data-id="' + b.id + '">删除</button>' : '') +
          '</div></td></tr>';
      }).join('') : '<tr><td colspan="5"><div class="empty"><strong>还没有交寄批次</strong>把已打印、准备交寄的卡选成一批，生成汇总单。</div></td></tr>';
      view.innerHTML =
        '<div class="page-head"><div><p>把已打印的卡组成批次，生成可打印的邮局汇总单</p></div>' +
          '<div class="right">' + (canWrite() ? '<button class="btn btn-primary" type="button" id="batch-new">＋ 新建交寄批次</button>' : '') + '</div></div>' +
        (state.printQuery ? '<div class="print-search-note">搜索结果包含已打印任务。</div>' : '') +
        '<div class="request-toolbar"><div class="request-search"><input id="print-search" type="search" placeholder="搜索呼号、QSO 呼号或任务编号" value="' + esc(state.printQuery || '') + '"><button class="btn btn-sm" type="button" id="print-search-btn">搜索</button><button class="btn btn-sm" type="button" id="print-search-clear">清空</button></div></div>' +
        '<div class="panel"><div class="table-wrap"><table><thead><tr><th>批次</th><th>卡片</th><th>状态</th><th>创建</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>' + pager(data.total, state.batchPage, 25, 'batch') + '</div>';
      $$('[data-page-kind="batch"]').forEach(function (b) { b.addEventListener('click', function () { if (b.disabled) return; state.batchPage = Number(b.dataset.page); renderBatches(++state.renderToken); }); });
      if ($('#batch-new')) $('#batch-new').addEventListener('click', batchCreateModal);
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

  function batchCreateModal() {
    api('cards.out.list', { params: { limit: 300 } }).then(function (data) {
      var cards = (data.items || []).filter(function (c) {
        return c.status === 'printed';
      });
      var body = cards.length
        ? '<div class="field" style="margin-bottom:10px"><label class="field-label">批次名称</label><input id="batch-title" type="text" placeholder="例如 2026-11-21 邮局交寄"></div>' +
          '<div class="field" style="margin-bottom:10px"><label class="field-label">备注</label><input id="batch-note" type="text" placeholder="可选"></div>' +
          '<div class="toolbar" style="margin-bottom:8px"><button class="btn btn-sm" type="button" id="batch-select-all">全选</button><span class="muted small" id="batch-count">已选 0 张</span></div>' +
          '<div class="qso-list" style="max-height:45vh;overflow:auto">' + cards.map(function (c) {
            return '<label class="qso-option"><input type="checkbox" name="batch-card" value="' + c.id + '">' +
              '<div class="grow"><span class="call">' + esc(c.qso_call) + '</span> <span class="meta">' + esc(qsoLabel(c)) + '</span>' +
              '<div class="sub">' + esc([c.mail_scope_text, c.transport_text, c.mail_type_text, c.receipt ? '回执' : ''].filter(Boolean).join(' · ') || '—') + ' · ' + esc(c.status_text) + '</div></div>' +
              '<span class="chip">#' + c.id + '</span></label>';
          }).join('') + '</div>'
        : '<div class="alert alert-info">没有已打印、可交寄的卡。请先在打印队列确认打印。</div>';
      openModal('新建交寄批次', body, {
        wide: true,
        foot: cards.length
          ? '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="batch-save" disabled>生成汇总单</button>'
          : '<button class="btn" type="button" data-close="1">关闭</button>'
      });
      var save = $('#batch-save');
      function syncBatchSelection() {
        var selected = $$('input[name="batch-card"]:checked').length;
        if (save) save.disabled = selected === 0;
        var count = $('#batch-count');
        if (count) count.textContent = '已选 ' + selected + ' 张';
      }
      $$('input[name="batch-card"]').forEach(function (input) { input.addEventListener('change', syncBatchSelection); });
      var selectAll = $('#batch-select-all');
      if (selectAll) selectAll.addEventListener('click', function () {
        var boxes = $$('input[name="batch-card"]');
        var all = boxes.length > 0 && boxes.every(function (b) { return b.checked; });
        boxes.forEach(function (b) { b.checked = !all; });
        selectAll.textContent = all ? '全选' : '取消全选';
        syncBatchSelection();
      });
      if (save) save.addEventListener('click', function () {
        var ids = $$('input[name="batch-card"]:checked').map(function (i) { return Number(i.value); });
        if (!ids.length) { toast('至少选择一张卡', 'warn'); return; }
        save.disabled = true;
        api('batches.create', { method: 'POST', body: {
          card_ids: ids,
          title: $('#batch-title').value.trim(),
          note: $('#batch-note').value.trim()
        } }).then(function (b) {
          closeModal();
          toast('已创建批次 ' + b.code);
          window.location.href = 'batch.php?id=' + b.id;
        }).catch(function (err) { save.disabled = false; fail(err); });
      });
    }).catch(fail);
  }

  function batchRecordModal(id) {
    api('batches.get', { params: { id: id } }).then(function (batch) {
      var groups = {};
      (batch.cards || []).forEach(function (card) {
        var key = (card.same_envelope && card.batch_id) ? ('E:' + card.batch_id) : ('C:' + card.id);
        if (!groups[key]) groups[key] = [];
        groups[key].push(card);
      });
      var groupList = Object.keys(groups).map(function (key, index) {
        var cards = groups[key];
        var first = cards[0];
        var label = cards.length > 1 ? ('同信封 · ' + cards.length + ' 张') : '单卡';
        return '<div class="panel" style="margin-top:10px"><div class="panel-head" style="padding:10px 12px"><h2>#' + (index + 1) + ' · ' + esc(label) + '</h2><span class="muted">' +
          esc(cards.map(function (c) { return c.qso_call + ' #' + c.qso_ref; }).join(' / ')) + '</span></div><div class="panel-body" style="padding:12px">' +
          '<div class="field"><label class="field-label">物流编码</label><input data-group-tracking="' + esc(key) + '" type="text" value="' + esc(first.tracking_no || '') + '" placeholder="邮局回来后再登记，可留空"' + (index === 0 ? ' autofocus' : '') + '></div>' +
          '<input type="hidden" data-group-cards="' + esc(key) + '" value="' + esc(cards.map(function (c) { return c.id; }).join(',')) + '">' +
          '</div></div>';
      }).join('');
      openModal('交寄登记 · ' + batch.code,
        '<div class="alert alert-info">从邮局回来后，在这里登记每个信封的物流编码，并确认整批寄出；会自动把 Wavelog 的 qsl_sent 改为 Y。</div>' +
        '<div class="form-grid"><div class="field"><label class="field-label">寄出日期</label><input id="batch-sent-date" type="date" value="' + boot.today + '"></div></div>' +
        groupList,
        { wide: true, foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="batch-record-save">登记并确认寄出</button>' }
      );
      $('#batch-record-save').addEventListener('click', function () {
        var btn = this; btn.disabled = true;
        var payload = [];
        $$('[data-group-cards]').forEach(function (hidden) {
          var key = hidden.dataset.groupCards;
          var input = document.querySelector('[data-group-tracking="' + key + '"]');
          payload.push({
            card_ids: hidden.value.split(',').filter(Boolean).map(Number),
            tracking_no: input ? input.value.trim() : ''
          });
        });
        api('batches.record', { method: 'POST', body: {
          id: id,
          sent_at: $('#batch-sent-date').value,
          groups: payload
        } }).then(function (r) {
          closeModal();
          toast('已登记 ' + r.batch.cards.length + ' 张卡并确认寄出' + (r.warnings && r.warnings.length ? '，部分 Wavelog 同步失败' : ''));
          renderBatches(++state.renderToken);
        }).catch(function (err) { btn.disabled = false; fail(err); });
      });
    }).catch(fail);
  }


