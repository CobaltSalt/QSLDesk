  function loadAccounts() {
    var body = $('#account-rows');
    if (!body) return;
    api('accounts.list').then(function (data) {
      body.innerHTML = data.items.map(function (u) {
        return '<tr><td><span class="call">' + esc(u.callsign) + '</span></td><td>' + esc(u.name || '—') + '</td>' +
          '<td>' + (u.role === 'admin' ? '<span class="badge badge-replied">管理员</span>' : (u.role === 'viewer' ? '<span class="badge badge-plain">只读</span>' : '<span class="badge badge-printed">操作员</span>')) + '</td>' +
          '<td>' + (u.last_login_at ? timeText(u.last_login_at) : '—') + '</td>' +
          '<td><div class="row-actions"><button class="btn btn-sm" type="button" data-action="account-edit" data-id="' + u.id + '">编辑</button>' +
          '<button class="btn btn-sm btn-danger" type="button" data-action="account-delete" data-id="' + u.id + '">删除</button></div></td></tr>';
      }).join('') || '<tr><td colspan="5" class="muted">没有账户</td></tr>';
    }).catch(fail);
  }

  function accountModal(user) {
    var u = user || {};
    openModal(u.id ? '编辑账户' : '新增账户',
      '<form id="account-form" class="form-grid">' +
        '<div class="field"><label class="field-label">呼号 *</label><input name="callsign" type="text" value="' + esc(u.callsign || '') + '" required></div>' +
        '<div class="field"><label class="field-label">登录别名（可选）</label><input name="login_alias" type="text" maxlength="32" value="' + esc(u.login_alias || '') + '" placeholder="例如 desk01"><div class="hint">3–32 位小写字母、数字、点、下划线或短横线；可与呼号二选一登录。</div></div>' +
        '<div class="field"><label class="field-label">姓名</label><input name="name" type="text" value="' + esc(u.name || '') + '"></div>' +
        '<div class="field"><label class="field-label">' + (u.id ? '新密码（留空不改）' : '密码 *') + '</label><input name="password" type="password" autocomplete="new-password"></div>' +
        '<div class="field"><label class="field-label">角色</label><select name="role"><option value="operator" ' + ((u.role || (Number(u.is_admin) ? 'admin' : 'operator')) === 'operator' ? 'selected' : '') + '>操作员</option><option value="admin" ' + ((u.role === 'admin' || Number(u.is_admin)) ? 'selected' : '') + '>管理员</option><option value="viewer" ' + (u.role === 'viewer' ? 'selected' : '') + '>只读</option></select></div>' +
        '<div class="field"><label class="field-label">权限组</label><select name="group_id"><option value="0">不加入</option>' + ((state.systemGroups || []).map(function (g) { return '<option value="' + g.id + '" ' + (Number(u.group_id || 0) === Number(g.id) ? 'selected' : '') + '>' + esc(g.name) + '</option>'; }).join('')) + '</select></div>' +
        '<div class="field"><label class="field-label">每月邀请码额度</label><input name="invite_quota" type="number" min="0" max="100" value="' + esc(u.invite_quota == null ? 1 : u.invite_quota) + '"></div>' +
      '</form>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="account-save">保存</button>' }
    );
    $('#account-save').addEventListener('click', function () {
      var form = $('#account-form');
      var body = {
        callsign: form.elements.callsign.value.trim().toUpperCase(),
        login_alias: form.elements.login_alias.value.trim().toLowerCase(),
        name: form.elements.name.value.trim(),
        password: form.elements.password.value,
        role: form.elements.role.value,
        group_id: Number(form.elements.group_id.value || 0),
        invite_quota: Number(form.elements.invite_quota.value || 0)
      };
      if (u.id) body.id = u.id;
      if (!body.callsign) { toast('呼号必填', 'warn'); return; }
      if (!u.id && body.password.length < 8) { toast('密码至少 8 位', 'warn'); return; }
      var action = u.id ? 'accounts.update' : 'accounts.create';
      api(action, { method: 'POST', body: body }).then(function () {
        closeModal(); toast('账户已保存');
        if ($('#system-users')) renderSystem(++state.renderToken); else loadAccounts();
      }).catch(fail);
    });
  }

