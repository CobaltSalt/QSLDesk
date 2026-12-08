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
