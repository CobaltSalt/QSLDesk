'use strict';
  // --------------------------------------------------------------- system
  function groupModal(group) {
    var g = group || {};
    var users = (state.systemUsers || []).map(function (u) { return '<option value="' + u.id + '" ' + (Number(u.id) === Number(g.owner_user_id) ? 'selected' : '') + '>' + esc(u.callsign) + '</option>'; }).join('');
    openModal(g.id ? '编辑权限组' : '新增权限组',
      '<div class="form-grid"><div class="field"><label class="field-label">组名 *</label><input id="group-name" type="text" maxlength="120" value="' + esc(g.name || '') + '"></div>' +
      '<div class="field"><label class="field-label">组主账户 *</label><select id="group-owner">' + users + '</select><div class="hint">组内账户共享组主账户的发卡、地址和 Wavelog API。</div></div>' +
      '<div class="field span-2"><label class="field-label">集体台 Wavelog 地址</label><input id="group-url" type="text" value="' + esc(g.wavelog_url || '') + '" placeholder="https://example.com/wavelog"></div>' +
      '<div class="field span-2"><label class="field-label">集体台 API Key</label><input id="group-token" type="password" value="' + esc(g.wavelog_token || '') + '"></div></div>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="group-save">保存</button>' });
    $('#group-save').addEventListener('click', function () {
      var save = this; save.disabled = true;
      api('system.group.save', { method: 'POST', body: { id: g.id || 0, name: $('#group-name').value.trim(), owner_user_id: Number($('#group-owner').value), wavelog_url: $('#group-url').value.trim(), wavelog_token: $('#group-token').value } }).then(function () { closeModal(); toast('权限组已保存'); renderSystem(++state.renderToken); }).catch(function (err) { save.disabled = false; fail(err); });
    });
  }

  function renderGlobalSettingsPage(initialTab, token) {
    spinner('读取全局设置…');
    api('settings.get').then(function (data) {
      if (token && token !== state.renderToken) return;
      var s = data.settings || {};
      var postage = data.postage || {};
      var methods = ['direct', 'bureau', 'manager', 'electronic'];
      var fontHtml = ((data.fonts || []).length ? (data.fonts || []).map(function (f) { return '<div class="font-row"><span>' + esc(f.name) + '</span><span class="muted mono">' + esc(String(f.size)) + ' B</span><button class="btn btn-sm btn-danger" type="button" data-font-delete="' + esc(f.file) + '">删除</button></div>'; }).join('') : '<div class="muted small">尚未上传字体</div>');
      var body = '<div class="global-layout"><aside class="global-nav" aria-label="全局设置导航">' +
          '<button type="button" class="global-nav-item active" data-global-tab="general">基础配置</button>' +
          '<button type="button" class="global-nav-item" data-global-tab="postage">邮资规则</button>' +
          '<button type="button" class="global-nav-item" data-global-tab="mail">邮件通知</button>' +
          '<button type="button" class="global-nav-item" data-global-tab="features">注册与扩展</button>' +
          '<button type="button" class="global-nav-item" data-global-tab="rmks">卡片寄语</button>' +
          '<button type="button" class="global-nav-item" data-global-tab="fonts">模板字体</button>' +
        '</aside><div class="global-panels">' +
        '<section data-global-panel="general"><div class="global-section-head"><h3>基础配置</h3><p>影响全站默认行为和界面。</p></div><div class="form-grid">' +
          '<div class="field"><label class="field-label">默认寄送方式</label><select id="global-method">' + methods.map(function (m) { return '<option value="' + m + '" ' + (s.default_method === m ? 'selected' : '') + '>' + methodLabel(m) + '</option>'; }).join('') + '</select></div>' +
          '<div class="field"><label class="field-label">Direct 回卡期限（天）</label><input id="global-direct" type="number" min="1" max="3650" value="' + esc(s.direct_days || 60) + '"></div>' +
          '<div class="field"><label class="field-label">BURO 回卡期限（天）</label><input id="global-bureau" type="number" min="1" max="3650" value="' + esc(s.bureau_days || 180) + '"></div>' +
          '<div class="field"><label class="field-label">二维码外部地址</label><input id="global-base" type="text" value="' + esc(s.public_base_url || '') + '" placeholder="https://example.com/qsl"></div>' +
          '<div class="field span-2"><label class="check"><input id="global-autosync" type="checkbox" ' + (s.auto_sync_wavelog === '1' ? 'checked' : '') + '> 回卡时自动回写 Wavelog qsl_rcvd</label></div>' +
          '<div class="field"><label class="field-label">界面主题</label><select id="global-theme"><option value="light" ' + (s.theme === 'light' ? 'selected' : '') + '>明亮</option><option value="dark" ' + (s.theme === 'dark' ? 'selected' : '') + '>暗色</option></select></div>' +
          '<div class="field"><label class="field-label">界面语言</label><select id="global-language"><option value="zh-CN" ' + ((data.app && data.app.language) === 'zh-CN' ? 'selected' : '') + '>简体中文</option><option value="en-US" ' + ((data.app && data.app.language) === 'en-US' ? 'selected' : '') + '>English</option></select></div>' +
        '</div></section>' +
        '<section data-global-panel="postage" hidden><div class="global-section-head"><h3>邮资规则</h3><p>仅在明确规则结构时修改。保存后对后续估算生效。</p></div><div class="form-grid">' +
          '<div class="field"><label class="field-label">邮资规则</label><select id="global-postage">' + (postage.providers || []).map(function (p) { return '<option value="' + esc(p.key) + '" ' + (postage.active === p.key ? 'selected' : '') + '>' + esc(p.name) + '</option>'; }).join('') + '</select></div>' +
          '<div class="field span-2"><label class="field-label">规则 JSON</label><textarea id="global-rules" rows="16" style="font-family:var(--mono);font-size:12px">' + esc(s.postage_rules || '') + '</textarea><div class="hint">仅在了解规则结构时修改；保存后对后续估算生效。</div></div>' +
        '</div></section>' +
        '<section data-global-panel="mail" hidden><div class="global-section-head"><h3>邮件通知</h3><p>服务器 SMTP 作为默认发件通道；账户可单独配置个人 SMTP。</p></div><div class="form-grid">' +
          '<div class="field span-2"><label class="check"><input id="global-email-enabled" type="checkbox" ' + (s.email_enabled === '1' ? 'checked' : '') + '> 启用邮件通知</label><div class="hint">服务器 SMTP 未配置或发送失败时，不会阻断申请与审核。</div></div>' +
          '<div class="field"><label class="field-label">SMTP 主机</label><input id="global-smtp-host" type="text" value="' + esc(s.smtp_host || '') + '" placeholder="smtp.example.com"></div>' +
          '<div class="field"><label class="field-label">端口</label><input id="global-smtp-port" type="number" min="1" max="65535" value="' + esc(s.smtp_port || 587) + '"></div>' +
          '<div class="field"><label class="field-label">加密方式</label><select id="global-smtp-secure"><option value="tls" ' + (s.smtp_secure === 'tls' ? 'selected' : '') + '>STARTTLS</option><option value="ssl" ' + (s.smtp_secure === 'ssl' ? 'selected' : '') + '>SSL</option><option value="none" ' + (s.smtp_secure === 'none' ? 'selected' : '') + '>不加密</option></select></div>' +
          '<div class="field"><label class="field-label">SMTP 用户名</label><input id="global-smtp-user" type="text" value="' + esc(s.smtp_user || '') + '" autocomplete="off"></div>' +
          '<div class="field"><label class="field-label">SMTP 密码或授权码</label><input id="global-smtp-pass" type="password" value="' + esc(s.smtp_pass || '') + '" autocomplete="new-password"></div>' +
          '<div class="field"><label class="field-label">发件地址</label><input id="global-smtp-from" type="email" value="' + esc(s.smtp_from || '') + '" placeholder="qsl@example.com"></div>' +
          '<div class="field"><label class="field-label">发件人名称</label><input id="global-smtp-name" type="text" value="' + esc(s.smtp_from_name || 'QSL Desk') + '"></div>' +
          '<div class="field span-2"><label class="field-label">服务器通知地址</label><input id="global-notify-to" type="email" value="' + esc(s.notify_to || '') + '" placeholder="owner@example.com"><div class="hint">账户未填写通知邮箱时的回退地址。</div></div>' +
          '<div class="field span-2"><label class="check"><input id="global-notify-owner" type="checkbox" ' + (s.notify_owner === '1' ? 'checked' : '') + '> 新申请通知服务器地址</label><label class="check"><input id="global-notify-requester" type="checkbox" ' + (s.notify_requester === '1' ? 'checked' : '') + '> 向申请人发送已提交通知</label></div>' +
        '</div></section>' +
        '<section data-global-panel="features" hidden><div class="global-section-head"><h3>注册与扩展</h3><p>控制自助注册和明信片留言一言。</p></div><div class="form-grid">' +
          '<div class="field span-2"><label class="check"><input id="global-registration-enabled" type="checkbox" ' + (s.registration_enabled === '1' ? 'checked' : '') + '> 开放自助注册</label><div class="hint">开启后可使用邮箱验证码或管理员授权码注册。</div></div>' +
          '<div class="field span-2"><label class="check"><input id="global-hitokoto-enabled" type="checkbox" ' + (s.hitokoto_enabled === '1' ? 'checked' : '') + '> 启用明信片留言一言</label><div class="hint">开启后申请页显示「换一换」按钮。</div></div>' +
          '<div class="field span-2"><label class="field-label">一言接口地址</label><input id="global-hitokoto-api" type="url" value="' + esc(s.hitokoto_api || 'https://international.v1.hitokoto.cn/') + '" placeholder="https://international.v1.hitokoto.cn/"><div class="hint">推荐使用国际站（20 QPS）；国内站限制 2 QPS。服务端会追加 encode=json、charset=utf-8 和 max_length 参数。</div></div>' +
          '<div class="field span-2"><label class="field-label">句子分类</label><input id="global-hitokoto-categories" type="text" value="' + esc(s.hitokoto_categories || '') + '" placeholder="例如：a,c,d,e,f,g,h,i,k"><div class="hint">可选，逗号分隔。a 动画、b 漫画、c 游戏、d 文学、e 原创、f 网络、g 其他、h 影视、i 诗词、j 网易云、k 哲学、l 抖机灵；留空为全部。</div></div>' +
        '</div></section>' +
        '<section data-global-panel="rmks" hidden>' + rmksPanelHtml(data.rmks || [], { scope: 'global', readonly: false }) + '</section>' +
        '<section data-global-panel="fonts" hidden><div class="global-section-head"><h3>模板字体</h3><p>仅管理员可上传。字体对所有账户的 QSL/EyeBall 模板可用。</p></div><div class="font-manager">' + fontHtml + '<label class="btn btn-sm" style="margin-top:6px">上传字体文件<input type="file" id="global-font-file" accept=".ttf,.otf,.woff,.woff2" hidden></label><div class="hint">支持 TTF / OTF / WOFF / WOFF2，单文件不超过 8 MB。</div></div></section>' +
        '</div></div>';
      view.innerHTML = '<div class="page-head"><div><h2>全局设置</h2><p>系统级配置，保存后立即生效。</p></div><div class="right"><a class="btn" href="#/system">返回系统设置</a></div></div><div class="panel"><div class="panel-body">' + body + '<div class="form-actions"><button class="btn btn-primary" type="button" id="global-save">保存全局设置</button><span class="muted small">修改会记录到审计</span></div></div></div>';
      $$('[data-global-tab]').forEach(function (b) {
        b.addEventListener('click', function () {
          $$('[data-global-tab]').forEach(function (x) { x.classList.toggle('active', x === b); });
          $$('[data-global-panel]').forEach(function (p) { p.hidden = p.dataset.globalPanel !== b.dataset.globalTab; });
        });
      });
      rmksBindPanel(data.rmks || [], { scope: 'global', reload: function () { renderGlobalSettingsPage('rmks', ++state.renderToken); } });
      var fontFile = $('#global-font-file');
      if (fontFile) fontFile.addEventListener('change', function () {
        var file = fontFile.files && fontFile.files[0];
        if (!file) return;
        var form = new FormData();
        form.append('font', file);
        fontFile.disabled = true;
        fetch('font_upload.php', { method: 'POST', headers: { 'X-CSRF-Token': boot.csrf }, body: form, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) { if (!j.ok) throw new Error(j.error && j.error.message ? j.error.message : '上传失败'); toast('字体已上传'); renderGlobalSettingsPage('fonts', ++state.renderToken); })
          .catch(function (err) { fontFile.disabled = false; fail(err); });
      });
      $$('[data-font-delete]').forEach(function (b) {
        b.addEventListener('click', function () {
          if (!confirm('删除这个字体？使用该字体的模板会回退到默认字体。')) return;
          api('font.delete', { method: 'POST', body: { file: b.dataset.fontDelete } }).then(function () { toast('字体已删除'); renderGlobalSettingsPage('fonts', ++state.renderToken); }).catch(fail);
        });
      });
      var save = $('#global-save');
      if (save) save.addEventListener('click', function () {
        save.disabled = true;
        api('settings.save', { method: 'POST', body: {
          default_method: $('#global-method').value,
          direct_days: Number($('#global-direct').value),
          bureau_days: Number($('#global-bureau').value),
          public_base_url: $('#global-base').value.trim(),
          auto_sync_wavelog: $('#global-autosync').checked,
          postage_provider: $('#global-postage').value,
          postage_rules: $('#global-rules').value,
          email_enabled: $('#global-email-enabled').checked,
          smtp_host: $('#global-smtp-host').value.trim(),
          smtp_port: Number($('#global-smtp-port').value),
          smtp_secure: $('#global-smtp-secure').value,
          smtp_user: $('#global-smtp-user').value.trim(),
          smtp_pass: $('#global-smtp-pass').value,
          smtp_from: $('#global-smtp-from').value.trim(),
          smtp_from_name: $('#global-smtp-name').value.trim(),
          notify_to: $('#global-notify-to').value.trim(),
          notify_owner: $('#global-notify-owner').checked,
          notify_requester: $('#global-notify-requester').checked,
          registration_enabled: $('#global-registration-enabled').checked,
          hitokoto_enabled: $('#global-hitokoto-enabled').checked,
          hitokoto_api: $('#global-hitokoto-api').value.trim(),
          hitokoto_categories: $('#global-hitokoto-categories').value.trim(),
          theme: $('#global-theme').value,
          language: $('#global-language').value
        } }).then(function (res) { if (res.settings && res.settings.theme) applyTheme(res.settings.theme); if (res.settings && res.settings.language && res.settings.language !== boot.lang) { window.location.reload(); return; } toast('全局设置已保存'); renderGlobalSettingsPage(initialTab || 'general', ++state.renderToken); }).catch(function (err) { save.disabled = false; fail(err); });
      });
      if (initialTab && initialTab !== 'general') {
        var initialButton = document.querySelector('[data-global-tab="' + initialTab + '"]');
        if (initialButton) initialButton.click();
      }
    }).catch(fail);
  }

  function renderSystem(token) {
    spinner('读取系统状态…');
    api('system.overview').then(function (data) {
      if (token !== state.renderToken) return;
      var c = data.counts || {};
      var users = data.users || [];
      var groups = data.groups || [];
      state.systemGroups = groups;
      state.systemUsers = users;
      var rows = users.map(function (u) {
        var role = u.role === 'admin' ? '管理员' : (u.role === 'viewer' ? '只读' : '操作员');
        return '<tr>' +
          '<td><span class="call">' + esc(u.callsign) + '</span><div class="sub">' + (u.login_alias ? '别名 ' + esc(u.login_alias) + ' · ' : '') + esc(u.name || '—') + '</div></td>' +
          '<td>' + esc(role) + '</td>' +
          '<td class="nowrap">' + (u.last_login_at ? timeText(u.last_login_at) : '—') + '</td>' +
          '<td class="nowrap">' + Number(u.card_count || 0) + ' / ' + Number(u.address_count || 0) + ' / ' + Number(u.eb_count || 0) + ' / ' + Number(u.job_count || 0) + '</td>' +
          '<td><div class="row-actions">' +
            '<button class="btn btn-sm" type="button" data-action="account-edit" data-id="' + u.id + '">编辑</button>' +
            (u.role !== 'admin' ? '<button class="btn btn-sm btn-primary" type="button" data-action="system-impersonate" data-id="' + u.id + '">一键登录</button>' : '') +
            '<button class="btn btn-sm btn-danger" type="button" data-action="account-delete" data-id="' + u.id + '">删除</button>' +
          '</div></td></tr>';
      }).join('') || '<tr><td colspan="5" class="muted">没有账户</td></tr>';
      var events = (data.events || []).map(function (e) {
        return '<tr><td class="nowrap">' + timeText(e.ts) + '</td><td>' + esc(e.actor || '系统') + '</td><td>' + esc(e.message || e.kind) + '</td><td class="nowrap"><button class="btn btn-sm btn-danger" type="button" data-action="audit-delete" data-id="' + e.id + '">删除</button></td></tr>';
      }).join('') || '<tr><td colspan="4" class="muted">暂无审计记录</td></tr>';
      var currentRole = boot.role || 'viewer';
      var roleLabel = currentRole === 'admin' ? '管理员' : (currentRole === 'viewer' ? '只读' : '操作员');
      view.innerHTML =
        '<div class="page-head"><div><p>全局配置、账户、权限组与审计</p></div>' +
          '<div class="right"><a class="btn" href="#/settings">个人设置</a><button class="btn" type="button" id="system-global-settings">全局设置</button><button class="btn btn-primary" type="button" id="system-add-user">＋ 新增账户</button></div></div>' +
        '<div class="system-layout"><aside class="system-nav" aria-label="系统设置导航">' +
          '<button type="button" class="system-nav-item active" data-system-tab="overview">概览</button>' +
          '<button type="button" class="system-nav-item" data-system-tab="accounts">账户</button>' +
          '<button type="button" class="system-nav-item" data-system-tab="groups">权限组</button>' +
          '<button type="button" class="system-nav-item" data-system-tab="registration">注册与授权码</button>' +
          '<button type="button" class="system-nav-item" data-system-tab="permissions">权限矩阵</button>' +
          '<button type="button" class="system-nav-item" data-system-tab="audit">审计</button>' +
          '<button type="button" class="system-nav-item" data-system-action="global">全局配置</button>' +
        '</aside><div class="system-content">' +
        '<div class="note" data-system-section="overview" style="margin-bottom:14px">当前身份：<strong>' + esc(roleLabel) + '</strong>。权限矩阵已高亮当前身份所在列。</div>' +
        '<div class="stats" data-system-section="overview">' +
          '<div class="stat"><div class="k">账户</div><div class="v">' + Number(c.users || 0) + '</div></div>' +
          '<div class="stat"><div class="k">地址</div><div class="v">' + Number(c.addresses || 0) + '</div></div>' +
          '<div class="stat"><div class="k">发卡</div><div class="v">' + Number(c.cards || 0) + '</div></div>' +
          '<div class="stat"><div class="k">EyeBall</div><div class="v">' + Number(c.eb || 0) + '</div></div>' +
          '<div class="stat"><div class="k">打印任务</div><div class="v">' + Number(c.jobs || 0) + '</div></div>' +
        '</div>' +
        '<div class="panel" data-system-section="accounts" style="margin-top:14px"><div class="panel-head"><h2>账户与数据量</h2><span class="muted">卡片 / 地址 / EyeBall / 打印</span></div><div class="table-wrap"><table><thead><tr><th>账户</th><th>角色</th><th>最近登录</th><th>数据量</th><th></th></tr></thead><tbody id="system-users">' + rows + '</tbody></table></div></div>' +
        '<div class="panel" data-system-section="registration" style="margin-top:14px"><div class="panel-head"><h2>注册与授权码</h2><span class="muted">' + (data.registration && data.registration.enabled ? '自助注册已开放' : '自助注册未开放') + '</span></div><div class="panel-body">' +
          '<div class="form-actions" style="margin:0 0 10px"><select id="registration-role"><option value="operator">操作员</option><option value="viewer">只读</option></select><button class="btn btn-primary" type="button" id="registration-generate">生成授权码（24 小时 / 一次）</button></div><div class="table-wrap"><table><thead><tr><th>编号</th><th>类型</th><th>邮箱</th><th>角色</th><th>过期</th><th>状态</th><th></th></tr></thead><tbody>' +
          (((data.registration && data.registration.codes) || []).map(function (x) { return '<tr><td>#' + x.id + '</td><td>' + (x.kind === 'invite' ? '授权码' : '邮箱验证码') + '</td><td>' + esc(x.email || '—') + '</td><td>' + esc(x.role) + '</td><td class="nowrap">' + timeText(x.expires_at) + '</td><td>' + (x.used_at ? '已使用' : (x.expires_at < (new Date()).toISOString() ? '已过期' : '有效')) + '</td><td><button class="btn btn-sm btn-danger" type="button" data-action="reg-code-delete" data-id="' + x.id + '">删除</button></td></tr>'; }).join('') || '<tr><td colspan="7" class="muted">暂无授权码</td></tr>') +
          '</tbody></table></div></div></div>' +
        '<div class="panel" data-system-section="groups" style="margin-top:14px"><div class="panel-head"><h2>权限组与集体台 Wavelog</h2><span class="muted">组内账户共享发卡、地址和组 Wavelog API</span></div><div class="panel-body">' +
          '<div class="form-actions" style="margin:0 0 10px"><button class="btn btn-primary" type="button" id="group-add">＋ 新增权限组</button></div><div class="table-wrap"><table><thead><tr><th>组名</th><th>组主账户</th><th>成员</th><th>Wavelog</th><th></th></tr></thead><tbody>' +
          (groups.map(function (g) {
            return '<tr><td><strong>' + esc(g.name) + '</strong></td><td>' + esc(g.owner_callsign || '—') + '</td><td>' + Number(g.member_count || 0) + '</td><td>' + (g.wavelog_url ? '已配置' : '—') + '</td><td><div class="row-actions"><button class="btn btn-sm" type="button" data-action="group-edit" data-id="' + g.id + '">编辑</button><button class="btn btn-sm btn-danger" type="button" data-action="group-delete" data-id="' + g.id + '">删除</button></div></td></tr>';
          }).join('') || '<tr><td colspan="5" class="muted">尚未创建权限组</td></tr>') +
          '</tbody></table></div></div></div>' +
        '<div class="panel" data-system-section="permissions" style="margin-top:14px"><div class="panel-head"><h2>权限矩阵</h2><span class="muted">当前身份：' + esc(roleLabel) + '</span></div><div class="table-wrap"><table class="permission-table"><thead><tr><th>功能</th><th class="' + (currentRole === 'admin' ? 'current-role' : '') + '">管理员</th><th class="' + (currentRole === 'operator' ? 'current-role' : '') + '">操作员</th><th class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">只读</th></tr></thead><tbody>' +
          '<tr><td>查看全站地址簿</td><td class="' + (currentRole === 'admin' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'operator' ? 'current-role' : '') + '">—</td><td class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">—</td></tr>' +
          '<tr><td>本账户的发卡/收卡/EyeBall/打印</td><td class="' + (currentRole === 'admin' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'operator' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">只读</td></tr>' +
          '<tr><td>本账户的设置与 Wavelog</td><td class="' + (currentRole === 'admin' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'operator' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">✓</td></tr>' +
          '<tr><td>本账户自助表单/公开卡面/申请审核</td><td class="' + (currentRole === 'admin' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'operator' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">—</td></tr>' +
          '<tr><td>全局设置/账户/邮资/审计</td><td class="' + (currentRole === 'admin' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'operator' ? 'current-role' : '') + '">—</td><td class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">—</td></tr>' +
          '<tr><td>一键登录其他账户</td><td class="' + (currentRole === 'admin' ? 'current-role' : '') + '">✓</td><td class="' + (currentRole === 'operator' ? 'current-role' : '') + '">—</td><td class="' + (currentRole === 'viewer' ? 'current-role' : '') + '">—</td></tr>' +
        '</tbody></table></div></div>' +
        '<div class="panel" data-system-section="audit" style="margin-top:14px"><div class="panel-head"><h2>最近审计</h2><span class="muted">全系统最近 30 条</span><div class="right"><button class="btn btn-sm btn-danger" type="button" data-action="audit-clear">清空审计</button></div></div><div class="table-wrap"><table><thead><tr><th>时间</th><th>账户</th><th>动作</th><th></th></tr></thead><tbody>' + events + '</tbody></table></div></div>' +
        '</div></div><p class="hint" style="margin-top:10px">' + esc((data.app && data.app.name) || 'QSL Desk') + ' · PHP ' + esc((data.app && data.app.php) || '') + ' · ' + esc((data.app && data.app.db) || '') + ' · ' + esc((data.app && data.app.timezone) || '') + '</p>';
      var regGen = $('#registration-generate');
      if (regGen) regGen.addEventListener('click', function () {
        regGen.disabled = true;
        api('system.registration.generate', { method: 'POST', body: { role: $('#registration-role').value } }).then(function (r) {
          prompt('授权码（仅显示一次，有效期 24 小时）', r.code);
          renderSystem(++state.renderToken);
        }).catch(function (err) { regGen.disabled = false; fail(err); });
      });
      var groupAdd = $('#group-add');
      if (groupAdd) groupAdd.addEventListener('click', function () { groupModal(null); });
      function showSystemTab(name) {
        if (!name || !document.querySelector('[data-system-section="' + name + '"]')) name = 'overview';
        state.systemTab = name;
        $$('[data-system-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.systemTab === name); });
        $$('[data-system-section]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.systemSection !== name); });
      }
      $$('[data-system-tab]').forEach(function (b) { b.addEventListener('click', function () { showSystemTab(b.dataset.systemTab); }); });
      $$('[data-system-action="global"]').forEach(function (b) { b.addEventListener('click', function () { window.location.hash = '#/system/global'; }); });
      showSystemTab(state.systemTab || 'overview');
      var globalBtn = $('#system-global-settings');
      if (globalBtn) globalBtn.addEventListener('click', function () { window.location.hash = '#/system/global'; });
      var add = $('#system-add-user');
      if (add) add.addEventListener('click', function () { accountModal(null); });
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

