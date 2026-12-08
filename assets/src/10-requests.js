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
