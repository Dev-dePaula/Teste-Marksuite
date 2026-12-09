// Checkout público: 1) carrinho/pagamento  2) dados da empresa  3) cria a empresa e segue para a transferência.
(function () {
  var root = document.getElementById('ck');
  if (!root) return;
  var $ = function (s) { return document.querySelector(s); };
  var priced = {};
  try { priced = JSON.parse(root.getAttribute('data-priced') || '{}'); } catch (e) { priced = {}; }

  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function kz(n) { return Math.round(n).toLocaleString('pt-PT') + ' Kz'; }

  // carrinho guardado no navegador; os preços vêm sempre do servidor (data-priced)
  var keys = [];
  try { keys = JSON.parse(localStorage.getItem('ms_cart') || '[]').map(function (i) { return i.key; }); } catch (e) { keys = []; }
  var add = new URLSearchParams(location.search).get('add');
  if (add && /^[a-z]{2,12}$/.test(add) && keys.indexOf(add) < 0) keys.push(add);
  keys = keys.filter(function (k, i) { return priced[k] && keys.indexOf(k) === i; });
  if (location.search) history.replaceState({}, '', location.pathname);

  function save() {
    try { localStorage.setItem('ms_cart', JSON.stringify(keys.map(function (k) { return { key: k, name: priced[k].name, price: priced[k].price }; }))); } catch (e) { /* ignorar */ }
  }
  save();

  function total() { return keys.reduce(function (s, k) { return s + priced[k].price; }, 0); }
  function render() {
    var list = $('#ckList');
    list.innerHTML = keys.length ? keys.map(function (k) {
      return '<div class="ci"><div><strong>' + esc(priced[k].name) + '</strong><small>' + kz(priced[k].price) + ' / mês</small></div><button type="button" class="rm" data-rm="' + esc(k) + '" aria-label="Remover ' + esc(priced[k].name) + '">✕</button></div>';
    }).join('') : '<p class="empty">O carrinho está vazio. <a href="/home#modulos">Escolher módulos</a></p>';
    $('#ckTotal').textContent = kz(total());
    $('#ckSideTotal').textContent = kz(total());
    $('#ckSide').innerHTML = keys.map(function (k) { return '<div class="si"><span>' + esc(priced[k].name) + '</span><b>' + kz(priced[k].price) + '</b></div>'; }).join('');
    $('#toStep2').disabled = !keys.length;
  }
  root.addEventListener('click', function (e) {
    var rm = e.target.closest && e.target.closest('[data-rm]');
    if (rm) { keys = keys.filter(function (k) { return k !== rm.getAttribute('data-rm'); }); save(); render(); }
  });

  function go(n) {
    $('#step1').classList.toggle('on', n === 1);
    $('#step2').classList.toggle('on', n === 2);
    document.querySelectorAll('#stepper li').forEach(function (li) {
      var s = +li.getAttribute('data-s');
      li.classList.toggle('on', s === n); li.classList.toggle('done', s < n);
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  $('#toStep2').addEventListener('click', function () { if (keys.length) go(2); });
  $('#back1').addEventListener('click', function () { go(1); });

  var form = $('#ckForm'), err = $('#ckErr'), btn = $('#ckSubmit');
  function showErr(m) { err.textContent = m; err.hidden = false; err.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  form.addEventListener('submit', function (e) {
    e.preventDefault(); err.hidden = true;
    if (!keys.length) return showErr('O carrinho está vazio.');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    var f = new FormData(form), body = { modules: keys };
    f.forEach(function (v, k) { body[k] = v; });
    btn.disabled = true; btn.textContent = 'A criar a sua conta…';
    fetch('/api/public/checkout', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok && x.d.token) {
          try { localStorage.removeItem('ms_cart'); } catch (e) { /* ignorar */ }
          // Conversão para o Meta Pixel (conta criada). Pequeno atraso para o evento sair antes da navegação.
          try { if (window.fbq) window.fbq('track', 'Lead', { content_name: 'checkout' }); } catch (e) { /* ignorar */ }
          setTimeout(function () { location.href = '/home/pagamento/' + x.d.token; }, 300);
          return;
        }
        showErr(x.d.error || x.d.message || 'Não foi possível concluir. Tente novamente.');
        btn.disabled = false; btn.textContent = 'Criar conta e ver o IBAN';
      })
      .catch(function () { showErr('Sem ligação. Verifique a internet e tente novamente.'); btn.disabled = false; btn.textContent = 'Criar conta e ver o IBAN'; });
  });
  render();
})();
