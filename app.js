(function () {
  // seletor de quantidade
  var f = document.querySelector('form.compra');
  if (f) {
    var inp = f.querySelector('input[name=qtd]'), tot = f.querySelector('[data-total]'), preco = parseInt(f.dataset.preco, 10);
    var min = parseInt(inp.min, 10), max = parseInt(inp.max, 10);
    var fmt = function (c) { return 'R$ ' + (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var set = function (n) { n = Math.max(min, Math.min(max, parseInt(n, 10) || min)); inp.value = n; tot.textContent = fmt(n * preco); };
    f.querySelectorAll('[data-d]').forEach(function (b) { b.addEventListener('click', function () { set((parseInt(inp.value, 10) || min) + parseInt(b.dataset.d, 10)); }); });
    f.querySelectorAll('[data-set]').forEach(function (b) { b.addEventListener('click', function () { set(b.dataset.set); }); });
    inp.addEventListener('input', function () { var n = parseInt(inp.value, 10); if (n) tot.textContent = fmt(Math.max(min, Math.min(max, n)) * preco); });
    inp.addEventListener('change', function () { set(inp.value); });
  }
  // copiar Pix
  document.querySelectorAll('[data-copiar]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.querySelector(b.dataset.copiar); el.select();
      (navigator.clipboard ? navigator.clipboard.writeText(el.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
      b.textContent = 'Copiado ✓'; setTimeout(function () { b.textContent = 'Copiar'; }, 2000);
    });
  });
  // confirmações
  document.querySelectorAll('form[data-confirma]').forEach(function (fm) { fm.addEventListener('submit', function (e) { if (!confirm(fm.dataset.confirma)) e.preventDefault(); }); });
  // página do Pix: confirma sozinha e mostra o tempo restante
  var pg = document.querySelector('.pagto[data-status=pendente]');
  if (pg) {
    var fim = new Date(pg.dataset.expira).getTime(), t = pg.querySelector('[data-timer]');
    setInterval(function () { var s = Math.max(0, Math.floor((fim - Date.now()) / 1000)); if (t) t.textContent = ('0' + Math.floor(s / 60)).slice(-2) + ':' + ('0' + (s % 60)).slice(-2); }, 1000);
    var tick = function () {
      fetch('status.php?id=' + pg.dataset.pedido, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.status && j.status !== 'pendente') location.reload();
      }).catch(function () {});
    };
    setInterval(tick, 4000);
  }
})();
