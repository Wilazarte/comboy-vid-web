// Portal de clientes COMBOY VID
(function () {
  // Solo números en DNI / códigos
  document.querySelectorAll('input.solo-num').forEach(function (i) {
    i.addEventListener('input', function () { i.value = i.value.replace(/\D/g, ''); });
  });
  // Cierre automático por inactividad (el servidor también la controla)
  var b = document.body, seg = parseInt(b.getAttribute('data-inactividad') || '0', 10);
  if (seg > 0) {
    var t, salir = b.getAttribute('data-salir');
    var reiniciar = function () { clearTimeout(t); t = setTimeout(function () { location.href = salir; }, seg * 1000); };
    ['click', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, reiniciar, { passive: true }); });
    reiniciar();
  }
  // Evitar doble envío
  document.querySelectorAll('form').forEach(function (f) {
    f.addEventListener('submit', function () {
      var btn = f.querySelector('button[type=submit]');
      if (btn && !f.querySelector('input[type=file]') && f.getAttribute('action') !== '/clientes/descargar.php') { setTimeout(function () { btn.disabled = true; }, 0); }
    });
  });
})();
document.querySelectorAll('[data-pct]').forEach(function (s) { s.style.width = Math.max(0, Math.min(100, parseInt(s.getAttribute('data-pct'), 10) || 0)) + '%'; });
