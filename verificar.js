(function () {
  var b = document.getElementById('v-btn'); if (!b) return;
  var hex = function (buf) { return Array.prototype.map.call(new Uint8Array(buf), function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); };
  b.addEventListener('click', async function () {
    var seed = document.getElementById('v-seed').textContent.trim(), ent = document.getElementById('v-ent').textContent.trim();
    var total = parseInt(document.getElementById('v-total').textContent, 10), num = parseInt(document.getElementById('v-num').textContent, 10);
    var hash = document.querySelector('.hash').textContent.trim(), enc = new TextEncoder(), res = document.getElementById('v-res');
    try {
      var h1 = hex(await crypto.subtle.digest('SHA-256', enc.encode(seed)));
      var key = await crypto.subtle.importKey('raw', enc.encode(seed), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
      var h2 = hex(await crypto.subtle.sign('HMAC', key, enc.encode(ent + ':' + total)));
      var n = Number(BigInt('0x' + h2.slice(0, 15)) % BigInt(total)) + 1;
      var ok1 = h1 === hash, ok2 = n === num;
      res.textContent = (ok1 ? '✓ O SHA-256 da seed bate com o código publicado. ' : '✗ O SHA-256 da seed NÃO bate. ') + (ok2 ? '✓ A conta dá o número ' + n + ', o mesmo sorteado.' : '✗ A conta dá ' + n + ', diferente do sorteado (' + num + ').');
      res.className = 'small ' + (ok1 && ok2 ? 'ok-txt' : 'erro-txt');
    } catch (e) { res.textContent = 'Seu navegador não suporta a verificação (precisa de HTTPS).'; }
  });
})();
