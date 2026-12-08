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

