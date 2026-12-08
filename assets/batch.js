(function () {
  'use strict';
  var print = document.getElementById('btn-print');
  if (print) print.addEventListener('click', function () { window.print(); });
})();
