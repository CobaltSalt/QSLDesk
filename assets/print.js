/* QSL label print page: vector QR + print/mark actions. */
(function () {
  'use strict';

  var body = document.body;
  var jobId = body.dataset.job;
  var csrf = body.dataset.csrf;

  document.querySelectorAll('.qr-box[data-qr]').forEach(function (box) {
    var text = box.dataset.qr;
    if (!text || typeof qrcode !== 'function') {
      box.textContent = 'QR';
      return;
    }
    try {
      var qr = qrcode(0, 'M');
      qr.addData(text);
      qr.make();
      box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    } catch (err) {
      box.textContent = 'QR';
      console.error(err);
    }
  });

  function markPrinted(silent) {
    return fetch('api.php?action=print.markPrinted', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ id: Number(jobId) }),
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().then(function (data) {
        if (!res.ok || !data.ok) {
          throw new Error((data.error && data.error.message) || '标记失败');
        }
        return data.data;
      });
    }).then(function () {
      if (!silent) {
        window.location.href = 'index.php#/print';
      }
    }).catch(function (err) {
      if (!silent) {
        alert(err.message || '标记失败');
      }
    });
  }

  document.getElementById('btn-print').addEventListener('click', function () {
    window.print();
  });
  document.getElementById('btn-mark').addEventListener('click', function () {
    markPrinted(false);
  });

  if (body.dataset.auto === '1') {
    setTimeout(function () {
      window.print();
    }, 350);
  }
})();
