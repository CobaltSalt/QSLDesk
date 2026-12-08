'use strict';
  // ------------------------------------------------------------ settings
  function labelProfileRowHtml(key, p) {
    var prefix = 'lp_' + key + '_';
    return '<div class="panel label-profile-row" data-key="' + esc(key) + '" style="margin:10px 0">' +
      '<div class="panel-head" style="padding:9px 12px"><h3 style="font-size:13px;margin:0">' + esc(p.name || key) + '</h3>' +
        '<button class="btn btn-sm btn-danger" type="button" data-label-profile-delete="1">删除</button></div>' +
      '<div class="panel-body form-grid" style="padding:10px 12px">' +
        '<div class="field"><label class="field-label">名称</label><input name="' + prefix + 'name" type="text" value="' + esc(p.name || '') + '"></div>' +
        '<div class="field"><label class="field-label">宽（mm）</label><input name="' + prefix + 'width_mm" type="number" min="20" max="150" step="0.1" value="' + esc(p.width_mm) + '"></div>' +
        '<div class="field"><label class="field-label">高（mm）</label><input name="' + prefix + 'height_mm" type="number" min="15" max="150" step="0.1" value="' + esc(p.height_mm) + '"></div>' +
        '<div class="field"><label class="field-label">DPI</label><input name="' + prefix + 'dpi" type="number" min="100" max="600" value="' + esc(p.dpi) + '"></div>' +
        '<div class="field span-2"><label class="field-label">打印机备注</label><input name="' + prefix + 'printer" type="text" value="' + esc(p.printer || '') + '" placeholder="例如标签打印机 / 激光打印机"></div>' +
      '</div></div>';
  }

  function refreshLabelProfileOptions() {
    var select = $('#label-default');
    if (!select) return;
    var current = select.value;
    var keys = $$('.label-profile-row').map(function (row) {
      return { key: row.dataset.key, name: $('input[name$="_name"]', row) ? $('input[name$="_name"]', row).value : row.dataset.key };
    });
    select.innerHTML = keys.map(function (item) {
      return '<option value="' + esc(item.key) + '">' + esc(item.name || item.key) + '</option>';
    }).join('');
    if (keys.some(function (item) { return item.key === current; })) select.value = current;
  }

  function updatePrintMode() {
    var select = $('#print-mode-select');
    if (!select) return;
    var envelope = select.value === 'envelope';
    $$('.print-labels-settings').forEach(function (el) { el.style.display = envelope ? 'none' : ''; });
    $$('.print-envelope-settings').forEach(function (el) { el.style.display = envelope ? '' : 'none'; });
  }

  function compressUploadImage(file) {
    if (!file || !/^image\//.test(String(file.type || '')) || file.size <= 900 * 1024) return Promise.resolve(file);
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        try {
          var max = 2400;
          var scale = Math.min(1, max / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
          var canvas = document.createElement('canvas');
          canvas.width = Math.max(1, Math.round((img.naturalWidth || 1) * scale));
          canvas.height = Math.max(1, Math.round((img.naturalHeight || 1) * scale));
          canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
          canvas.toBlob(function (blob) {
            URL.revokeObjectURL(url);
            if (!blob) { resolve(file); return; }
            resolve(new File([blob], String(file.name || 'image').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
          }, 'image/jpeg', 0.86);
        } catch (e) { URL.revokeObjectURL(url); resolve(file); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  function publicFaceTemplateOptions(kind, data, selected) {
    var list = (kind === 'eyeball' ? (data.eb && data.eb.templates || []) : (data.qsl && data.qsl.templates || []));
    return list.filter(function (t) { return t.configured; }).map(function (t) {
      return '<option value="' + esc(t.id) + '" ' + (String(t.id) === String(selected || '') ? 'selected' : '') + '>' + esc(t.name || t.id) + '</option>';
    }).join('');
  }
  function qslTemplateCardHtml(kind, t, data) {
    var isEb = kind === 'eb';
    var defaultId = isEb ? (data.eb && data.eb.default) : (data.qsl && data.qsl.default);
    var editHref = isEb ? ('qsl_template.php?kind=eb&id=' + encodeURIComponent(t.id)) : ('qsl_template.php?id=' + encodeURIComponent(t.id));
    var deleteAction = isEb ? 'eb-template-delete' : 'qsl-template-delete';
    return '<div class="qsl-template-card"><div class="qsl-template-thumb back"><span class="side-label">' + (t.configured ? '卡背版式' : '未配置') + '</span>' +
      (t.configured ? '<img loading="lazy" src="' + esc(t.image_url) + '" alt="">' : '<span>未上传卡背</span>') + '</div>' +
      '<div class="grow"><strong>' + esc(t.name) + '</strong><div class="sub">' + esc(String(t.width_mm)) + ' × ' + esc(String(t.height_mm)) + ' mm' +
      (t.multi_qso ? ' · 多 QSO ×' + Number(t.qso_count) : '') + (String(defaultId || '') === String(t.id) ? ' · 默认' : '') + '</div></div>' +
      (data.can_write ? '<div class="row-actions"><a class="btn btn-sm" href="' + editHref + '" target="_blank" rel="noopener">编辑</a><button class="btn btn-sm btn-danger" type="button" data-action="' + deleteAction + '" data-id="' + esc(t.id) + '">删除</button></div>' : '') +
      '</div>';
  }
  function publicFaceRowHtml(kind, face, data) {
    var isPostcard = kind === 'postcard';
    return '<div class="public-face-card" data-public-face-row data-face-kind="' + esc(kind) + '" data-face-id="' + esc(face.id || '') + '">' +
      '<div class="public-face-card-head"><input data-public-face-name type="text" maxlength="80" value="' + esc(face.name || '') + '" placeholder="公开卡面名称"><button class="btn btn-sm btn-danger" type="button" data-public-face-delete>删除</button></div>' +
      '<div class="public-face-card-body"><div class="public-face-media' + (isPostcard ? ' is-postcard' : '') + '">' +
        '<div class="public-face-media-item"><span class="public-face-label">卡面图片（正面）</span><span class="public-face-thumb">' + (face.image_url ? '<img src="' + esc(face.image_url) + '" alt="">' : '<span>未上传</span>') + '</span><label class="btn btn-sm">上传卡面<input type="file" data-public-face-upload accept="image/jpeg,image/png,image/webp" hidden></label><input type="hidden" data-public-face-image value="' + esc(face.image || '') + '"></div>' +
        (isPostcard ? '<div class="public-face-media-item"><span class="public-face-label">卡背图片（背面）</span><span class="public-face-thumb public-face-back-thumb">' + (face.back_image_url ? '<img src="' + esc(face.back_image_url) + '" alt="">' : '<span>未上传</span>') + '</span><label class="btn btn-sm">上传卡背<input type="file" data-public-face-back-upload accept="image/jpeg,image/png,image/webp" hidden></label><input type="hidden" data-public-face-back-image value="' + esc(face.back_image || '') + '">' + (face.id ? '<a class="btn btn-sm" href="postcard_preview.php?face=' + encodeURIComponent(face.id) + '" target="_blank" rel="noopener">预览正反面</a>' : '<span class="hint">保存后可预览</span>') + '</div>' : '') +
      '</div><div class="public-face-settings">' +
        (kind === 'postcard'
          ? '<div class="postcard-template-note"><strong>明信片文字模板</strong><div class="hint">' + esc(data.postcard_template ? (String(data.postcard_template.width_mm) + ' × ' + String(data.postcard_template.height_mm) + ' mm · 正文 ' + String(data.postcard_template.font_size) + ' pt') : '尚未建立') + '</div><a class="btn btn-sm" href="postcard_template.php" target="_blank" rel="noopener">编辑文字模板</a></div>'
          : '<label>卡背模板<select data-public-face-template>' + publicFaceTemplateOptions(kind, data, face.template_id) + '</select><span class="hint">用于实际打印卡背。</span></label>') +
        (isPostcard ? '<label>版式<select data-public-face-orientation><option value="landscape" ' + (String(face.orientation || 'landscape') === 'landscape' ? 'selected' : '') + '>横版</option><option value="portrait" ' + (String(face.orientation || '') === 'portrait' ? 'selected' : '') + '>竖版</option></select><span class="hint">决定明信片打印方向；竖版会交换宽高。</span></label>' : '') +
        '<div class="public-face-stock">当前库存 <strong>' + esc(face.stock == null ? 5 : face.stock) + '</strong> 张<span class="hint">在「库存与卡面」中补货或调整</span></div><input type="hidden" data-public-face-stock value="' + esc(face.stock == null ? 5 : face.stock) + '"><input type="hidden" data-public-face-low-stock value="' + esc(face.low_stock == null ? 2 : face.low_stock) + '">' +
        '<label class="check"><input type="checkbox" data-public-face-satellite ' + (face.satellite_only ? 'checked' : '') + '> 仅卫星 QSO</label>' +
      '</div></div></div>';
  }
  function collectPublicFaces() {
    return $$('[data-public-face-row]').map(function (row) {
      return {
        id: row.dataset.faceId || '',
        kind: row.dataset.faceKind,
        name: $('[data-public-face-name]', row) ? $('[data-public-face-name]', row).value.trim() : '',
        template_id: $('[data-public-face-template]', row) ? $('[data-public-face-template]', row).value : '',
        image: $('[data-public-face-image]', row) ? $('[data-public-face-image]', row).value : '',
        back_image: $('[data-public-face-back-image]', row) ? $('[data-public-face-back-image]', row).value : '',
        orientation: $('[data-public-face-orientation]', row) ? $('[data-public-face-orientation]', row).value : (row.dataset.faceKind === 'postcard' ? 'landscape' : ''),
        satellite_only: $('[data-public-face-satellite]', row) ? $('[data-public-face-satellite]', row).checked : false,
        stock: $('[data-public-face-stock]', row) ? Number($('[data-public-face-stock]', row).value) : 5,
        low_stock: $('[data-public-face-low-stock]', row) ? Number($('[data-public-face-low-stock]', row).value) : 2
      };
    });
  }

  function inventoryPanelHtml(inv) {
    var items = inv.items || [], logs = inv.logs || [], canWrite = !!inv.can_write;
    var kindName = { qsl: 'QSL', eyeball: 'EyeBall', postcard: '明信片' };
    var reasonName = { restock: '补货', consume: '出库', correction: '盘点校正', gift: '赠卡', damage: '损耗', other: '其他', request_approved: '申请扣减' };
    if (!items.length) {
      return '<div class="empty small">还没有公开卡面。先在「公开申请」中添加卡面，库存会显示在这里。</div>';
    }
    var low = Number(inv.low_count || 0);
    var html = '<div class="inventory-summary"><div><span>库存条目</span><strong>' + items.length + '</strong></div><div><span>低库存</span><strong class="' + (low ? 'danger-text' : '') + '">' + low + '</strong></div><div><span>记录</span><strong>' + logs.length + '</strong></div></div>';
    if (low) html += '<div class="alert alert-warn">有 ' + low + ' 个卡面达到或低于低库存阈值，请及时补货。</div>';
    html += '<div class="inventory-tabs"><button type="button" class="' + (state.inventoryTab === 'logs' ? '' : 'active') + '" data-inv-tab="items">库存</button><button type="button" class="' + (state.inventoryTab === 'logs' ? 'active' : '') + '" data-inv-tab="logs">变动记录</button></div>';
    html += '<section data-inv-panel="items"' + (state.inventoryTab === 'logs' ? ' hidden' : '') + '><div class="table-wrap"><table class="inventory-table"><thead><tr><th>卡面</th><th>类型</th><th>库存</th><th>阈值</th><th>操作</th></tr></thead><tbody>';
    items.forEach(function (item) {
      var threshold = Number(item.low_stock == null ? 2 : item.low_stock);
      html += '<tr' + (item.is_low ? ' class="row-low"' : '') + '><td><div class="inventory-name"><span class="inventory-thumb">' + (item.image_url ? '<img src="' + esc(item.image_url) + '" alt="">' : '<span>—</span>') + '</span><div><strong>' + esc(item.name || '未命名卡面') + '</strong>' + (item.is_low ? '<div class="inventory-low">低库存</div>' : '') + '</div></div></td><td>' + esc(kindName[item.kind] || item.kind) + '</td><td><strong class="inventory-number">' + Number(item.stock) + '</strong> 张</td><td><div class="inventory-threshold"><input type="number" min="0" max="9999" value="' + threshold + '" data-inv-threshold><button class="btn btn-sm" type="button" data-inv-threshold-save data-id="' + esc(item.id) + '"' + (canWrite ? '' : ' disabled') + '>保存</button></div></td><td>';
      if (canWrite) {
        html += '<div class="inventory-actions"><button class="btn btn-sm" type="button" data-inv-quick data-id="' + esc(item.id) + '" data-delta="10">+10</button><button class="btn btn-sm" type="button" data-inv-quick data-id="' + esc(item.id) + '" data-delta="50">+50</button><button class="btn btn-sm btn-primary" type="button" data-inv-open data-id="' + esc(item.id) + '" data-name="' + esc(item.name || '未命名卡面') + '" data-stock="' + Number(item.stock) + '">调整</button></div>';
      } else {
        html += '<span class="muted small">只读</span>';
      }
      html += '</td></tr>';
    });
    html += '</tbody></table></div><div class="inventory-legend"><strong>操作含义</strong><span><b>+10 / +50</b> 快速补货</span><span><b>调整</b> 补货、出库、盘点校正、赠卡或损耗</span><span><b>阈值</b> 低于或等于时提示低库存</span></div></section>';
    html += '<section data-inv-panel="logs"' + (state.inventoryTab === 'logs' ? '' : ' hidden') + '>';
    if (!logs.length) {
      html += '<div class="empty small">还没有库存变动记录。</div>';
    } else {
      html += '<div class="table-wrap"><table><thead><tr><th>时间</th><th>卡面</th><th>变动</th><th>结余</th><th>原因</th><th>备注</th><th></th></tr></thead><tbody>' + logs.map(function (log) {
        var d = Number(log.delta);
        return '<tr><td class="mono small">' + esc(timeText(log.created_at)) + '</td><td>' + esc(log.face_name || '—') + '</td><td><strong class="' + (d > 0 ? 'success-text' : 'danger-text') + '">' + (d > 0 ? '+' : '') + d + '</strong></td><td>' + Number(log.stock_after) + '</td><td>' + esc(reasonName[log.reason] || log.reason || '—') + '</td><td class="muted small">' + esc(log.note || '—') + '</td><td>' + (canWrite ? '<button class="btn btn-sm btn-danger" type="button" data-inv-log-delete data-id="' + Number(log.id) + '">删除</button>' : '') + '</td></tr>';
      }).join('') + '</tbody></table></div>';
    }
    html += '</section>';
    return html;
  }

  function inventoryAdjustModal(id, name, stock) {
    openModal('调整库存 · ' + name,
      '<div class="form-grid"><div class="field span-2"><label class="field-label">当前库存</label><div class="inventory-modal-stock">' + Number(stock) + ' 张</div></div>' +
      '<div class="field"><label class="field-label">变动数量</label><input id="inv-modal-delta" type="number" min="-10000" max="10000" value="10"><div class="hint">正数增加，负数减少；盘点校正时填写实际差额。</div></div>' +
      '<div class="field"><label class="field-label">原因</label><select id="inv-modal-reason"><option value="restock">补货：增加可用库存</option><option value="consume">出库：手动减少已使用库存</option><option value="correction">盘点校正：按实际差额增减</option><option value="gift">赠卡：减少库存</option><option value="damage">损耗：减少库存</option><option value="other">其他：自定义</option></select></div>' +
      '<div class="field span-2"><label class="field-label">备注</label><input id="inv-modal-note" type="text" maxlength="300" placeholder="例如：2026 年春季补印"></div></div>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="inv-modal-save">确认调整</button>' }
    );
    $('#inv-modal-save').addEventListener('click', function () {
      var delta = Number($('#inv-modal-delta').value);
      if (!delta) { toast('请输入非 0 的变动数量'); return; }
      var btn = $('#inv-modal-save');
      btn.disabled = true;
      api('inventory.adjust', { method: 'POST', body: { face_id: id, delta: delta, reason: $('#inv-modal-reason').value, note: $('#inv-modal-note').value.trim() } })
        .then(function () { closeModal(); toast('库存已调整'); state.settingsTab = 'inventory'; renderSettings(++state.renderToken); })
        .catch(function (err) { btn.disabled = false; fail(err); });
    });
  }

  function renderSettings(token) {
    spinner('读取设置…');
    api('settings.get').then(function (data) {
      if (token !== state.renderToken) return;
      var s = data.settings;
      var st = data.station || {};
      var printKinds = printKindsValue(s.print_labels);
      function hasPrintKind(kind) { return printKinds.indexOf(kind) >= 0; }
      view.innerHTML =
        '<div class="page-head"><div><p>按账号归档的个人配置；只影响当前账号。</p></div>' + (data.is_admin ? '<div class="right"><a class="btn" href="#/system">系统设置</a></div>' : '') + '</div>' +
        '<form id="settings-form" class="stack">' +
          (data.is_admin ? '' : '<div class="alert alert-info">当前为个人设置：仅可修改本账号的地址、打印、模板和 Wavelog；全局规则由管理员维护。</div>') +
          '<div class="settings-layout"><aside class="settings-nav" aria-label="个人设置导航">' +
            '<div class="settings-nav-group"><div class="settings-nav-title">基础</div>' +
              '<button type="button" class="settings-nav-item" data-settings-tab="station">本台与回邮</button></div>' +
            '<div class="settings-nav-group"><div class="settings-nav-title">发卡</div>' +
              '<button type="button" class="settings-nav-item" data-settings-tab="templates">卡片模板</button>' +
              (data.can_write ? '<button type="button" class="settings-nav-item" data-settings-tab="print">打印与标签</button>' : '') +
              '<button type="button" class="settings-nav-item" data-settings-tab="rmks">卡片寄语</button>' +
              '<button type="button" class="settings-nav-item" data-settings-tab="inventory">库存与卡面</button></div>' +
            '<div class="settings-nav-group"><div class="settings-nav-title">对外与接口</div>' +
              (data.can_write ? '<button type="button" class="settings-nav-item" data-settings-tab="public">公开申请</button>' : '') +
              '<button type="button" class="settings-nav-item" data-settings-tab="integrations">接口与通知</button></div>' +
            '<div class="settings-nav-group"><div class="settings-nav-title">账号</div>' +
              '<button type="button" class="settings-nav-item" data-settings-tab="account">账号与安全</button></div>' +
          '</aside><div class="settings-content">' +
          '<div class="settings-subtabs" data-settings-group="templates-nav">' +
            '<button type="button" data-template-tab="qsl">QSL 卡</button><button type="button" data-template-tab="eb">EyeBall</button><button type="button" data-template-tab="postcard">明信片</button></div>' +
          '<div class="settings-subtabs" data-settings-group="print-nav">' +
            '<button type="button" data-print-tab="general">打印方式</button><button type="button" data-print-tab="labels">标签规格</button><button type="button" data-print-tab="envelope">信封规格</button></div>' +
          '<div class="settings-subtabs" data-settings-group="account-nav">' +
            '<button type="button" data-account-tab="security">安全与别名</button>' + (data.can_write ? '<button type="button" data-account-tab="invite">邀请码</button>' : '') + '</div>' +
          '<div class="settings-subtabs" data-settings-group="integrations-nav">' +
            '<button type="button" data-integration-tab="wavelog">Wavelog</button>' + (data.can_write ? '<button type="button" data-integration-tab="email">邮件通知</button>' : '') + '</div>' +
          '<div class="panel" data-settings-group="station"><div class="panel-head"><h2>本台与回邮地址</h2><span class="muted">用于标签、信封和明信片</span></div><div class="panel-body form-grid">' +
            '<div class="field"><label class="field-label">本台呼号</label><input name="my_callsign" type="text" value="' + esc(st.callsign || '') + '"><div class="hint">本台呼号用于标签和显示；登录账号在「账号与安全」里单独管理。</div></div>' +
            '<div class="field"><label class="field-label">姓名</label><input name="my_name" type="text" value="' + esc(st.name || '') + '" placeholder="张三 / Taro Yamada"></div>' +
            '<div class="field span-2"><label class="field-label">回邮地址行 1</label><input name="return_addr1" type="text" value="' + esc(st.addr1 || '') + '" placeholder="例如：北京市朝阳区建国路 1 号"></div>' +
            '<div class="field span-2"><label class="field-label">回邮地址行 2</label><input name="return_addr2" type="text" value="' + esc(st.addr2 || '') + '" placeholder="街道、门牌、单元/室"></div>' +
            '<div class="field"><label class="field-label">回邮地址行 3</label><input name="return_addr3" type="text" value="' + esc(st.addr3 || '') + '" placeholder="区 / 市 / 省"></div>' +
            '<div class="field"><label class="field-label">回邮地址行 4</label><input name="return_addr4" type="text" value="' + esc(st.addr4 || '') + '" placeholder="邮编或其他"></div>' +
            '<div class="field"><label class="field-label">国家 / 地区</label><input name="my_country" type="text" value="' + esc(st.country || '') + '" placeholder="China / 中国"></div>' +
            '<div class="field"><label class="field-label">邮政编码</label><input name="station_postcode" type="text" value="' + esc(st.postcode || '') + '" placeholder="例如 100000"></div>' +
            '<div class="field span-2"><div class="hint">本台与回邮地址只属于当前账号；打印 RETURN 标签、信封和明信片时使用。</div></div>' +
            '<div class="field span-2"><button class="btn btn-primary" type="button" id="station-save">保存本台与回邮</button><span class="muted small" id="station-saved"></span></div>' +
          '</div></div>' +
          '<div class="panel" data-settings-group="account" data-account-panel="security"><div class="panel-head"><h2>账号与安全</h2><span class="muted">登录账户独立于本台呼号</span></div><div class="panel-body form-grid">' +
            '<div class="field span-2"><div class="kv"><span class="k">当前账户</span><span class="v"><span class="call">' + esc(data.account ? data.account.callsign : '—') + '</span> · ' + (data.account && data.account.role === 'admin' ? '管理员' : (data.account && data.account.role === 'viewer' ? '只读' : '操作员')) + '</span></div></div>' +
            '<div class="field span-2"><label class="field-label">登录别名</label><div class="inline" style="gap:6px"><input id="login-alias" type="text" maxlength="32" value="' + esc(data.account && data.account.login_alias ? data.account.login_alias : '') + '" placeholder="例如 desk01" style="max-width:280px"><button class="btn btn-sm" type="button" id="save-login-alias">保存别名</button></div><div class="hint">可用呼号或别名登录。别名 3–32 位小写字母、数字、点、下划线或短横线；留空则只保留呼号登录。</div></div>' +
            '<div class="field"><label class="field-label">当前密码</label><input id="pw-current" type="password" autocomplete="current-password"></div>' +
            '<div class="field"><label class="field-label">新密码（至少 8 位）</label><input id="pw-new" type="password" autocomplete="new-password"></div>' +
            '<div class="field"><label class="field-label">确认新密码</label><input id="pw-confirm" type="password" autocomplete="new-password"></div>' +
            '<div class="field" style="display:flex;align-items:flex-end"><button class="btn" type="button" id="change-password">修改密码</button></div>' +
          '</div></div>' +
          (data.can_write && data.public_requests ? '<div class="panel" data-settings-group="public"><div class="panel-head"><h2>公开申请</h2><span class="muted">公开入口、类别开关、公告与卡面库</span></div><div class="panel-body">' +
            '<div class="alert alert-info">公开链接不需要登录；提交后只在「申请审核」中形成待审核记录，审核通过才会发卡/打印。</div>' +
            '<div class="settings-help"><strong>配置说明</strong><p>公开申请总入口是统一链接，申请人先选择 QSL、EyeBall 或明信片。三个开关分别控制各类别是否开放；关闭后对应公开页立即返回不可用，但已提交的申请仍可在「申请审核」处理。</p><p>公开卡面库独立于内部打印模板。每个卡面可绑定一个已配置的 QSL 或 EyeBall 模板，设置公开名称和卡面图片。库存与低库存阈值在「库存与卡面」中调整；库存为 0 时公开页不可选择，审核通过后按实际数量扣减。新卡面默认库存为 5。</p></div>' +
            '<div class="public-tabs"><button type="button" class="active" data-public-tab="entry">入口与开关</button><button type="button" data-public-tab="notices">申请公告</button><button type="button" data-public-tab="faces">QSL / EyeBall 卡面</button><button type="button" data-public-tab="postcard">明信片卡面</button></div>' +
            '<section data-public-panel="entry"><div class="form-grid">' +
              '<div class="field span-2"><label class="field-label">公开申请总入口</label><div class="hint mono">apply.php?u=' + esc(boot.accountCallsign || boot.callsign || '') + '</div><div class="hint">申请人先选择 QSL、EyeBall 或明信片类别。</div></div>' +
              '<div class="field span-2"><label class="check"><input type="checkbox" name="public_qsl_enabled" ' + (data.public_requests.qsl_enabled ? 'checked' : '') + '> 开放 QSL 卡自助申请</label><div class="hint mono">request.php?u=' + esc(boot.accountCallsign || boot.callsign || '') + '</div></div>' +
              '<div class="field span-2"><label class="check"><input type="checkbox" name="public_eyeball_enabled" ' + (data.public_requests.eyeball_enabled ? 'checked' : '') + '> 开放 EyeBall QSO 自助申请</label><div class="hint mono">eyeball_request.php?u=' + esc(boot.accountCallsign || boot.callsign || '') + '</div></div>' +
              '<div class="field span-2"><label class="check"><input type="checkbox" name="public_postcard_enabled" ' + (data.public_requests.postcard_enabled ? 'checked' : '') + '> 开放明信片自助申请</label><div class="hint mono">postcard_request.php?u=' + esc(boot.accountCallsign || boot.callsign || '') + '</div></div>' +
            '</div></section>' +
            '<section data-public-panel="notices" hidden><div class="form-grid"><div class="field span-2"><label class="field-label">QSL 申请公告</label><textarea name="public_qsl_notice" rows="3" maxlength="2000" placeholder="示例：仅受理本人有效 QSO 的补卡申请。">' + esc(data.public_requests.qsl_notice || '') + '</textarea></div>' +
            '<div class="field span-2"><label class="field-label">EyeBall 申请公告</label><textarea name="public_eyeball_notice" rows="3" maxlength="2000" placeholder="' + esc(data.public_requests.default_eyeball_notice || '') + '">' + esc(data.public_requests.eyeball_notice || '') + '</textarea><div class="hint">留空时使用默认公告：' + esc(data.public_requests.default_eyeball_notice || '') + '</div></div>' +
            '<div class="field span-2"><label class="field-label">明信片申请公告</label><textarea name="public_postcard_notice" rows="3" maxlength="2000" placeholder="可填写明信片申请范围、寄送说明等。">' + esc(data.public_requests.postcard_notice || '') + '</textarea></div></div></section>' +
            '<section data-public-panel="faces" hidden>' +
            '<div class="panel-subhead"><h3>公开 QSL 卡面</h3><button class="btn btn-sm" type="button" data-public-face-add="qsl">＋ 添加 QSL 卡面</button></div>' +
            '<p class="panel-help">QSL 卡面用于公开 QSL 申请。图片只影响申请页展示，实际打印使用绑定的 QSL 模板。可分别设置仅卫星 QSO 限制；库存到「库存与卡面」调整。</p>' +
            '<div class="public-face-list">' + ((data.public_requests.faces || []).filter(function (f) { return f.kind === 'qsl'; }).map(function (f) { return publicFaceRowHtml('qsl', f, data); }).join('') || '<div class="empty small">还没有公开 QSL 卡面</div>') + '</div>' +
            '<div class="panel-subhead"><h3>公开 EyeBall 卡面</h3><button class="btn btn-sm" type="button" data-public-face-add="eyeball">＋ 添加 EyeBall 卡面</button></div>' +
            '<p class="panel-help">EyeBall 卡面用于线下会面后的补充申请。卡面图片仅用于公开页展示；审核通过后创建 EyeBall 卡并进入打印队列。</p>' +
            '<div class="public-face-list">' + ((data.public_requests.faces || []).filter(function (f) { return f.kind === 'eyeball'; }).map(function (f) { return publicFaceRowHtml('eyeball', f, data); }).join('') || '<div class="empty small">还没有公开 EyeBall 卡面</div>') + '</div></section>' +
            '<section data-public-panel="postcard" hidden>' +
            '<div class="panel-subhead"><h3>公开明信片卡面</h3><div class="inline"><a class="btn btn-sm" href="postcard_preview.php" target="_blank" rel="noopener">预览正反面</a><button class="btn btn-sm" type="button" data-public-face-add="postcard">＋ 添加明信片卡面</button></div></div>' +
            '<p class="panel-help">明信片不要求业余无线电呼号，申请人可填写姓名、昵称或其他 ID。每张卡面包含正反面图片和横竖版方向；库存到「库存与卡面」调整；卡背图片由用户上传，留言、地址、邮编、国家和邮票框叠加在其上。新卡面默认库存为 5。</p>' +
            '<div class="public-face-list">' + ((data.public_requests.faces || []).filter(function (f) { return f.kind === 'postcard'; }).map(function (f) { return publicFaceRowHtml('postcard', f, data); }).join('') || '<div class="empty small">还没有公开明信片卡面</div>') + '</div></section>' +
            '<div class="form-actions"><button class="btn btn-primary" type="button" id="public-save">保存自助申请设置</button><span class="muted small">保存后会重新读取公开卡面；关闭类别后公开页立即不可用</span></div>' +
          '</div></div>' : '') +
          '<div class="panel" data-settings-group="inventory"><div class="panel-head"><h2>库存与卡面</h2><span class="muted">公开卡面库存、补货与变动记录</span></div><div class="panel-body">' +
            inventoryPanelHtml(data.inventory || { items: [], logs: [], low_count: 0, can_write: data.can_write }) +
          '</div></div>' +
          (data.rmks_personal ? '<div class="panel" data-settings-group="rmks"><div class="panel-head"><h2>卡片寄语</h2><span class="muted">个人 RMKS 库</span></div><div class="panel-body">' +
            '<div class="settings-help"><strong>个人寄语优先</strong><p>个人寄语优先于系统默认；普通寄语随机抽取，定时寄语按每年月日匹配。中国节日可选择农历，例如八月十五中秋、五月初五端午。</p></div>' +
            rmksPanelHtml((data.rmks_personal.own || []), { scope: 'personal', readonly: !data.can_write }) +
            '<div class="panel-subhead" style="margin-top:14px"><h3>系统默认寄语</h3><span class="muted small">只读，由管理员维护</span></div>' +
            '<div class="rmks-list">' + rmksRowsHtml((data.rmks_personal.global || []), { scope: 'global', readonly: true }) + '</div>' +
          '</div></div>' : '') +
          (data.can_write && data.email ? '<div class="panel" data-settings-group="email" data-integration-panel="email"><div class="panel-head"><h2>邮件通知</h2><span class="muted">个人通知邮箱与 SMTP</span></div><div class="panel-body">' +
            '<div class="settings-help"><strong>通知邮件如何发送</strong><p>账户邮箱用于账户联系；通知邮箱用于接收新申请提醒。通知邮箱留空时使用账户邮箱。</p><p>默认使用服务器全局 SMTP。开启个人 SMTP 并填写完整后，优先使用个人 SMTP；未启用或配置不完整时自动回退到服务器 SMTP。服务器未配置时不会发送邮件，但不影响申请提交。</p></div>' +
            '<div class="email-section"><h3>接收设置</h3><div class="form-grid">' +
              '<div class="field"><label class="field-label">账户邮箱</label><input id="email-account" type="email" value="' + esc(data.email.email || '') + '" placeholder="name@example.com"><div class="hint">用于账户识别和默认通知地址。</div></div>' +
              '<div class="field"><label class="field-label">通知接收邮箱</label><input id="email-notify" type="email" value="' + esc(data.email.notify_email || '') + '" placeholder="留空则使用账户邮箱"><div class="hint">新申请、审核等提醒发送到此地址。</div></div>' +
            '</div></div>' +
            '<div class="email-section"><h3>发件服务器</h3>' +
              '<label class="check"><input id="email-smtp-enabled" type="checkbox" ' + (data.email.smtp_enabled ? 'checked' : '') + '> 使用个人 SMTP（关闭时使用服务器全局 SMTP）</label>' +
              '<div class="hint">只有在需要独立发件身份或服务器 SMTP 不可用时才需要开启。开启后请完整填写主机、发件地址和认证信息。</div>' +
              '<div class="form-grid" style="margin-top:8px">' +
                '<div class="field span-2"><label class="field-label">SMTP 主机</label><input id="email-smtp-host" type="text" value="' + esc(data.email.smtp_host || '') + '" placeholder="smtp.example.com"><div class="hint">例如 smtp.example.com；不要包含 http://。</div></div>' +
                '<div class="field"><label class="field-label">端口</label><input id="email-smtp-port" type="number" min="1" max="65535" value="' + esc(data.email.smtp_port || 587) + '"><div class="hint">STARTTLS 常用 587，SSL 常用 465。</div></div>' +
                '<div class="field"><label class="field-label">加密方式</label><select id="email-smtp-secure"><option value="tls" ' + (data.email.smtp_secure === 'tls' ? 'selected' : '') + '>STARTTLS（推荐）</option><option value="ssl" ' + (data.email.smtp_secure === 'ssl' ? 'selected' : '') + '>SSL</option><option value="none" ' + (data.email.smtp_secure === 'none' ? 'selected' : '') + '>不加密</option></select><div class="hint">优先选择 STARTTLS；仅在服务商明确要求时使用其他方式。</div></div>' +
                '<div class="field"><label class="field-label">SMTP 用户名</label><input id="email-smtp-user" type="text" value="' + esc(data.email.smtp_user || '') + '" autocomplete="off"><div class="hint">通常为完整邮箱地址，具体以邮件服务商说明为准。</div></div>' +
                '<div class="field"><label class="field-label">SMTP 密码或授权码</label><input id="email-smtp-pass" type="password" placeholder="' + (data.email.smtp_pass_saved ? '已保存，留空保持不变' : '未保存') + '" autocomplete="new-password"><div class="hint">不是网页登录密码；多数邮箱需要单独生成 SMTP 授权码。</div></div>' +
                '<div class="field"><label class="field-label">发件地址</label><input id="email-smtp-from" type="email" value="' + esc(data.email.smtp_from || '') + '" placeholder="qsl@example.com"><div class="hint">必须与 SMTP 服务商允许的发件地址一致。</div></div>' +
                '<div class="field"><label class="field-label">发件人名称</label><input id="email-smtp-name" type="text" value="' + esc(data.email.smtp_from_name || 'QSL Desk') + '"><div class="hint">显示在收件人邮件客户端中。</div></div>' +
              '</div></div>' +
            '<div class="form-actions"><button class="btn btn-primary" type="button" id="email-save">保存邮件设置</button><span class="muted small">保存后立即生效；不会自动发送测试邮件</span></div>' +
          '</div></div>' : '') +
          (data.can_write && data.invite ? '<div class="panel" data-settings-group="account" data-account-panel="invite"><div class="panel-head"><h2>邀请码与注册</h2><span class="muted">生成一次性授权码</span></div><div class="panel-body">' +
            (data.invite.enabled ? '<div class="kv"><span class="k">本月额度</span><span class="v">' + Number(data.invite.used) + ' / ' + Number(data.invite.quota) + '，剩余 ' + Number(data.invite.remaining) + '</span></div><div class="form-actions"><button class="btn btn-primary" type="button" id="invite-generate" ' + (data.invite.remaining <= 0 ? 'disabled' : '') + '>生成授权码（24 小时 / 一次）</button></div><div id="invite-result" class="note" style="margin-top:12px"></div>' : '<div class="alert alert-warn">自助注册未开放，暂不能生成授权码。</div>') +
          '</div></div>' : '') +
          '<div class="panel" data-settings-group="print" data-print-panel="general"><div class="panel-head"><h2>打印与标签</h2><span class="muted">标签或信封</span></div><div class="panel-body form-grid">' +
            '<div class="field span-2"><label class="field-label">打印方式</label><select id="print-mode-select" name="print_mode"><option value="labels" ' + (s.print_mode !== 'envelope' ? 'selected' : '') + '>标签纸打印</option><option value="envelope" ' + (s.print_mode === 'envelope' ? 'selected' : '') + '>信封直接打印</option></select>' +
              '<div class="hint">仅显示所选打印方式的配置。切换后，另一类配置隐藏；发卡详情仅显示对应打印入口。</div></div>' +
            '<div class="field"><label class="field-label">标签/QSL/EB 水平偏移（mm）</label><input name="print_offset_x_mm" type="number" min="-20" max="20" step="0.5" value="' + esc(s.print_offset_x_mm || '0') + '"><div class="hint">向右为正，向左为负。</div></div>' +
            '<div class="field"><label class="field-label">标签/QSL/EB 垂直偏移（mm）</label><input name="print_offset_y_mm" type="number" min="-20" max="20" step="0.5" value="' + esc(s.print_offset_y_mm || '0') + '"><div class="hint">向下为正；打印偏上时填正数，例如 1 或 1.5。</div></div>' +
            '<div class="field span-2"><button class="btn" type="button" id="print-profiles-reset">清空自定义规格</button><div class="hint">清除自定义标签和信封规格，恢复内置默认值。</div></div>' +
          '</div></div>' +
          '<div class="panel print-labels-settings" data-settings-group="print" data-print-panel="labels"><div class="panel-head"><h2>标签规格</h2><span class="muted">可新建多套，打印时选择</span></div><div class="panel-body">' +
            '<input type="hidden" id="label-profile-keys" name="label_profile_keys" value="' + esc(Object.keys(data.labels.profiles).join(',')) + '">' +
            '<div class="form-grid"><div class="field"><label class="field-label">默认标签规格</label><select id="label-default" name="label_default">' +
              Object.keys(data.labels.profiles).map(function (key) {
                var p = data.labels.profiles[key];
                return '<option value="' + esc(key) + '" ' + (data.labels.default === key ? 'selected' : '') + '>' + esc(p.name) + '</option>';
              }).join('') + '</select></div>' +
              '<div class="field" style="display:flex;align-items:flex-end"><button class="btn" type="button" id="label-profile-add">＋ 新增标签规格</button></div></div>' +
            '<div id="label-profile-rows">' +
              Object.keys(data.labels.profiles).map(function (key) { return labelProfileRowHtml(key, data.labels.profiles[key]); }).join('') +
            '</div>' +
            '<div class="hint">每套规格独立保存宽高、DPI 与打印机备注。默认规格用于新建发卡，打印时可选择其他规格。</div>' +
            '<div class="field" style="margin-top:14px"><label class="field-label">默认打印内容</label>' +
              '<input type="hidden" name="print_labels_present" value="1">' +
              '<label class="check"><input type="checkbox" name="print_dest" ' + (hasPrintKind('dest') ? 'checked' : '') + '> TO 收件地址标签</label>' +
              '<label class="check" style="margin-top:6px"><input type="checkbox" name="print_from" ' + (hasPrintKind('from') ? 'checked' : '') + '> FROM 发信地址标签</label>' +
              '<label class="check" style="margin-top:6px"><input type="checkbox" name="print_reply" ' + (hasPrintKind('reply') ? 'checked' : '') + '> RETURN 标签</label>' +
              '<div class="hint">新建发卡时默认勾选；可全部取消，仅创建发卡记录。</div></div>' +
          '</div></div>' +
          '<div class="panel print-envelope-settings" data-settings-group="print" data-print-panel="envelope"><div class="panel-head"><h2>信封直接打印</h2><span class="muted">支持喷墨、激光及针式打印机</span></div><div class="panel-body">' +
            '<div class="form-grid">' +
              '<div class="field"><label class="field-label">默认信封规格</label><select name="envelope_default">' +
                Object.keys(data.envelope.profiles).map(function (key) {
                  var p = data.envelope.profiles[key];
                  return '<option value="' + esc(key) + '" ' + (data.envelope.default === key ? 'selected' : '') + '>' + esc(p.name) + '</option>';
                }).join('') + '</select></div>' +
              '<div class="field"><label class="field-label">信封水平偏移（mm）</label><input name="envelope_offset_x_mm" type="number" min="-20" max="20" step="0.5" value="' + esc(s.envelope_offset_x_mm || '0') + '"><div class="hint">默认 0；只移动信封内容，不影响标签和 QSL 卡。</div></div>' +
              '<div class="field"><label class="field-label">信封垂直偏移（mm）</label><input name="envelope_offset_y_mm" type="number" min="-20" max="20" step="0.5" value="' + esc(s.envelope_offset_y_mm || '0') + '"><div class="hint">默认 0；只移动信封内容。</div></div>' +
              '<div class="field"><label class="field-label">信封旋转</label><select name="envelope_rotation">' +
                [0, 90, 180, 270].map(function (deg) {
                  return '<option value="' + deg + '" ' + (String(s.envelope_rotation || '0') === String(deg) ? 'selected' : '') + '>' + deg + '°' + (deg === 90 ? '（顺时针）' : deg === 270 ? '（逆时针）' : '') + '</option>';
                }).join('') + '</select><div class="hint">只用于信封。长边进纸时若文字沿短边，试 90° 或 270°。</div></div>' +
              '<div class="field span-2"><label class="check"><input type="checkbox" name="envelope_print_sender" ' + (data.envelope.print_sender ? 'checked' : '') + '> 默认打印寄件人地址（FROM）</label>' +
                '<label class="check" style="margin-top:6px"><input type="checkbox" name="envelope_print_postcode" ' + (data.envelope.print_postcode ? 'checked' : '') + '> 默认打印寄件人邮政编码</label>' +
                '<div class="hint">寄件人地址来自「本台与回邮」的回邮地址行；不同信封可分别调整尺寸和边距。</div></div>' +
            '</div>' +
            '<div class="section-title" style="margin-top:14px">信封规格</div>' +
            Object.keys(data.envelope.profiles).map(function (key) {
              var p = data.envelope.profiles[key];
              var prefix = 'env_' + key + '_';
              return '<div class="panel" style="margin:10px 0"><div class="panel-head" style="padding:9px 12px"><h3 style="font-size:13px;margin:0">' + esc(p.name) + '</h3></div><div class="panel-body form-grid" style="padding:10px 12px">' +
                '<div class="field"><label class="field-label">宽（mm）</label><input name="' + prefix + 'width_mm" type="number" min="80" max="400" step="0.1" value="' + esc(p.width_mm) + '"></div>' +
                '<div class="field"><label class="field-label">高（mm）</label><input name="' + prefix + 'height_mm" type="number" min="50" max="300" step="0.1" value="' + esc(p.height_mm) + '"></div>' +
                '<div class="field"><label class="field-label">上边距（mm）</label><input name="' + prefix + 'margin_top_mm" type="number" min="0" max="50" step="0.1" value="' + esc(p.margin_top_mm) + '"></div>' +
                '<div class="field"><label class="field-label">左边距（mm）</label><input name="' + prefix + 'margin_left_mm" type="number" min="0" max="50" step="0.1" value="' + esc(p.margin_left_mm) + '"></div>' +
                '<div class="field"><label class="field-label">右边距（mm）</label><input name="' + prefix + 'margin_right_mm" type="number" min="0" max="50" step="0.1" value="' + esc(p.margin_right_mm) + '"></div>' +
                '<div class="field"><label class="field-label">下边距（mm）</label><input name="' + prefix + 'margin_bottom_mm" type="number" min="0" max="50" step="0.1" value="' + esc(p.margin_bottom_mm) + '"></div>' +
                '<div class="field"><label class="field-label">寄件人字号（pt）</label><input name="' + prefix + 'sender_font_pt" type="number" min="6" max="24" step="0.5" value="' + esc(p.sender_font_pt) + '"></div>' +
                '<div class="field"><label class="field-label">收件人字号（pt）</label><input name="' + prefix + 'recipient_font_pt" type="number" min="6" max="32" step="0.5" value="' + esc(p.recipient_font_pt) + '"></div>' +
                '<div class="field"><label class="field-label">横向微调（mm）</label><input name="' + prefix + 'offset_x_mm" type="number" min="-30" max="30" step="0.5" value="' + esc(p.offset_x_mm) + '"></div>' +
                '<div class="field"><label class="field-label">纵向微调（mm）</label><input name="' + prefix + 'offset_y_mm" type="number" min="-30" max="30" step="0.5" value="' + esc(p.offset_y_mm) + '"></div>' +
                '<div class="field span-2"><label class="field-label">打印机备注</label><input name="' + prefix + 'printer" type="text" value="' + esc(p.printer || '') + '" placeholder="例如 Epson LQ-630K / 激光打印机"></div>' +
              '</div></div>';
            }).join('') +
            '<div class="hint">打印前请在浏览器与打印机驱动中选择对应信封尺寸、100% 实际大小、无页边距。不同规格的边距和微调互不影响。寄件人地址和邮编来自「本台与回邮」。</div>' +
            '<div class="form-actions"><button class="btn btn-primary" type="button" id="print-save">保存个人打印设置</button><span class="muted small">仅影响当前账户</span></div>' +
          '</div></div>' +
          '<div class="panel" data-settings-group="qsl" data-template-panel="qsl"><div class="panel-head"><h2>QSL 卡模板</h2><span class="muted">可建立多版模板，打印时选择</span>' +
            (data.can_write ? '<div class="right"><a class="btn btn-sm btn-primary" href="qsl_template.php?new=1" target="_blank" rel="noopener">＋ 新增 QSL 模板</a></div>' : '') + '</div><div class="panel-body">' +
            ((data.qsl && data.qsl.templates && data.qsl.templates.length)
              ? '<div class="qsl-template-list">' + data.qsl.templates.map(function (t) {
                  return qslTemplateCardHtml('qsl', t, data);
                }).join('') + '</div>'
              : '<div class="alert alert-info">尚未建立 QSL 卡模板。</div>') +
            '<p class="hint">模板编辑器只处理卡背版式：上传卡背图片，从组件库添加字段并定位。卡面用于公开申请展示，不在模板编辑器中设置。</p>' +
            '<div class="form-actions" style="margin-top:12px">' +
              (data.can_write && data.qsl && data.qsl.templates && data.qsl.templates.length ? '<a class="btn" href="qsl_template.php" target="_blank" rel="noopener">打开默认模板</a>' : '') +
            '</div>' +
          '</div></div>' +
          '<div class="panel" data-settings-group="eb" data-template-panel="eb"><div class="panel-head"><h2>EyeBall 卡模板</h2><span class="muted">可建立多版，独立模板，不写入 Wavelog</span>' +
            (data.can_write ? '<div class="right"><a class="btn btn-sm btn-primary" href="qsl_template.php?kind=eb&new=1" target="_blank" rel="noopener">＋ 新增 EyeBall 模板</a></div>' : '') + '</div><div class="panel-body">' +
            ((data.eb && data.eb.templates && data.eb.templates.length)
              ? '<div class="qsl-template-list">' + data.eb.templates.map(function (t) {
                  return qslTemplateCardHtml('eb', t, data);
                }).join('') + '</div>'
              : '<div class="alert alert-info">尚未建立 EyeBall 卡模板。</div>') +
            '<p class="hint">EyeBall 卡单独记录编号、呼号、地点、日期、时间、模式和波段，不写入 Wavelog。模板只处理卡背版式，卡背图片仅用于定位，打印时输出文字。</p>' +
            (data.can_write && data.eb && data.eb.templates && data.eb.templates.length ? '<div class="form-actions" style="margin-top:12px"><a class="btn" href="qsl_template.php?kind=eb" target="_blank" rel="noopener">打开默认模板</a></div>' : '') +
          '</div></div>' +
          '<div class="panel" data-settings-group="postcard" data-template-panel="postcard"><div class="panel-head"><h2>明信片文字模板</h2><span class="muted">独立于 QSL 卡背模板</span>' +
            (data.can_write ? '<div class="right"><a class="btn btn-sm btn-primary" href="postcard_template.php" target="_blank" rel="noopener">编辑文字模板</a></div>' : '') + '</div><div class="panel-body">' +
            (data.postcard_template ? '<div class="settings-help"><strong>' + esc(data.postcard_template.name || '默认明信片文字模板') + '</strong><p>' + (String(data.postcard_template.orientation || 'landscape') === 'portrait' ? '竖版' : '横版') + ' · ' + esc(String(data.postcard_template.width_mm)) + ' × ' + esc(String(data.postcard_template.height_mm)) + ' mm；' + Number((data.postcard_template.fields || []).length) + ' 个字段。留言、地址和邮票框按百分比定位。</p></div>' : '<div class="alert alert-info">尚未建立明信片文字模板。</div>') +
            '<p class="hint">明信片正面、背面图片在各卡面中单独上传；本模板只负责文字区域和成品尺寸，不再借用 QSL 卡背模板。</p>' +
          '</div></div>' +
          '<div class="panel" data-settings-group="wavelog" data-integration-panel="wavelog"><div class="panel-head"><h2>Wavelog 连接</h2><span class="muted">每个账户独立配置</span></div><div class="panel-body">' +
            (data.wavelog.demo
              ? '<div class="alert alert-info">当前账户还没有可用的 Wavelog 配置，系统使用演示数据。</div>'
              : '<div class="kv"><span class="k">当前生效地址</span><span class="v mono">' + esc(data.wavelog.effective_url || data.wavelog.url) + '</span></div>') +
            (data.wavelog.uses_global_fallback ? '<div class="alert alert-warn">当前使用安装时的全局 Wavelog 配置。保存个人配置后将优先使用本账户的地址和 API Key。</div>' : '') +
            '<div class="form-grid">' +
              '<div class="field span-2"><label class="field-label">Wavelog 根地址</label><input id="wl-url" type="text" value="' + esc(data.wavelog.url || '') + '" placeholder="' + esc(data.wavelog.effective_url || 'https://example.com/wavelog') + '"></div>' +
              '<div class="field span-2"><label class="field-label">API v2 Key</label><input id="wl-token" type="password" autocomplete="new-password" placeholder="' + (data.wavelog.token_masked ? ('已保存 ' + esc(data.wavelog.token_masked) + '，留空保持不变') : 'wl2_...') + '">' +
                '<div class="hint">每个用户使用自己的 Wavelog 地址和 Key；Token 需要 qso:read、lookup:read，回写还需要 qso:write。</div></div>' +
            '</div>' +
            '<div class="form-actions"><button class="btn btn-primary" type="button" id="wl-save">保存个人 Wavelog</button>' +
              '<button class="btn" type="button" id="wl-clear">清空个人配置</button>' +
              '<button class="btn" type="button" id="test-wl">测试连接</button>' +
              (data.can_write ? '<button class="btn" type="button" id="pull-wl-qsl">拉取全部 QSL 状态</button>' : '') +
              '<span id="test-wl-result" class="muted small"></span></div>' +
            '<div class="note" style="margin-top:12px">Wavelog 连接信息保存在本账户的数据库记录中；保存后请测试连接。安装时的全局配置只在个人配置为空时作为回退。</div>' +
          '</div></div>' +
          '</div></div>' +
        '</form>';
      var stationSave = $('#station-save');
      if (stationSave) stationSave.addEventListener('click', function () {
        var form = $('#settings-form');
        stationSave.disabled = true;
        api('account.station.save', { method: 'POST', body: {
          callsign: form.elements.my_callsign.value, name: form.elements.my_name.value,
          addr1: form.elements.return_addr1.value, addr2: form.elements.return_addr2.value,
          addr3: form.elements.return_addr3.value, addr4: form.elements.return_addr4.value,
          country: form.elements.my_country.value, postcode: form.elements.station_postcode.value
        } }).then(function () {
          toast('本台与回邮地址已保存');
          renderSettings(++state.renderToken);
        }).catch(function (err) { stationSave.disabled = false; fail(err); });
      });
      var aliasBtn = $('#save-login-alias');
      if (aliasBtn) aliasBtn.addEventListener('click', function () {
        aliasBtn.disabled = true;
        api('account.alias.save', { method: 'POST', body: { login_alias: $('#login-alias').value.trim().toLowerCase() } }).then(function () {
          toast('登录别名已保存');
          renderSettings(++state.renderToken);
        }).catch(function (err) { aliasBtn.disabled = false; fail(err); });
      });
      var changePw = $('#change-password');
      if (changePw) changePw.addEventListener('click', function () {
        var current = $('#pw-current').value;
        var next = $('#pw-new').value;
        if (next.length < 8) { toast('新密码至少 8 位', 'warn'); return; }
        if (next !== $('#pw-confirm').value) { toast('两次新密码不一致', 'warn'); return; }
        changePw.disabled = true;
        api('account.changePassword', { method: 'POST', body: { current_password: current, new_password: next, confirm_password: $('#pw-confirm').value } }).then(function () {
          toast('密码已修改，下次请用新密码登录');
          $('#pw-current').value = ''; $('#pw-new').value = ''; $('#pw-confirm').value = '';
          changePw.disabled = false;
        }).catch(function (err) { changePw.disabled = false; fail(err); });
      });
      if (data.is_admin) loadAccounts();
      var labelRows = $('#label-profile-rows');
      function refreshLabelKeys() {
        var keys = $$('.label-profile-row', labelRows).map(function (row) { return row.dataset.key; });
        $('#label-profile-keys').value = keys.join(',');
        refreshLabelProfileOptions();
      }
      var labelAdd = $('#label-profile-add');
      if (labelAdd) labelAdd.addEventListener('click', function () {
        var key = 'L' + Date.now().toString(36).toUpperCase() + Math.random().toString(36).slice(2, 4).toUpperCase();
        labelRows.insertAdjacentHTML('beforeend', labelProfileRowHtml(key, {
          name: '新标签规格', width_mm: 75, height_mm: 50, dpi: 203, printer: ''
        }));
        refreshLabelKeys();
      });
      if (labelRows) labelRows.addEventListener('input', function (e) {
        if (e.target.name && /_name$/.test(e.target.name)) refreshLabelProfileOptions();
      });
      if (labelRows) labelRows.addEventListener('click', function (e) {
        var del = e.target.closest('[data-label-profile-delete]');
        if (!del) return;
        if ($$('.label-profile-row', labelRows).length <= 1) { toast('至少保留一个标签规格', 'warn'); return; }
        del.closest('.label-profile-row').remove();
        refreshLabelKeys();
      });
      $$('[data-public-face-add]').forEach(function (button) {
        button.addEventListener('click', function () {
          var kind = button.dataset.publicFaceAdd;
          var section = button.closest('.panel-subhead');
          var list = section ? section.nextElementSibling : null;
          if (!list || !list.classList.contains('public-face-list')) return;
          list.insertAdjacentHTML('beforeend', publicFaceRowHtml(kind, { id: '', name: '', template_id: '' }, data));
        });
      });
      if (!view.dataset.publicFaceClick) {
        view.dataset.publicFaceClick = '1';
        view.addEventListener('click', function (e) {
          var del = e.target.closest('[data-public-face-delete]');
          if (del) del.closest('[data-public-face-row]').remove();
        });
      }
      if (!view.dataset.publicFaceChange) {
        view.dataset.publicFaceChange = '1';
        view.addEventListener('change', function (e) {
        var backInput = e.target.closest('[data-public-face-back-upload]');
        var input = e.target.closest('[data-public-face-upload]') || backInput;
        if (!input || !input.files || !input.files[0]) return;
        var row = input.closest('[data-public-face-row]');
        input.disabled = true;
        var target = backInput ? row.querySelector('[data-public-face-back-image]') : row.querySelector('[data-public-face-image]');
        var thumb = backInput ? row.querySelector('.public-face-back-thumb') : row.querySelector('.public-face-thumb');
        compressUploadImage(input.files[0]).then(function (uploadFile) {
          var form = new FormData();
          form.append('image', uploadFile);
          return fetch('qsl_image.php', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': boot.csrf }, body: form });
        }).then(function (r) {
          return r.text().then(function (text) { try { return JSON.parse(text); } catch (e) { throw new Error('上传失败（HTTP ' + r.status + '）'); } });
        }).then(function (j) {
          if (!j.ok) throw new Error(j.error && j.error.message ? j.error.message : '上传失败');
          if (target) target.value = j.data.file;
          if (thumb) thumb.innerHTML = '<img src="' + esc(j.data.url) + '" alt="">';
          input.disabled = false;
        }).catch(function (err) { input.disabled = false; fail(err); });
        });
      }
      var emailSave = $('#email-save');
      if (emailSave) emailSave.addEventListener('click', function () {
        emailSave.disabled = true;
        api('account.email.save', { method: 'POST', body: {
          email: $('#email-account').value.trim(), notify_email: $('#email-notify').value.trim(),
          smtp_enabled: $('#email-smtp-enabled').checked, smtp_host: $('#email-smtp-host').value.trim(),
          smtp_port: Number($('#email-smtp-port').value), smtp_secure: $('#email-smtp-secure').value,
          smtp_user: $('#email-smtp-user').value.trim(), smtp_pass: $('#email-smtp-pass').value,
          smtp_from: $('#email-smtp-from').value.trim(), smtp_from_name: $('#email-smtp-name').value.trim()
        } }).then(function () { toast('邮件设置已保存'); state.settingsTab = 'email'; renderSettings(++state.renderToken); }).catch(function (err) { emailSave.disabled = false; fail(err); });
      });
      var inviteGenerate = $('#invite-generate');
      if (inviteGenerate) inviteGenerate.addEventListener('click', function () {
        inviteGenerate.disabled = true;
        api('account.invite.generate', { method: 'POST', body: {} }).then(function (r) {
          $('#invite-result').innerHTML = '授权码：<strong class="mono">' + esc(r.code) + '</strong><div class="hint">有效期至 ' + esc(r.expires_at) + '，剩余额度 ' + Number(r.remaining) + '。</div>';
          toast('授权码已生成');
        }).catch(function (err) { inviteGenerate.disabled = false; fail(err); });
      });
      function inventoryRefresh() {
        state.settingsTab = 'inventory';
        renderSettings(++state.renderToken);
      }
      $$('[data-inv-quick]').forEach(function (b) {
        b.addEventListener('click', function () {
          b.disabled = true;
          api('inventory.adjust', { method: 'POST', body: { face_id: b.dataset.id, delta: Number(b.dataset.delta || 10), reason: 'restock', note: '快速补货' } })
            .then(function () { toast('库存已补充'); inventoryRefresh(); })
            .catch(function (err) { b.disabled = false; fail(err); });
        });
      });
      $$('[data-inv-open]').forEach(function (b) {
        b.addEventListener('click', function () {
          inventoryAdjustModal(b.dataset.id, b.dataset.name, Number(b.dataset.stock || 0));
        });
      });
      $$('[data-inv-threshold-save]').forEach(function (b) {
        b.addEventListener('click', function () {
          var row = b.closest('tr');
          var input = row ? row.querySelector('[data-inv-threshold]') : null;
          if (!input) return;
          b.disabled = true;
          api('inventory.threshold', { method: 'POST', body: { face_id: b.dataset.id, low_stock: Number(input.value) } })
            .then(function () { toast('低库存阈值已保存'); inventoryRefresh(); })
            .catch(function (err) { b.disabled = false; fail(err); });
        });
      });
      $$('[data-inv-tab]').forEach(function (b) {
        b.addEventListener('click', function () {
          state.inventoryTab = b.dataset.invTab;
          $$('[data-inv-tab]').forEach(function (x) { x.classList.toggle('active', x === b); });
          $$('[data-inv-panel]').forEach(function (p) { p.hidden = p.dataset.invPanel !== state.inventoryTab; });
        });
      });
      $$('[data-inv-log-delete]').forEach(function (b) {
        b.addEventListener('click', function () {
          if (!confirm('删除这条库存变动记录？库存数量不会被回滚。')) return;
          b.disabled = true;
          api('inventory.log.delete', { method: 'POST', body: { id: Number(b.dataset.id) } })
            .then(function () { toast('记录已删除'); state.inventoryTab = 'logs'; inventoryRefresh(); })
            .catch(function (err) { b.disabled = false; fail(err); });
        });
      });
      var publicSave = $('#public-save');
      if (publicSave) publicSave.addEventListener('click', function () {
        var form = $('#settings-form');
        publicSave.disabled = true;
        api('account.public.save', { method: 'POST', body: {
          qsl_enabled: !!form.elements.public_qsl_enabled.checked,
          eyeball_enabled: !!form.elements.public_eyeball_enabled.checked,
          postcard_enabled: !!form.elements.public_postcard_enabled.checked,
          qsl_notice: form.elements.public_qsl_notice.value.trim(),
          eyeball_notice: form.elements.public_eyeball_notice.value.trim(),
          postcard_notice: form.elements.public_postcard_notice.value.trim(),
          faces: collectPublicFaces()
        } }).then(function () {
          toast('自助申请设置已保存');
          state.settingsTab = 'public';
          renderSettings(++state.renderToken);
        }).catch(function (err) { publicSave.disabled = false; fail(err); });
      });
      var printSave = $('#print-save');
      if (printSave) printSave.addEventListener('click', function () {
        var form = $('#settings-form');
        printSave.disabled = true;
        var body = formObject(form);
        body.print_labels_present = 1;
        api('account.print.save', { method: 'POST', body: body }).then(function () {
          toast('个人打印设置已保存');
          state.settingsTab = 'print';
          renderSettings(++state.renderToken);
        }).catch(function (err) { printSave.disabled = false; fail(err); });
      });
      var profilesReset = $('#print-profiles-reset');
      if (profilesReset) profilesReset.addEventListener('click', function () {
        if (!confirm('清空自定义规格？标签和信封将恢复内置默认值。')) return;
        profilesReset.disabled = true;
        api('account.print.save', { method: 'POST', body: { reset_label_profiles: true, reset_envelope_profiles: true } }).then(function () {
          toast('已清空自定义规格');
          state.settingsTab = 'print';
          renderSettings(++state.renderToken);
        }).catch(function (err) { profilesReset.disabled = false; fail(err); });
      });
      var printModeSelect = $('#print-mode-select');
      if (printModeSelect) printModeSelect.addEventListener('change', updatePrintMode);
      updatePrintMode();
      var accountAdd = $('#account-add');
      if (accountAdd) accountAdd.addEventListener('click', function () { accountModal(null); });
      function showSettingsTab(name) {
        if (name === 'qsl' || name === 'eb' || name === 'postcard') { state.templateTab = name; name = 'templates'; }
        if (name === 'wavelog' || name === 'email') { state.integrationTab = name; name = 'integrations'; }
        if (name === 'invite') { state.accountTab = 'invite'; name = 'account'; }
        if (!document.querySelector('[data-settings-tab="' + name + '"]')) name = 'station';
        state.settingsTab = name;
        $$('[data-settings-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.settingsTab === name); });
        var templateTab = state.templateTab || 'qsl';
        var printTab = state.printTab || 'general';
        var accountTab = state.accountTab || 'security';
        var integrationTab = state.integrationTab || 'wavelog';
        $$('[data-template-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.templateTab === templateTab); });
        $$('[data-print-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.printTab === printTab); });
        $$('[data-account-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.accountTab === accountTab); });
        $$('[data-integration-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.integrationTab === integrationTab); });
        $$('[data-settings-group]').forEach(function (panel) {
          var group = panel.dataset.settingsGroup;
          var show = false;
          if (name === 'templates') show = group === 'templates-nav' || group === templateTab;
          else if (name === 'print') show = group === 'print-nav' || (group === 'print' && panel.dataset.printPanel === printTab);
          else if (name === 'account') show = group === 'account-nav' || (group === 'account' && panel.dataset.accountPanel === accountTab);
          else if (name === 'integrations') show = group === 'integrations-nav' || (group === 'wavelog' || group === 'email') && panel.dataset.integrationPanel === integrationTab;
          else show = group === name;
          panel.classList.toggle('hidden', !show);
        });
      }
      $$('[data-settings-tab]').forEach(function (b) { b.addEventListener('click', function () { showSettingsTab(b.dataset.settingsTab); }); });
      $$('[data-template-tab]').forEach(function (b) { b.addEventListener('click', function () { state.templateTab = b.dataset.templateTab; showSettingsTab('templates'); }); });
      $$('[data-print-tab]').forEach(function (b) { b.addEventListener('click', function () { state.printTab = b.dataset.printTab; showSettingsTab('print'); }); });
      $$('[data-account-tab]').forEach(function (b) { b.addEventListener('click', function () { state.accountTab = b.dataset.accountTab; showSettingsTab('account'); }); });
      $$('[data-integration-tab]').forEach(function (b) { b.addEventListener('click', function () { state.integrationTab = b.dataset.integrationTab; showSettingsTab('integrations'); }); });
      function showPublicTab(name) {
        if (!name || !document.querySelector('[data-public-panel="' + name + '"]')) name = 'entry';
        state.publicTab = name;
        $$('[data-public-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.publicTab === name); });
        $$('[data-public-panel]').forEach(function (panel) { panel.hidden = panel.dataset.publicPanel !== name; });
      }
      $$('[data-public-tab]').forEach(function (b) { b.addEventListener('click', function () { showPublicTab(b.dataset.publicTab); }); });
      showSettingsTab(state.settingsTab || 'station');
      showPublicTab(state.publicTab || 'entry');
      if (data.rmks_personal) {
        rmksBindPanel(data.rmks_personal.own || [], { scope: 'personal', reload: function () { renderSettings(++state.renderToken); } });
      }
      var themeSelect = $('#settings-form').elements.theme;
      if (themeSelect) themeSelect.addEventListener('change', function () { applyTheme(themeSelect.value); });
      var postageReset = $('#postage-reset');
      if (postageReset) postageReset.addEventListener('click', function () {
        var form = $('#settings-form');
        form.elements.postage_rules.value = data.postage.default_rules || '';
        form.elements.postage_provider.value = 'CN';
        toast('已填入中国邮政默认规则，保存后生效');
      });
      var postageRecalc = $('#postage-recalc-all');
      if (postageRecalc) postageRecalc.addEventListener('click', function () {
        postageRecalc.disabled = true;
        api('cards.out.recalcAllPostage', { method: 'POST', body: {} }).then(function (r) {
          toast('已重新估算 ' + r.updated + ' 张卡' + (r.failed.length ? '，' + r.failed.length + ' 张失败' : ''));
          postageRecalc.disabled = false;
        }).catch(function (err) { postageRecalc.disabled = false; fail(err); });
      });
      var pullWl = $('#pull-wl-qsl');
      if (pullWl) pullWl.addEventListener('click', function () {
        pullWl.disabled = true;
        api('cards.out.pullAllQsl', { method: 'POST', body: {} }).then(function (r) {
          toast('已拉取 ' + r.updated + ' 张卡' + (r.failed && r.failed.length ? '，' + r.failed.length + ' 张失败' : ''));
          pullWl.disabled = false;
        }).catch(function (err) { pullWl.disabled = false; fail(err); });
      });
      var wlSave = $('#wl-save');
      if (wlSave) wlSave.addEventListener('click', function () {
        var url = $('#wl-url').value.trim();
        var token = $('#wl-token').value.trim();
        wlSave.disabled = true;
        api('account.wavelog.save', { method: 'POST', body: { url: url, token: token } }).then(function () {
          toast('个人 Wavelog 配置已保存');
          renderSettings(++state.renderToken);
        }).catch(function (err) { wlSave.disabled = false; fail(err); });
      });
      var wlClear = $('#wl-clear');
      if (wlClear) wlClear.addEventListener('click', function () {
        if (!confirm('清空本账户的 Wavelog 地址和 API Key？')) return;
        api('account.wavelog.save', { method: 'POST', body: { url: '', token: '', clear_token: true } }).then(function () {
          toast('已清空个人 Wavelog 配置');
          renderSettings(++state.renderToken);
        }).catch(fail);
      });
      $('#test-wl').addEventListener('click', function () {
        var btn = this;
        var out = $('#test-wl-result');
        btn.disabled = true;
        out.textContent = '测试中…';
        api('settings.testWavelog', { method: 'POST', body: {} }).then(function (r) {
          out.innerHTML = r.ok
            ? '<span style="color:#047857">连接正常：' + esc(r.result.api || r.result.source) + '</span>'
            : '<span style="color:#b91c1c">失败：' + esc(r.error) + '</span>';
        }).catch(function (err) { out.textContent = err.message; }).finally(function () { btn.disabled = false; });
      });
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }


