(function () {
  'use strict';
  var KEY = 'qsl-public-theme';
  var root = document.documentElement;
  function current() {
    return root.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
  }
  function apply(theme) {
    root.setAttribute('data-theme', theme === 'light' ? 'light' : 'dark');
    try { localStorage.setItem(KEY, theme); } catch (e) {}
    var b = document.getElementById('public-theme-toggle');
    if (b) {
      b.textContent = current() === 'dark' ? '☀ 明亮' : '☾ 暗色';
      b.setAttribute('aria-label', current() === 'dark' ? '切换为明亮主题' : '切换为暗色主题');
    }
  }
  function mount() {
    if (document.getElementById('public-theme-toggle')) return;
    var b = document.createElement('button');
    b.id = 'public-theme-toggle';
    b.type = 'button';
    b.className = 'public-theme-toggle';
    b.addEventListener('click', function () { apply(current() === 'dark' ? 'light' : 'dark'); });
    document.body.appendChild(b);
    apply(current());
  }
  apply(current());
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount);
  else mount();
})();
