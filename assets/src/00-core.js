/* QSL Desk — vanilla JS SPA. Source modules live in assets/src; build with bin/build-assets.sh. */
(function () {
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

