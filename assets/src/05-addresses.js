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

