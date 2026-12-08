  // --------------------------------------------------------------- guide
  var guideLoading = false;
  function renderGuide() {
    if (window.QSL_GUIDE_HTML) {
      view.innerHTML = window.QSL_GUIDE_HTML;
      initGuideSections();
      return;
    }
    if (guideLoading) return;
    guideLoading = true;
    spinner('加载使用指南…');
    var script = document.createElement('script');
    script.src = 'assets/guide.js?v=' + encodeURIComponent(boot.guideVersion || '');
    script.defer = true;
    script.onload = function () {
      guideLoading = false;
      if (window.QSL_GUIDE_HTML) {
        view.innerHTML = window.QSL_GUIDE_HTML;
        initGuideSections();
      } else {
        errorView({ message: '指南加载失败' });
      }
    };
    script.onerror = function () {
      guideLoading = false;
      errorView({ message: '指南加载失败，请刷新页面重试' });
    };
    document.body.appendChild(script);
  }

  function foldGuide(section) {
    var body = section.querySelector('.panel-body');
    if (!body) return;
    var children = Array.prototype.slice.call(body.children);
    var current = null;
    var first = true;
    children.forEach(function (node) {
      if (node.matches && node.matches('h3.guide-subhead')) {
        var details = document.createElement('details');
        details.className = 'guide-fold';
        if (first) details.open = true;
        var summary = document.createElement('summary');
        summary.textContent = node.textContent.trim();
        details.appendChild(summary);
        body.insertBefore(details, node);
        body.removeChild(node);
        current = details;
        first = false;
        return;
      }
      if (current) {
        current.appendChild(node);
      }
    });
  }

  function initGuideSections() {
    var sections = Array.prototype.slice.call(view.querySelectorAll('.guide-section'));
    if (!sections.length) return;
    sections.forEach(foldGuide);
    var buttons = Array.prototype.slice.call(view.querySelectorAll('[data-guide-section]'));
    var order = sections.map(function (section) { return section.id.replace(/^guide-/, ''); });
    var labels = {};
    buttons.forEach(function (button) { labels[button.dataset.guideSection] = button.textContent.replace(/^\d+\s*/, '').trim(); });
    function currentSlug() {
      var match = String(window.location.hash || '').match(/^#\/guide\/([a-z0-9-]+)/i);
      return match && order.indexOf(match[1]) >= 0 ? match[1] : 'send';
    }
    function show(slug, scroll) {
      if (order.indexOf(slug) < 0) slug = 'send';
      sections.forEach(function (section) { section.hidden = section.id !== 'guide-' + slug; });
      buttons.forEach(function (button) { button.classList.toggle('active', button.dataset.guideSection === slug); });
      if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', '#/guide/' + slug);
      }
      if (scroll) window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    buttons.forEach(function (button) {
      button.addEventListener('click', function () { show(button.dataset.guideSection, true); });
    });
    sections.forEach(function (section, index) {
      var slug = section.id.replace(/^guide-/, '');
      var pager = document.createElement('div');
      pager.className = 'guide-pager';
      var prev = index > 0 ? order[index - 1] : '';
      var next = index < order.length - 1 ? order[index + 1] : '';
      pager.innerHTML = (prev ? '<button type="button" class="btn" data-guide-nav="' + prev + '">← ' + esc(labels[prev] || prev) + '</button>' : '<span></span>') +
        '<span class="muted small">' + (index + 1) + ' / ' + order.length + '</span>' +
        (next ? '<button type="button" class="btn" data-guide-nav="' + next + '">' + esc(labels[next] || next) + ' →</button>' : '<span></span>');
      section.querySelector('.panel-body').appendChild(pager);
      pager.querySelectorAll('[data-guide-nav]').forEach(function (button) {
        button.addEventListener('click', function () { show(button.dataset.guideNav, true); });
      });
    });
    show(currentSlug(), false);
  }

  // ----------------------------------------------------------- dashboard
  function renderDashboard(token) {
    spinner('读取总览…');
    api('dashboard').then(function (d) {
      if (token !== state.renderToken) return;
      var c = d.counts;
      var demoBanner = d.demo
        ? '<div class="alert alert-info">当前为 <strong>演示模式</strong>：QSO 和地址是内置数据。配置 Wavelog 后会自动切换真实日志。</div>'
        : '';
      var overdue = d.overdue.length
        ? d.overdue.map(function (card) {
            return '<div class="due-row">' +
              '<div class="grow"><span class="call">' + esc(card.qso_call) + '</span> ' + methodBadge(card.method) +
              '<div class="sub">' + esc(qsoLabel(card)) + ' · 应回日期 ' + dateText(card.remind_at) + '</div></div>' +
              '<span class="days">' + esc(daysText(card.days_left)) + '</span>' +
              '<button class="btn btn-sm" type="button" data-action="out-detail" data-id="' + card.id + '">查看</button>' +
            '</div>';
          }).join('')
        : '<div class="empty" style="padding:28px"><strong>没有超期卡</strong>在途卡都在期限内。</div>';
      var dueSoon = d.due_soon.length
        ? d.due_soon.map(function (card) {
            return '<div class="due-row"><div class="grow"><span class="call">' + esc(card.qso_call) + '</span>' +
              '<div class="sub">' + dateText(card.remind_at) + ' · ' + esc(card.method) + '</div></div>' +
              '<span class="chip">' + esc(daysText(card.days_left)) + '</span></div>';
          }).join('')
        : '<div class="empty" style="padding:24px">未来 7 天没有到期提醒。</div>';
      var recent = d.recent_out.length
        ? d.recent_out.map(function (card) {
            return '<tr class="clickable' + mailRowClass(card) + '" data-action="out-detail" data-id="' + card.id + '">' +
              '<td><span class="call">' + esc(card.qso_call) + '</span><div class="sub">' + esc(qsoLabel(card)) + '</div></td>' +
              '<td>' + methodBadge(card.method) + '</td><td>' + statusBadge(card) + '</td>' +
              '<td class="nowrap">' + dateText(card.sent_at) + '</td></tr>';
          }).join('')
        : '<tr><td colspan="4"><div class="empty" style="padding:24px">还没有发卡记录</div></td></tr>';
      view.innerHTML =
        demoBanner +
        '<div class="stack">' +
          '<div class="stats">' +
            '<div class="stat"><div class="k">待打印 / 待寄</div><div class="v">' + (c.draft + c.printed) + '</div></div>' +
            '<div class="stat"><div class="k">在途</div><div class="v">' + c.sent + '</div></div>' +
            '<div class="stat danger"><div class="k">超期</div><div class="v">' + c.overdue + '</div></div>' +
            '<div class="stat ok"><div class="k">已回卡</div><div class="v">' + c.replied + '</div></div>' +
            '<div class="stat"><div class="k">今年收卡</div><div class="v">' + c.incoming_year + '</div></div>' +
          '</div>' +
          '<div class="quick-grid">' +
            '<a class="quick-card" href="#/out/new"><span class="ico">＋</span><div><strong>新建发卡</strong><span>从 Wavelog 选 QSO，生成地址标签与 RETURN 二维码</span></div></a>' +
            '<a class="quick-card" href="#/in"><span class="ico amber">⌁</span><div><strong>扫码收卡</strong><span>扫描 RETURN 标签二维码，定位已发出的卡</span></div></a>' +
            '<a class="quick-card" href="#/addresses"><span class="ico blue">≡</span><div><strong>地址簿</strong><span>维护呼号地址、有效性；退信会自动设为无效</span></div></a>' +
          '</div>' +
          '<div class="grid-2">' +
            '<div class="panel"><div class="panel-head"><h2>超期未回</h2><span class="muted">Direct 60 / BURO 180 天</span>' +
              '<div class="right"><a class="btn btn-sm" href="#/out">全部发卡</a></div></div><div class="panel-body">' + overdue + '</div></div>' +
            '<div class="panel"><div class="panel-head"><h2>即将到期</h2><span class="muted">未来 7 天</span></div><div class="panel-body">' + dueSoon + '</div></div>' +
          '</div>' +
          '<div class="grid-2">' +
            '<div class="panel"><div class="panel-head"><h2>最近发卡</h2><div class="right"><a class="btn btn-sm" href="#/out">全部</a></div></div>' +
              '<div class="panel-body tight"><div class="table-wrap"><table><thead><tr><th>呼号 / QSO</th><th>方式</th><th>状态</th><th>寄出</th></tr></thead><tbody>' + recent + '</tbody></table></div></div></div>' +
            '<div class="panel"><div class="panel-head"><h2>动态</h2><span class="muted">最近 10 条</span>' + (d.is_admin ? '<div class="right"><button class="btn btn-sm" type="button" id="events-clear">清空动态</button></div>' : '') + '</div><div class="panel-body"><div class="timeline">' +
              (d.events.length ? d.events.map(function (e) {
                return '<div class="timeline-item"><span class="timeline-dot"></span><div class="t"><strong>' + esc(e.message) + '</strong>' +
                  '<div class="sub">' + timeText(e.ts) + '</div></div></div>';
              }).join('') : '<div class="empty" style="padding:24px">还没有操作记录</div>') +
            '</div></div></div>' +
          '</div>' +
        '</div>';
      var eventsClear = $('#events-clear');
      if (eventsClear) eventsClear.addEventListener('click', function () {
        if (!confirm('清空全部操作动态？此操作不可恢复。')) return;
        eventsClear.disabled = true;
        api('events.clear', { method: 'POST', body: {} }).then(function (r) {
          toast('已清空 ' + r.cleared + ' 条动态');
          renderDashboard(++state.renderToken);
        }).catch(function (err) { eventsClear.disabled = false; fail(err); });
      });
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

