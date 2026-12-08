'use strict';
  'use strict';

  var boot = document.body.dataset;
  var view = document.getElementById('view');
  var modalRoot = document.getElementById('modal-root');
  var toastRoot = document.getElementById('toast-root');
  var state = {
    session: null,
    outStatus: 'all',
    outPage: 1,
    inPage: 1,
    inQuery: '',
    addrPage: 1,
    printPage: 1,
    printQuery: '',
    printShowPrinted: false,
    batchPage: 1,
    requestsFilter: 'pending',
    requestQuery: '',
    requestsPage: 1,
    publicTab: 'entry',
    inventoryTab: 'items',
    requests: [],
    settingsTab: 'station',
    systemTab: 'overview',
    selectedOut: [],
    outMailFilter: '',
    outQuery: '',
    addrQuery: '',
    qsoResults: [],
    newQso: null,
    newQsos: [],
    newAddresses: [],
    pendingScan: boot.scan || '',
    renderToken: 0
  };

  var i18nMessages = {};
  try { i18nMessages = JSON.parse(boot.i18n || '{}') || {}; } catch (e) { i18nMessages = {}; }
  function translateText(value) {
    var text = String(value == null ? '' : value);
    var trimmed = text.trim();
    if (!trimmed || !i18nMessages[trimmed]) return text;
    return text.replace(trimmed, i18nMessages[trimmed]);
  }
  function translateElement(root) {
    if (!root || !Object.keys(i18nMessages).length) return;
    if (root.nodeType === 3) {
      if (root.parentElement && root.parentElement.closest('script,style,textarea,pre,code,.call,.mono,.code')) return;
      var next = translateText(root.nodeValue);
      if (next !== root.nodeValue) root.nodeValue = next;
      return;
    }
    if (root.nodeType !== 1) return;
    if (root.closest('script,style,textarea,pre,code,.call,.mono,.code')) return;
    ['placeholder', 'title', 'aria-label'].forEach(function (attr) {
      var value = root.getAttribute(attr);
      if (value) {
        var translated = translateText(value);
        if (translated !== value) root.setAttribute(attr, translated);
      }
    });
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    var node;
    while ((node = walker.nextNode())) {
      var next = translateText(node.nodeValue);
      if (next !== node.nodeValue) node.nodeValue = next;
    }
  }
  function startI18nObserver() {
    if (!Object.keys(i18nMessages).length) return;
    translateElement(document.body);
    var observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        if (mutation.type === 'characterData') {
          translateElement(mutation.target);
        } else {
          mutation.addedNodes.forEach(function (node) { translateElement(node); });
        }
      });
    });
    observer.observe(document.body, { childList: true, subtree: true, characterData: true });
  }
  function canWrite() { return boot.canWrite === '1'; }
  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function applyTheme(theme) {
    theme = theme === 'dark' ? 'dark' : 'light';
    document.body.dataset.theme = theme;
    document.documentElement.style.colorScheme = theme;
  }
  function saveTheme(theme) {
    applyTheme(theme);
    return api('settings.save', { method: 'POST', body: { theme: theme } });
  }
  function qs(params) {
    var usp = new URLSearchParams();
    Object.keys(params || {}).forEach(function (key) {
      var value = params[key];
      if (value !== undefined && value !== null && value !== '') usp.set(key, value);
    });
    return usp.toString();
  }
  function api(action, opts) {
    opts = opts || {};
    var method = opts.method || 'GET';
    var url = 'api.php?action=' + encodeURIComponent(action);
    if (opts.params) {
      var extra = qs(opts.params);
      if (extra) url += '&' + extra;
    }
    var headers = { 'Accept': 'application/json' };
    if (method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = boot.csrf;
    }
    return fetch(url, {
      method: method,
      headers: headers,
      body: method === 'GET' ? null : JSON.stringify(opts.body || {}),
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().catch(function () {
        return { ok: false, error: { message: '服务器返回了非 JSON 响应（HTTP ' + res.status + '）' } };
      }).then(function (payload) {
        if (res.status === 401) {
          window.location.href = 'index.php';
          throw new Error('未登录');
        }
        if (!res.ok || !payload.ok) {
          var err = payload.error || {};
          var error = new Error(err.message || ('HTTP ' + res.status));
          error.code = err.code;
          error.details = err.details || {};
          throw error;
        }
        return payload.data;
      });
    });
  }
  function toast(message, type) {
    var node = document.createElement('div');
    node.className = 'toast ' + (type || '');
    node.textContent = message;
    toastRoot.appendChild(node);
    setTimeout(function () { node.remove(); }, 3800);
  }
  function fail(error) {
    console.error(error);
    toast(error && error.message ? error.message : '操作失败', 'error');
  }
  function openModal(title, body, opts) {
    opts = opts || {};
    modalRoot.innerHTML =
      '<div class="modal-backdrop" data-close="1">' +
        '<div class="modal-card ' + (opts.wide ? 'wide' : '') + '" role="dialog" aria-modal="true">' +
          '<div class="modal-head"><h3>' + esc(title) + '</h3>' +
            '<div class="right"><button class="icon-btn" type="button" data-close="1" aria-label="关闭">✕</button></div>' +
          '</div>' +
          '<div class="modal-body">' + body + '</div>' +
          (opts.foot ? '<div class="modal-foot">' + opts.foot + '</div>' : '') +
        '</div>' +
      '</div>';
    document.body.style.overflow = 'hidden';
    setTimeout(function () {
      var first = modalRoot.querySelector('[autofocus]') || modalRoot.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
      if (first) first.focus();
    }, 30);
  }
  function closeModal() {
    modalRoot.innerHTML = '';
    document.body.style.overflow = '';
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modalRoot.innerHTML) {
      closeModal();
      return;
    }
    if (e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement && document.activeElement.tagName) || '')) {
      var target = $('#out-search') || $('#addr-search') || $('#in-search');
      if (target) { e.preventDefault(); target.focus(); }
    }
  });
  function qrSvg(text, size) {
    if (!text || typeof qrcode !== 'function') return '';
    try {
      var qr = qrcode(0, 'M');
      qr.addData(text);
      qr.make();
      return qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    } catch (e) {
      return '';
    }
  }
  function qrUrl(code) {
    return boot.base.replace(/\/$/, '') + '/s.php?c=' + encodeURIComponent(code);
  }
  function dateText(value) {
    return value ? String(value).slice(0, 10) : '—';
  }
  function timeText(value) {
    return value ? String(value).replace('T', ' ').slice(0, 16) : '—';
  }
  function daysText(n) {
    if (n === null || n === undefined || n === '') return '—';
    if (n < 0) return '超期 ' + Math.abs(n) + ' 天';
    if (n === 0) return '今天到期';
    return '剩 ' + n + ' 天';
  }
  function statusBadge(data) {
    var key = data.status_effective || data.status || 'draft';
    var label = data.status_text || ({
      draft: '待打印', printed: '已打印', sent: '已寄出', replied: '已回卡',
      returned: '退信', cancelled: '已取消', overdue: '超期'
    }[key] || key);
    return '<span class="badge badge-' + esc(key) + '">' + esc(label) + '</span>';
  }
  function methodBadge(method) {
    var map = { direct: 'Direct', bureau: 'BURO', manager: 'Manager', electronic: 'Electronic', hand: 'Hand', other: 'Other' };
    return '<span class="badge badge-plain">' + esc(map[method] || method) + '</span>';
  }
  function mailTags(card) {
    var tags = [];
    function add(text, cls) {
      if (text) tags.push('<span class="chip ' + (cls || '') + '">' + esc(text) + '</span>');
    }
    add(card.mail_scope_text, card.mail_scope === 'international' ? 'chip-scope-intl' : (card.mail_scope === 'domestic' ? 'chip-scope-domestic' : ''));
    // 国内只有平信/挂号，不显示航空/水陆路
    if (card.mail_scope !== 'domestic') add(card.transport_text);
    add(card.mail_type_text, card.mail_type === 'registered' ? 'chip-registered' : '');
    add(card.receipt ? '回执' : '', 'chip-receipt');
    if (!tags.length) return '<span class="muted small">—</span>';
    return tags.join(' ');
  }
  function mailRowClass(card) {
    var classes = [];
    if (card.mail_type === 'registered') classes.push('row-registered');
    if (card.receipt) classes.push('row-receipt');
    if (card.mail_scope === 'international') classes.push('row-international');
    if (card.mail_scope === 'domestic') classes.push('row-domestic');
    return classes.length ? ' ' + classes.join(' ') : '';
  }
  function bindMailScope(scopeEl, transportEl, wrapper) {
    if (!scopeEl || !transportEl) return;
    function sync() {
      var domestic = scopeEl.value === 'domestic';
      if (domestic) {
        transportEl.value = '';
        transportEl.disabled = true;
        if (wrapper) wrapper.classList.add('hidden');
      } else {
        transportEl.disabled = false;
        if (transportEl.value === '') transportEl.value = 'air';
        if (wrapper) wrapper.classList.remove('hidden');
      }
    }
    scopeEl.addEventListener('change', sync);
    sync();
  }
  function bindReceipt(mailTypeEl, receiptEl) {
    if (!mailTypeEl || !receiptEl) return;
    function sync() {
      var registered = mailTypeEl.value === 'registered';
      if (!registered) receiptEl.checked = false;
      receiptEl.disabled = !registered;
    }
    mailTypeEl.addEventListener('change', sync);
    sync();
  }
  function printKindsValue(value) {
    if (value === 'all') return ['dest', 'from', 'reply'];
    if (value === 'both') return ['dest', 'reply'];
    if (value === 'dest_from') return ['dest', 'from'];
    if (value === 'dest_reply') return ['dest', 'reply'];
    if (value === 'none' || !value) return [];
    return String(value).split(',').map(function (v) { return v.trim(); }).filter(Boolean);
  }
  function pager(total, page, per, kind) {
    var pages = Math.max(1, Math.ceil(Number(total || 0) / per));
    page = Math.min(Math.max(1, Number(page || 1)), pages);
    return '<div class="pagination"><span>第 ' + page + ' / ' + pages + ' 页 · 共 ' + total + ' 条 · 每页 ' + per + '</span>' +
      '<div class="right"><button class="btn btn-sm" type="button" data-page-kind="' + kind + '" data-page="' + (page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>上一页</button>' +
      '<button class="btn btn-sm" type="button" data-page-kind="' + kind + '" data-page="' + (page + 1) + '" ' + (page >= pages ? 'disabled' : '') + '>下一页</button></div></div>';
  }
  function money(cents) {
    return '¥' + (Number(cents || 0) / 100).toFixed(2);
  }
  function methodLabel(method) {
    return { direct: 'Direct 直邮', bureau: 'BURO 卡片局', manager: 'Manager', electronic: 'Electronic', other: 'Other' }[method] || method;
  }
  function outMailParams() {
    if (state.outMailFilter === 'domestic' || state.outMailFilter === 'international') return { mail_scope: state.outMailFilter };
    if (state.outMailFilter === 'ordinary' || state.outMailFilter === 'registered') return { mail_type: state.outMailFilter };
    if (state.outMailFilter === 'air' || state.outMailFilter === 'surface') return { transport: state.outMailFilter };
    if (state.outMailFilter === 'receipt') return { receipt: 1 };
    return {};
  }
  function qsoLabel(qso) {
    return (qso.band || '') + ' ' + (qso.mode || '') + ' · ' + dateText(qso.qso_date);
  }
  function addressLines(addr) {
    if (!addr) return '';
    return [addr.addr1, addr.addr2, addr.addr3, addr.addr4].filter(Boolean).join(' · ');
  }
  function formObject(form) {
    var obj = {};
    new FormData(form).forEach(function (value, key) { obj[key] = value; });
    return obj;
  }
  function setTitle(title, subtitle) {
    $('#page-title').textContent = title;
    $('#page-subtitle').textContent = subtitle || ('今天 ' + boot.today);
  }
  function setNav(section) {
    $$('[data-nav]').forEach(function (link) {
      link.classList.toggle('active', link.dataset.nav === section);
    });
  }
  function openPrint(jobId, mode) {
    if (!jobId) return;
    var page = mode === 'envelope' ? 'print_envelope.php' : (mode === 'qsl_card' ? 'print_qsl.php' : (mode === 'eb_card' ? 'print_eb.php' : 'print.php'));
    window.open(page + '?job=' + encodeURIComponent(jobId) + '&auto=1', '_blank');
  }
  function spinner(text) {
    view.innerHTML = '<div class="loading">' + esc(text || '加载中…') + '</div>';
  }
  function errorView(error) {
    view.innerHTML = '<div class="panel"><div class="empty"><strong>加载失败</strong>' + esc(error.message || error) +
      '<div class="form-actions" style="justify-content:center"><button class="btn" type="button" data-go="dashboard">返回总览</button></div></div></div>';
  }

  // ------------------------------------------------------------- lazy page chunks
  var chunkFiles = {
    out: 'assets/app-out.js',
    in: 'assets/app-in.js',
    print: 'assets/app-print.js',
    settings: 'assets/app-settings.js',
    admin: 'assets/app-admin.js'
  };
  var chunkLoaded = {};
  var chunkLoading = {};
  var chunkVersions = {};
  try { chunkVersions = JSON.parse(boot.chunkVersions || '{}') || {}; } catch (e) { chunkVersions = {}; }
  function loadChunk(name) {
    if (chunkLoaded[name]) return Promise.resolve();
    if (chunkLoading[name]) return chunkLoading[name];
    chunkLoading[name] = new Promise(function (resolve, reject) {
      var script = document.createElement('script');
      script.src = chunkFiles[name] + '?v=' + encodeURIComponent(chunkVersions[name] || boot.assetVersion || boot.version || '');
      script.async = true;
      script.onload = function () { chunkLoaded[name] = true; resolve(); };
      script.onerror = function () { delete chunkLoading[name]; reject(new Error('页面模块加载失败')); };
      document.head.appendChild(script);
    });
    return chunkLoading[name];
  }
  function chunkForNav(nav) {
    if (nav === 'out') return 'out';
    if (nav === 'batches' || nav === 'print') return 'print';
    if (nav === 'in' || nav === 'addresses' || nav === 'eb' || nav === 'requests') return 'in';
    if (nav === 'settings') return 'settings';
    if (nav === 'system') return 'admin';
    return '';
  }
  function prefetchNav(target) {
    var link = target && target.closest ? target.closest('[data-nav]') : null;
    if (!link) return;
    var name = chunkForNav(link.dataset.nav || '');
    if (name) loadChunk(name).catch(function () {});
  }
  document.addEventListener('mouseover', function (e) { prefetchNav(e.target); }, { passive: true });
  document.addEventListener('focusin', function (e) { prefetchNav(e.target); });
  document.addEventListener('pointerdown', function (e) { prefetchNav(e.target); }, { passive: true });

  function withChunk(name, render, token) {
    spinner('加载页面…');
    loadChunk(name).then(function () {
      if (token !== state.renderToken) return;
      try {
        render(token);
      } catch (err) {
        errorView(err);
      }
    }).catch(function (err) {
      if (token === state.renderToken) errorView(err);
    });
  }

  // ------------------------------------------------------------- routing
  function route() {
    var hash = window.location.hash || '#/dashboard';
    var path = hash.replace(/^#\/?/, '');
    var parts = path.split('/');
    closeModal();
    window.scrollTo(0, 0);
    state.renderToken++;
    var token = state.renderToken;
    if (parts[0] === 'out' && parts[1] === 'new') {
      if (!canWrite()) { setNav('out'); setTitle('发卡记录', '只读账户'); errorView({ message: '只读账户不能新建发卡' }); return; }
      setNav('out'); setTitle('新建发卡', '选择 QSO → 地址 → 标签');
      withChunk('out', function (t) { renderNewOut(t); }, token);
    } else if (parts[0] === 'out') {
      setNav('out'); setTitle('发卡记录', '寄出、在途、回卡与退信');
      withChunk('out', function (t) { renderOutList(t); }, token);
    } else if (parts[0] === 'batches') {
      setNav('batches'); setTitle('交寄批次', '把一批卡做成去邮局的汇总单');
      withChunk('print', function (t) { renderBatches(t); }, token);
    } else if (parts[0] === 'eb') {
      setNav('eb'); setTitle('EyeBall 卡', '独立编号、不写入 Wavelog');
      withChunk('in', function (t) { renderEbCards(t); }, token);
    } else if (parts[0] === 'in') {
      setNav('in'); setTitle('收卡登记', '扫码定位，或按呼号手动匹配');
      withChunk('in', function (t) { renderInbox(t); }, token);
    } else if (parts[0] === 'guide') {
      setNav('guide'); setTitle('使用指南', '发卡、打印、收卡、退信与排错');
      renderGuide();
    } else if (parts[0] === 'addresses') {
      setNav('addresses'); setTitle('地址簿', '呼号、地址与有效性');
      withChunk('in', function (t) { renderAddresses(t); }, token);
    } else if (parts[0] === 'print') {
      setNav('print'); setTitle('打印队列', '标签由浏览器发送到本机打印机');
      withChunk('print', function (t) { renderPrint(t); }, token);
    } else if (parts[0] === 'requests') {
      if (!canWrite()) {
        setNav('dashboard'); setTitle('总览', '没有审核权限');
        errorView({ message: '没有审核权限' });
        return;
      }
      setNav('requests'); setTitle('申请审核', '审核 QSL、EyeBall 与明信片自助申请');
      withChunk('in', function (t) { renderRequests(t); }, token);
    } else if (parts[0] === 'settings') {
      setNav('settings'); setTitle('个人设置', '账户、Wavelog、本台信息与个人模板');
      withChunk('settings', function (t) { renderSettings(t); }, token);
    } else if (parts[0] === 'system' && parts[1] === 'global') {
      if (boot.role !== 'admin') {
        setNav('dashboard'); setTitle('总览', '没有系统管理权限');
        errorView({ message: '只有管理员可以打开全局设置' });
        return;
      }
      setNav('system'); setTitle('全局设置', '基础、邮资、邮件、注册、卡片寄语和字体');
      withChunk('admin', function (t) { renderGlobalSettingsPage(t); }, token);
    } else if (parts[0] === 'system') {
      if (boot.role !== 'admin') {
        setNav('dashboard'); setTitle('总览', '没有系统管理权限');
        errorView({ message: '只有管理员可以打开系统管理' });
        return;
      }
      setNav('system'); setTitle('系统设置', '全局配置、账户、权限与审计');
      withChunk('admin', function (t) { renderSystem(t); }, token);
    } else {
      setNav('dashboard'); setTitle('总览', '今天 ' + boot.today);
      renderDashboard(token);
    }
  }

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

  // --------------------------------------------------------- global events
  document.addEventListener('click', function (e) {
    if (e.target.closest('#stop-impersonate')) {
      api('system.stopImpersonate', { method: 'POST', body: {} }).then(function () { window.location.href = 'index.php'; }).catch(fail);
      return;
    }
    var jump = e.target.closest('[data-guide-jump]');
    if (jump) {
      e.preventDefault();
      var target = document.getElementById('guide-' + jump.dataset.guideJump);
      if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    var closer = e.target.closest('[data-close]');
    if (closer && e.target === closer) { closeModal(); return; }
    var go = e.target.closest('[data-go]');
    if (go) { window.location.hash = '#/' + go.dataset.go; return; }
    var actionEl = e.target.closest('[data-action]');
    if (!actionEl) return;
    var action = actionEl.dataset.action;
    var id = Number(actionEl.dataset.id || 0);
    if (action === 'out-detail') { openOutDetail(id); }
    else if (action === 'out-sent') { sentModal(id); }
    else if (action === 'out-replied') { repliedModal(id); }
    else if (action === 'out-returned') { returnedModal(id); }
    else if (action === 'out-cancel') {
      if (!confirm('确定取消这张发卡？')) return;
      api('cards.out.cancel', { method: 'POST', body: { id: id } }).then(function () {
        closeModal(); toast('已取消'); renderOutList(++state.renderToken);
      }).catch(fail);
    } else if (action === 'out-sync') {
      api('cards.out.sync', { method: 'POST', body: { id: id } }).then(function (r) {
        toast(r.synced ? '已同步 Wavelog' : ('同步失败：' + r.error), r.synced ? '' : 'warn');
        closeModal(); renderOutList(++state.renderToken);
      }).catch(fail);
    } else if (action === 'eb-edit') {
      ebEditModal(id);
    } else if (action === 'eb-print') {
      api('eb.print', { method: 'POST', body: { ids: [id] } }).then(function (job) {
        toast('EyeBall 卡任务已加入打印队列');
        openPrint(job.id, 'eb_card');
      }).catch(fail);
    } else if (action === 'eb-reprint') {
      api('eb.print', { method: 'POST', body: { ids: [id] } }).then(function (job) {
        toast('EyeBall 卡已重打');
        openPrint(job.id, 'eb_card');
      }).catch(fail);
    } else if (action === 'eb-delete') {
      if (!confirm('删除这张 EyeBall 卡？')) return;
      api('eb.delete', { method: 'POST', body: { id: id } }).then(function () {
        toast('EyeBall 卡已删除'); renderEbCards(++state.renderToken);
      }).catch(fail);
    } else if (action === 'qsl-template-delete') {
      if (!confirm('删除这个 QSL 卡模板？')) return;
      api('qsl.template.delete', { method: 'POST', body: { id: String(actionEl.dataset.id || '') } }).then(function () {
        toast('QSL 卡模板已删除');
        state.settingsTab = 'qsl';
        renderSettings(++state.renderToken);
      }).catch(fail);
    } else if (action === 'eb-template-delete') {
      if (!confirm('删除这个 EyeBall 卡模板？')) return;
      api('eb.template.delete', { method: 'POST', body: { id: String(actionEl.dataset.id || '') } }).then(function () {
        toast('EyeBall 卡模板已删除');
        state.settingsTab = 'eb';
        renderSettings(++state.renderToken);
      }).catch(fail);
    } else if (action === 'out-print') {
      printModal(id);
    } else if (action === 'out-envelope') {
      envelopeModal(id);
    } else if (action === 'out-qsl-reprint') {
      qslReprintModal(id);
    } else if (action === 'out-reprint') {
      reprintModal(id);
    } else if (action === 'out-edit') {
      outEditModal(id);
    } else if (action === 'reg-code-delete') {
      if (!confirm('删除这条注册授权码？')) return;
      api('system.registration.delete', { method: 'POST', body: { id: id } }).then(function () { toast('授权码已删除'); renderSystem(++state.renderToken); }).catch(fail);
    } else if (action === 'group-edit') {
      var g = (state.systemGroups || []).filter(function (x) { return Number(x.id) === id; })[0] || null;
      groupModal(g);
    } else if (action === 'group-delete') {
      if (!confirm('删除权限组？组内账户将回到各自独立数据。')) return;
      api('system.group.delete', { method: 'POST', body: { id: id } }).then(function () { toast('权限组已删除'); renderSystem(++state.renderToken); }).catch(fail);
    } else if (action === 'account-edit') {
      api('accounts.list').then(function (data) {
        var u = data.items.filter(function (x) { return Number(x.id) === id; })[0];
        if (u) accountModal(u);
      }).catch(fail);
    } else if (action === 'request-detail') {
      openRequestDetail(id);
    } else if (action === 'request-qso-detail') {
      openQsoDetail(Number(actionEl.dataset.id), actionEl.dataset.qso);
    } else if (action === 'request-preview') {
      window.open('request_preview.php?id=' + id, 'qsl_preview_' + id, 'popup=yes,width=920,height=760');
    } else if (action === 'request-delete') {
      if (!confirm('删除这条申请？删除后无法恢复。')) return;
      api('requests.delete', { method: 'POST', body: { id: id } }).then(function () { closeModal(); toast('申请已删除'); renderRequests(++state.renderToken); }).catch(fail);
    } else if (action === 'request-approve') {
      if (!confirm('通过这个申请？将自动创建发卡并加入 QSL 打印队列。')) return;
      api('requests.approve', { method: 'POST', body: { id: id } }).then(function (r) {
        toast(r.admin_note ? ('已通过，但打印任务有提示：' + r.admin_note) : '已通过，发卡和打印任务已创建', r.admin_note ? 'warn' : '');
        closeModal();
        renderRequests(++state.renderToken);
      }).catch(fail);
    } else if (action === 'request-reject') {
      var note = prompt('拒绝原因（可空）', '');
      if (note === null) return;
      api('requests.reject', { method: 'POST', body: { id: id, note: note } }).then(function () {
        toast('已拒绝'); closeModal(); renderRequests(++state.renderToken);
      }).catch(fail);
    } else if (action === 'audit-delete') {
      if (!confirm('删除这条审计记录？')) return;
      api('system.event.delete', { method: 'POST', body: { id: id } }).then(function () {
        toast('审计记录已删除'); renderSystem(++state.renderToken);
      }).catch(fail);
    } else if (action === 'audit-clear') {
      if (!confirm('清空全部审计记录？此操作不可恢复。')) return;
      api('events.clear', { method: 'POST', body: {} }).then(function (r) {
        toast('已清空 ' + Number(r.cleared || 0) + ' 条审计记录');
        renderSystem(++state.renderToken);
      }).catch(fail);
    } else if (action === 'system-impersonate') {
      if (!confirm('以该账户身份登录？可直接返回管理员。')) return;
      api('system.impersonate', { method: 'POST', body: { id: id } }).then(function () {
        window.location.href = 'index.php';
      }).catch(fail);
    } else if (action === 'account-delete') {
      if (!confirm('删除这个账户？')) return;
      api('accounts.delete', { method: 'POST', body: { id: id } }).then(function () {
        toast('账户已删除');
        if ($('#system-users')) renderSystem(++state.renderToken); else loadAccounts();
      }).catch(fail);
    } else if (action === 'batch-record') {
      batchRecordModal(id);
    } else if (action === 'batch-delete') {
      if (!confirm('删除此交寄批次？仅删除批次，不影响发卡记录。')) return;
      api('batches.delete', { method: 'POST', body: { id: id } }).then(function () {
        toast('批次已删除'); renderBatches(++state.renderToken);
      }).catch(fail);
    } else if (action === 'out-recalc-postage') {
      api('cards.out.recalcPostage', { method: 'POST', body: { id: id } }).then(function (card) {
        toast('已重新估算：' + money(card.postage_cents));
        openOutDetail(id);
        renderOutList(++state.renderToken);
      }).catch(fail);
    } else if (action === 'out-pull-qsl') {
      api('cards.out.pullQsl', { method: 'POST', body: { id: id } }).then(function (r) {
        toast('已拉取 Wavelog：sent ' + (r.wavelog.qsl_sent || '—') + ' / rcvd ' + (r.wavelog.qsl_rcvd || '—'));
        openOutDetail(id);
        renderOutList(++state.renderToken);
      }).catch(fail);
    } else if (action === 'in-detail') { openInDetail(id); }
    else if (action === 'in-add-items') { closeModal(); inAddItemsModal(id); }
    else if (action === 'in-sync') {
      api('cards.in.sync', { method: 'POST', body: { id: id } }).then(function (r) {
        toast(r.synced ? '已同步 Wavelog' : ('同步失败：' + r.error), r.synced ? '' : 'warn');
        closeModal(); loadInList();
      }).catch(fail);
    } else if (action === 'in-delete') {
      if (!confirm('删除这条收卡记录？对应发卡会恢复为在途。')) return;
      api('cards.in.delete', { method: 'POST', body: { id: id } }).then(function () {
        closeModal(); toast('已删除'); loadInList();
      }).catch(fail);
    } else if (action === 'address-edit') {
      api('addresses.get', { params: { id: id } }).then(function (a) { addressModal(a); }).catch(fail);
    } else if (action === 'address-copy') {
      api('addresses.get', { params: { id: id } }).then(function (a) {
        var copy = Object.assign({}, a);
        delete copy.id;
        copy.callsign = '';
        addressModal(copy);
      }).catch(fail);
    } else if (action === 'address-delete') {
      if (!confirm('删除这个地址？')) return;
      api('addresses.delete', { method: 'POST', body: { id: id } }).then(function () {
        toast('地址已删除'); renderAddresses(++state.renderToken);
      }).catch(fail);
    } else if (action === 'job-open') { openPrint(id); }
    else if (action === 'job-reprint') {
      api('print.reprint', { method: 'POST', body: { id: id } }).then(function (job) {
        toast('已创建重打任务 #' + job.id);
        openPrint(job.id, job.mode || 'labels');
      }).catch(fail);
    } else if (action === 'job-mark') {
      api('print.markPrinted', { method: 'POST', body: { id: id } }).then(function () {
        toast('已确认打印完成'); renderPrint(++state.renderToken);
      }).catch(fail);
    } else if (action === 'job-cancel') {
      if (!confirm('删除这个打印任务？删除后不可恢复。')) return;
      api('print.cancel', { method: 'POST', body: { id: id } }).then(function () {
        toast('打印任务已删除'); renderPrint(++state.renderToken);
      }).catch(fail);
    }
  });

  document.addEventListener('click', function (e) {
    if (e.target.closest('#stop-impersonate')) {
      api('system.stopImpersonate', { method: 'POST', body: {} }).then(function () { window.location.href = 'index.php'; }).catch(fail);
      return;
    }
    var submit = e.target.closest('[data-submit]');
    if (!submit) return;
    var form = document.getElementById(submit.dataset.submit);
    if (!form) return;
    var body = formObject(form);
    var id = Number((form.dataset.id || (submit.dataset.id || 0)));
    if (submit.dataset.submit === 'sent-form') {
      var modal = document.querySelector('.modal-card');
      body.id = modal ? Number(modal.dataset.cardId || 0) : 0;
      api('cards.out.markSent', { method: 'POST', body: body }).then(function (r) {
        closeModal(); toast(r.sync_warning ? ('已寄出，但 Wavelog 同步失败：' + r.sync_warning) : '已确认寄出', r.sync_warning ? 'warn' : '');
        renderOutList(++state.renderToken);
      }).catch(fail);
    } else if (submit.dataset.submit === 'replied-form') {
      var modal2 = document.querySelector('.modal-card');
      body.id = modal2 ? Number(modal2.dataset.cardId || 0) : 0;
      api('cards.out.markReplied', { method: 'POST', body: body }).then(function () {
        closeModal(); toast('已确认回卡'); renderOutList(++state.renderToken);
      }).catch(fail);
    } else if (submit.dataset.submit === 'returned-form') {
      var modal3 = document.querySelector('.modal-card');
      body.id = modal3 ? Number(modal3.dataset.cardId || 0) : 0;
      api('cards.out.markReturned', { method: 'POST', body: body }).then(function () {
        closeModal(); toast('已登记退信，地址已置为无效'); renderOutList(++state.renderToken);
      }).catch(fail);
    }
  });

  document.addEventListener('submit', function (e) {
    if (e.target.id === 'card-form' || e.target.closest('#modal-root')) {
      e.preventDefault();
    }
  });

  var menuToggle = $('#menu-toggle');
  if (menuToggle) {
    menuToggle.addEventListener('click', function () {
      var sidebar = $('#sidebar');
      if (!sidebar) return;
      var open = sidebar.classList.toggle('open');
      document.body.classList.toggle('nav-open', open);
      menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    $$('.nav-link').forEach(function (link) {
      link.addEventListener('click', function () {
        var sidebar = $('#sidebar');
        if (sidebar) sidebar.classList.remove('open');
        document.body.classList.remove('nav-open');
        menuToggle.setAttribute('aria-expanded', 'false');
      });
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth > 820) {
        var sidebar = $('#sidebar');
        if (sidebar) sidebar.classList.remove('open');
        document.body.classList.remove('nav-open');
        menuToggle.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      var sidebar = $('#sidebar');
      if (sidebar && sidebar.classList.contains('open')) {
        sidebar.classList.remove('open');
        document.body.classList.remove('nav-open');
        menuToggle.setAttribute('aria-expanded', 'false');
      }
    });
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('#stop-impersonate')) {
      api('system.stopImpersonate', { method: 'POST', body: {} }).then(function () { window.location.href = 'index.php'; }).catch(fail);
      return;
    }
    if (window.innerWidth > 820) return;
    var sidebar = $('#sidebar');
    if (!sidebar || !sidebar.classList.contains('open')) return;
    if (sidebar.contains(e.target) || e.target.closest('#menu-toggle')) return;
    sidebar.classList.remove('open');
    document.body.classList.remove('nav-open');
    menuToggle.setAttribute('aria-expanded', 'false');
  });

  var themeToggle = $('#theme-toggle');
  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      var next = document.body.dataset.theme === 'dark' ? 'light' : 'dark';
      saveTheme(next).catch(function (err) {
        toast('主题保存失败：' + err.message, 'warn');
        applyTheme(next === 'dark' ? 'light' : 'dark');
      });
    });
  }
  applyTheme(boot.theme || 'light');
  window.addEventListener('hashchange', route);
  if (boot.scan) {
    history.replaceState(null, '', '#/in');
  } else if (!window.location.hash) {
    history.replaceState(null, '', '#/dashboard');
  }
  startI18nObserver();
  route();

