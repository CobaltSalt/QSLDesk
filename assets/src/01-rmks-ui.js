  // Shared RMKS library UI (global admin + personal)
  var RMKS_CALENDARS = { solar: '阳历', lunar: '农历' };
  var RMKS_MONTH_NAMES = ['正月','二月','三月','四月','五月','六月','七月','八月','九月','十月','冬月','腊月'];
  function rmksMonthOptions(selected, lunar) {
    return Array.from({ length: 12 }, function (_, i) {
      var m = i + 1;
      var label = lunar ? RMKS_MONTH_NAMES[i] : (m + ' 月');
      return '<option value="' + m + '" ' + (Number(selected) === m ? 'selected' : '') + '>' + label + '</option>';
    }).join('');
  }
  function rmksDayOptions(selected, lunar) {
    var max = lunar ? 30 : 31;
    return Array.from({ length: max }, function (_, i) {
      var d = i + 1;
      return '<option value="' + d + '" ' + (Number(selected) === d ? 'selected' : '') + '>' + d + ' 日' + '</option>';
    }).join('');
  }
  function rmksPeriodText(entry) {
    if ((entry.kind || 'normal') !== 'scheduled') return '普通库';
    var cal = RMKS_CALENDARS[entry.calendar] || '阳历';
    var start = (entry.start_month || 0) + '/' + (entry.start_day || 0);
    var end = (entry.end_month || 0) + '/' + (entry.end_day || 0);
    return cal + ' · 每年 ' + start + (start === end ? '' : ' → ' + end);
  }
  function rmksRowsHtml(entries, opts) {
    opts = opts || {};
    entries = entries || [];
    if (!entries.length) return '<div class="empty small">暂无寄语。</div>';
    return entries.map(function (e) {
      var own = opts.scope === 'personal' && Number(e.owner_user_id) > 0;
      var readonly = opts.readonly || (opts.scope === 'personal' && !own);
      return '<div class="rmks-row"><div class="rmks-main"><strong>' + esc(e.text || '') + '</strong><div class="hint">' + (e.kind === 'scheduled' ? '定时' : '普通') + ' · ' + esc(rmksPeriodText(e)) + (Number(e.enabled) ? '' : ' · 已停用') + (readonly ? ' · 系统默认' : '') + '</div></div>' +
        (readonly ? '' : '<div class="rmks-actions"><button class="btn btn-sm" type="button" data-rmks-edit="' + Number(e.id) + '">编辑</button><button class="btn btn-sm btn-danger" type="button" data-rmks-delete="' + Number(e.id) + '">删除</button></div>') + '</div>';
    }).join('');
  }
  function rmksPanelHtml(entries, opts) {
    opts = opts || {};
    return '<div class="rmks-toolbar">' + (opts.readonly ? '' : '<button class="btn btn-sm btn-primary" type="button" data-rmks-add>＋ 添加寄语</button>') + '<span class="hint">' + (opts.scope === 'personal' ? '个人寄语优先于系统默认；定时按每年月日匹配。' : '定时按每年月日匹配，不按年份。') + '</span></div><div class="rmks-list" data-rmks-scope="' + (opts.scope || 'personal') + '">' + rmksRowsHtml(entries, opts) + '</div>';
  }
  function rmksModal(entry, opts) {
    var e = entry || {};
    var scope = opts.scope || 'personal';
    var lunar = (e.calendar || 'solar') === 'lunar';
    openModal(e.id ? '编辑卡片寄语' : '添加卡片寄语',
      '<div class="form-grid">' +
        '<div class="field"><label class="field-label">类型</label><select id="rmks-kind"><option value="normal" ' + ((e.kind || 'normal') === 'normal' ? 'selected' : '') + '>普通寄语（随机）</option><option value="scheduled" ' + (e.kind === 'scheduled' ? 'selected' : '') + '>每年定时（按月日）</option></select></div>' +
        '<div class="field span-2"><label class="field-label">寄语文字</label><textarea id="rmks-text" rows="3" maxlength="160" placeholder="例如：感谢通联，期待空中再会。">' + esc(e.text || '') + '</textarea></div>' +
        '<div class="field span-2 rmks-schedule-fields"' + ((e.kind || 'normal') === 'scheduled' ? '' : ' hidden') + '><div class="form-grid">' +
          '<div class="field"><label class="field-label">历法</label><select id="rmks-calendar"><option value="solar" ' + (lunar ? '' : 'selected') + '>阳历</option><option value="lunar" ' + (lunar ? 'selected' : '') + '>农历</option></select><div class="hint">农历用于中秋、端午等传统节日。</div></div>' +
          '<div class="field"><label class="field-label">日期范围</label><div class="rmks-date-row"><select id="rmks-start-month">' + rmksMonthOptions(e.start_month || 1, lunar) + '</select><select id="rmks-start-day">' + rmksDayOptions(e.start_day || 1, lunar) + '</select><span>→</span><select id="rmks-end-month">' + rmksMonthOptions(e.end_month || e.start_month || 1, lunar) + '</select><select id="rmks-end-day">' + rmksDayOptions(e.end_day || e.start_day || 1, lunar) + '</select></div><div class="hint">只匹配月日，不按年份；跨年范围会自动环形匹配。</div></div>' +
        '</div></div>' +
        '<div class="field span-2"><label class="check"><input id="rmks-enabled" type="checkbox" ' + (Number(e.enabled) === 0 && e.id ? '' : 'checked') + '> 启用</label><div class="hint">停用后普通库不会抽取，定时区间也不会命中。</div></div>' +
      '</div>',
      { foot: '<button class="btn" type="button" data-close="1">取消</button><button class="btn btn-primary" type="button" id="rmks-save">保存</button>' }
    );
    var kindEl = $('#rmks-kind');
    var calEl = $('#rmks-calendar');
    function refreshDays() {
      var isLunar = calEl.value === 'lunar';
      var sm = $('#rmks-start-month'), sd = $('#rmks-start-day'), em = $('#rmks-end-month'), ed = $('#rmks-end-day');
      var sv = Number(sm.value), ev = Number(em.value), sdv = Number(sd.value), edv = Number(ed.value);
      sm.innerHTML = rmksMonthOptions(sv, isLunar);
      em.innerHTML = rmksMonthOptions(ev, isLunar);
      sd.innerHTML = rmksDayOptions(sdv, isLunar);
      ed.innerHTML = rmksDayOptions(edv, isLunar);
    }
    kindEl.addEventListener('change', function () { $('.rmks-schedule-fields').hidden = kindEl.value !== 'scheduled'; });
    calEl.addEventListener('change', refreshDays);
    $('#rmks-save').addEventListener('click', function () {
      var btn = $('#rmks-save');
      btn.disabled = true;
      api(scope === 'global' ? 'rmks.save' : 'rmks.personal.save', { method: 'POST', body: {
        id: e.id || 0,
        text: $('#rmks-text').value.trim(),
        kind: kindEl.value,
        calendar: calEl.value,
        start_month: Number($('#rmks-start-month').value),
        start_day: Number($('#rmks-start-day').value),
        end_month: Number($('#rmks-end-month').value),
        end_day: Number($('#rmks-end-day').value),
        enabled: $('#rmks-enabled').checked
      } }).then(function () { closeModal(); toast('寄语已保存'); opts.reload(); }).catch(function (err) { btn.disabled = false; fail(err); });
    });
  }
  function rmksBindPanel(entries, opts) {
    opts = opts || {};
    $$('[data-rmks-add]').forEach(function (b) { b.addEventListener('click', function () { rmksModal(null, opts); }); });
    $$('[data-rmks-edit]').forEach(function (b) {
      b.addEventListener('click', function () {
        var item = (entries || []).filter(function (x) { return Number(x.id) === Number(b.dataset.rmksEdit); })[0];
        if (item) rmksModal(item, opts);
      });
    });
    $$('[data-rmks-delete]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (!confirm('删除这条卡片寄语？已生成在卡片上的内容不受影响。')) return;
        api(opts.scope === 'global' ? 'rmks.delete' : 'rmks.personal.delete', { method: 'POST', body: { id: Number(b.dataset.rmksDelete) } })
          .then(function () { toast('寄语已删除'); opts.reload(); }).catch(fail);
      });
    });
  }
